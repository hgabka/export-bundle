<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\XmlExportInterface;
use Hgabka\ExportBundle\Writer\XmlOptions;

/**
 * An XML export that does not list its formats.
 */
#[AsExport(code: 'default_xml', label: 'XML')]
final class DefaultXmlExport extends AbstractExport implements XmlExportInterface
{
    public function source(ExportContext $context): iterable
    {
        return [];
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('id');
    }

    public function xmlOptions(): XmlOptions
    {
        return new XmlOptions();
    }
}
