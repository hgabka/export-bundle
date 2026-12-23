<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Export\Format;

final readonly class CsvWriterFactory implements WriterFactoryInterface
{
    public function __construct(
        private TextValue $text,
        private CsvOptions $options,
    ) {
    }

    public function format(): Format
    {
        return Format::Csv;
    }

    public function create(): WriterInterface
    {
        return new CsvWriter($this->text, $this->options);
    }
}
