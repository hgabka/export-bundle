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
     * @param ?list<Format> $formats    the offered ones, the first one is what gets published; not given: XML for an
     *                                  XmlExportInterface, XLSX and CSV for the others
     * @param ?string       $role       who may see it in the admin; empty: the default_role
     * @param ?string       $publish    the file name of a published export, e.g. "google.xml"
     * @param int           $minRows    a published file with fewer rows is thrown away, the old one stays; 0: an empty one
     *                                  is fine too
     * @param ?int          $maxDrop    the same if the rows fell by more than this many percent since the last file
     * @param ?string       $admin      the class or service id of a Sonata admin: the export of its list, see
     *                                  AbstractAdminExport
     * @param bool          $protected  the published file is not in the public directory: it has a link with a secret
     *                                  token, see config/public_routes.php
     * @param bool          $background the download is made by hgabka:export:run-queued, not while the user waits
     */
    public function __construct(
        public string $code,
        public string $label,
        public string $group = '',
        public ?array $formats = null,
        public ?string $role = null,
        public ?string $publish = null,
        public int $minRows = 1,
        public ?int $maxDrop = null,
        public ?string $admin = null,
        public bool $protected = false,
        public bool $background = false,
    ) {
    }
}
