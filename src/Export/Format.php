<?php

namespace Hgabka\ExportBundle\Export;

enum Format: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';
    /** the old binary format of Excel, for the readers that know nothing newer */
    case Xls = 'xls';
    case Xml = 'xml';
    case Json = 'json';

    public function mimeType(): string
    {
        return match ($this) {
            self::Csv => 'text/csv',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Xls => 'application/vnd.ms-excel',
            self::Xml => 'application/xml',
            self::Json => 'application/json',
        };
    }
}
