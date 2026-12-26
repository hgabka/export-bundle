<?php

use Hgabka\ExportBundle\Background\BackgroundQueue;
use Hgabka\ExportBundle\Background\BackgroundRunner;
use Hgabka\ExportBundle\Background\JobNotifier;
use Hgabka\ExportBundle\Background\JobStore;
use Hgabka\ExportBundle\Background\JobUser;
use Hgabka\ExportBundle\Column\ValueReader;
use Hgabka\ExportBundle\Command\RunQueuedCommand;
use Doctrine\ORM\EntityManagerInterface;
use Hgabka\ExportBundle\Command\PublishCommand;
use Hgabka\ExportBundle\Controller\FeedController;
use Hgabka\ExportBundle\Doctrine\EntityReleaser;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Notification\NotificationTypeProvider;
use Hgabka\ExportBundle\Publish\ExportStateInterface;
use Hgabka\ExportBundle\Publish\JsonFileState;
use Hgabka\ExportBundle\Publish\PublishHistoryInterface;
use Hgabka\ExportBundle\Publish\PublishTokenInterface;
use Hgabka\ExportBundle\Publish\Publisher;
use Hgabka\ExportBundle\Publish\PublishNotifier;
use Hgabka\ExportBundle\Writer\CsvOptions;
use Hgabka\ExportBundle\Writer\CsvWriterFactory;
use Hgabka\ExportBundle\Writer\JsonWriterFactory;
use Hgabka\ExportBundle\Writer\TextValue;
use Hgabka\ExportBundle\Writer\WriterFactoryInterface;
use Hgabka\ExportBundle\Writer\WriterRegistry;
use Hgabka\ExportBundle\Writer\XlsWriterFactory;
use Hgabka\ExportBundle\Writer\XlsxWriterFactory;
use Hgabka\ExportBundle\Writer\XmlWriterFactory;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\PropertyAccess\PropertyAccessor;

use function Symfony\Component\DependencyInjection\Loader\Configurator\inline_service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator;

return static function (ContainerConfigurator $container, ContainerBuilder $builder): void {
    $bundles = (array) $builder->getParameter('kernel.bundles');
    $services = $container->services()
        ->defaults()
            ->autowire()
            ->autoconfigure()
    ;

    $services->set(TextValue::class);
    $services->set('hgabka_export.csv_options', CsvOptions::class)
        ->arg('$delimiter', param('hgabka_export.csv.delimiter'))
        ->arg('$bom', param('hgabka_export.csv.bom'))
        ->arg('$encoding', param('hgabka_export.csv.encoding'))
        ->arg('$escapeFormulas', param('hgabka_export.csv.escape_formulas'))
    ;

    // below the writers of the project (their priority is 0): those take over their format
    foreach ([CsvWriterFactory::class, XlsxWriterFactory::class, XlsWriterFactory::class, XmlWriterFactory::class, JsonWriterFactory::class] as $factory) {
        $definition = $services->set($factory)->autoconfigure(false)->tag(WriterFactoryInterface::TAG, ['priority' => -100]);
        if (CsvWriterFactory::class === $factory) {
            $definition->arg('$options', service('hgabka_export.csv_options'));
        }
    }
    $services->set(WriterRegistry::class)->args([tagged_iterator(WriterFactoryInterface::TAG)]);

    $services->set(ValueReader::class)->args([inline_service(PropertyAccessor::class)]);
    if (interface_exists(EntityManagerInterface::class) && array_key_exists('DoctrineBundle', $bundles)) {
        $services->set(EntityReleaser::class)->arg('$every', param('hgabka_export.detach_every'));
    }
    $services->set(Exporter::class)->public();

    // the exports are filled in by the ExportPass
    $services->set(ExportRegistry::class)->args([inline_service(Symfony\Component\DependencyInjection\ServiceLocator::class)->args([[]])])->public();

    $services->set(JsonFileState::class)->args([param('hgabka_export.publish.state_file')]);
    $services->alias(ExportStateInterface::class, JsonFileState::class);
    $services->alias(PublishHistoryInterface::class, JsonFileState::class);
    $services->alias(PublishTokenInterface::class, JsonFileState::class);
    if (array_key_exists('HgabkaNotificationBundle', $bundles)) {
        $services->set(PublishNotifier::class);
        $services->set(NotificationTypeProvider::class)
            ->arg('$defaultRole', param('hgabka_export.default_role'))
            ->tag('hgabka_notification.type_provider')
        ;
    }
    $services->set(Publisher::class)
        ->arg('$directory', param('hgabka_export.publish.directory'))
        ->arg('$webPath', param('hgabka_export.publish.web_path'))
        ->arg('$privateDirectory', param('hgabka_export.publish.private_directory'))
        ->public()
    ;
    $services->set(PublishCommand::class);

    $services->set(JobStore::class)->args([param('hgabka_export.background.directory')]);
    $services->set(JobUser::class)->arg('$registry', service('doctrine')->nullOnInvalid());
    $services->set(BackgroundQueue::class);
    if (array_key_exists('HgabkaNotificationBundle', $bundles)) {
        $services->set(JobNotifier::class);
    }
    $services->set(BackgroundRunner::class)
        ->arg('$requests', service('request_stack'))
        ->arg('$keepDays', param('hgabka_export.background.keep_days'))
        ->arg('$tokens', service('security.token_storage')->nullOnInvalid())
        ->arg('$authorization', service('security.authorization_checker')->nullOnInvalid())
        ->arg('$forms', service('form.factory')->nullOnInvalid())
        ->arg('$locales', service('translation.locale_switcher')->nullOnInvalid())
        ->arg('$context', service('router.request_context')->nullOnInvalid())
        ->arg('$doctrine', service('doctrine')->nullOnInvalid())
        ->arg('$admins', service('sonata.admin.pool')->nullOnInvalid())
    ;
    // the ExportPass takes it away where no export is made in the background
    $services->set(RunQueuedCommand::class);
    $services->set(FeedController::class);
};
