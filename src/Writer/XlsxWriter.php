<?php

namespace Hgabka\ExportBundle\Writer;

use DateTimeInterface;
use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\SpreadsheetExportInterface;
use Hgabka\ExportBundle\Export\TitledExportInterface;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Exception as SpreadsheetException;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

use function count;
use function is_float;
use function is_int;

/**
 * With PhpSpreadsheet: the whole sheet is in the memory until it is saved.
 */
final class XlsxWriter implements WriterInterface
{
    private ?Spreadsheet $spreadsheet = null;

    private ?Sheet $sheet = null;

    private string $path = '';

    private int $row = 1;

    /**
     * @param Format $format Xlsx or Xls
     */
    public function __construct(
        private readonly TextValue $text,
        private readonly Format $format = Format::Xlsx,
    ) {
    }

    public function open(string $path, Sheet $sheet): void
    {
        $this->path = $path;
        $this->sheet = $sheet;
        $this->row = 1;

        try {
            $this->spreadsheet = new Spreadsheet();
            $worksheet = $this->spreadsheet->getActiveSheet();
            if ($sheet->export instanceof TitledExportInterface) {
                $title = str_replace(['*', ':', '/', '\\', '?', '[', ']'], ' ', $sheet->export->sheetTitle($sheet->context));
                if ('' !== trim($title)) {
                    $worksheet->setTitle(mb_substr($title, 0, 31));
                }
            }
            foreach ($sheet->columns as $i => $column) {
                $worksheet->setCellValueExplicit([$i + 1, 1], $column->label, DataType::TYPE_STRING);
            }
        } catch (SpreadsheetException $e) {
            throw new ExportException('The spreadsheet could not be started: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @throws InvalidArgumentException
     * @throws ExportException
     */
    public function write(array $values): void
    {
        ++$this->row;
        if (Format::Xls === $this->format && $this->row > 65536) {
            throw new ExportException('An .xls sheet holds 65535 rows, use XLSX or CSV.');
        }

        try {
            $worksheet = $this->spreadsheet()->getActiveSheet();
            foreach ($values as $i => $value) {
                $cell = [$i + 1, $this->row];
                if (is_int($value) || is_float($value)) {
                    $worksheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
                } elseif ($value instanceof DateTimeInterface) {
                    $worksheet->setCellValueExplicit($cell, Date::PHPToExcel($value), DataType::TYPE_NUMERIC);
                    $worksheet->getStyle($cell)->getNumberFormat()->setFormatCode('yyyy-mm-dd hh:mm:ss');
                } else {
                    // always a text: an EAN keeps its digits and "=..." is not a formula
                    $text = ($this->text)($value, $this->column($i));
                    $worksheet->setCellValueExplicit($cell, $text, DataType::TYPE_STRING);
                    if (str_contains($text, "\n")) {
                        $worksheet->getStyle($cell)->getAlignment()->setWrapText(true);
                    }
                }
            }
        } catch (SpreadsheetException $e) {
            throw new ExportException(sprintf('Row %d could not be written: %s', $this->row, $e->getMessage()), 0, $e);
        }
    }

    public function close(): void
    {
        if (null === $this->spreadsheet) {
            return;
        }

        try {
            $this->style();
            $writer = Format::Xls === $this->format ? new Xls($this->spreadsheet) : new Xlsx($this->spreadsheet);
            $writer->save($this->path);
        } catch (SpreadsheetException $e) {
            throw new ExportException('The spreadsheet could not be saved: ' . $e->getMessage(), 0, $e);
        } finally {
            $this->spreadsheet->disconnectWorksheets();
            $this->spreadsheet = null;
        }
    }

    /**
     * Once per column, not per cell.
     *
     * @throws ExportException
     * @throws SpreadsheetException
     */
    private function style(): void
    {
        $worksheet = $this->spreadsheet()->getActiveSheet();
        $columns = $this->sheet->columns ?? [];

        foreach ($columns as $i => $column) {
            $letter = Coordinate::stringFromColumnIndex($i + 1);
            if ($this->row > 1) {
                $range = $worksheet->getStyle($letter . '2:' . $letter . $this->row);
                $range->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
                if (null !== $column->align) {
                    $range->getAlignment()->setHorizontal($column->align);
                }
                if (null !== $column->numberFormat) {
                    $range->getNumberFormat()->setFormatCode($column->numberFormat);
                }
                // after the others: what the style says wins
                if (null !== $column->style) {
                    $range->applyFromArray($column->style);
                }
            }

            if (null !== $column->width) {
                $worksheet->getColumnDimension($letter)->setWidth($column->width);
            } else {
                $worksheet->getColumnDimension($letter)->setAutoSize(true);
            }
        }

        if ([] !== $columns) {
            $header = $worksheet->getStyle('A1:' . Coordinate::stringFromColumnIndex(count($columns)) . '1');
            $header->getFont()->setBold(true);
            $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDDDDD');
            $header->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
            $worksheet->freezePane('A2');
        }

        if ($this->sheet?->export instanceof SpreadsheetExportInterface) {
            $this->sheet->export->styleWorksheet($worksheet, $this->row - 1);
        }
        $worksheet->setSelectedCell('A1');
    }

    /**
     * @throws ExportException
     */
    private function column(int $i): Column
    {
        return $this->sheet->columns[$i] ?? throw new ExportException('There are more values than columns.');
    }

    /**
     * @throws ExportException
     */
    private function spreadsheet(): Spreadsheet
    {
        return $this->spreadsheet ?? throw new ExportException('The XLSX writer is not open.');
    }
}
