<?php

namespace Hgabka\ExportBundle;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Controller\ExportController;
use Hgabka\ExportBundle\DependencyInjection\Compiler\ExportPass;
use Hgabka\ExportBundle\EventListener\AdminExportExtension;
use Hgabka\ExportBundle\EventListener\AdminMenuListener;
use InvalidArgumentException;
use RuntimeException;
use Sonata\AdminBundle\SonataAdminBundle;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function array_key_exists;

class HgabkaExportBundle extends AbstractBundle
{
    protected string $extensionAlias = 'hgabka_export';

    /**
     * @throws InvalidArgumentException
     * @throws RuntimeException
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('default_role')
                    ->info('Who sees an export in the admin that names no role')
                    ->cannotBeEmpty()
                    ->defaultValue('ROLE_SUPER_ADMIN')
                ->end()
                ->integerNode('detach_every')
                    ->info('With Doctrine: the entities loaded by an export are detached after this many rows; 0: never')
                    ->min(0)
                    ->defaultValue(200)
                ->end()
                ->arrayNode('publish')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')->info('Where the published files are written')->cannotBeEmpty()->defaultValue('%kernel.project_dir%/public/export')->end()
                        ->scalarNode('web_path')->info('The URL path of that directory')->defaultValue('/export')->end()
                        ->scalarNode('private_directory')->info('Where the protected files are written: not under the web root')->cannotBeEmpty()->defaultValue('%kernel.project_dir%/var/export/files')->end()
                        ->scalarNode('state_file')->info('Which exports are switched off; it has to survive a deploy')->cannotBeEmpty()->defaultValue('%kernel.project_dir%/var/export/state.json')->end()
                    ->end()
                ->end()
                ->arrayNode('background')
                    ->info('The exports with background: true')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('directory')->info('Where the jobs and their files are; it has to survive a deploy')->cannotBeEmpty()->defaultValue('%kernel.project_dir%/var/export/jobs')->end()
                        ->integerNode('keep_days')->info('A made file is deleted after this many days')->min(1)->defaultValue(7)->end()
                    ->end()
                ->end()
                ->arrayNode('csv')
                    ->info('The CSV files of the exports without their own csvOptions()')
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->scalarNode('delimiter')->defaultValue(';')->end()
                        ->booleanNode('bom')->info('So that Excel reads the accents')->defaultTrue()->end()
                        ->scalarNode('encoding')->defaultValue('UTF-8')->end()
                        ->booleanNode('escape_formulas')->defaultTrue()->end()
                    ->end()
                ->end()
            ->end()
        ;
    }

    /**
     * @param array<string, mixed> $config
     *
     * @throws \Symfony\Component\DependencyInjection\Exception\InvalidArgumentException
     * @throws ParameterNotFoundException
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->parameters()
            ->set('hgabka_export.default_role', $config['default_role'])
            ->set('hgabka_export.detach_every', $config['detach_every'])
            ->set('hgabka_export.publish.directory', rtrim($config['publish']['directory'], '/'))
            ->set('hgabka_export.publish.web_path', rtrim((string) $config['publish']['web_path'], '/'))
            ->set('hgabka_export.publish.private_directory', rtrim($config['publish']['private_directory'], '/'))
            ->set('hgabka_export.publish.state_file', $config['publish']['state_file'])
            ->set('hgabka_export.background.directory', rtrim($config['background']['directory'], '/'))
            ->set('hgabka_export.background.keep_days', $config['background']['keep_days'])
            ->set('hgabka_export.csv.delimiter', $config['csv']['delimiter'])
            ->set('hgabka_export.csv.bom', $config['csv']['bom'])
            ->set('hgabka_export.csv.encoding', $config['csv']['encoding'])
            ->set('hgabka_export.csv.escape_formulas', $config['csv']['escape_formulas'])
        ;

        $container->import('../config/services.php');

        $builder->registerAttributeForAutoconfiguration(
            AsExport::class,
            static function (ChildDefinition $definition): void {
                $definition->addTag(ExportPass::TAG);
            },
        );

        // the page of the admin only where there is an admin
        $bundles = (array) $builder->getParameter('kernel.bundles');
        if (array_key_exists('SonataAdminBundle', $bundles) && class_exists(SonataAdminBundle::class)) {
            $services = $container->services()->defaults()->autowire()->autoconfigure();
            $services->set(ExportController::class);
            $services->set(AdminExportExtension::class)->tag('sonata.admin.extension', ['global' => true]);
            $services->set(AdminMenuListener::class)
                ->tag('kernel.event_listener', ['event' => 'sonata.admin.event.configure.menu.sidebar'])
            ;
        }
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // after the tags of the attributes are there, before the cron jobs (cron-bundle) are collected
        $container->addCompilerPass(new ExportPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
    }
}
