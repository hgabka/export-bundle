<?php

namespace Hgabka\ExportBundle\Writer;

final readonly class CsvOptions
{
    /**
     * @param bool $escapeFormulas a text starting like a formula gets an apostrophe, so a spreadsheet does not run it;
     *                             turn it off for a feed read by a machine
     */
    public function __construct(
        public string $delimiter = ';',
        public string $enclosure = '"',
        public bool $bom = true,
        public string $encoding = 'UTF-8',
        public bool $header = true,
        public bool $escapeFormulas = true,
    ) {
    }
}
