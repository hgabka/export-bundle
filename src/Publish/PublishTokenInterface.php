<?php

namespace Hgabka\ExportBundle\Publish;

use Hgabka\ExportBundle\Exception\ExportException;
use Random\RandomException;

/**
 * The secrets of the links of the protected files. A project keeping them elsewhere aliases this interface to its own
 * service.
 */
interface PublishTokenInterface
{
    /**
     * The token of the export; the first call makes it.
     *
     * @throws ExportException
     * @throws RandomException
     */
    public function token(string $code): string;

    /**
     * A new token: the old link is dead from now on.
     *
     * @throws ExportException
     * @throws RandomException
     */
    public function renewToken(string $code): string;
}
