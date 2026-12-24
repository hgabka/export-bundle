<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;

#[AsExport(code: 'big', label: 'Big report', formats: [Format::Csv], background: true)]
class BigExport extends AbstractExport
{
    public function source(ExportContext $context): iterable
    {
        return [['name' => 'first'], ['name' => 'second']];
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('name', 'Name', static fn (array $row): string => $row['name']);
    }
}
