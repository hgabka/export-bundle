<?php

namespace Hgabka\ExportBundle\Column;

use Closure;

final readonly class Column
{
    /**
     * @param ?Closure(mixed, int): mixed   $value        gets the row and its number (from 1)
     * @param ?Closure(mixed, mixed): mixed $formatter    gets the value and the row
     * @param ?string                       $path         property path ("product.brand.name"), the name when empty
     * @param ?float                        $width        spreadsheet only; empty: fitted to the content
     * @param ?string                       $numberFormat spreadsheet only, e.g. "0" or "#,##0"
     * @param string                        $dateFormat   of a date in the text formats (a PHP date format)
     * @param ?string                       $align        spreadsheet only: left, center, right
     * @param ?string                       $tag          XML only: the element, the name when empty
     * @param ?array<string, mixed>         $style        XLSX only: a PhpSpreadsheet style array for the cells under the header
     */
    public function __construct(
        public string $name,
        public string $label,
        public ?Closure $value = null,
        public ?Closure $formatter = null,
        public ?string $path = null,
        public ?float $width = null,
        public ?string $numberFormat = null,
        public string $dateFormat = 'Y-m-d H:i:s',
        public ?string $align = null,
        public ?string $tag = null,
        public bool $cdata = false,
        public bool $omitIfEmpty = false,
        public bool $trim = true,
        public ?array $style = null,
    ) {
    }
}
