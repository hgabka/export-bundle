<?php

namespace Hgabka\ExportBundle\Export;

use Hgabka\ExportBundle\Writer\CsvOptions;

/**
 * For a CSV that differs from the configured one, e.g. a feed with a comma and without BOM.
 */
interface CsvExportInterface extends ExportInterface
{
    public function csvOptions(): CsvOptions;
}
