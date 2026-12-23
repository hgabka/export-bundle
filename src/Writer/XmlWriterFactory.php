<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Export\Format;

final readonly class XmlWriterFactory implements WriterFactoryInterface
{
    public function __construct(private TextValue $text)
    {
    }

    public function format(): Format
    {
        return Format::Xml;
    }

    public function create(): WriterInterface
    {
        return new XmlFileWriter($this->text);
    }
}
