<?php

namespace Hgabka\ExportBundle\Tests;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Hgabka\ExportBundle\Controller\ExportController;
use Hgabka\ExportBundle\Tests\Support\Database;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\DomCrawler\Crawler;

#[CoversClass(ExportController::class)]
class AdminPageTest extends TestCase
{
    use TemporaryDirectory {
        tearDown as removeDirectory;
    }

    private ?TestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        // the kernel registers an exception handler that PHPUnit would report as left behind
        restore_exception_handler();
        $this->removeDirectory();
    }

    public function testTheListShowsWhatTheUserMaySee(): void
    {
        $client = $this->client('admin');
        $crawler = $client->request('GET', '/admin/exports');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        $text = $crawler->filter('.content')->text();
        self::assertStringContainsString('Products', $text);
        // the price lists have a page of their own
        self::assertStringNotContainsString('feed.xml', $text);
        self::assertStringNotContainsString('Limited', $text);
        // the items of the sidebar
        self::assertCount(1, $crawler->filter('.sidebar-menu a[href="/admin/exports"]'));
        self::assertCount(1, $crawler->filter('.sidebar-menu a[href="/admin/exports/pricelists"]'));
        // the item of the page is marked, and so its group is open
        self::assertCount(1, $crawler->filter('.sidebar-menu li.active li.active a[href="/admin/exports"]'));

        $crawler = $client->request('GET', '/admin/exports/pricelists');
        self::assertCount(1, $crawler->filter('.sidebar-menu li.active li.active a[href="/admin/exports/pricelists"]'));
        $text = $crawler->filter('.content')->text();
        self::assertStringContainsString('feed.xml', $text);
        self::assertStringNotContainsString('Products', $text);
    }

    public function testAUserWithoutAnyRoleSeesNothing(): void
    {
        $client = $this->client('nobody');
        $client->request('GET', '/admin/exports');
        self::assertSame(403, $client->getResponse()->getStatusCode());

        $client->request('GET', '/admin/exports/products/download.csv');
        self::assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testDownload(): void
    {
        $client = $this->client('admin');
        $client->request('GET', '/admin/exports/products/download.csv');

        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('attachment; filename=product_', (string) $client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('Árvíz;1000;Acme', (string) $client->getInternalResponse()->getContent());

        // a format the export does not offer
        $client->request('GET', '/admin/exports/products/download.json');
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testAnExportWithParametersAsksForThem(): void
    {
        $client = $this->client('boss');
        $client->request('GET', '/admin/exports/limited/download.csv');
        self::assertSame(200, $client->getResponse()->getStatusCode());

        $client->submitForm('Download', ['limit[limit]' => '2']);
        self::assertStringContainsString('"Item 2";2', (string) $client->getInternalResponse()->getContent());
    }

    public function testPublishAndToggle(): void
    {
        $client = $this->client('admin');
        $file = $this->directory . '/public/export/feed.xml';

        $client->request('GET', '/admin/exports/pricelists');
        $client->submitForm('Refresh all');
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports/pricelists'));
        self::assertFileExists($file);

        $crawler = $client->followRedirect();
        self::assertStringContainsString('The files are up to date.', $crawler->filter('.content')->text());
        // the month by its name, the hour without a leading zero
        touch($file, (int) mktime(9, 5, 0, 12, 1, 2026));
        clearstatcache();
        $crawler = $client->request('GET', '/admin/exports/pricelists');
        self::assertStringContainsString('1 December 2026, 9:05', $crawler->filter('.content')->text());
        $client->submitForm('Switch off');
        self::assertFileDoesNotExist($file);

        $crawler = $client->followRedirect();
        self::assertStringContainsString('Switched off: Feed', $crawler->filter('.content')->text());
        $client->submitForm('Switch on');
        self::assertFileExists($file);
    }

    public function testFilter(): void
    {
        $client = $this->client('admin');
        $text = $client->request('GET', '/admin/exports?filter[name]=PRODU')->filter('.content')->text();
        self::assertStringContainsString('Products', $text);
        self::assertStringContainsString('1 items', $text);

        $crawler = $client->request('GET', '/admin/exports?filter[name]=nothing-like-this');
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('Nothing matches.', $crawler->filter('.content')->text());

        $crawler = $client->request('GET', '/admin/exports/pricelists?filter[file]=FEED.x&filter[active]=1');
        self::assertStringContainsString('feed.xml', $crawler->filter('.content')->text());
        $crawler = $client->request('GET', '/admin/exports/pricelists?filter[active]=0');
        self::assertStringContainsString('Nothing matches.', $crawler->filter('.content')->text());

        // the filter stays after an action
        $client->request('GET', '/admin/exports/pricelists?filter[file]=feed');
        $client->submitForm('Refresh all');
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports/pricelists?filter%5Bfile%5D=feed'));
    }

    public function testTheActionsOfTheTickedRows(): void
    {
        $client = $this->client('admin');
        $file = $this->directory . '/public/export/feed.xml';

        $client->request('GET', '/admin/exports/pricelists');
        $client->submitForm('OK');
        self::assertFileDoesNotExist($file);
        $crawler = $client->followRedirect();
        self::assertStringContainsString('Nothing is selected.', $crawler->filter('.content')->text());

        foreach (['publish' => true, 'disable' => false] as $action => $exists) {
            $this->submitTicked($client, $crawler, $action);
            self::assertSame($exists, is_file($file), $action);
            $crawler = $client->followRedirect();
        }

        // a file which is switched off can still be ticked, but it is not made again
        $this->submitTicked($client, $crawler, 'publish');
        self::assertFileDoesNotExist($file);
        $crawler = $client->followRedirect();

        $this->submitTicked($client, $crawler, 'enable');
        self::assertFileExists($file);
    }

    public function testAnUnknownActionIsRefused(): void
    {
        $client = $this->client('admin');
        $token = $client->request('GET', '/admin/exports/pricelists')->filter('#hg-export-selected input[name="_token"]')->attr('value');
        $client->request('POST', '/admin/exports/publish-selected', ['_token' => $token, 'codes' => ['feed'], 'action' => 'delete']);

        self::assertSame(400, $client->getResponse()->getStatusCode());
    }

    public function testAChangeNeedsTheToken(): void
    {
        $client = $this->client('admin');
        $client->request('POST', '/admin/exports/feed/toggle', ['_token' => 'wrong']);

        self::assertSame(403, $client->getResponse()->getStatusCode());
    }

    public function testTheExportOfAListFollowsItsFilterAndSorting(): void
    {
        $client = $this->client('admin');
        $this->items(40);

        $crawler = $client->request('GET', '/admin/tests/fixtures/item/list?filter[name][value]=Item+1&filter[_sort_by]=name&filter[_sort_order]=DESC');
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $link = $crawler->filter('a[href*="/admin/exports/items/download.csv"]');
        self::assertCount(1, $link);

        $client->click($link->link());
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $lines = array_values(array_filter(explode("\n", trim((string) $client->getInternalResponse()->getContent()))));
        // "Item 1" and "Item 10" to "Item 19": more than a page of the list
        self::assertCount(12, $lines);
        self::assertStringContainsString('"Item 19";"Maker 19"', $lines[1]);
        self::assertStringContainsString('"Item 1";"Maker 1"', $lines[11]);

        // sorted by a related entity
        $client->request('GET', '/admin/exports/items/download.csv?filter[_sort_by]=maker.name&filter[_sort_order]=ASC&filter[_per_page]=10');
        self::assertSame(200, $client->getResponse()->getStatusCode());
        $lines = explode("\n", trim((string) $client->getInternalResponse()->getContent()));
        self::assertCount(41, $lines);
        // by the name of the maker "Maker 10" comes before "Maker 2", by the id it would not
        self::assertStringContainsString('"Item 10"', $lines[2]);

        // it is not among the downloads
        self::assertStringNotContainsString('Item list', $client->request('GET', '/admin/exports')->filter('.content')->text());
    }

    public function testAProtectedFileNeedsItsToken(): void
    {
        $client = $this->client('admin');
        // left there from the time it was public
        mkdir($this->directory . '/public/export', 0o775, true);
        file_put_contents($this->directory . '/public/export/partner.csv', 'old');

        $client->request('GET', '/admin/exports/pricelists');
        $client->submitForm('Refresh all');
        self::assertFileDoesNotExist($this->directory . '/public/export/partner.csv');
        self::assertFileExists($this->directory . '/var/export/files/partner.csv');

        $crawler = $client->followRedirect();
        $link = (string) $crawler->filter('input[readonly]')->attr('value');
        self::assertMatchesRegularExpression('#^http://localhost/export-feed/[0-9a-f]{40}/partner\.csv$#', $link);

        // a partner has no login
        $client->setServerParameters([]);
        $client->request('GET', $link);
        self::assertSame(200, $client->getResponse()->getStatusCode());
        self::assertStringContainsString('text/csv', (string) $client->getResponse()->headers->get('Content-Type'));
        self::assertStringContainsString('noindex', (string) $client->getResponse()->headers->get('X-Robots-Tag'));

        foreach ([str_replace('/export-feed/', '/export-feed/x', $link), str_replace('partner.csv', 'feed.xml', $link)] as $wrong) {
            $client->request('GET', $wrong);
            self::assertSame(404, $client->getResponse()->getStatusCode());
        }

        $client->setServerParameters(['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'x']);
        $client->request('GET', '/admin/exports/pricelists');
        self::assertStringContainsString('the current one stops working', (string) $client->getCrawler()->filter('button[data-hg-confirm]')->attr('data-hg-confirm'));
        $client->submitForm('New link');
        $new = (string) $client->followRedirect()->filter('input[readonly]')->attr('value');
        self::assertNotSame($link, $new);
        $client->request('GET', $link);
        self::assertSame(404, $client->getResponse()->getStatusCode());
        $client->request('GET', $new);
        self::assertSame(200, $client->getResponse()->getStatusCode());

        // switched off, there is nothing behind the link
        $client->request('GET', '/admin/exports/pricelists?filter[file]=partner');
        $client->submitForm('Switch off');
        $client->request('GET', $new);
        self::assertSame(404, $client->getResponse()->getStatusCode());
    }

    public function testTheExportOfAListNeedsItsRole(): void
    {
        $client = $this->client('nobody');
        $client->request('GET', '/admin/exports/items/download.csv');

        self::assertSame(403, $client->getResponse()->getStatusCode());
    }

    private function items(int $count): void
    {
        Database::requireSqlite();

        $manager = $this->kernel?->getContainer()->get('test.service_container')->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $manager);
        new SchemaTool($manager)->createSchema($manager->getMetadataFactory()->getAllMetadata());
        for ($i = 1; $i <= $count; ++$i) {
            $manager->getConnection()->insert('Maker', ['id' => $i, 'name' => 'Maker ' . $i]);
            $manager->getConnection()->insert('Item', ['id' => $i, 'name' => 'Item ' . $i, 'maker_id' => $i]);
        }
    }

    private function submitTicked(KernelBrowser $client, Crawler $crawler, string $action): void
    {
        $form = $crawler->selectButton('OK')->form(['action' => $action]);
        $field = $form['codes'];
        self::assertIsArray($field);
        $field[0]->tick();
        $client->submit($form);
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
