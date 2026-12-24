<?php

namespace Hgabka\ExportBundle\Publish;

use Hgabka\ExportBundle\Exception\ExportException;

/**
 * How many rows the published files had, and which ones were held back. A project keeping it elsewhere aliases this
 * interface to its own service.
 */
interface PublishHistoryInterface
{
    /**
     * The rows of the file that was last written; null: not known.
     */
    public function publishedRows(string $code): ?int;

    /**
     * The rows of the file that was thrown away since then; null: none was.
     */
    public function rejectedRows(string $code): ?int;

    /**
     * @throws ExportException
     */
    public function recordPublished(string $code, int $rows): void;

    /**
     * @throws ExportException
     */
    public function recordRejected(string $code, int $rows): void;
}
