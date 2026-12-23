<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\Format;

final readonly class WriterRegistry
{
    /**
     * @param iterable<WriterFactoryInterface> $factories by priority: the first of a format wins
     */
    public function __construct(private iterable $factories)
    {
    }

    /**
     * @throws ExportException
     */
    public function create(Format $format): WriterInterface
    {
        foreach ($this->factories as $factory) {
            if ($factory->format() === $format) {
                return $factory->create();
            }
        }

        throw new ExportException(sprintf('There is no writer for the format "%s".', $format->value));
    }
}
