<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Export\Format;

final readonly class JsonWriterFactory implements WriterFactoryInterface
{
    public function format(): Format
    {
        return Format::Json;
    }

    public function create(): WriterInterface
    {
        return new JsonWriter();
    }
}
