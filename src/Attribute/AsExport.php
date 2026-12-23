<?php

namespace Hgabka\ExportBundle\Attribute;

use Attribute;
use Hgabka\ExportBundle\Export\Format;

/**
 * Puts an export on the list: it can be found by its code, downloaded in the admin, and published when it names a file.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsExport
{
    /**
     * @param ?list<Format> $formats the offered ones, the first one is what gets published; not given: XML for an
     *                               XmlExportInterface, XLSX and CSV for the others
     * @param ?string       $role    who may see it in the admin; empty: the default_role
     * @param ?string       $publish the file name of a published export, e.g. "google.xml"
     */
    public function __construct(
        public string $code,
        public string $label,
        public string $group = '',
        public ?array $formats = null,
        public ?string $role = null,
        public ?string $publish = null,
    ) {
    }
}
