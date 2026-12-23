<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\Command\PublishCommand;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Publish\JsonFileState;
use Hgabka\ExportBundle\Publish\Publisher;
use Hgabka\ExportBundle\Tests\Fixtures\BrokenExport;
use Hgabka\ExportBundle\Tests\Fixtures\FeedExport;
use Hgabka\ExportBundle\Tests\Fixtures\ProductExport;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestExporter;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(Publisher::class)]
class PublisherTest extends TestCase
{
    use TemporaryDirectory;

    public function testPublishAndSwitchOff(): void
    {
        $publisher = $this->publisher();

        self::assertNull($publisher->publishedAt('feed'));
        self::assertSame(2, $publisher->publish('feed'));
        self::assertNotNull($publisher->publishedAt('feed'));
        self::assertSame('/export/feed.xml', $publisher->url('feed'));

        $publisher->setActive('feed', false);
        self::assertFalse($publisher->isActive('feed'));
        self::assertFileDoesNotExist($publisher->path('feed'));
        self::assertNull($publisher->publish('feed'));

        $publisher->setActive('feed', true);
        self::assertFileExists($publisher->path('feed'));
    }

    public function testTheCommandIsADailyJobOfTheCronBundle(): void
    {
        $marks = new ReflectionClass(PublishCommand::class)->getAttributes(AsCronJob::class);

        self::assertCount(1, $marks);
        self::assertSame('@daily', $marks[0]->newInstance()->schedule);
    }

    public function testAnExportWithoutAFileCannotBePublished(): void
    {
        $this->expectException(ExportException::class);
        $this->publisher()->publish('products');
    }

    public function testOneErrorDoesNotStopTheOthers(): void
    {
        BrokenExport::$fail = true;
        $command = new CommandTester(new PublishCommand($this->publisher()));

        self::assertSame(1, $command->execute([]));
        self::assertStringContainsString('broken: The source failed.', $command->getDisplay());
        self::assertStringContainsString('feed: 2 rows', $command->getDisplay());
        self::assertFileExists($this->directory . '/public/feed.xml');
    }

    public function testTheCommandWithACode(): void
    {
        $command = new CommandTester(new PublishCommand($this->publisher()));

        self::assertSame(0, $command->execute(['codes' => ['feed']]));
        self::assertStringNotContainsString('broken', $command->getDisplay());
    }

    private function publisher(): Publisher
    {
        $definition = static fn (?string $publish, string $format): array => ['label' => 'L', 'group' => '', 'formats' => [$format], 'role' => 'ROLE_X', 'publish' => $publish];
        $registry = new ExportRegistry(
            new ServiceLocator([
                'broken' => static fn (): BrokenExport => new BrokenExport(),
                'feed' => static fn (): FeedExport => new FeedExport(),
                'products' => static fn (): ProductExport => new ProductExport(),
            ]),
            ['broken' => $definition('broken.csv', 'csv'), 'feed' => $definition('feed.xml', 'xml'), 'products' => $definition(null, 'csv')],
        );

        return new Publisher($registry, TestExporter::create(), new JsonFileState($this->directory . '/var/state.json'), $this->directory . '/public', '/export');
    }
}
