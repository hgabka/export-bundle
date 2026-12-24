<?php

namespace Hgabka\ExportBundle\Background;

use function is_array;
use function is_int;
use function is_string;

/**
 * One asked for export that is made in the background.
 */
final readonly class Job
{
    public const string QUEUED = 'queued';

    public const string RUNNING = 'running';

    public const string DONE = 'done';

    public const string FAILED = 'failed';

    /**
     * @param array<array-key, mixed> $input    what was sent in the form of the parameters, as it came
     * @param array<array-key, mixed> $query    of the list of an admin: its filters, sorting and persistent parameters
     * @param string                  $user     the identifier of who asked for it
     * @param string                  $owner    how that user is found again, see JobUser
     * @param string                  $origin   "https://example.com", for the addresses in the file
     * @param string                  $basePath of the application under the domain, "" in most
     */
    public function __construct(
        public string $id,
        public string $code,
        public string $format,
        public string $user,
        public string $owner,
        public array $input,
        public string $locale,
        public string $origin,
        public string $basePath,
        public int $createdAt,
        public string $status = self::QUEUED,
        public ?int $finishedAt = null,
        public ?int $rows = null,
        public ?string $filename = null,
        public array $query = [],
    ) {
    }

    public function isFinished(): bool
    {
        return self::DONE === $this->status || self::FAILED === $this->status;
    }

    public function running(): self
    {
        return new self(...[...get_object_vars($this), 'status' => self::RUNNING]);
    }

    public function done(int $rows, string $filename, int $at): self
    {
        return new self(...[...get_object_vars($this), 'status' => self::DONE, 'rows' => $rows, 'filename' => $filename, 'finishedAt' => $at]);
    }

    public function failed(int $at): self
    {
        return new self(...[...get_object_vars($this), 'status' => self::FAILED, 'finishedAt' => $at]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return get_object_vars($this);
    }

    /**
     * @param array<array-key, mixed> $data
     *
     * @return ?self null: this is not a job
     */
    public static function fromArray(array $data): ?self
    {
        foreach (['id', 'code', 'format', 'user', 'owner', 'locale', 'origin', 'basePath', 'status'] as $name) {
            if (!is_string($data[$name] ?? null)) {
                return null;
            }
        }
        if (!is_int($data['createdAt'] ?? null) || !is_array($data['input'] ?? null)) {
            return null;
        }

        return new self(
            $data['id'],
            $data['code'],
            $data['format'],
            $data['user'],
            $data['owner'],
            $data['input'],
            $data['locale'],
            $data['origin'],
            $data['basePath'],
            $data['createdAt'],
            $data['status'],
            is_int($data['finishedAt'] ?? null) ? $data['finishedAt'] : null,
            is_int($data['rows'] ?? null) ? $data['rows'] : null,
            is_string($data['filename'] ?? null) ? $data['filename'] : null,
            is_array($data['query'] ?? null) ? $data['query'] : [],
        );
    }
}
