<?php

namespace Hgabka\ExportBundle\Exception;

use RuntimeException;

/**
 * An export could not be made: a wrong column, an unwritable file, a format without a writer.
 */
class ExportException extends RuntimeException
{
}
