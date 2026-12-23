<?php

// Peak memory of an export of entities: php bench/memory.php <rows> <detach_every> <format>

use Doctrine\ORM\EntityManager;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Column\ValueReader;
use Hgabka\ExportBundle\Doctrine\EntityReleaser;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\Tests\Fixtures\Entity\Item;
use Hgabka\ExportBundle\Tests\Support\Database;
use Hgabka\ExportBundle\Writer\CsvWriterFactory;
use Hgabka\ExportBundle\Writer\CsvOptions;
use Hgabka\ExportBundle\Writer\TextValue;
use Hgabka\ExportBundle\Writer\WriterRegistry;
use Hgabka\ExportBundle\Writer\XlsxWriterFactory;
use Symfony\Component\PropertyAccess\PropertyAccess;

require dirname(__DIR__) . '/vendor/autoload.php';
ini_set('memory_limit', '-1');

[, $rows, $every, $format] = $argv;
$manager = Database::create((int) $rows);
$export = new class($manager) extends AbstractExport {
    public function __construct(private readonly EntityManager $manager)
    {
    }

    public function source(ExportContext $context): iterable
    {
        return $this->manager->createQuery('SELECT i FROM ' . Item::class . ' i')->toIterable();
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('id')->add('name')->add('maker.name');
    }
};

$text = new TextValue();
$exporter = new Exporter(
    new WriterRegistry([new CsvWriterFactory($text, new CsvOptions()), new XlsxWriterFactory($text)]),
    new ValueReader(PropertyAccess::createPropertyAccessor()),
    releaser: new EntityReleaser(Database::registry($manager), (int) $every),
);

gc_collect_cycles();
memory_reset_peak_usage();
$start = memory_get_usage();
$time = microtime(true);
$exporter->toFile($export, $path = tempnam(sys_get_temp_dir(), 'bench'), Format::from($format));
printf("%6d rows, detach_every=%-3d %-4s: +%.1f MB, %.2f s\n", $rows, $every, $format, (memory_get_peak_usage() - $start) / 1048576, microtime(true) - $time);
unlink($path);
