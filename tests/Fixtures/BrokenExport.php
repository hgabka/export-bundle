<?php

namespace Hgabka\ExportBundle\Tests\Fixtures;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\Format;
use RuntimeException;

#[AsExport(code: 'broken', label: 'Broken', formats: [Format::Csv], publish: 'broken.csv')]
class BrokenExport extends ProductExport
{
    public static bool $fail = true;

    /**
     * @throws RuntimeException
     */
    public function source(ExportContext $context): iterable
    {
        yield new Product('One', 1);
        if (self::$fail) {
            throw new RuntimeException('The source failed.');
        }
    }
}
