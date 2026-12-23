<?php

namespace Hgabka\ExportBundle\Export;

use Hgabka\ExportBundle\Column\ColumnSet;

/**
 * What is exported. The format is not its business: the same export can be written as any of them.
 */
interface ExportInterface
{
    /**
     * The rows: objects or arrays. A generator keeps the memory low.
     *
     * @return iterable<mixed>
     */
    public function source(ExportContext $context): iterable;

    public function columns(ColumnSet $columns, ExportContext $context): void;

    /**
     * The name of a downloaded file, without the extension.
     */
    public function filename(ExportContext $context): string;
}
