<?php

namespace Hgabka\ExportBundle\Publish;

use Hgabka\ExportBundle\Exception\ExportException;

use function dirname;
use function in_array;
use function is_array;

use const LOCK_EX;

/**
 * The codes of the switched off exports in a file. Every export is active until it is switched off.
 */
final readonly class JsonFileState implements ExportStateInterface
{
    public function __construct(private string $file)
    {
    }

    public function isActive(string $code): bool
    {
        return !in_array($code, $this->inactive(), true);
    }

    public function setActive(string $code, bool $active): void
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
            $inactive = array_values(array_diff($this->inactive(), [$code]));
            if (!$active) {
                $inactive[] = $code;
            }
            $temporary = $this->file . '.tmp';
            if (false === @file_put_contents($temporary, json_encode(['inactive' => $inactive])) || !@rename($temporary, $this->file)) {
                throw new ExportException(sprintf('The state file "%s" cannot be written.', $this->file));
            }
        } finally {
            fclose($lock);
        }
    }

    /**
     * @return list<string>
     */
    private function inactive(): array
    {
        if (!is_file($this->file)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($this->file), true);

        return is_array($data) && is_array($data['inactive'] ?? null) ? array_values(array_filter($data['inactive'], 'is_string')) : [];
    }
}
