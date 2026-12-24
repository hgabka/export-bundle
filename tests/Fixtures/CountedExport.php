<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\AbstractExport;
use Hgabka\ExportBundle\Export\ExportContext;

/**
 * As many rows as the test says.
 */
final class CountedExport extends AbstractExport
{
    public static int $rows = 0;

    public function source(ExportContext $context): iterable
    {
        for ($i = 1; $i <= self::$rows; ++$i) {
            yield ['id' => $i];
        }
    }

    public function columns(ColumnSet $columns, ExportContext $context): void
    {
        $columns->add('id');
    }
}
