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
        $granted = array_any($this->registry->all(), fn (ExportDefinition $d): bool => $this->authorization->isGranted($d->role));
        if (!$granted) {
            return;
        }

        try {
            $url = $this->urls->generate('hgabka_export_list');
        } catch (RouteNotFoundException) {
            // the project has not imported the routes of the bundle
            return;
        }

        $group = $event->getMenu()->addChild('hg_export.menu', ['label' => 'hg_export.menu']);
        $group->setExtra('translation_domain', 'messages');
        $group->setExtra('icon', '<i class="fa fa-file-export"></i>');

        $item = $group->addChild('hg_export.list', ['label' => 'hg_export.list', 'uri' => $url]);
        $item->setExtra('translation_domain', 'messages');
        $item->setExtra('icon', '<i class="fa fa-download"></i>');
    }
}
