<?php

namespace Hgabka\ExportBundle\EventListener;

use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\ExportRegistry;
use InvalidArgumentException;
use Sonata\AdminBundle\Event\ConfigureMenuEvent;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * The "Exports" item of the admin sidebar, for those who may see at least one export.
 */
final readonly class AdminMenuListener
{
    public function __construct(
        private ExportRegistry $registry,
        private UrlGeneratorInterface $urls,
        private AuthorizationCheckerInterface $authorization,
    ) {
    }

    /**
     * @throws InvalidArgumentException
     */
    public function __invoke(ConfigureMenuEvent $event): void
    {
        $granted = array_filter($this->registry->all(), fn (ExportDefinition $d): bool => $this->authorization->isGranted($d->role));
        $items = [];
        if (array_any($granted, static fn (ExportDefinition $d): bool => $d->usesDownloadPage())) {
            $items['hg_export.list'] = ['hgabka_export_list', 'fa-download'];
        }
        if (array_any($granted, static fn (ExportDefinition $d): bool => null !== $d->publish)) {
            $items['hg_export.pricelists'] = ['hgabka_export_pricelists', 'fa-list-alt'];
        }
        if ([] === $items) {
            return;
        }

        try {
            $items = array_map(fn (array $item): array => [$this->urls->generate($item[0]), $item[1]], $items);
        } catch (RouteNotFoundException) {
            // the project has not imported the routes of the bundle
            return;
        }

        $group = $event->getMenu()->addChild('hg_export.menu', ['label' => 'hg_export.menu']);
        $group->setExtra('translation_domain', 'messages');
        $group->setExtra('icon', '<i class="fa fa-file-export"></i>');

        foreach ($items as $label => [$url, $icon]) {
            $item = $group->addChild($label, ['label' => $label, 'uri' => $url]);
            $item->setExtra('translation_domain', 'messages');
            $item->setExtra('icon', sprintf('<i class="fa %s"></i>', $icon));
        }
    }
}
