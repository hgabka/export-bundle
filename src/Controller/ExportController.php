<?php

namespace Hgabka\ExportBundle\Controller;

use DateTimeImmutable;
use DateTimeInterface;
use Hgabka\ExportBundle\Background\BackgroundQueue;
use Hgabka\ExportBundle\Background\Job;
use Hgabka\ExportBundle\Background\JobNotifier;
use Hgabka\ExportBundle\Exception\PublishRejectedException;
use Hgabka\ExportBundle\Export\AbstractAdminExport;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\ParameterizedExportInterface;
use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Publish\Publisher;
use IntlDateFormatter;
use InvalidArgumentException;
use LogicException;
use Psr\Log\LoggerInterface;
use Sonata\AdminBundle\Admin\AdminInterface;
use Sonata\AdminBundle\Admin\Pool;
use Sonata\AdminBundle\Templating\TemplateRegistryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Environment;
use Twig\Extension\CoreExtension;

use function count;
use function in_array;
use function is_array;
use function is_string;

/**
 * The page of the exports in the admin. Every export is guarded by its role.
 */
#[AsController]
final readonly class ExportController
{
    public const string TOKEN = 'hg_export';

    public function __construct(
        private ExportRegistry $registry,
        private Exporter $exporter,
        private Publisher $publisher,
        private Environment $twig,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
        private CsrfTokenManagerInterface $csrf,
        private TranslatorInterface $translator,
        #[Autowire(service: 'sonata.admin.global_template_registry')]
        private TemplateRegistryInterface $templates,
        #[Autowire(service: 'sonata.admin.pool')]
        private Pool $admins,
        private BackgroundQueue $queue,
        #[Autowire(service: 'security.token_storage')]
        private TokenStorageInterface $tokens,
        private ?JobNotifier $notifier = null,
        #[Autowire(service: 'form.factory')]
        private ?FormFactoryInterface $forms = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * The exports that are downloaded.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    public function list(Request $request): Response
    {
        $downloads = array_filter($this->granted(), static fn (ExportDefinition $d): bool => $d->isDownload());
        $jobs = $this->jobs($request);
        // the made files of the lists of the admin are here even where nothing else is
        if (!array_any($this->granted(), static fn (ExportDefinition $d): bool => $d->usesDownloadPage()) && [] === $jobs['jobs']) {
            return [] !== array_intersect_key($this->granted(), $this->registry->published())
                ? $this->back($request)
                : throw new AccessDeniedException();
        }

        return $this->page('@HgabkaExport/list.html.twig', 'hg_export.title', 'hgabka_export_list', $downloads, $request, [...$jobs, 'has_downloads' => [] !== $downloads]);
    }

    /**
     * The price lists and the other published files.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    public function pricelists(Request $request): Response
    {
        $published = array_intersect_key($this->granted(), $this->registry->published());
        if ([] === $published) {
            throw new AccessDeniedException();
        }

        return $this->page('@HgabkaExport/pricelists.html.twig', 'hg_export.pricelists', 'hgabka_export_pricelists', $published, $request);
    }

    /**
     * An export with parameters shows its form first. A background one is put in the queue instead of being made.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws LogicException
     * @throws Throwable
     */
    public function download(Request $request, string $code, string $format): Response
    {
        $definition = $this->definition($code);
        $format = Format::tryFrom($format);
        if (null === $format || !in_array($format, $definition->formats, true)) {
            throw new NotFoundHttpException();
        }

        $export = $this->registry->get($code);
        $admin = null === $definition->admin ? null : $this->admin($definition->admin, $request);
        $parameters = $input = [];
        if ($export instanceof ParameterizedExportInterface) {
            $forms = $this->forms ?? throw new LogicException('The parameters of an export need symfony/form.');
            $form = $forms->create($export->formType(), null, $export->formOptions());
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                return new Response($this->twig->render('@HgabkaExport/parameters.html.twig', [
                    'base_template' => $this->templates->getTemplate('layout'),
                    'page_title' => null === $definition->publish ? 'hg_export.title' : 'hg_export.pricelists',
                    'list_url' => $admin?->generateUrl('list', ['filter' => $admin->getFilterParameters()])
                        ?? $this->urls->generate(null === $definition->publish ? 'hgabka_export_list' : 'hgabka_export_pricelists'),
                    'definition' => $definition,
                    'format' => $format,
                    'form' => $form->createView(),
                ]), $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
            }
            if ($definition->background) {
                $input = 'GET' === $form->getConfig()->getMethod() ? $request->query->all($form->getName()) : $request->request->all($form->getName());
            }
            $data = $form->getData();
            $parameters = is_array($data) ? $data : ['data' => $data];
        }

        if ($definition->background) {
            // asking for it changes something: a link is not enough where there is no form to send
            if (!$export instanceof ParameterizedExportInterface) {
                if (!$request->isMethod('POST')) {
                    return new RedirectResponse($this->urls->generate('hgabka_export_list'));
                }
                $this->checkToken($request);
            }
            // the list as it is shown now: the filters may come from the session or the defaults of the admin
            $query = null === $admin ? [] : [...$request->query->all(), 'filter' => $admin->getFilterParameters()];
            $added = $this->queue->add($definition, $format, $input, $this->user(), $request, $query);
            $this->flash($request, $added ? 'success' : 'info', $added ? 'hg_export.flash.queued' : 'hg_export.flash.already_queued', ['%export%' => $this->label($code)]);

            return new RedirectResponse($this->urls->generate('hgabka_export_list'));
        }

        if (null !== $admin) {
            $parameters[AbstractAdminExport::ADMIN] = $admin;
        }

        return $this->exporter->toResponse($export, $format, $parameters);
    }

    /**
     * The file of an own background export, while its export is still granted.
     *
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws FileException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    public function jobDownload(Request $request, string $id): BinaryFileResponse
    {
        $job = $this->queue->find($id, $this->user()->getUserIdentifier()) ?? throw new NotFoundHttpException();
        $definition = $this->definition($job->code);
        if (null !== $definition->admin) {
            // the right to export the list may have been taken away since
            $this->admin($definition->admin, $request);
        }
        $path = $this->queue->file($job) ?? throw new NotFoundHttpException();
        $format = Format::tryFrom($job->format) ?? throw new NotFoundHttpException();

        $response = new BinaryFileResponse($path, Response::HTTP_OK, ['Content-Type' => $format->mimeType()], false);
        $filename = $job->filename ?? $job->code . '.' . $format->value;
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename, (string) preg_replace('/[^\x20-\x7e]/', '_', $filename));
        $this->notifier?->seen($job);

        return $response;
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function jobDelete(Request $request, string $id): RedirectResponse
    {
        $this->checkToken($request);
        $job = $this->queue->find($id, $this->user()->getUserIdentifier()) ?? throw new NotFoundHttpException();
        $this->queue->delete($job);
        $this->notifier?->seen($job);

        return new RedirectResponse($this->urls->generate('hgabka_export_list'));
    }

    /**
     * Makes the file of one export, or of every granted one, again.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     */
    public function publish(Request $request, ?string $code = null): RedirectResponse
    {
        $this->checkToken($request);
        if (null !== $code) {
            $this->publishedDefinition($code);
            $codes = [$code];
            $force = $request->request->getBoolean('force');
        } else {
            $codes = array_keys(array_intersect_key($this->granted(), $this->registry->published()));
        }

        $this->publishCodes($request, $codes, $force ?? false);

        return $this->back($request);
    }

    /**
     * The action of the ticked rows: makes the files again, or switches them on or off.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws BadRequestHttpException
     * @throws SessionNotFoundException
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    public function publishSelected(Request $request): RedirectResponse
    {
        $this->checkToken($request);
        // only what exists and the user may see, whatever the request names
        $allowed = array_intersect_key($this->granted(), $this->registry->published());
        $codes = array_keys(array_intersect_key($allowed, array_flip(array_filter($request->request->all('codes'), 'is_string'))));
        $codes = array_map('strval', $codes);
        $action = $request->request->getString('action', 'publish');
        if (!in_array($action, ['publish', 'enable', 'disable'], true)) {
            throw new BadRequestHttpException();
        }
        // a file which is switched off is not made again, and only what is in the other state is switched
        $codes = array_values(array_filter($codes, fn (string $code): bool => $this->publisher->isActive($code) === ('enable' !== $action)));

        if ([] === $codes) {
            $this->flash($request, 'info', 'hg_export.flash.nothing_selected');
        } elseif ('publish' === $action) {
            $this->publishCodes($request, $codes);
        } else {
            foreach ($codes as $code) {
                $this->setActive($request, $code, 'enable' === $action);
            }
        }

        return $this->back($request);
    }

    /**
     * A new link for a protected file.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     * @throws Throwable
     */
    public function renew(Request $request, string $code): RedirectResponse
    {
        $this->checkToken($request);
        if (!$this->publishedDefinition($code)->protected) {
            throw new NotFoundHttpException();
        }
        $this->publisher->renewToken($code);
        $this->flash($request, 'success', 'hg_export.flash.renewed', ['%export%' => $this->label($code)]);

        return $this->back($request);
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws NotFoundHttpException
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     */
    public function toggle(Request $request, string $code): RedirectResponse
    {
        $this->checkToken($request);
        $this->publishedDefinition($code);

        $this->setActive($request, $code, !$this->publisher->isActive($code));

        return $this->back($request);
    }

    /**
     * @throws SessionNotFoundException
     * @throws InvalidArgumentException
     */
    private function setActive(Request $request, string $code, bool $active): void
    {
        try {
            $this->publisher->setActive($code, $active);
            $this->flash($request, 'success', $active ? 'hg_export.flash.enabled' : 'hg_export.flash.disabled', ['%export%' => $this->label($code)]);
        } catch (Throwable $e) {
            $this->logger?->error('The export "{code}" could not be switched.', ['code' => $code, 'exception' => $e]);
            $this->flashFailure($request, $code, $e);
        }
    }

    /**
     * The admin of a list export, with the filters of the request; the user must be allowed to export it.
     *
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     * @throws Throwable
     *
     * @return AdminInterface<object>
     */
    private function admin(string $code, Request $request): AdminInterface
    {
        $admin = $this->admins->getInstance($code);
        if ($admin->isChild()) {
            throw new NotFoundHttpException();
        }
        $admin->setRequest($request);
        $admin->checkAccess('export');

        return $admin;
    }

    /**
     * A filtered list, the way the lists of the admin are.
     *
     * @param array<string, ExportDefinition> $definitions
     * @param array<string, mixed>            $extra       of the template
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    private function page(string $template, string $title, string $route, array $definitions, Request $request, array $extra = []): Response
    {
        $filter = $this->filter($request);
        $items = $groups = [];
        foreach ($definitions as $code => $definition) {
            if ('' !== $definition->group) {
                $groups[$definition->group] = $this->translator->trans($definition->group);
            }
            $item = ['definition' => $definition];
            if (null !== $definition->publish) {
                $item['active'] = $this->publisher->isActive($code);
                $at = $this->publisher->publishedAt($code);
                $item['at'] = null === $at ? null : $this->date($at, $request->getLocale());
                $item['url'] = $this->publisher->url($code);
                $item['rejected'] = $item['active'] ? $this->publisher->rejectedRows($code) : null;
            }
            if ($this->matches($definition, $filter, $item['active'] ?? true)) {
                $items[] = $item;
            }
        }

        return new Response($this->twig->render($template, [
            'base_template' => $this->templates->getTemplate('layout'),
            'page_title' => $title,
            'list_route' => $route,
            'items' => $items,
            'groups' => $groups,
            'filter' => $filter,
            ...$extra,
        ]));
    }

    /**
     * The background exports of the user.
     *
     * @throws AccessDeniedException
     * @throws InvalidArgumentException
     * @throws Throwable
     *
     * @return array{jobs: list<array{job: Job, label: string, at: string, downloadable: bool}>, waiting: bool, stalled: bool}
     */
    private function jobs(Request $request): array
    {
        $jobs = $this->queue->of($this->user()->getUserIdentifier());
        $items = [];
        foreach ($jobs as $job) {
            $items[] = [
                'job' => $job,
                'label' => $this->registry->all()[$job->code]->label ?? $job->code,
                'at' => $this->date(new DateTimeImmutable()->setTimestamp($job->createdAt), $request->getLocale()),
                'downloadable' => null !== $this->queue->file($job) && isset($this->granted()[$job->code]),
            ];
        }

        return [
            'jobs' => $items,
            'waiting' => [] !== array_filter($jobs, static fn (Job $job): bool => !$job->isFinished()),
            'stalled' => $this->queue->stalled($jobs),
        ];
    }

    /**
     * @throws AccessDeniedException
     */
    private function user(): UserInterface
    {
        return $this->tokens->getToken()?->getUser() ?? throw new AccessDeniedException();
    }

    /**
     * "2026. december 1. 9:05": the month by its name, in the time zone the pages show.
     *
     * @throws InvalidArgumentException
     * @throws Throwable
     */
    private function date(DateTimeInterface $date, string $locale): string
    {
        $formatter = new IntlDateFormatter(
            $locale,
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $this->twig->getExtension(CoreExtension::class)->getTimezone(),
            null,
            $this->translator->trans('hg_export.date_pattern'),
        );

        return (string) $formatter->format($date);
    }

    /**
     * The filled fields of the filter.
     *
     * @throws BadRequestException
     *
     * @return array<string, string>
     */
    private function filter(Request $request): array
    {
        $filter = [];
        foreach ($request->query->all('filter') as $field => $value) {
            if (in_array($field, ['name', 'group', 'file', 'active'], true) && is_string($value) && '' !== trim($value)) {
                $filter[$field] = trim($value);
            }
        }

        return $filter;
    }

    /**
     * @param list<int|string> $codes
     *
     * @throws SessionNotFoundException
     * @throws InvalidArgumentException
     */
    private function publishCodes(Request $request, array $codes, bool $force = false): void
    {
        // publishAll with no code means all of them: nothing granted must publish nothing
        $codes = array_map('strval', $codes);
        $results = [] === $codes ? [] : ($force ? $this->publisher->forceAll(...$codes) : $this->publisher->publishAll(...$codes));
        $failed = array_filter($results, static fn ($result): bool => null !== $result->error);
        foreach ($failed as $result) {
            $this->flashFailure($request, $result->code, $result->error);
        }
        if (count($failed) < count($results)) {
            $this->flash($request, 'success', 'hg_export.flash.published');
        }
    }

    /**
     * @throws SessionNotFoundException
     * @throws InvalidArgumentException
     */
    private function flashFailure(Request $request, string $code, ?Throwable $error): void
    {
        if ($error instanceof PublishRejectedException) {
            $this->flash($request, 'warning', 'hg_export.flash.rejected', ['%export%' => $this->label($code), '%rows%' => (string) $error->rows]);
        } else {
            $this->flash($request, 'danger', 'hg_export.flash.failed', ['%export%' => $this->label($code)]);
        }
    }

    /**
     * Upper and lower case are the same.
     *
     * @param array<string, string> $filter
     *
     * @throws InvalidArgumentException
     */
    private function matches(ExportDefinition $definition, array $filter, bool $active): bool
    {
        return (!isset($filter['name']) || false !== mb_stripos($this->translator->trans($definition->label), $filter['name']))
            && (!isset($filter['group']) || $definition->group === $filter['group'])
            && (!isset($filter['file']) || false !== mb_stripos((string) $definition->publish, $filter['file']))
            && (!isset($filter['active']) || ('1' === $filter['active']) === $active);
    }

    /**
     * @return array<string, ExportDefinition>
     */
    private function granted(): array
    {
        return array_filter($this->registry->all(), fn (ExportDefinition $d): bool => $this->authorization->isGranted($d->role));
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     */
    private function definition(string $code): ExportDefinition
    {
        $definition = $this->registry->all()[$code] ?? throw new NotFoundHttpException();
        if (!$this->authorization->isGranted($definition->role)) {
            throw new AccessDeniedException();
        }

        return $definition;
    }

    /**
     * @throws AccessDeniedException
     * @throws NotFoundHttpException
     */
    private function publishedDefinition(string $code): ExportDefinition
    {
        $definition = $this->definition($code);

        return null !== $definition->publish ? $definition : throw new NotFoundHttpException();
    }

    /**
     * @throws AccessDeniedException
     * @throws BadRequestException
     */
    private function checkToken(Request $request): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken(self::TOKEN, $request->request->getString('_token')))) {
            throw new AccessDeniedException('Invalid CSRF token.');
        }
    }

    /**
     * @throws InvalidArgumentException
     */
    private function label(string $code): string
    {
        return $this->translator->trans($this->registry->all()[$code]->label ?? $code);
    }

    /**
     * @param array<string, string> $parameters
     *
     * @throws InvalidArgumentException
     * @throws SessionNotFoundException
     */
    private function flash(Request $request, string $type, string $message, array $parameters = []): void
    {
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            // the types the Sonata layout shows
            $session->getFlashBag()->add('sonata_flash_' . ('danger' === $type ? 'error' : $type), $this->translator->trans($message, $parameters));
        }
    }

    /**
     * To the price lists, filtered as they were.
     *
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    private function back(Request $request): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('hgabka_export_pricelists', ['filter' => $this->filter($request)]));
    }
}
