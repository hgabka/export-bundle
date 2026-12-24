<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractAdminExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;

#[AsExport(code: 'items', label: 'Item list', formats: [Format::Csv], admin: ItemAdmin::class)]
final class ItemListExport extends AbstractAdminExport
{
    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('name')->add('maker.name');
    }
}
