<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Exception\ExportException;

/**
 * Writes one file: open, the rows one by one, close.
 */
interface WriterInterface
{
    /**
     * @throws ExportException
     */
    public function open(string $path, Sheet $sheet): void;

    /**
     * @param list<mixed> $values in the order of the columns
     *
     * @throws ExportException
     */
    public function write(array $values): void;

    /**
     * @throws ExportException
     */
    public function close(): void;
}
