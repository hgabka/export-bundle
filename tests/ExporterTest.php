<?php

namespace Hgabka\ExportBundle\Tests;

use DateTimeImmutable;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\CsvExportInterface;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\SpreadsheetExportInterface;
use Hgabka\ExportBundle\Export\TitledExportInterface;
use Hgabka\ExportBundle\Export\XmlExportInterface;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\Tests\Fixtures\BrokenExport;
use Hgabka\ExportBundle\Tests\Fixtures\ProductExport;
use Hgabka\ExportBundle\Tests\Support\TemporaryDirectory;
use Hgabka\ExportBundle\Tests\Support\TestExporter;
use Hgabka\ExportBundle\Writer\CsvOptions;
use Hgabka\ExportBundle\Writer\XmlElement;
use Hgabka\ExportBundle\Writer\XmlOptions;
use Hgabka\ExportBundle\Writer\XmlSequence;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(Exporter::class)]
class ExporterTest extends TestCase
{
    use TemporaryDirectory;

    public function testCsvIsQuotedAndTextsAreNotRunAsFormulas(): void
    {
        $path = $this->directory . '/a.csv';
        $rows = TestExporter::create()->toFile(new ProductExport(), $path, Format::Csv);

        self::assertSame(2, $rows);
        self::assertSame("\xEF\xBB\xBFName;Price;Brand\nÁrvíz;1000;Acme\n'=1+1;-5;\n", file_get_contents($path));
        self::assertSame(0o644, fileperms($path) & 0o777 & 0o644);
    }

    public function testCsvOptionsOfTheExport(): void
    {
        $export = new class extends ProductExport implements CsvExportInterface {
            public function csvOptions(): CsvOptions
            {
                return new CsvOptions(delimiter: ',', bom: false, encoding: 'ISO-8859-2', header: false, escapeFormulas: false);
            }
        };
        $path = $this->directory . '/a.csv';
        TestExporter::create()->toFile($export, $path, Format::Csv);

        self::assertSame(mb_convert_encoding("Árvíz,1000,Acme\n=1+1,-5,\n", 'ISO-8859-2', 'UTF-8'), file_get_contents($path));
    }

    public function testXlsxKeepsTheTypes(): void
    {
        $export = new class extends AbstractExport implements SpreadsheetExportInterface, TitledExportInterface {
            public function source(ExportContext $context): iterable
            {
                yield ['ean' => '0012345678905', 'price' => 1990, 'text' => '=1+1', 'at' => new DateTimeImmutable('2026-01-02 03:04:05')];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('ean')->add('price', width: 20)->add('text')->add('at');
            }

            public function sheetTitle(ExportContext $context): string
            {
                return 'a/b';
            }

            public function styleWorksheet(Worksheet $worksheet, int $rows): void
            {
                $worksheet->setCellValue('F1', $rows);
            }
        };
        $path = $this->directory . '/a.xlsx';
        TestExporter::create()->toFile($export, $path, Format::Xlsx);
        $sheet = IOFactory::load($path)->getActiveSheet();

        self::assertSame('a b', $sheet->getTitle());
        self::assertSame('0012345678905', $sheet->getCell('A2')->getValue());
        self::assertSame(1990, $sheet->getCell('B2')->getValue());
        self::assertSame(DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
        self::assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('D2')->getDataType());
        self::assertSame(20.0, $sheet->getColumnDimension('B')->getWidth());
        self::assertTrue($sheet->getStyle('A1')->getFont()->getBold());
        self::assertSame(1, $sheet->getCell('F1')->getValue());
    }

    public function testTheStyleOfAColumnFollowsIt(): void
    {
        $export = new class extends ProductExport {
            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                parent::columns($columns, $context);
                $columns->add('price', 'Price', style: ['font' => ['bold' => true, 'color' => ['rgb' => 'CC0000']]])->reorder('price');
            }
        };
        $path = $this->directory . '/a.xlsx';
        TestExporter::create()->toFile($export, $path, Format::Xlsx);
        $sheet = IOFactory::load($path)->getActiveSheet();

        foreach (['A2', 'A3'] as $cell) {
            self::assertTrue($sheet->getStyle($cell)->getFont()->getBold());
            self::assertSame('CC0000', $sheet->getStyle($cell)->getFont()->getColor()->getRGB());
        }
        self::assertFalse($sheet->getStyle('B2')->getFont()->getBold());

