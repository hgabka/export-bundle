<?php

namespace Hgabka\ExportBundle\Publish;

use DateTimeImmutable;
use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Exception\PublishRejectedException;
use Hgabka\ExportBundle\ExportDefinition;
use Hgabka\ExportBundle\Exporter;
use Hgabka\ExportBundle\ExportRegistry;
use InvalidArgumentException;
use Psr\Log\LoggerInterface;
use Random\RandomException;
use Throwable;

/**
 * The exports that are files at a fixed place (price lists, feeds).
 */
final readonly class Publisher
{
    public function __construct(
        private ExportRegistry $registry,
        private Exporter $exporter,
        private ExportStateInterface $state,
        private string $directory,
        private string $webPath,
        private PublishHistoryInterface $history,
        private PublishTokenInterface $tokens,
        private string $privateDirectory,
        private ?LoggerInterface $logger = null,
        private ?PublishNotifier $notifier = null,
    ) {
    }

    /**
     * Makes the file again; a switched off export is left alone.
     *
     * @param bool $force puts the file in place however few rows it has
     *
     * @throws PublishRejectedException too few rows: the old file stays
     * @throws ExportException
     * @throws RandomException
     * @throws InvalidArgumentException
     *
     * @return ?int the number of rows, null: it is switched off
     */
    public function publish(string $code, bool $force = false): ?int
    {
        $definition = $this->published($code);
        // a file that has just become protected (or public) must not stay where it was
        $this->remove($this->otherPath($definition));
        if (!$this->state->isActive($code)) {
            return null;
        }

        $guard = $force ? null : function (int $rows) use ($definition): void {
            $this->check($definition, $rows);
        };

        try {
            $rows = $this->exporter->toFile($this->registry->get($code), $this->path($code), $definition->formats[0], guard: $guard);
        } catch (Throwable $e) {
            if ($e instanceof PublishRejectedException) {
                $this->history->recordRejected($code, $e->rows);
            }
            $this->notifier?->failed($definition, $e);

            throw $e;
        }

        $this->history->recordPublished($code, $rows);
        $this->notifier?->succeeded($definition);

        return $rows;
    }

    /**
     * Every one of the given (or all) exports: an error does not stop the others, and the file of a switched off one
     * is deleted.
     *
     * @return list<PublishResult>
     */
    public function publishAll(string ...$codes): array
    {
        return $this->round(array_map('strval', $codes), false);
    }

    /**
     * The same, without the protection against too few rows.
     *
     * @return list<PublishResult>
     */
    public function forceAll(string ...$codes): array
    {
        return $this->round(array_map('strval', $codes), true);
    }

    /**
     * The rows of the file that was thrown away since the last good one; null: none was.
     */
    public function rejectedRows(string $code): ?int
    {
        return $this->history->rejectedRows($code);
    }

    public function isActive(string $code): bool
    {
        return $this->state->isActive($code);
    }

    /**
     * Switching off deletes the file, switching on makes it.
     *
     * @throws ExportException
     * @throws RandomException
     * @throws InvalidArgumentException
     */
    public function setActive(string $code, bool $active): void
    {
        $this->published($code);
        $this->state->setActive($code, $active);
        $active ? $this->publish($code) : $this->delete($code);
    }

    /**
     * @throws ExportException
     */
    public function path(string $code): string
    {
        $definition = $this->published($code);

        return ($definition->protected ? $this->privateDirectory : $this->directory) . '/' . $definition->publish;
    }

    /**
     * The address of the file within the site; of a protected one with its token.
     *
     * @throws ExportException
     * @throws RandomException
     */
    public function url(string $code): string
    {
        $definition = $this->published($code);
        $file = rawurlencode((string) $definition->publish);

        return $definition->protected ? '/export-feed/' . $this->tokens->token($code) . '/' . $file : $this->webPath . '/' . $file;
    }

    /**
     * @throws ExportException
     * @throws RandomException
     */
    public function isTokenValid(string $code, string $token): bool
    {
        return hash_equals($this->tokens->token($code), $token);
    }

    /**
     * A new link for a protected file, the old one stops working.
     *
     * @throws ExportException
     * @throws RandomException
     */
    public function renewToken(string $code): void
    {
        if (!$this->published($code)->protected) {
            throw new ExportException(sprintf('The export "%s" has no token.', $code));
        }
        $this->tokens->renewToken($code);
    }

    /**
     * @throws ExportException
     */
    public function publishedAt(string $code): ?DateTimeImmutable
    {
        $path = $this->path($code);
        clearstatcache(true, $path);
        $time = is_file($path) ? filemtime($path) : false;

        return false === $time ? null : new DateTimeImmutable()->setTimestamp($time);
    }

    /**
     * @param array<array-key, string> $codes empty: all of them
     *
     * @return list<PublishResult>
     */
    private function round(array $codes, bool $force): array
    {
        $results = [];
        foreach ([] === $codes ? array_keys($this->registry->published()) : $codes as $code) {
            $code = (string) $code;

            try {
                $rows = $this->publish($code, $force);
                if (null === $rows) {
                    $this->delete($code);
                }
                $results[] = new PublishResult($code, null !== $rows, $rows);
            } catch (Throwable $e) {
                $this->logger?->error('The export "{code}" could not be published.', ['code' => $code, 'exception' => $e]);
                $results[] = new PublishResult($code, true, null, $e);
            }
        }

        return $results;
    }

    /**
     * @throws PublishRejectedException
     */
    private function check(ExportDefinition $definition, int $rows): void
    {
        $previous = $this->history->publishedRows($definition->code);
        if ($rows < $definition->minRows) {
            throw new PublishRejectedException(sprintf('Only %d rows, at least %d are needed: the old file stays.', $rows, $definition->minRows), $rows, $previous);
        }
        if (null !== $definition->maxDrop && null !== $previous && $rows * 100 < $previous * (100 - $definition->maxDrop)) {
            throw new PublishRejectedException(sprintf('%d rows after %d is a bigger fall than %d%%: the old file stays.', $rows, $previous, $definition->maxDrop), $rows, $previous);
        }
    }

    /**
     * @throws ExportException
     */
    private function delete(string $code): void
    {
        $this->remove($this->path($code));
        $this->remove($this->otherPath($this->published($code)));
    }

    private function otherPath(ExportDefinition $definition): string
    {
        return ($definition->protected ? $this->directory : $this->privateDirectory) . '/' . $definition->publish;
    }

    /**
     * @throws ExportException
     */
    private function remove(string $path): void
    {
        if (is_file($path) && !@unlink($path)) {
            throw new ExportException(sprintf('The file "%s" cannot be deleted.', $path));
        }
    }

    /**
     * @throws ExportException
     */
    private function published(string $code): ExportDefinition
    {
        $definition = $this->registry->definition($code);

        return null !== $definition->publish ? $definition : throw new ExportException(sprintf('The export "%s" has no file to publish.', $code));
    }
}
