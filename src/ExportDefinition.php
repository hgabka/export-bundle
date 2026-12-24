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
        public ?string $admin = null,
        public bool $protected = false,
        public bool $background = false,
    ) {
    }

    /**
     * The page of the downloads is needed for it: to start it, or to find what was made in the background.
     */
    public function usesDownloadPage(): bool
    {
        return $this->isDownload() || $this->background;
    }

    /**
     * On the page of the downloads: neither a file nor the export of a list.
     */
    public function isDownload(): bool
    {
        return null === $this->publish && null === $this->admin;
    }
}
