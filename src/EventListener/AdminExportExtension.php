<?php

namespace Hgabka\ExportBundle\EventListener;

use Hgabka\ExportBundle\ExportRegistry;
use Sonata\AdminBundle\Admin\AbstractAdminExtension;
use Sonata\AdminBundle\Admin\AdminInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Throwable;

/**
 * The buttons of the exports of an admin in the header of its list.
 *
 * @extends AbstractAdminExtension<object>
 */
final class AdminExportExtension extends AbstractAdminExtension
{
    public function __construct(
        private readonly ExportRegistry $registry,
        private readonly UrlGeneratorInterface $urls,
        private readonly AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @param array<string, array<string, mixed>> $list
     *
     * @throws Throwable
     *
     * @return array<string, array<string, mixed>>
     */
    public function configureActionButtons(AdminInterface $admin, array $list, string $action, ?object $object = null): array
    {
        // the list of a child admin is bound to its parent, which the link would not carry
        if ('list' !== $action || $admin->isChild()) {
            return $list;
        }

        $definitions = array_filter($this->registry->forAdmin($admin->getCode()), fn ($d): bool => $this->authorization->isGranted($d->role));
        if ([] === $definitions || !$admin->hasAccess('export')) {
            return $list;
        }

        $filter = $admin->getFilterParameters();
        foreach ($definitions as $code => $definition) {
            foreach ($definition->formats as $format) {
                try {
                    $url = $this->urls->generate('hgabka_export_download', ['code' => $code, 'format' => $format->value, 'filter' => $filter]);
                } catch (RouteNotFoundException) {
                    // the project has not imported the routes of the bundle
                    return $list;
                }
                $list['hgabka_export_' . $code . '_' . $format->value] = [
                    'template' => '@HgabkaExport/admin_action.html.twig',
                    'url' => $url,
                    'label' => $definition->label,
                    'format' => $format->value,
                    'background' => $definition->background,
                ];
            }
        }

        return $list;
    }
}
