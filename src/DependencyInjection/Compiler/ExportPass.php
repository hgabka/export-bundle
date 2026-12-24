<?php

namespace Hgabka\ExportBundle\DependencyInjection\Compiler;

use Hgabka\ExportBundle\Attribute\AsExport;
use Hgabka\ExportBundle\Command\RunQueuedCommand;
use Hgabka\ExportBundle\Export\ExportInterface;
use Hgabka\ExportBundle\Export\Format;
use Hgabka\ExportBundle\Export\XmlExportInterface;
use Hgabka\ExportBundle\ExportRegistry;
use ReflectionClass;
use ReflectionException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

use function count;
use function in_array;

use const PATHINFO_EXTENSION;

/**
 * Collects the marked exports: a wrong or a double mark stops the build, not the download.
 */
class ExportPass implements CompilerPassInterface
{
    public const string TAG = 'hgabka_export.export';

    /**
     * @throws InvalidArgumentException
     * @throws ReflectionException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(ExportRegistry::class)) {
            return;
        }

        $defaultRole = $container->getParameter('hgabka_export.default_role');
        $services = $definitions = $files = [];
        foreach (array_keys($container->findTaggedServiceIds(self::TAG, true)) as $id) {
            $class = $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id);
            $reflection = $container->getReflectionClass($class);
            if (!$reflection instanceof ReflectionClass) {
                continue;
            }
            $attribute = ($reflection->getAttributes(AsExport::class)[0] ?? null)?->newInstance();
            if (null === $attribute) {
                continue;
            }

            if (!$reflection->implementsInterface(ExportInterface::class)) {
                throw new InvalidArgumentException(sprintf('%s is marked with AsExport but does not implement %s.', $class, ExportInterface::class));
            }
            if (1 !== preg_match('/^[a-z0-9_\-]+$/i', $attribute->code)) {
                throw new InvalidArgumentException(sprintf('The code "%s" of %s: letters, digits, "_" and "-" only.', $attribute->code, $class));
            }
            if (isset($definitions[$attribute->code])) {
                throw new InvalidArgumentException(sprintf('Two exports have the code "%s".', $attribute->code));
            }
            // the values of an XML export (nested tags, attributes) mean nothing in a table
            $formats = $attribute->formats ?? ($reflection->implementsInterface(XmlExportInterface::class) ? [Format::Xml] : [Format::Xlsx, Format::Csv]);
            if ([] === $formats) {
                throw new InvalidArgumentException(sprintf('The export "%s" has no format.', $attribute->code));
            }
            if ($attribute->minRows < 0 || (null !== $attribute->maxDrop && ($attribute->maxDrop < 0 || $attribute->maxDrop > 99))) {
                throw new InvalidArgumentException(sprintf('The export "%s": minRows cannot be negative, maxDrop is a percent from 0 to 99.', $attribute->code));
            }
            if ($attribute->protected && null === $attribute->publish) {
                throw new InvalidArgumentException(sprintf('The export "%s" is protected but publishes no file.', $attribute->code));
            }
            if ($attribute->background && (null !== $attribute->publish || null !== $attribute->admin)) {
                throw new InvalidArgumentException(sprintf('The export "%s": only a download can be made in the background, not a published file or the list of an admin.', $attribute->code));
            }
            $admin = null;
            if (null !== $attribute->admin) {
                if (null !== $attribute->publish) {
                    throw new InvalidArgumentException(sprintf('The export "%s" of an admin list cannot be published: there is no list without a request.', $attribute->code));
                }
                $admin = $this->adminCode($container, $attribute->code, $attribute->admin);
            }
            if (null !== $attribute->publish) {
                if (1 !== preg_match('/^[\p{L}\p{N}_\-][\p{L}\p{N}_.\-]*$/u', $attribute->publish)) {
                    throw new InvalidArgumentException(sprintf('The file "%s" of the export "%s" must be a plain file name.', $attribute->publish, $attribute->code));
                }
                // "arlista.xlsx" with CSV in it would not open; an extension of no format (.txt) is the author's choice
                $named = Format::tryFrom(strtolower(pathinfo($attribute->publish, PATHINFO_EXTENSION)));
                if (null !== $named && $named !== $formats[0]) {
                    throw new InvalidArgumentException(sprintf('The export "%s" publishes "%s", but its first format, which is written, is %s.', $attribute->code, $attribute->publish, $formats[0]->value));
                }
                if (isset($files[$attribute->publish])) {
                    throw new InvalidArgumentException(sprintf('Two exports publish the file "%s".', $attribute->publish));
                }
                $files[$attribute->publish] = true;
            }

            $services[$attribute->code] = new Reference($id);
            $definitions[$attribute->code] = [
                'label' => $attribute->label,
                'group' => $attribute->group,
                'formats' => array_map(static fn (Format $format): string => $format->value, $formats),
                'role' => $attribute->role ?? $defaultRole,
                'publish' => $attribute->publish,
                'minRows' => $attribute->minRows,
                'maxDrop' => $attribute->maxDrop,
                'admin' => $admin,
                'protected' => $attribute->protected,
                'background' => $attribute->background,
            ];
        }

        // no cron job every minute where nothing is made in the background
        if (!in_array(true, array_column($definitions, 'background'), true)) {
            $container->removeDefinition(RunQueuedCommand::class);
        }

        uasort($definitions, static fn (array $a, array $b): int => [$a['group'], $a['label']] <=> [$b['group'], $b['label']]);

        $container->getDefinition(ExportRegistry::class)
            ->setArgument('$exports', ServiceLocatorTagPass::register($container, $services))
            ->setArgument('$definitions', $definitions)
        ;
    }

    /**
     * The code (service id) of the admin that is named by its id or class.
     *
     * @throws InvalidArgumentException
     */
    private function adminCode(ContainerBuilder $container, string $export, string $admin): string
    {
        $ids = array_keys($container->findTaggedServiceIds('sonata.admin'));
        if (!in_array($admin, $ids, true)) {
            $ids = array_values(array_filter($ids, static fn (string $id): bool => $container->getParameterBag()->resolveValue($container->getDefinition($id)->getClass() ?? $id) === $admin));
            if (1 !== count($ids)) {
                throw new InvalidArgumentException(sprintf('The export "%s" names the admin "%s": %d admins are such, exactly one is needed.', $export, $admin, count($ids)));
            }
            $admin = $ids[0];
        }

        return $admin;
    }
}
