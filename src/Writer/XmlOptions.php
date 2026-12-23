<?php

namespace Hgabka\ExportBundle\Writer;

final readonly class XmlOptions
{
    /**
     * @param array<string, string> $rootAttributes also the namespaces, e.g. ["xmlns:g" => "http://base.google.com/ns/1.0"]
     * @param array<string, string> $rowAttributes
     * @param array<string, string> $preamble       elements with a text before the rows, e.g. ["title" => "Shop"]
     * @param ?string               $wrapper        an element around the preamble and the rows, e.g. "channel" of RSS
     */
    public function __construct(
        public string $root = 'items',
        public string $row = 'item',
        public array $rootAttributes = [],
        public array $rowAttributes = [],
        public string $encoding = 'UTF-8',
        public array $preamble = [],
        public ?string $wrapper = null,
    ) {
    }
}
