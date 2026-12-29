<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\Command\PublishCommand;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Exception\PublishRejectedException;
use Hgabka\ExportBundle\ExportRegistry;
use Hgabka\ExportBundle\Publish\JsonFileState;
use Hgabka\ExportBundle\Publish\Publisher;
use Hgabka\ExportBundle\Publish\PublishNotifier;
use Hgabka\ExportBundle\Tests\Fixtures\BrokenExport;
use Hgabka\ExportBundle\Tests\Fixtures\CountedExport;
use Hgabka\ExportBundle\Tests\Fixtures\FeedExport;
use Hgabka\ExportBundle\Tests\Fixtures\ProductExport;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestExporter;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use Hgabka\UtilsBundle\Attribute\AsCronJob;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Contracts\Translation\TranslatorInterface;

use const GLOB_BRACE;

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

    public function testTooFewRowsKeepTheOldFile(): void
    {
        $state = new JsonFileState($this->directory . '/var/state.json');
        $publisher = $this->counted($state, minRows: 1, maxDrop: 50);
        $path = $publisher->path('counted');

        CountedExport::$rows = 10;
        self::assertSame(10, $publisher->publish('counted'));
        $good = (string) file_get_contents($path);

        foreach ([0, 4] as $rows) {
            CountedExport::$rows = $rows;
            $results = $publisher->publishAll('counted');
            self::assertInstanceOf(PublishRejectedException::class, $results[0]->error);
            self::assertSame($rows, $publisher->rejectedRows('counted'));
            self::assertSame($good, file_get_contents($path));
        }
        // switching a file off must not forget what it held
        self::assertSame(10, $state->publishedRows('counted'));
        // no temporary file is left behind
        self::assertCount(1, (array) glob($this->directory . '/public/{,.}*[!.]', GLOB_BRACE));

        CountedExport::$rows = 5;
        self::assertSame(5, $publisher->publish('counted'));
        self::assertNull($publisher->rejectedRows('counted'));

        CountedExport::$rows = 0;
        self::assertSame(0, $publisher->publish('counted', true));
    }

    public function testAnEmptyFileCanBeAllowed(): void
    {
        CountedExport::$rows = 0;
        $publisher = $this->counted(new JsonFileState($this->directory . '/var/state.json'), minRows: 0, maxDrop: null);

        self::assertSame(0, $publisher->publish('counted'));
    }

    public function testTheAdminHearsOfAHeldBackFile(): void
    {
        $notifier = $this->createMock(NotifierInterface::class);
        $notifier->expects(self::once())->method('notify')->with(self::callback(
            static fn (Notice $n): bool => 'export.publish.counted' === $n->key && 'ROLE_X' === $n->role && 0 === $n->params['%rows%'],
        ));
        $notifier->expects(self::once())->method('resolve')->with('export.publish.counted');
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);

        $publisher = $this->counted(new JsonFileState($this->directory . '/var/state.json'), 1, null, new PublishNotifier($notifier, $translator));
        CountedExport::$rows = 0;
        $publisher->publishAll('counted');
        CountedExport::$rows = 3;
        $publisher->publishAll('counted');
    }

    private function counted(JsonFileState $state, int $minRows, ?int $maxDrop, ?PublishNotifier $notifier = null): Publisher
    {
        $registry = new ExportRegistry(
            new ServiceLocator(['counted' => static fn (): CountedExport => new CountedExport()]),
            ['counted' => ['label' => 'L', 'group' => '', 'formats' => ['csv'], 'role' => 'ROLE_X', 'publish' => 'counted.csv', 'minRows' => $minRows, 'maxDrop' => $maxDrop]],
        );

        return new Publisher($registry, TestExporter::create(), $state, $this->directory . '/public', '/export', $state, $state, $this->directory . '/private', notifier: $notifier);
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

        return new Publisher($registry, TestExporter::create(), $state = new JsonFileState($this->directory . '/var/state.json'), $this->directory . '/public', '/export', $state, $state, $this->directory . '/private');
    }
}