        // the other formats do not care
        TestExporter::create()->toFile($export, $this->directory . '/a.csv', Format::Csv);
        self::assertStringContainsString('1000;Árvíz', (string) file_get_contents($this->directory . '/a.csv'));
    }

    public function testXml(): void
    {
        $export = new class extends AbstractExport implements XmlExportInterface {
            public function source(ExportContext $context): iterable
            {
                yield [
                    'name' => "A & B\x01",
                    'text' => 'x]]>y',
                    'price' => new XmlElement(10, ['currency' => 'HUF']),
                    'image' => ['1.jpg', '2.jpg'],
                    'shipping' => ['country' => 'HU', 'price' => 0],
                    'empty' => '',
                ];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('name')->add('text', cdata: true)->add('price', tag: 'g:price')->add('image')->add('shipping')->add('empty', omitIfEmpty: true);
            }

            public function xmlOptions(): XmlOptions
            {
                return new XmlOptions(root: 'rss', row: 'item', rootAttributes: ['xmlns:g' => 'http://base.google.com/ns/1.0'], preamble: ['title' => 'Shop'], wrapper: 'channel');
            }
        };
        $path = $this->directory . '/a.xml';
        TestExporter::create()->toFile($export, $path, Format::Xml);
        $xml = simplexml_load_file($path);

        self::assertNotFalse($xml);
        self::assertSame('Shop', (string) $xml->channel->title);
        $item = $xml->channel->item;
        self::assertSame('A & B', (string) $item->name);
        self::assertSame('x]]>y', (string) $item->text);
        $price = $item->children('http://base.google.com/ns/1.0')->price;
        self::assertSame('10', (string) $price);
        self::assertSame('HUF', (string) $price->attributes('')->currency);
        self::assertCount(2, $item->image);
        self::assertSame('0', (string) $item->shipping->price);
        self::assertCount(0, $item->empty);
    }

    public function testXmlRepeatedBlocksAndWhatIsLeftOut(): void
    {
        $export = new class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                yield [
                    'delivery' => [['id' => 'GLS', 'price' => 990, 'note' => ''], ['id' => 'MPL', 'price' => 0, 'note' => "  \n"]],
                    'kept' => [['note' => '']],
                    'wrapper' => ['item' => [['note' => ''], ['note' => null]]],
                    'shop' => new XmlElement(null, ['id' => 2]),
                    'gone' => new XmlElement('', []),
                ];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns
                    ->add('delivery', omitIfEmpty: true)
                    ->add('kept')
                    ->add('wrapper', omitIfEmpty: true)
                    ->add('shop', omitIfEmpty: true)
                    ->add('gone', omitIfEmpty: true)
                ;
            }
        };
        $path = $this->directory . '/a.xml';
        TestExporter::create()->toFile($export, $path, Format::Xml);
        $xml = simplexml_load_file($path);

        self::assertNotFalse($xml);
        $item = $xml->item;
        self::assertCount(2, $item->delivery);
        self::assertSame('MPL', (string) $item->delivery[1]->id);
        self::assertSame('0', (string) $item->delivery[1]->price);
        self::assertCount(0, $item->delivery[0]->note);
        // without omitIfEmpty the empty element stays
        self::assertCount(1, $item->kept->note);
        // nothing in it, so the wrapper goes too
        self::assertCount(0, $item->wrapper);
        self::assertSame('2', (string) $item->shop['id']);
        self::assertCount(0, $item->gone);
    }

    public function testXmlSequenceKeepsTheOrderOfRepeatedTags(): void
    {
        $export = new class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                yield [
                    'media' => new XmlElement(new XmlSequence([['photo' => 'a'], ['video' => 'b'], ['photo' => new XmlElement('c', ['main' => 1])], ['photo' => '']]), ['count' => 3]),
                    'empty' => new XmlSequence([['photo' => '']]),
                ];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('media', omitIfEmpty: true)->add('empty', omitIfEmpty: true);
            }
        };
        $path = $this->directory . '/a.xml';
        TestExporter::create()->toFile($export, $path, Format::Xml);

        self::assertStringContainsString('<media count="3"><photo>a</photo><video>b</video><photo main="1">c</photo></media>', (string) preg_replace('/>\s+</', '><', (string) file_get_contents($path)));
        self::assertStringNotContainsString('<empty', (string) file_get_contents($path));
    }

    public function testXls(): void
    {
        $path = $this->directory . '/a.xls';
        TestExporter::create()->toFile(new ProductExport(), $path, Format::Xls);

        self::assertSame('Xls', IOFactory::identify($path));
        self::assertSame('Árvíz', IOFactory::load($path)->getActiveSheet()->getCell('A2')->getValue());
    }

    public function testNestedXmlValuesAreTrimmedAndCdataKeepsWhatTheEncodingLacks(): void
    {
        $export = new class extends AbstractExport implements XmlExportInterface {
            public function source(ExportContext $context): iterable
            {
                yield ['nested' => ['a' => "  x \n", 'b' => [' y ']], 'raw' => ['a' => ' z '], 'price' => 'ár € 😀', 'plain' => 'árvíz'];
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('nested')->add('raw', trim: false)->add('price', cdata: true)->add('plain', cdata: true);
            }

            public function xmlOptions(): XmlOptions
            {
                return new XmlOptions(encoding: 'ISO-8859-2');
            }
        };
        $path = $this->directory . '/a.xml';
        TestExporter::create()->toFile($export, $path, Format::Xml);
        $xml = simplexml_load_file($path);

        self::assertNotFalse($xml);
        self::assertSame('x', (string) $xml->item->nested->a);
        self::assertSame('y', (string) $xml->item->nested->b);
        self::assertSame(' z ', (string) $xml->item->raw->a);
        self::assertSame('ár € 😀', (string) $xml->item->price);
        self::assertSame('árvíz', (string) $xml->item->plain);
        // what the encoding has stays a CDATA section
        self::assertSame(1, substr_count((string) file_get_contents($path), '<![CDATA['));
    }

    public function testManyXmlRowsAreAllThere(): void
    {
        $export = new class extends AbstractExport {
            public function source(ExportContext $context): iterable
            {
                for ($i = 0; $i < 250; ++$i) {
                    yield ['id' => $i];
                }
            }

            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('id');
            }
        };
        $path = $this->directory . '/a.xml';
        TestExporter::create()->toFile($export, $path, Format::Xml);
        $xml = simplexml_load_file($path);

        self::assertNotFalse($xml);
        self::assertCount(250, $xml->item);
    }

    public function testJson(): void
    {
        $path = $this->directory . '/a.json';
        TestExporter::create()->toFile(new ProductExport(), $path, Format::Json);

        self::assertSame([
            ['name' => 'Árvíz', 'price' => 1000, 'brand.name' => 'Acme'],
            ['name' => '=1+1', 'price' => -5, 'brand.name' => null],
        ], json_decode((string) file_get_contents($path), true));
    }

    public function testAMisspelledColumnIsAnError(): void
    {
        $export = new class extends ProductExport {
            public function columns(ColumnSet $columns, ExportContext $context): void
            {
                $columns->add('nmae');
            }
        };

        $this->expectException(ExportException::class);
        TestExporter::create()->toFile($export, $this->directory . '/a.csv', Format::Csv);
    }

    public function testAnErrorLeavesThePreviousFile(): void
    {
        $path = $this->directory . '/a.csv';
        file_put_contents($path, 'old');
        BrokenExport::$fail = true;

        try {
            TestExporter::create()->toFile(new BrokenExport(), $path, Format::Csv);
            self::fail('An exception was expected.');
        } catch (RuntimeException) {
        }

        self::assertSame('old', file_get_contents($path));
        self::assertSame(['.', '..', 'a.csv'], scandir($this->directory));
    }

    public function testResponse(): void
    {
        $response = TestExporter::create()->toResponse(new ProductExport(), Format::Csv, filename: 'Árlista');

        self::assertSame('text/csv', $response->headers->get('Content-Type'));
        self::assertStringContainsString("filename*=utf-8''%C3%81rlista.csv", (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('Árvíz', (string) file_get_contents($response->getFile()->getPathname()));
        unlink($response->getFile()->getPathname());
    }

    public function testDefaultFilename(): void
    {
        self::assertSame('product_' . date('Y-m-d'), new ProductExport()->filename(new ExportContext(Format::Csv)));
    }

    public function testAnExtendedExportReplacesAndReordersColumns(): void
    {
        $set = new ColumnSet()->add('a')->add('b')->add('c')->add('b', 'B')->remove('a')->reorder('c');

        self::assertSame(['c', 'b'], array_map(static fn ($c): string => $c->name, $set->all()));
        self::assertSame('B', $set->all()[1]->label);
    }
}
