<?php

namespace Hgabka\ExportBundle\Column;

use Closure;
use Hgabka\ExportBundle\Exception\ExportException;

/**
 * The columns of an export in their order. Adding a name again replaces the column in its place, so an export can
 * extend another one.
 */
final class ColumnSet
{
    /** @var array<string, Column> */
    private array $columns = [];

    /**
     * @param ?Closure(mixed, int): mixed   $value
     * @param ?Closure(mixed, mixed): mixed $formatter
     * @param ?array<string, mixed>         $style
     */
    public function add(
        string $name,
        ?string $label = null,
        ?Closure $value = null,
        ?Closure $formatter = null,
        ?string $path = null,
        ?float $width = null,
        ?string $numberFormat = null,
        string $dateFormat = 'Y-m-d H:i:s',
        ?string $align = null,
        ?string $tag = null,
        bool $cdata = false,
        bool $omitIfEmpty = false,
        bool $trim = true,
        ?array $style = null,
    ): self {
        $this->columns[$name] = new Column($name, $label ?? $name, $value, $formatter, $path, $width, $numberFormat, $dateFormat, $align, $tag, $cdata, $omitIfEmpty, $trim, $style);

        return $this;
    }

    public function remove(string ...$names): self
    {
        foreach ($names as $name) {
            unset($this->columns[$name]);
        }

        return $this;
    }

    /**
     * The named ones come first in this order, the others keep theirs after them.
     *
     * @throws ExportException
     */
    public function reorder(string ...$names): self
    {
        $first = [];
        foreach ($names as $name) {
            $first[$name] = $this->columns[$name] ?? throw new ExportException(sprintf('There is no column "%s".', $name));
        }
        $this->columns = $first + $this->columns;

        return $this;
    }

    /**
     * @return list<Column>
     */
    public function all(): array
    {
        return array_values($this->columns);
    }
}
