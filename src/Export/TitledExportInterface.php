<?php

namespace Hgabka\ExportBundle\Export;

/**
 * The name of the sheet in a spreadsheet.
 */
interface TitledExportInterface extends ExportInterface
{
    public function sheetTitle(ExportContext $context): string;
}
