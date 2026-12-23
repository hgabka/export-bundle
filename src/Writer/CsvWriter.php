<?php

namespace Hgabka\ExportBundle\Writer;

use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\CsvExportInterface;
use InvalidArgumentException;
use ValueError;

use function is_string;

final class CsvWriter implements WriterInterface
{
    /** @var null|resource */
    private $handle;

    /** @var list<Column> */
    private array $columns = [];

    private CsvOptions $options;

    public function __construct(
        private readonly TextValue $text,
        private readonly CsvOptions $defaults = new CsvOptions(),
    ) {
        $this->options = $defaults;
    }

    public function open(string $path, Sheet $sheet): void
    {
        $this->columns = $sheet->columns;
        $this->options = $sheet->export instanceof CsvExportInterface ? $sheet->export->csvOptions() : $this->defaults;

        $handle = @fopen($path, 'w');
        if (false === $handle) {
            throw new ExportException(sprintf('The file "%s" cannot be written.', $path));
        }
        $this->handle = $handle;

        if ($this->options->bom && 'UTF-8' === strtoupper($this->options->encoding)) {
            $this->put("\xEF\xBB\xBF");
        }
        if ($this->options->header) {
            $this->line(array_map(static fn (Column $column): string => $column->label, $this->columns));
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExportException
     */
    public function write(array $values): void
    {
        $line = [];
        foreach ($values as $i => $value) {
            $text = ($this->text)($value, $this->columns[$i]);
            // only texts: a negative number or a phone number is not a formula
            if ($this->options->escapeFormulas && is_string($value) && !is_numeric($text) && 1 === preg_match('/^[=+\-@\t\r]/', $text)) {
                $text = "'" . $text;
            }
            $line[] = $text;
        }
        $this->line($line);
    }

    public function close(): void
    {
        if (null !== $this->handle) {
            fclose($this->handle);
            $this->handle = null;
        }
    }

    /**
     * @param list<string> $line
     *
     * @throws ExportException
     */
    private function line(array $line): void
    {
        if ('UTF-8' !== strtoupper($this->options->encoding)) {
            try {
                $line = array_map(fn (string $text): string => mb_convert_encoding($text, $this->options->encoding, 'UTF-8'), $line);
            } catch (ValueError $e) {
                throw new ExportException(sprintf('Unknown encoding "%s".', $this->options->encoding), 0, $e);
            }
        }

        if (null === $this->handle || false === fputcsv($this->handle, $line, $this->options->delimiter, $this->options->enclosure, '')) {
            throw new ExportException('The CSV file could not be written.');
        }
    }

    /**
     * @throws ExportException
     */
    private function put(string $data): void
    {
        if (null === $this->handle || false === fwrite($this->handle, $data)) {
            throw new ExportException('The CSV file could not be written.');
        }
    }
}
