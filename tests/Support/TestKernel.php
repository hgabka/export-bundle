<?php

namespace Hgabka\ExportBundle\Tests\Support;

use Hgabka\ExportBundle\HgabkaExportBundle;
use Hgabka\ExportBundle\Tests\Fixtures\BigExport;
use Hgabka\ExportBundle\Tests\Fixtures\BigItemExport;
use Hgabka\ExportBundle\Tests\Fixtures\BigLimitedExport;
use Sonata\DoctrineORMAdminBundle\SonataDoctrineORMAdminBundle;
use Hgabka\ExportBundle\Tests\Fixtures\ItemListExport;
use Hgabka\ExportBundle\Tests\Fixtures\ItemAdmin;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Item;
use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Hgabka\ExportBundle\Tests\Fixtures\FeedExport;
use Hgabka\ExportBundle\Tests\Fixtures\LimitedExport;
use Hgabka\ExportBundle\Tests\Fixtures\PartnerExport;
use Hgabka\ExportBundle\Tests\Fixtures\ProductExport;
use Knp\Bundle\MenuBundle\KnpMenuBundle;
use Psr\Log\NullLogger;
use Sonata\AdminBundle\SonataAdminBundle;
use Sonata\BlockBundle\SonataBlockBundle;
use Sonata\Doctrine\Bridge\Symfony\SonataDoctrineBundle;
use Sonata\Form\Bridge\Symfony\SonataFormBundle;
use Sonata\Twig\Bridge\Symfony\SonataTwigBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\UX\StimulusBundle\StimulusBundle;

/**
 * An application with a Sonata admin and this bundle.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function __construct(private readonly string $directory)
    {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        yield new TwigBundle();
        yield new StimulusBundle();
        yield new KnpMenuBundle();
        yield new SonataBlockBundle();
        yield new SonataDoctrineBundle();
        yield new SonataFormBundle();
        yield new SonataTwigBundle();
        yield new SonataAdminBundle();
        yield new DoctrineBundle();
        yield new SonataDoctrineORMAdminBundle();
        yield new HgabkaExportBundle();
    }

    public function getProjectDir(): string
    {
        return $this->directory;
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'session' => ['storage_factory_id' => 'session.storage.factory.mock_file'],
            'csrf_protection' => true,
            'form' => true,
            'translator' => ['default_path' => $this->directory . '/translations'],
            'default_locale' => 'en',
            'router' => ['utf8' => true],
            'property_access' => true,
        ]);
        $container->extension('security', [
            'password_hashers' => ['Symfony\Component\Security\Core\User\InMemoryUser' => 'plaintext'],
            'providers' => ['users' => ['memory' => ['users' => [
                'boss' => ['password' => 'x', 'roles' => ['ROLE_SUPER_ADMIN', 'ROLE_BOSS']],
                'admin' => ['password' => 'x', 'roles' => ['ROLE_SUPER_ADMIN']],
                'nobody' => ['password' => 'x', 'roles' => ['ROLE_USER']],
            ]]]],
            'firewalls' => ['main' => ['http_basic' => true]],
        ]);
        $container->extension('twig', ['strict_variables' => true]);
        $container->extension('sonata_block', ['blocks' => ['sonata.admin.block.admin_list' => ['contexts' => ['admin']]]]);

        $container->extension('doctrine', [
            'dbal' => ['driver' => 'pdo_sqlite', 'path' => $this->directory . '/test.db'],
            'orm' => ['mappings' => ['Fixtures' => ['type' => 'attribute', 'dir' => __DIR__ . '/../Fixtures/Entity', 'prefix' => 'Hgabka\\ExportBundle\\Tests\\Fixtures\\Entity', 'is_bundle' => false]]],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(ItemAdmin::class)->tag('sonata.admin', ['manager_type' => 'orm', 'model_class' => Item::class, 'label' => 'Items']);
        $services->set(ItemListExport::class);
        $services->set(BigItemExport::class);
        $services->set('logger', NullLogger::class);
        $services->set(ProductExport::class);
        $services->set(FeedExport::class);
        $services->set(PartnerExport::class);
        $services->set(LimitedExport::class);
        $services->set(BigExport::class);
        $services->set(BigLimitedExport::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@SonataAdminBundle/Resources/config/routing/sonata_admin.php')->prefix('/admin');
        $routes->import('@HgabkaExportBundle/config/public_routes.php');
        // the pages of the admins themselves
        $routes->import('.', 'sonata_admin')->prefix('/admin');
        $routes->import('@HgabkaExportBundle/config/routes.php')->prefix('/admin');
    }
}
