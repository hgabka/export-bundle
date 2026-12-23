<?php

namespace Hgabka\ExportBundle\Publish;

use Hgabka\ExportBundle\Exception\ExportException;

/**
 * Which published exports are switched off. A project keeping it elsewhere aliases this interface to its own service.
 */
interface ExportStateInterface
{
    public function isActive(string $code): bool;

    /**
     * @throws ExportException
     */
    public function setActive(string $code, bool $active): void;
}
