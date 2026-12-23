<?php

namespace Hgabka\ExportBundle\Export;

use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The extras that only PhpSpreadsheet knows (colours, merged cells...). Another XLSX writer ignores them, so these are
 * the places to look at when it is replaced.
 */
interface SpreadsheetExportInterface extends ExportInterface
{
    public function styleWorksheet(Worksheet $worksheet, int $rows): void;
}
