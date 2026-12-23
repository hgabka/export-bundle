<?php

namespace Hgabka\ExportBundle\Export;

/**
 * What one run of an export is asked for.
 */
final readonly class ExportContext
{
    /**
     * @param array<array-key, mixed> $parameters
     */
    public function __construct(
        public Format $format,
        public array $parameters = [],
    ) {
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->parameters[$name] ?? $default;
    }
}
