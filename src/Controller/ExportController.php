<?php

namespace Hgabka\ExportBundle\Controller;

use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\ParameterizedExportInterface;
use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Publish\Publisher;
use InvalidArgumentException;
use LogicException;
use Psr\Log\LoggerInterface;
use Sonata\AdminBundle\Templating\TemplateRegistryInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use Symfony\Component\HttpFoundation\Exception\SessionNotFoundException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Exception\InvalidParameterException;
use Symfony\Component\Routing\Exception\MissingMandatoryParametersException;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;
use Twig\Environment;

use function count;
use function in_array;
use function is_array;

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
        #[Autowire(service: 'form.factory')]
        private ?FormFactoryInterface $forms = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @throws AccessDeniedException
     * @throws ExportException
     * @throws Throwable
     */
    public function list(Request $request): Response
    {
        $granted = $this->granted();
        if ([] === $granted) {
            throw new AccessDeniedException();
        }

        $query = trim($request->query->getString('q'));
        $downloads = $published = [];
        foreach ($granted as $code => $definition) {
            if ('' !== $query && !$this->matches($definition, $query)) {
                continue;
            }
            if (null === $definition->publish) {
                $downloads[$definition->group][] = $definition;

                continue;
            }
            $published[$definition->group][] = [
                'definition' => $definition,
                'active' => $this->publisher->isActive($code),
                'at' => $this->publisher->publishedAt($code),
                'url' => $this->publisher->url($code),
            ];
        }

        return new Response($this->twig->render('@HgabkaExport/list.html.twig', [
            'base_template' => $this->templates->getTemplate('layout'),
            'downloads' => $downloads,
            'published' => $published,
            'query' => $query,
            'has_published' => [] !== array_intersect_key($granted, $this->registry->published()),
        ]));
    }

    /**
     * An export with parameters shows its form first.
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
        $parameters = [];
        if ($export instanceof ParameterizedExportInterface) {
            $forms = $this->forms ?? throw new LogicException('The parameters of an export need symfony/form.');
            $form = $forms->create($export->formType(), null, $export->formOptions());
            $form->handleRequest($request);
            if (!$form->isSubmitted() || !$form->isValid()) {
                return new Response($this->twig->render('@HgabkaExport/parameters.html.twig', [
                    'base_template' => $this->templates->getTemplate('layout'),
                    'definition' => $definition,
                    'format' => $format,
                    'form' => $form->createView(),
                ]), $form->isSubmitted() ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK);
            }
            $data = $form->getData();
            $parameters = is_array($data) ? $data : ['data' => $data];
        }

        return $this->exporter->toResponse($export, $format, $parameters);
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
        } else {
            $codes = array_keys(array_intersect_key($this->granted(), $this->registry->published()));
        }

        $this->publishCodes($request, $codes);

        return $this->back();
    }

    /**
     * Makes the ticked files again.
     *
     * @throws AccessDeniedException
     * @throws BadRequestException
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

        if ([] === $codes) {
            $this->flash($request, 'info', 'hg_export.flash.nothing_selected');
        } else {
            $this->publishCodes($request, $codes);
        }

        return $this->back();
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

        $active = !$this->publisher->isActive($code);

        try {
            $this->publisher->setActive($code, $active);
            $this->flash($request, 'success', $active ? 'hg_export.flash.enabled' : 'hg_export.flash.disabled', ['%export%' => $this->label($code)]);
        } catch (Throwable $e) {
            $this->logger?->error('The export "{code}" could not be switched.', ['code' => $code, 'exception' => $e]);
            $this->flash($request, 'danger', 'hg_export.flash.failed', ['%export%' => $this->label($code)]);
        }

        return $this->back();
    }

    /**
     * @param list<int|string> $codes
     *
     * @throws SessionNotFoundException
     * @throws InvalidArgumentException
     */
    private function publishCodes(Request $request, array $codes): void
    {
        // publishAll with no code means all of them: nothing granted must publish nothing
        $results = [] === $codes ? [] : $this->publisher->publishAll(...array_map('strval', $codes));
        $failed = array_filter($results, static fn ($result): bool => null !== $result->error);
        foreach ($failed as $result) {
            $this->flash($request, 'danger', 'hg_export.flash.failed', ['%export%' => $this->label($result->code)]);
        }
        if (count($failed) < count($results)) {
            $this->flash($request, 'success', 'hg_export.flash.published');
        }
    }

    /**
     * In the name as it is shown, the group or the file name; upper and lower case are the same.
     *
     * @throws InvalidArgumentException
     */
    private function matches(ExportDefinition $definition, string $query): bool
    {
        $texts = [$this->translator->trans($definition->label), '' === $definition->group ? '' : $this->translator->trans($definition->group), (string) $definition->publish];

        return array_any($texts, static fn (string $text): bool => false !== mb_stripos($text, $query));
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
     * @throws InvalidArgumentException
     * @throws InvalidParameterException
     * @throws MissingMandatoryParametersException
     * @throws RouteNotFoundException
     */
    private function back(): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('hgabka_export_list'));
    }
}
