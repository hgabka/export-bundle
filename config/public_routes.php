<?php

use Hgabka\ExportBundle\Controller\FeedController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// the protected files, for partners without a login: import it without a prefix, before any catch-all route
return static function (RoutingConfigurator $routes): void {
    $routes->add('hgabka_export_feed', '/export-feed/{token}/{file}')
        ->controller(FeedController::class)
        ->methods(['GET'])
        // no language prefix from the localized routing
        ->options(['i18n' => false])
    ;
};
