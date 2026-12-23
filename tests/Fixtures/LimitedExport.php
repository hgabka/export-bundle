<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\ParameterizedExportInterface;

#[AsExport(code: 'limited', label: 'Limited', formats: [Format::Csv], role: 'ROLE_BOSS')]
class LimitedExport extends ProductExport implements ParameterizedExportInterface
{
    public function formType(): string
    {
        return LimitType::class;
    }

    public function formOptions(): array
    {
        return [];
    }

    public function source(ExportContext $context): iterable
    {
        for ($i = 1; $i <= (int) $context->get('limit', 0); ++$i) {
            yield new Product('Item ' . $i, $i);
        }
    }
}
