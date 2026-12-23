<?php

namespace Hgabka\ExportBundle\Writer;

use DateTimeInterface;
use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Exception\ExportException;
use JsonException;
use Stringable;

use const JSON_THROW_ON_ERROR;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

/**
 * A list of objects, the names of the columns as keys. Numbers, booleans and arrays stay what they are.
 */
final class JsonWriter implements WriterInterface
{
    /** @var null|resource */
    private $handle;

    /** @var list<Column> */
    private array $columns = [];

    private bool $first = true;

    public function open(string $path, Sheet $sheet): void
    {
        $this->columns = $sheet->columns;
        $this->first = true;

        $handle = @fopen($path, 'w');
        if (false === $handle) {
            throw new ExportException(sprintf('The file "%s" cannot be written.', $path));
        }
        $this->handle = $handle;
        $this->put('[');
    }

    public function write(array $values): void
    {
        $item = [];
        foreach ($values as $i => $value) {
            $column = $this->columns[$i];
            if ($column->omitIfEmpty && (null === $value || '' === $value || [] === $value)) {
                continue;
            }

            $item[$column->name] = match (true) {
                $value instanceof DateTimeInterface => $value->format($column->dateFormat),
                $value instanceof Stringable => (string) $value,
                default => $value,
            };
        }

        try {
            $json = json_encode((object) $item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } catch (JsonException $e) {
            throw new ExportException('A row could not be written as JSON: ' . $e->getMessage(), 0, $e);
        }

        $this->put(($this->first ? "\n" : ",\n") . $json);
        $this->first = false;
    }

    public function close(): void
    {
        if (null !== $this->handle) {
            $this->put("\n]\n");
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /**
     * @throws ExportException
     */
    private function put(string $data): void
    {
        if (null === $this->handle || false === fwrite($this->handle, $data)) {
            throw new ExportException('The JSON file could not be written.');
        }
    }
}
