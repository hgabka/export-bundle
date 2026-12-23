<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\DependencyInjection\Compiler\ExportPass;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Tests\Fixtures\DefaultXmlExport;
use Hgabka\ExportBundle\Tests\Fixtures\FeedExport;
use Hgabka\ExportBundle\Tests\Fixtures\ProductExport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\Yaml\Yaml;

#[CoversClass(ExportPass::class)]
class ExportPassTest extends TestCase
{
    public function testTwoExportsWithTheSameCodeStopTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('hgabka_export.default_role', 'ROLE_X');
        $container->register(ExportRegistry::class);
        $container->register('one', ProductExport::class)->addTag(ExportPass::TAG);
        $container->register('two', ProductExport::class)->addTag(ExportPass::TAG);

        $this->expectException(InvalidArgumentException::class);
        new ExportPass()->process($container);
    }

    public function testTheDefaultRole(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('hgabka_export.default_role', 'ROLE_X');
        $registry = $container->register(ExportRegistry::class);
        $container->register('one', FeedExport::class)->addTag(ExportPass::TAG);
        new ExportPass()->process($container);

        self::assertSame('ROLE_X', $registry->getArgument('$definitions')['feed']['role']);
    }

    public function testTheFormatsNotGivenFollowTheKindOfTheExport(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('hgabka_export.default_role', 'ROLE_X');
        $registry = $container->register(ExportRegistry::class);
        $container->register('table', ProductExport::class)->addTag(ExportPass::TAG);
        $container->register('xml', DefaultXmlExport::class)->addTag(ExportPass::TAG);
        new ExportPass()->process($container);
        $definitions = $registry->getArgument('$definitions');

        self::assertSame(['xlsx', 'csv'], $definitions['products']['formats']);
        self::assertSame(['xml'], $definitions['default_xml']['formats']);
    }

    public function testTheTranslationsHaveTheSameKeys(): void
    {
        $keys = static function (string $locale): array {
            $flat = [];
            $walk = static function (array $data, string $prefix) use (&$walk, &$flat): void {
                foreach ($data as $key => $value) {
                    is_array($value) ? $walk($value, $prefix . $key . '.') : $flat[] = $prefix . $key;
                }
            };
            $walk(Yaml::parseFile(__DIR__ . "/../translations/messages.$locale.yaml"), '');

            return $flat;
        };

        self::assertSame($keys('hu'), $keys('en'));
    }
}
