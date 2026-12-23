<?php

namespace Hgabka\ExportBundle\Tests\Support;

use Hgabka\ExportBundle\Column\ValueReader;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\Writer\CsvWriterFactory;
use Hgabka\ExportBundle\Writer\CsvOptions;
use Hgabka\ExportBundle\Writer\JsonWriterFactory;
use Hgabka\ExportBundle\Writer\TextValue;
use Hgabka\ExportBundle\Writer\WriterRegistry;
use Hgabka\ExportBundle\Writer\XlsWriterFactory;
use Hgabka\ExportBundle\Writer\XlsxWriterFactory;
use Hgabka\ExportBundle\Writer\XmlWriterFactory;
use Symfony\Component\PropertyAccess\PropertyAccess;

/**
 * The exporter as the container builds it, without a container.
 */
final class TestExporter
{
    public static function create(): Exporter
    {
        $text = new TextValue();

        return new Exporter(
            new WriterRegistry([new CsvWriterFactory($text, new CsvOptions()), new XlsxWriterFactory($text), new XlsWriterFactory($text), new XmlWriterFactory($text), new JsonWriterFactory()]),
            new ValueReader(PropertyAccess::createPropertyAccessor()),
        );
    }
}
