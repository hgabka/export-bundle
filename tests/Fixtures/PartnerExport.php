<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;

#[AsExport(code: 'partner', label: 'Partner', formats: [Format::Csv], publish: 'partner.csv', protected: true)]
final class PartnerExport extends AbstractExport
{
    public function source(ExportContext $context): iterable
    {
        yield ['id' => 1];
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('id');
    }
}
