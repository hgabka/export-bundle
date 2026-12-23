<?php

namespace Hgabka\ExportBundle\Publish;

use DateTimeImmutable;
use Hgabka\ExportBundle\Exception\ExportException;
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
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Makes the file again; a switched off export is left alone.
     *
     * @throws ExportException
     * @throws RandomException
     * @throws InvalidArgumentException
     *
     * @return ?int the number of rows, null: it is switched off
     */
    public function publish(string $code): ?int
    {
        $definition = $this->published($code);
        if (!$this->state->isActive($code)) {
            return null;
        }

        return $this->exporter->toFile($this->registry->get($code), $this->path($code), $definition->formats[0]);
    }

    /**
     * Every one of the given (or all) exports: an error does not stop the others, and the file of a switched off one
     * is deleted.
     *
     * @return list<PublishResult>
     */
    public function publishAll(string ...$codes): array
    {
        $results = [];
        foreach ([] === $codes ? array_keys($this->registry->published()) : $codes as $code) {
            $code = (string) $code;

            try {
                $rows = $this->publish($code);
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
        return $this->directory . '/' . $this->published($code)->publish;
    }

    /**
     * @throws ExportException
     */
    public function url(string $code): string
    {
        return $this->webPath . '/' . rawurlencode((string) $this->published($code)->publish);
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
     * @throws ExportException
     */
    private function delete(string $code): void
    {
        $path = $this->path($code);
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
