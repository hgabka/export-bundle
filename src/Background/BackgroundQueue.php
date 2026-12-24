<?php

namespace Hgabka\ExportBundle\Background;

use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\ExportDefinition;
use Random\RandomException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * Takes in the asked for exports and shows each user their own ones.
 */
final readonly class BackgroundQueue
{
    /** A job that waits longer than this many seconds shows that nothing runs the queue. */
    private const int STALLED_AFTER = 300;

    public function __construct(private JobStore $store, private JobUser $users)
    {
    }

    /**
     * @param array<array-key, mixed> $input
     * @param array<array-key, mixed> $query of the list of an admin
     *
     * @throws ExportException
     * @throws RandomException
     *
     * @return bool false: the very same one is already waiting
     */
    public function add(ExportDefinition $definition, Format $format, array $input, UserInterface $user, Request $request, array $query = []): bool
    {
        foreach ($this->of($user->getUserIdentifier()) as $job) {
            if (Job::QUEUED === $job->status && $job->code === $definition->code && $job->format === $format->value && $job->input === $input && $job->query === $query) {
                return false;
            }
        }

        $this->store->save(new Job(
            bin2hex(random_bytes(16)),
            $definition->code,
            $format->value,
            $user->getUserIdentifier(),
            $this->users->keep($user),
            $input,
            $request->getLocale(),
            $request->getSchemeAndHttpHost(),
            $request->getBaseUrl(),
            time(),
            query: $query,
        ));

        return true;
    }

    /**
     * @return list<Job> the newest first
     */
    public function of(string $user): array
    {
        return array_reverse(array_values(array_filter($this->store->all(), static fn (Job $job): bool => $job->user === $user)));
    }

    /**
     * The job of this user; the one of somebody else is as if there was none.
     */
    public function find(string $id, string $user): ?Job
    {
        $job = $this->store->find($id);

        return $job?->user === $user ? $job : null;
    }

    /**
     * The made file of a finished job.
     */
    public function file(Job $job): ?string
    {
        $path = $this->store->filePath($job);

        return Job::DONE === $job->status && is_file($path) ? $path : null;
    }

    public function delete(Job $job): void
    {
        $this->store->delete($job);
    }

    /**
     * @param list<Job> $jobs
     */
    public function stalled(array $jobs): bool
    {
        // while one is being made the others wait for it, that is no trouble
        if (in_array(Job::RUNNING, array_map(static fn (Job $job): string => $job->status, $this->store->all()), true)) {
            return false;
        }
        foreach ($jobs as $job) {
            if (Job::QUEUED === $job->status && $job->createdAt < time() - self::STALLED_AFTER) {
                return true;
            }
        }

        return false;
    }
}
