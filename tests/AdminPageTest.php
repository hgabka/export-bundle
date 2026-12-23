<?php

namespace Hgabka\ExportBundle\Tests;

use Hgabka\ExportBundle\Controller\ExportController;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestKernel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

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
        self::assertStringContainsString('feed.xml', $text);
        self::assertStringNotContainsString('Limited', $text);
        // the item of the sidebar
        self::assertCount(1, $crawler->filter('.sidebar-menu a[href="/admin/exports"]'));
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

        $client->request('GET', '/admin/exports');
        $client->submitForm('Refresh all');
        self::assertTrue($client->getResponse()->isRedirect('/admin/exports'));
        self::assertFileExists($file);

        $client->followRedirect();
        $client->submitForm('Switch off');
        self::assertFileDoesNotExist($file);

        /** @var FlashBagAwareSessionInterface $session */
        $session = $client->getRequest()->getSession();
        self::assertSame(['The files are up to date.', 'Switched off: Feed, the file is deleted.'], $session->getFlashBag()->peek('sonata_flash_success'));
        $client->followRedirect();
        $client->submitForm('Switch on');
        self::assertFileExists($file);
    }

    public function testAChangeNeedsTheToken(): void
    {
        $client = $this->client('admin');
        $client->request('POST', '/admin/exports/feed/toggle', ['_token' => 'wrong']);

        self::assertSame(403, $client->getResponse()->getStatusCode());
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
