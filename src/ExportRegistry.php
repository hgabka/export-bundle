<?php

namespace Hgabka\ExportBundle;

use Hgabka\ExportBundle\Exception\ExportException;
use Hgabka\ExportBundle\Export\ExportInterface;
use Hgabka\ExportBundle\Export\Format;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\ContainerInterface;

/**
 * The exports marked with AsExport.
 */
final readonly class ExportRegistry
{
    /** @var array<string, ExportDefinition> */
    private array $definitions;

    /**
     * @param ContainerInterface                                                                                                                                                                             $exports     the services by code
     * @param array<string, array{label: string, group: string, formats: list<string>, role: string, publish: ?string, minRows?: int, maxDrop?: ?int, admin?: ?string, protected?: bool, background?: bool}> $definitions by code
     */
    public function __construct(private ContainerInterface $exports, array $definitions = [])
    {
        $list = [];
        foreach ($definitions as $code => $d) {
            $code = (string) $code;
            $list[$code] = new ExportDefinition($code, $d['label'], $d['group'], array_map(Format::from(...), $d['formats']), $d['role'], $d['publish'], $d['minRows'] ?? 1, $d['maxDrop'] ?? null, $d['admin'] ?? null, $d['protected'] ?? false, $d['background'] ?? false);
        }
        $this->definitions = $list;
    }

    /**
     * @return array<string, ExportDefinition> by group and label
     */
    public function all(): array
    {
        return $this->definitions;
    }

    /**
     * @return array<string, ExportDefinition> the ones with a published file
     */
    public function published(): array
    {
        return array_filter($this->definitions, static fn (ExportDefinition $d): bool => null !== $d->publish);
    }

    /**
     * @return array<string, ExportDefinition> the exports of the list of this admin
     */
    public function forAdmin(string $adminCode): array
    {
        return array_filter($this->definitions, static fn (ExportDefinition $d): bool => $d->admin === $adminCode);
    }

    public function has(string $code): bool
    {
        return isset($this->definitions[$code]);
    }

    /**
     * @throws ExportException
     */
    public function definition(string $code): ExportDefinition
    {
        return $this->definitions[$code] ?? throw new ExportException(sprintf('There is no export "%s".', $code));
    }

    /**
     * @throws ExportException
     */
    public function get(string $code): ExportInterface
    {
        $this->definition($code);

        try {
            $export = $this->exports->get($code);
        } catch (ContainerExceptionInterface $e) {
            throw new ExportException(sprintf('The export "%s" cannot be made: %s', $code, $e->getMessage()), 0, $e);
        }

        return $export instanceof ExportInterface ? $export : throw new ExportException(sprintf('"%s" is not an export.', $code));
    }
}
