<?php

namespace Hgabka\ExportBundle\Publish;

use Closure;
use Hgabka\ExportBundle\Exception\ExportException;

use function dirname;
use function in_array;
use function is_array;
use function is_int;

use const ARRAY_FILTER_USE_BOTH;
use const LOCK_EX;

/**
 * The switched off exports and the row counts in a file. Every export is active until it is switched off.
 */
final readonly class JsonFileState implements ExportStateInterface, PublishHistoryInterface
{
    public function __construct(private string $file)
    {
    }

    public function isActive(string $code): bool
    {
        return !in_array($code, $this->read()['inactive'], true);
    }

    public function setActive(string $code, bool $active): void
    {
        $this->change(static function (array $data) use ($code, $active): array {
            $data['inactive'] = array_values(array_diff($data['inactive'], [$code]));
            if (!$active) {
                $data['inactive'][] = $code;
            }

            return $data;
        });
    }

    public function publishedRows(string $code): ?int
    {
        return $this->read()['rows'][$code] ?? null;
    }

    public function rejectedRows(string $code): ?int
    {
        return $this->read()['rejected'][$code] ?? null;
    }

    public function recordPublished(string $code, int $rows): void
    {
        $this->change(static function (array $data) use ($code, $rows): array {
            $data['rows'][$code] = $rows;
            unset($data['rejected'][$code]);

            return $data;
        });
    }

    public function recordRejected(string $code, int $rows): void
    {
        $this->change(static function (array $data) use ($code, $rows): array {
            $data['rejected'][$code] = $rows;

            return $data;
        });
    }

    /**
     * @param Closure(array{inactive: list<string>, rows: array<string, int>, rejected: array<string, int>}): array<string, mixed> $change
     *
     * @throws ExportException
     */
    private function change(Closure $change): void
    {
        $directory = dirname($this->file);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new ExportException(sprintf('The directory "%s" cannot be made.', $directory));
        }

        // two clicks at the same time must not lose one another
        $lock = @fopen($this->file . '.lock', 'c');
        if (false === $lock || !flock($lock, LOCK_EX)) {
            throw new ExportException(sprintf('The state file "%s" cannot be locked.', $this->file));
        }

        try {
            $temporary = $this->file . '.tmp';
            if (false === @file_put_contents($temporary, json_encode($change($this->read()))) || !@rename($temporary, $this->file)) {
                throw new ExportException(sprintf('The state file "%s" cannot be written.', $this->file));
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * @return array{inactive: list<string>, rows: array<string, int>, rejected: array<string, int>}
     */
    private function read(): array
    {
        $data = is_file($this->file) ? json_decode((string) file_get_contents($this->file), true) : null;
        $data = is_array($data) ? $data : [];
        $counts = static fn (mixed $list): array => is_array($list) ? array_filter($list, static fn (mixed $v, mixed $k): bool => is_int($v) && is_string($k), ARRAY_FILTER_USE_BOTH) : [];

        return [
            'inactive' => is_array($data['inactive'] ?? null) ? array_values(array_filter($data['inactive'], 'is_string')) : [],
            'rows' => $counts($data['rows'] ?? null),
            'rejected' => $counts($data['rejected'] ?? null),
        ];
    }
}
