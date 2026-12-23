<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Export\Format;

final readonly class XlsWriterFactory implements WriterFactoryInterface
{
    public function __construct(private TextValue $text)
    {
    }

    public function format(): Format
    {
        return Format::Xls;
    }

    public function create(): WriterInterface
    {
        return new XlsxWriter($this->text, Format::Xls);
    }
}
