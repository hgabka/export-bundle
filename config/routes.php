<?php

use Hgabka\ExportBundle\Controller\ExportController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

// import it under the prefix of the admin (behind its firewall)
return static function (RoutingConfigurator $routes): void {
    $routes->add('hgabka_export_list', '/exports')->controller([ExportController::class, 'list'])->methods(['GET']);
    $routes->add('hgabka_export_pricelists', '/exports/pricelists')->controller([ExportController::class, 'pricelists'])->methods(['GET']);
    $routes->add('hgabka_export_job_download', '/exports/jobs/{id}/download')->controller([ExportController::class, 'jobDownload'])->methods(['GET']);
    $routes->add('hgabka_export_job_delete', '/exports/jobs/{id}/delete')->controller([ExportController::class, 'jobDelete'])->methods(['POST']);
    $routes->add('hgabka_export_download', '/exports/{code}/download.{format}')->controller([ExportController::class, 'download'])->methods(['GET', 'POST']);
    $routes->add('hgabka_export_publish_all', '/exports/publish')->controller([ExportController::class, 'publish'])->methods(['POST']);
    $routes->add('hgabka_export_publish_selected', '/exports/publish-selected')->controller([ExportController::class, 'publishSelected'])->methods(['POST']);
    $routes->add('hgabka_export_publish', '/exports/{code}/publish')->controller([ExportController::class, 'publish'])->methods(['POST']);
    $routes->add('hgabka_export_renew', '/exports/{code}/new-link')->controller([ExportController::class, 'renew'])->methods(['POST']);
    $routes->add('hgabka_export_toggle', '/exports/{code}/toggle')->controller([ExportController::class, 'toggle'])->methods(['POST']);
};
