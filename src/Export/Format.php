<?php

namespace Hgabka\ExportBundle\Export;

enum Format: string
{
    case Csv = 'csv';
    case Xlsx = 'xlsx';
    case Xml = 'xml';
    case Json = 'json';

    public function mimeType(): string
    {
        return match ($this) {
            self::Csv => 'text/csv',
            self::Xlsx => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            self::Xml => 'application/xml',
            self::Json => 'application/json',
        };
    }
}
