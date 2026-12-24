<?php

namespace Hgabka\ExportBundle\Background;

use Hgabka\ExportBundle\Exception\ExportException;

use function is_array;

use const LOCK_EX;
use const LOCK_NB;

/**
 * The jobs in a directory: a JSON file of each, and beside it the file that was made.
 */
final readonly class JobStore
{
    public function __construct(private string $directory)
    {
    }

    /**
     * @throws ExportException
     */
    public function save(Job $job): void
    {
        $this->makeDirectory();
        $path = $this->jsonPath($job->id);
        $temporary = $path . '.tmp';
        if (false === @file_put_contents($temporary, json_encode($job->toArray())) || !@rename($temporary, $path)) {
            throw new ExportException(sprintf('The job "%s" cannot be written.', $path));
        }
    }

    public function find(string $id): ?Job
    {
        // the id comes from the address too: nothing else than one of ours is looked up
        if (1 !== preg_match('/^[0-9a-f]{32}$/D', $id) || !is_file($this->jsonPath($id))) {
            return null;
        }
        $data = json_decode((string) @file_get_contents($this->jsonPath($id)), true);

        return is_array($data) ? Job::fromArray($data) : null;
    }

    /**
     * @return list<Job> the oldest first
     */
    public function all(): array
    {
        $jobs = [];
        foreach (glob($this->directory . '/*.json') ?: [] as $path) {
            $job = $this->find(basename($path, '.json'));
            if (null !== $job) {
                $jobs[] = $job;
            }
        }
        usort($jobs, static fn (Job $a, Job $b): int => [$a->createdAt, $a->id] <=> [$b->createdAt, $b->id]);

        return $jobs;
    }

    /**
     * Where the made file of a job is.
     */
    public function filePath(Job $job): string
    {
        return $this->directory . '/' . $job->id . '.data';
    }

    public function delete(Job $job): void
    {
        $this->removeFiles($job);
        @unlink($this->jsonPath($job->id));
    }

    /**
     * The made file and what a stopped run left beside it.
     */
    public function removeFiles(Job $job): void
    {
        foreach ([$this->filePath($job), ...(glob($this->directory . '/.' . $job->id . '.data.*.tmp') ?: [])] as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
    }

    /**
     * Only one run works on the jobs at a time.
     *
     * @throws ExportException
     *
     * @return ?resource null: another run has it; closing the handle gives it up
     */
    public function lock()
    {
        $this->makeDirectory();
        $lock = @fopen($this->directory . '/.lock', 'c');
        if (false === $lock) {
            throw new ExportException(sprintf('The directory "%s" cannot be locked.', $this->directory));
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);

            return null;
        }

        return $lock;
    }

    private function jsonPath(string $id): string
    {
        return $this->directory . '/' . $id . '.json';
    }

    /**
     * @throws ExportException
     */
    private function makeDirectory(): void
    {
        if (!is_dir($this->directory) && !@mkdir($this->directory, 0o770, true) && !is_dir($this->directory)) {
            throw new ExportException(sprintf('The directory "%s" cannot be made.', $this->directory));
        }
    }
}
