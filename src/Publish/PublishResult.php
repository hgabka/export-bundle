<?php

namespace Hgabka\ExportBundle\Publish;

use Throwable;

/**
 * What happened to one export in a round of publishing.
 */
final readonly class PublishResult
{
    public function __construct(
        public string $code,
        public bool $active,
        public ?int $rows = null,
        public ?Throwable $error = null,
    ) {
    }
}
