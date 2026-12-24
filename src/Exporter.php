<?php

namespace Hgabka\ExportBundle;

use Closure;
use Hgabka\ExportBundle\Column\Column;
use Hgabka\ExportBundle\Column\ColumnSet;
use Hgabka\ExportBundle\Column\ValueReader;
use Hgabka\ExportBundle\Doctrine\EntityReleaser;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\ExportContext;
use Hgabka\ExportBundle\Export\ExportInterface;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\KeepsEntitiesInterface;
use Hgabka\ExportBundle\Writer\Sheet;
use Hgabka\ExportBundle\Writer\WriterRegistry;
use InvalidArgumentException;
use Random\RandomException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

use function dirname;
use function function_exists;

final readonly class Exporter
{
    public function __construct(
        private WriterRegistry $writers,
        private ValueReader $values,
        private ?TranslatorInterface $translator = null,
        private ?EntityReleaser $releaser = null,
    ) {
    }

    /**
     * The file is written beside its place and moved there when it is complete: a reader never sees a half one, and
     * after an error the previous file stays.
     *
     * @param array<array-key, mixed> $parameters
     * @param ?Closure(int): void     $guard      gets the number of rows before the file is put in place; it keeps
     *                                            the old one by throwing
     *
     * @throws ExportException
     * @throws RandomException
     * @throws InvalidArgumentException
     *
     * @return int the number of rows
     */
    public function toFile(ExportInterface $export, string $path, Format $format, array $parameters = [], ?Closure $guard = null): int
    {
        $directory = dirname($path);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new ExportException(sprintf('The directory "%s" cannot be made.', $directory));
        }

        $temporary = $directory . '/.' . basename($path) . '.' . bin2hex(random_bytes(6)) . '.tmp';

        try {
            $rows = $this->write($export, $temporary, new ExportContext($format, $parameters));
            if (null !== $guard) {
                $guard($rows);
            }
            if (!@rename($temporary, $path)) {
                throw new ExportException(sprintf('The file "%s" cannot be replaced.', $path));
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        return $rows;
    }

    /**
     * The file is made first, so an error is an error page and not a broken download.
     *
     * @param array<array-key, mixed> $parameters
     *
     * @throws ExportException
     * @throws Throwable
     */
    public function toResponse(ExportInterface $export, Format $format, array $parameters = [], ?string $filename = null): BinaryFileResponse
    {
        $context = new ExportContext($format, $parameters);
        $filename = $this->filename($export, $context, $filename);

        $temporary = tempnam(sys_get_temp_dir(), 'hg_export_');
        if (false === $temporary) {
            throw new ExportException('No temporary file could be made.');
        }

        try {
            $this->write($export, $temporary, $context);
            $response = new BinaryFileResponse($temporary, 200, ['Content-Type' => $format->mimeType()], false);
        } catch (FileException $e) {
            @unlink($temporary);

            throw new ExportException('The exported file cannot be sent: ' . $e->getMessage(), 0, $e);
        } catch (Throwable $e) {
            @unlink($temporary);

            throw $e;
        }

        $response->setContentDisposition(
            ResponseHeaderBag::DISPOSITION_ATTACHMENT,
            $filename,
            (string) preg_replace('/[^\x20-\x7e]/', '_', $filename),
        );
        $response->deleteFileAfterSend();

        return $response;
    }

    /**
     * The name a download is saved as: that of the export (or the given one) with the extension of the format.
     */
    public function filename(ExportInterface $export, ExportContext $context, ?string $name = null): string
    {
        return str_replace(['/', '\\', '%'], '_', $name ?? $export->filename($context)) . '.' . $context->format->value;
    }

    /**
     * @throws ExportException
     * @throws InvalidArgumentException
     */
    private function write(ExportInterface $export, string $path, ExportContext $context): int
    {
        $set = new ColumnSet();
        $export->columns($set, $context);
        $columns = array_map($this->translate(...), $set->all());
        if ([] === $columns) {
            throw new ExportException(sprintf('The export %s has no columns.', $export::class));
        }

        $writer = $this->writers->create($context->format);
        $writer->open($path, new Sheet($columns, $export, $context));

        $release = $export instanceof KeepsEntitiesInterface ? null : $this->releaser?->start();

        // a long export must not be cut off by the time limit of a web request
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $number = 0;
        foreach ($export->source($context) as $row) {
            ++$number;
            $values = [];
            foreach ($columns as $column) {
                $values[] = $this->values->read($column, $row, $number);
            }
            $writer->write($values);
            if (null !== $release) {
                $release($number);
            }
        }
        $writer->close();

        return $number;
    }

    /**
     * @throws InvalidArgumentException
     */
    private function translate(Column $column): Column
    {
        if (null === $this->translator) {
            return $column;
        }

        return new Column(...[...get_object_vars($column), 'label' => $this->translator->trans($column->label)]);
    }
}
