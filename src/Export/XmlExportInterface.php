<?php

namespace Hgabka\ExportBundle\Export;

use Hgabka\ExportBundle\Writer\XmlOptions;

interface XmlExportInterface extends ExportInterface
{
    public function xmlOptions(): XmlOptions;
}
