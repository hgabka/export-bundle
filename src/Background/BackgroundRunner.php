<?php

namespace Hgabka\ExportBundle\Background;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\AbstractAdminExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\ExportInterface;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\ParameterizedExportInterface;
use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\ExportRegistry;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Admin\Pool;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Http\Authenticator\Token\PostAuthenticationToken;
use Symfony\Component\Translation\LocaleSwitcher;
use Throwable;

use function is_array;

/**
 * Makes the waiting exports, one after the other, each in the name and the language of who asked for it.
 */
final readonly class BackgroundRunner
{
    /** No new job is started after this many seconds: the run stays within the time limit of its cron job. */
    private const int START_WITHIN = 3000;

    public function __construct(
        private JobStore $store,
        private JobUser $users,
        private ExportRegistry $registry,
        private Exporter $exporter,
        private RequestStack $requests,
        private int $keepDays,
        private ?TokenStorageInterface $tokens = null,
        private ?AuthorizationCheckerInterface $authorization = null,
        private ?FormFactoryInterface $forms = null,
        private ?LocaleSwitcher $locales = null,
        private ?RequestContext $context = null,
        private ?ManagerRegistry $doctrine = null,
        private ?Pool $admins = null,
        private ?JobNotifier $notifier = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @throws ExportException
     * @throws Throwable
     *
     * @return list<Job> what this run has finished, well or not
     */
    public function run(): array
    {
        $lock = $this->store->lock();
        if (null === $lock) {
            return [];
        }

        try {
            $finished = $this->cleanUp();
            $started = time();
            // the list is read again every time: one may have been deleted or asked for meanwhile
            while (time() - $started < self::START_WITHIN && null !== $job = $this->next()) {
                $finished[] = $this->make($job);
            }

            return $finished;
        } finally {
            fclose($lock);
        }
    }

    private function next(): ?Job
    {
        foreach ($this->store->all() as $job) {
            if (Job::QUEUED === $job->status) {
                return $job;
            }
        }

        return null;
    }

    /**
     * The old ones go; the ones a stopped run left behind fail: nothing else runs while we hold the lock.
     *
     * @throws Throwable
     *
     * @return list<Job>
     */
    private function cleanUp(): array
    {
        $failed = [];
        $limit = time() - $this->keepDays * 86400;
        foreach ($this->store->all() as $job) {
            if (($job->finishedAt ?? $job->createdAt) < $limit) {
                $this->store->delete($job);
                $this->notifier?->seen($job);
            } elseif (Job::RUNNING === $job->status) {
                $this->logger?->error('The background export "{code}" was stopped before it ended.', ['code' => $job->code]);
                $failed[] = $this->finish($job->failed(time()));
            }
        }

        return $failed;
    }

    /**
     * @throws Throwable
     */
    private function make(Job $job): Job
    {
        $this->store->save($job->running());

        try {
            $job = null === $this->locales
                ? $this->write($job)
                : $this->locales->runWithLocale($job->locale, fn (): Job => $this->write($job));
        } catch (Throwable $e) {
            $this->logger?->error('The background export "{code}" failed.', ['code' => $job->code, 'exception' => $e]);
            $job = $job->failed(time());
        } finally {
            $this->resetDoctrine();
        }

        return $this->finish($job);
    }

    /**
     * @throws Throwable
     */
    private function finish(Job $job): Job
    {
        if (Job::FAILED === $job->status) {
            $this->store->removeFiles($job);
        }
        // deleted while it was made: it stays deleted
        if (null === $this->store->find($job->id)) {
            $this->store->removeFiles($job);

            return $job;
        }
        $this->store->save($job);
        $this->notifier?->finished($job, $this->registry->all()[$job->code]->label ?? $job->code);

        return $job;
    }

    /**
     * The addresses, the request and the user as they were when the export was asked for.
     *
     * @throws Throwable
     */
    private function write(Job $job): Job
    {
        $request = Request::create($job->origin . $job->basePath . '/', 'GET', $job->query);
        $request->setLocale($job->locale);
        // an empty one: the admin and the exports may ask for it
        $request->setSession(new Session(new MockArraySessionStorage()));
        $previous = null === $this->context ? null : clone $this->context;
        $this->context?->fromRequest($request)->setBaseUrl($job->basePath);
        $this->requests->push($request);
        $token = $this->tokens?->getToken();

        try {
            $definition = $this->registry->definition($job->code);
            $this->signIn($job, $definition);
            $export = $this->registry->get($job->code);
            $format = Format::from($job->format);
            $parameters = $this->parameters($export, $job);
            if (null !== $definition->admin) {
                $parameters[AbstractAdminExport::ADMIN] = $this->admin($definition->admin, $request);
            }

            $filename = $this->exporter->filename($export, new ExportContext($format, $parameters));
            $rows = $this->exporter->toFile($export, $this->store->filePath($job), $format, $parameters);

            return $job->done($rows, $filename, time());
        } finally {
            $this->tokens?->setToken($token);
            $this->requests->pop();
            if (null !== $previous) {
                $this->context->setScheme($previous->getScheme())->setHost($previous->getHost())->setBaseUrl($previous->getBaseUrl())
                    ->setHttpPort($previous->getHttpPort())->setHttpsPort($previous->getHttpsPort());
            }
        }
    }

    /**
     * The admin with the list as it was asked for; the user must still be allowed to export it.
     *
     * @throws ExportException
     * @throws Throwable
     *
     * @return AdminInterface<object>
     */
    private function admin(string $code, Request $request): AdminInterface
    {
        $admins = $this->admins ?? throw new ExportException('The export of a list needs sonata-project/admin-bundle.');
        $request->attributes->set('_sonata_admin', $code);
        // a new one for every job: the admins are not shared services, so no list of an earlier job stays in it
        $admin = $admins->getInstance($code);
        $admin->setRequest($request);
        $admin->checkAccess('export');

        return $admin;
    }

    /**
     * @throws ExportException          when the user is no more, or may not have this export any more
     * @throws InvalidArgumentException
     */
    private function signIn(Job $job, ExportDefinition $definition): void
    {
        if (null === $this->tokens || null === $this->authorization) {
            return;
        }
        $user = $this->users->restore($job->owner);
        $this->tokens->setToken(new PostAuthenticationToken($user, 'main', array_values($user->getRoles())));
        if (!$this->authorization->isGranted($definition->role)) {
            throw new ExportException(sprintf('"%s" may not have the export "%s".', $job->user, $job->code));
        }
    }

    /**
     * The sent form is read again, so entities and dates come back as what the export expects.
     *
     * @throws ExportException
     * @throws Throwable
     *
     * @return array<array-key, mixed>
     */
    private function parameters(ExportInterface $export, Job $job): array
    {
        if (!$export instanceof ParameterizedExportInterface) {
            return [];
        }
        $factory = $this->forms ?? throw new ExportException('The parameters of an export need symfony/form.');
        $options = $export->formOptions();
        // there is no session here to check the token of the form against
        if ($factory->create($export->formType(), null, $options)->getConfig()->hasOption('csrf_protection')) {
            $options['csrf_protection'] = false;
        }
        $form = $factory->create($export->formType(), null, $options);
        $input = $job->input;
        unset($input[$form->getConfig()->getOption('csrf_field_name', '_token')]);
        $form->submit($input);
        if (!$form->isValid()) {
            throw new ExportException('The parameters are not valid any more: ' . $form->getErrors(true));
        }
        $data = $form->getData();

        return is_array($data) ? $data : ['data' => $data];
    }

    /**
     * One job must not leave its entities, or a broken entity manager, to the next one.
     */
    private function resetDoctrine(): void
    {
        if (null === $this->doctrine) {
            return;
        }
        foreach ($this->doctrine->getManagers() as $name => $manager) {
            if ($manager instanceof EntityManagerInterface && !$manager->isOpen()) {
                $this->doctrine->resetManager($name);
            } else {
                $manager->clear();
            }
        }
    }
}
