<?php

namespace Hgabka\ExportBundle\Writer;

/**
 * A value with attributes in XML: new XmlElement(1990, ['currency' => 'HUF']).
 */
final readonly class XmlElement
{
    /**
     * @param array<string, scalar> $attributes
     */
    public function __construct(
        public mixed $value,
        public array $attributes = [],
    ) {
    }
}
