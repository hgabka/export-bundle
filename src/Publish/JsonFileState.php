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
 * The switched off exports, the row counts and the tokens in a file. Every export is active until it is switched off.
 */
final readonly class JsonFileState implements ExportStateInterface, PublishHistoryInterface, PublishTokenInterface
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

    public function token(string $code): string
    {
        $token = $this->read()['tokens'][$code] ?? null;
        if (null !== $token) {
            return $token;
        }

        $new = bin2hex(random_bytes(20));
        $this->change(static function (array $data) use ($code, $new): array {
            // another request may have been first
            $data['tokens'][$code] ??= $new;

            return $data;
        });

        return $this->read()['tokens'][$code] ?? $new;
    }

    public function renewToken(string $code): string
    {
        $new = bin2hex(random_bytes(20));
        $this->change(static function (array $data) use ($code, $new): array {
            $data['tokens'][$code] = $new;

            return $data;
        });

        return $new;
    }

    /**
     * @param Closure(array{inactive: list<string>, rows: array<string, int>, rejected: array<string, int>, tokens: array<string, string>}): array<string, mixed> $change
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
     * @return array{inactive: list<string>, rows: array<string, int>, rejected: array<string, int>, tokens: array<string, string>}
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
            'tokens' => is_array($data['tokens'] ?? null) ? array_filter($data['tokens'], 'is_string') : [],
        ];
    }
}
