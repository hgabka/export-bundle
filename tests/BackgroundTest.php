<?php

namespace Hgabka\ExportBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Hgabka\ExportBundle\Background\BackgroundRunner;
use Hgabka\ExportBundle\Background\Job;
use Hgabka\ExportBundle\Background\JobNotifier;
use Hgabka\ExportBundle\Background\JobStore;
use Hgabka\ExportBundle\Background\JobUser;
use Hgabka\ExportBundle\Command\RunQueuedCommand;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Account;
use Hgabka\ExportBundle\Tests\Support\Database;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestKernel;
use Hgabka\NotificationBundle\Notify\Notice;
use Hgabka\NotificationBundle\Notify\NotifierInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Translation\Translator;

#[CoversClass(BackgroundRunner::class)]
#[CoversClass(RunQueuedCommand::class)]
#[CoversClass(JobStore::class)]
#[CoversClass(JobUser::class)]
#[CoversClass(JobNotifier::class)]
class BackgroundTest extends TestCase
{
    use TemporaryDirectory {
        tearDown as removeDirectory;
    }

    private ?TestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        restore_exception_handler();
        $this->removeDirectory();
    }

    public function testAskedForMadeThenDownloaded(): void
    {
        $client = $this->client('admin');
        $client->request('GET', '/admin/exports');
        $client->submit($client->getCrawler()->filter('button[formaction$="/exports/big/download.csv"]')->form());
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports'));

        $text = $client->followRedirect()->filter('.content')->text();
        self::assertStringContainsString('My exports', $text);
        self::assertStringContainsString('waiting', $text);
        self::assertCount(1, $this->store()->all());

        // the same one is not asked for twice
        $client->submit($client->getCrawler()->filter('button[formaction$="/exports/big/download.csv"]')->form());
        self::assertStringContainsString('this one is already waiting', $client->followRedirect()->filter('.content')->text());
        self::assertCount(1, $this->store()->all());

        self::assertStringContainsString('big: 2 rows', $this->runQueued());

        $crawler = $client->request('GET', '/admin/exports');
        self::assertStringContainsString('ready', $crawler->filter('.content')->text());
        $client->click($crawler->filter('a[href*="/exports/jobs/"]')->link());
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('attachment; filename=big', (string) $client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString("first\nsecond", str_replace("\r", '', (string) $client->getInternalResponse()->getContent()));

        // somebody else does not see it
        $id = $this->store()->all()[0]->id;
        $client->setServerParameters(['PHP_AUTH_USER' => 'boss', 'PHP_AUTH_PW' => 'x']);
        $client->request('GET', '/admin/exports/jobs/' . $id . '/download');
        self::assertSame(404, $client->getResponse()->getStatusCode());
        self::assertStringNotContainsString('My exports', $client->request('GET', '/admin/exports')->filter('.content')->text());

        $client->setServerParameters(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'x']);
        $client->request('GET', '/admin/exports');
        $client->submitForm('Delete');
        self::assertSame([], $this->store()->all());
        self::assertSame([], glob($this->directory . '/var/export/jobs/*.data') ?: []);
    }

    public function testALinkAloneAsksForNothing(): void
    {
        $client = $this->client('admin');
        $client->request('GET', '/admin/exports/big/download.csv');
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports'));
        $client->request('POST', '/admin/exports/big/download.csv', ['_token' => 'wrong']);
        self::assertSame(403, $client->getResponse()->getStatusCode());
        self::assertSame([], $this->store()->all());
    }

    public function testTheParametersReachTheRun(): void
    {
        $client = $this->client('boss');
        $client->request('GET', '/admin/exports/big_limited/download.csv');
        $client->submitForm('Start in the background', ['limit[limit]' => '3']);
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports'));

        self::assertStringContainsString('big_limited: 3 rows', $this->runQueued());
    }

    public function testARunActsInTheNameOfWhoAskedAndItsRolesCount(): void
    {
        $this->client('boss');
        $this->store()->save($this->job('a', 'big_limited', 'admin', ['input' => ['limit' => '1']]));

        // "admin" has no ROLE_BOSS
        self::assertStringContainsString('big_limited: failed', $this->runQueued());
        self::assertSame(Job::FAILED, $this->store()->all()[0]->status);
    }

    public function testTheListOfAnAdminKeepsItsFilterAndSorting(): void
    {
        $client = $this->client('admin');
        $this->entities(40);

        foreach (['filter[name][value]=Item+1&filter[_sort_by]=name&filter[_sort_order]=DESC', 'filter[name][value]=Item+2&filter[_sort_by]=name&filter[_sort_order]=ASC'] as $query) {
            $crawler = $client->request('GET', '/admin/tests/fixtures/item/list?' . $query);
            $client->submit($crawler->filter('form[action*="/admin/exports/big_items/download.csv"]')->form());
            self::assertTrue($client->getResponse()->isRedirect('/admin/exports'));
        }
        self::assertCount(2, $this->store()->all());

        // both in one run: the list of the first one must not stay for the second
        $output = $this->runQueued();
        self::assertSame(2, substr_count($output, 'big_items: 11 rows'), $output);

        $all = implode('', array_map(fn (Job $job): string => (string) file_get_contents($this->store()->filePath($job)), $this->store()->all()));
        self::assertMatchesRegularExpression('/"Item 19";"Maker 19"\R"Item 18"/', $all);
        self::assertMatchesRegularExpression('/"Item 2";"Maker 2"\R"Item 20"/', $all);
    }

    public function testAStoppedRunAndTheOldOnes(): void
    {
        $this->client('admin');
        $this->store()->save($this->job('a', 'big', 'admin', ['status' => Job::RUNNING]));
        $this->store()->save($this->job('b', 'big', 'admin', ['status' => Job::DONE, 'finishedAt' => time() - 8 * 86400, 'createdAt' => time() - 9 * 86400]));
        $this->store()->save($this->job('c', 'no_such_export', 'admin'));

        $output = $this->runQueued();

        self::assertStringContainsString('big: failed', $output);
        self::assertStringContainsString('no_such_export: failed', $output);
        self::assertSame([Job::FAILED, Job::FAILED], array_map(static fn (Job $job): string => $job->status, $this->store()->all()));
    }

    public function testOnlyOneRunAtATime(): void
    {
        $this->client('admin');
        $this->store()->save($this->job('a', 'big', 'admin'));
        $lock = $this->store()->lock();
        self::assertNotNull($lock);

        self::assertSame('', $this->runQueued());
        self::assertSame(Job::QUEUED, $this->store()->all()[0]->status);

        fclose($lock);
        self::assertStringContainsString('big: 2 rows', $this->runQueued());
    }

    public function testAnEntityUserIsLoadedAgain(): void
    {
        $this->client('admin');
        $manager = $this->entities(0);
        $manager->persist(new Account(5, 'anna@example.com'));
        $manager->flush();

        $users = new JobUser($this->kernel?->getContainer()->get('test.service_container')->get('doctrine'));
        $kept = $users->keep(new Account(5, 'anna@example.com'));
        // nothing of the user is in the file but which one it is
        self::assertStringNotContainsString('anna', $kept);
        self::assertSame('anna@example.com', $users->restore($kept)->getUserIdentifier());

        $this->expectException(ExportException::class);
        $users->restore($users->keep(new Account(6, 'gone@example.com')));
    }

    public function testOnlyWhoAskedIsTold(): void
    {
        $notices = [];
        $notifier = $this->createMock(NotifierInterface::class);
        $notifier->expects(self::once())->method('notify')->willReturnCallback(static function (Notice $notice) use (&$notices): void {
            $notices[] = $notice;
        });

        new JobNotifier($notifier, new Translator('en'))->finished($this->job('a', 'big', 'admin')->done(2, 'big.csv', time()), 'Big report');

        self::assertSame(['admin'], $notices[0]->recipients);
        self::assertSame('hg_export.notification.ready', $notices[0]->title);
    }

    /**
     * The tables, with so many items.
     */
    private function entities(int $items): EntityManagerInterface
    {
        Database::requireSqlite();

        $manager = $this->kernel?->getContainer()->get('test.service_container')->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
        for ($i = 1; $i <= $items; ++$i) {
            $manager->getConnection()->insert('Maker', ['id' => $i, 'name' => 'Maker ' . $i]);
            $manager->getConnection()->insert('Item', ['id' => $i, 'name' => 'Item ' . $i, 'maker_id' => $i]);
        }

        return $manager;
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function job(string $id, string $code, string $user, array $changes = []): Job
    {
        $job = Job::fromArray([
            'id' => str_repeat($id, 32),
            'code' => $code,
            'format' => 'csv',
            'user' => $user,
            'owner' => new JobUser()->keep(new InMemoryUser($user, 'x', ['ROLE_SUPER_ADMIN'])),
            'input' => [],
            'locale' => 'en',
            'origin' => 'http://localhost',
            'basePath' => '',
            'createdAt' => time(),
            'status' => Job::QUEUED,
            ...$changes,
        ]);
        self::assertNotNull($job);

        return $job;
    }

    private function store(): JobStore
    {
        return new JobStore($this->directory . '/var/export/jobs');
    }

    private function runQueued(): string
    {
        self::assertNotNull($this->kernel);
        $tester = new CommandTester(new Application($this->kernel)->find('hgabka:export:run-queued'));
        $tester->execute([]);

        return $tester->getDisplay();
    }

    private function client(string $user): KernelBrowser
    {
        $this->kernel = new TestKernel($this->directory);
        $this->kernel->boot();
        /** @var KernelBrowser $client */
        $client = $this->kernel->getContainer()->get('test.client');
        $client->disableReboot();
        $client->setServerParameters(['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => 'x']);

        return $client;
    }
}
