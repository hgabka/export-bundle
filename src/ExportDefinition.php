<?php

namespace Hgabka\ExportBundle;

use Hgabka\ExportBundle\Export\Format;

/**
 * What the attribute of an export says.
 */
final readonly class ExportDefinition
{
    /**
     * @param list<Format> $formats
     */
    public function __construct(
        public string $code,
        public string $label,
        public string $group,
        public array $formats,
        public string $role,
        public ?string $publish,
        public int $minRows = 1,
        public ?int $maxDrop = null,
    ) {
    }
}
