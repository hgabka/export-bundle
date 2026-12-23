<?php

namespace Hgabka\ExportBundle\Export;

use function strlen;

/**
 * The file name comes from the name of the class: EanListExport => ean_list_2026-01-31.
 */
abstract class AbstractExport implements ExportInterface
{
    public function filename(ExportContext $context): string
    {
        $name = substr(strrchr('\\' . static::class, '\\') ?: '', 1);
        if (str_ends_with($name, 'Export') && strlen($name) > 6) {
            $name = substr($name, 0, -6);
        }

        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name)) . '_' . date('Y-m-d');
    }
}
