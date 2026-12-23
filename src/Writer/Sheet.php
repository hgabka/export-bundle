<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\ExportInterface;

/**
 * What a writer gets to know about the file it writes.
 */
final readonly class Sheet
{
    /**
     * @param list<Column> $columns the labels are translated already
     */
    public function __construct(
        public array $columns,
        public ExportInterface $export,
        public ExportContext $context,
    ) {
    }
}
