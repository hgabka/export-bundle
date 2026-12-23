<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Export\Format;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * A service of the project with this interface takes over the format from the bundle.
 */
#[AutoconfigureTag(self::TAG)]
interface WriterFactoryInterface
{
    public const string TAG = 'hgabka_export.writer_factory';

    public function format(): Format;

    public function create(): WriterInterface;
}
