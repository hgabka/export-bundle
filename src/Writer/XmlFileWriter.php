<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\XmlExportInterface;
use InvalidArgumentException;
use XMLWriter;

use function is_array;
use function is_string;

use const FILE_APPEND;

/**
 * One element per row, one child per column. An array value with names becomes child elements, a list repeats the
 * element of its name.
 */
final class XmlFileWriter implements WriterInterface
{
    private const int FLUSH_EVERY = 100;

    private ?XMLWriter $xml = null;

    private string $path = '';

    private int $rows = 0;

    /** @var list<Column> */
    private array $columns = [];

    private XmlOptions $options;

    public function __construct(private readonly TextValue $text)
    {
        $this->options = new XmlOptions();
    }

    public function open(string $path, Sheet $sheet): void
    {
        $this->path = $path;
        $this->rows = 0;
        $this->columns = $sheet->columns;
        $this->options = $sheet->export instanceof XmlExportInterface ? $sheet->export->xmlOptions() : new XmlOptions();

        if (false === @file_put_contents($path, '')) {
            throw new ExportException(sprintf('The file "%s" cannot be written.', $path));
        }

        $this->xml = new XMLWriter();
        $this->xml->openMemory();
        $this->xml->setIndent(true);
        $this->xml->startDocument('1.0', $this->options->encoding);
        $this->start($this->options->root, $this->options->rootAttributes);
        if (null !== $this->options->wrapper) {
            $this->start($this->options->wrapper);
        }
        foreach ($this->options->preamble as $name => $value) {
            $this->element($name, $value);
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExportException
     */
    public function write(array $values): void
    {
        $this->start($this->options->row, $this->options->rowAttributes);
        foreach ($values as $i => $value) {
            $column = $this->columns[$i];
            $this->node($column->tag ?? $column->name, $value, $column);
        }
        $this->writer()->endElement();

        if (0 === ++$this->rows % self::FLUSH_EVERY) {
            $this->flush();
        }
    }

    public function close(): void
    {
        if (null !== $this->xml) {
            $this->xml->endDocument();
            $this->flush();
            $this->xml = null;
        }
    }

    /**
     * @throws ExportException
     * @throws InvalidArgumentException
     */
    private function node(string $name, mixed $value, Column $column): void
    {
        // for the column, at every level: an element with nothing in it is left out
        if ($column->omitIfEmpty && $this->isEmpty($value, $column->trim)) {
            return;
        }

        $attributes = [];
        if ($value instanceof XmlElement) {
            $attributes = $value->attributes;
            $value = $value->value;
        }

        if (is_array($value) && array_is_list($value)) {
            foreach ($value as $item) {
                $this->node($name, $item instanceof XmlElement || [] === $attributes ? $item : new XmlElement($item, $attributes), $column);
            }

            return;
        }

        $this->start($name, $attributes);
        if ($value instanceof XmlSequence) {
            foreach ($value->items as $item) {
                foreach ($item as $child => $content) {
                    $this->node((string) $child, $content, $column);
                }
            }
        } elseif (is_array($value)) {
            foreach ($value as $child => $item) {
                $this->node((string) $child, $item, $column);
            }
        } else {
            $text = ($this->text)($value, $column);
            $this->content($column->trim ? trim($text) : $text, $column->cdata);
        }
        $this->writer()->endElement();
    }

    /**
     * No text, no attribute and no child that has any: 0 and false are values.
     */
    private function isEmpty(mixed $value, bool $trim): bool
    {
        if ($value instanceof XmlElement) {
            return [] === $value->attributes && $this->isEmpty($value->value, $trim);
        }
        if ($value instanceof XmlSequence) {
            return $this->isEmpty($value->items, $trim);
        }
        if (is_array($value)) {
            return array_all($value, fn (mixed $item): bool => $this->isEmpty($item, $trim));
        }

        return null === $value || '' === ($trim && is_string($value) ? trim($value) : $value);
    }

    /**
     * @param array<string, scalar> $attributes
     *
     * @throws ExportException
     */
    private function start(string $name, array $attributes = []): void
    {
        if (1 !== preg_match('/^[\p{L}_][\p{L}\p{N}_.\-]*(:[\p{L}_][\p{L}\p{N}_.\-]*)?$/u', $name)) {
            throw new ExportException(sprintf('"%s" cannot be the name of an XML element, set the tag of the column.', $name));
        }
        $this->writer()->startElement($name);
        foreach ($attributes as $attribute => $value) {
            $this->writer()->writeAttribute($attribute, $this->clean((string) $value));
        }
    }

    /**
     * @throws ExportException
     */
    private function element(string $name, string $value): void
    {
        $this->start($name);
        $this->content($value, false);
        $this->writer()->endElement();
    }

    /**
     * @throws ExportException
     */
    private function content(string $text, bool $cdata): void
    {
        $text = $this->clean($text);
        if ('' === $text) {
            return;
        }
        // inside CDATA a character that the encoding does not have cannot be written as &#...;, only in plain text
        if (!$cdata || !$this->fits($text)) {
            $this->writer()->text($text);

            return;
        }
        // "]]>" would end the section: it is cut into two
        foreach (preg_split('/(?<=]])(?=>)/', $text) ?: [] as $part) {
            $this->writer()->writeCdata($part);
        }
    }

    private function fits(string $text): bool
    {
        $encoding = $this->options->encoding;
        if ('UTF-8' === strtoupper($encoding)) {
            return true;
        }

        return mb_convert_encoding(mb_convert_encoding($text, $encoding, 'UTF-8'), 'UTF-8', $encoding) === $text;
    }

    /**
     * Without the characters that are not allowed in XML at all.
     */
    private function clean(string $text): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', mb_scrub($text, 'UTF-8'));
    }

    /**
     * @throws ExportException
     */
    private function writer(): XMLWriter
    {
        return $this->xml ?? throw new ExportException('The XML writer is not open.');
    }

    /**
     * @throws ExportException
     */
    private function flush(): void
    {
        if (false === file_put_contents($this->path, $this->writer()->outputMemory(), FILE_APPEND)) {
            throw new ExportException('The XML file could not be written.');
        }
    }
}
