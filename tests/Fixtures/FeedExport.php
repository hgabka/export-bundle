<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;

#[AsExport(code: 'feed', label: 'Feed', formats: [Format::Xml], publish: 'feed.xml')]
class FeedExport extends ProductExport
{
}
