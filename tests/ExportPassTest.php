<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Command\RunQueuedCommand;
use Hgabka\ExportBundle\Tests\Fixtures\BigExport;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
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

    public function testAFileNamedForAnotherFormatStopsTheBuild(): void
    {
        $export = new #[AsExport(code: 'wrong', label: 'Wrong', formats: [Format::Csv, Format::Xlsx], publish: 'list.XLSX')] class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                return [];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('its first format');
        $this->process($export::class);
    }

    public function testAnExtensionOfNoFormatIsAccepted(): void
    {
        $export = new #[AsExport(code: 'text', label: 'Text', formats: [Format::Csv], publish: 'list.txt')] class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                return [];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
            }
        };

        self::assertSame('list.txt', $this->process($export::class)['text']['publish']);
    }

    public function testAPublishedFileIsNotMadeInTheBackground(): void
    {
        $export = new #[AsExport(code: 'both', label: 'Both', formats: [Format::Csv], publish: 'both.csv', background: true)] class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                return [];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
            }
        };

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('only a download');
        $this->process($export::class);
    }

    public function testTheQueueCommandIsThereOnlyWithABackgroundExport(): void
    {
        foreach ([ProductExport::class => false, BigExport::class => true] as $class => $expected) {
            $container = new ContainerBuilder();
            $container->setParameter('hgabka_export.default_role', 'ROLE_X');
            $container->register(ExportRegistry::class);
            $container->register('one', $class)->addTag(ExportPass::TAG);
            $container->register(RunQueuedCommand::class);
            new ExportPass()->process($container);

            self::assertSame($expected, $container->hasDefinition(RunQueuedCommand::class), $class);
        }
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

    /**
     * @return array<string, array<string, mixed>> the definitions of the one export
     */
    private function process(string $class): array
    {
        $container = new ContainerBuilder();
        $container->setParameter('hgabka_export.default_role', 'ROLE_X');
        $registry = $container->register(ExportRegistry::class);
        $container->register('one', $class)->addTag(ExportPass::TAG);
        new ExportPass()->process($container);

        return $registry->getArgument('$definitions');
    }
}
