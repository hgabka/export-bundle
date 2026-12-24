<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Export\Format;

#[AsExport(code: 'big_limited', label: 'Big limited report', formats: [Format::Csv], role: 'ROLE_BOSS', background: true)]
class BigLimitedExport extends LimitedExport
{
}
