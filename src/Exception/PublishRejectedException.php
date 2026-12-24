<?php

namespace Hgabka\ExportBundle\Exception;

/**
 * The new file has suspiciously few rows: it was thrown away, the old one stays.
 */
final class PublishRejectedException extends ExportException
{
    public function __construct(
        string $message,
        public readonly int $rows,
        public readonly ?int $previousRows = null,
    ) {
        parent::__construct($message);
    }
}
