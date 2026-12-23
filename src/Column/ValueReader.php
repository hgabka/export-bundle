<?php

namespace Hgabka\ExportBundle\Column;

use Hgabka\ExportBundle\Exception\ExportException;
use Symfony\Component\PropertyAccess\Exception\InvalidArgumentException;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Throwable;

use function array_key_exists;
use function is_array;
use function is_object;
use function is_string;

/**
 * The value of a column in a row.
 */
final readonly class ValueReader
{
    public function __construct(private PropertyAccessorInterface $accessor)
    {
    }

    /**
     * @throws ExportException
     * @throws InvalidArgumentException
     */
    public function read(Column $column, mixed $row, int $number): mixed
    {
        $value = null !== $column->value ? ($column->value)($row, $number) : $this->path($row, $column->path ?? $column->name);
        if (null !== $column->formatter) {
            $value = ($column->formatter)($value, $row);
        }

        return $column->trim && is_string($value) ? trim($value) : $value;
    }

    /**
     * A missing part on the way (no brand) is an empty value; a name that does not exist is a mistake.
     *
     * @throws ExportException
     * @throws InvalidArgumentException
     */
    private function path(mixed $value, string $path): mixed
    {
        foreach (explode('.', $path) as $part) {
            if (null === $value) {
                return null;
            }

            if (is_array($value) && array_key_exists($part, $value)) {
                $value = $value[$part];
            } elseif (is_object($value) && $this->accessor->isReadable($value, $part)) {
                try {
                    $value = $this->accessor->getValue($value, $part);
                } catch (Throwable $e) {
                    throw new ExportException(sprintf('"%s" of the path "%s" could not be read: %s', $part, $path, $e->getMessage()), 0, $e);
                }
            } else {
                throw new ExportException(sprintf('There is no "%s" (path "%s") in a row of type %s.', $part, $path, get_debug_type($value)));
            }
        }

        return $value;
    }
}
