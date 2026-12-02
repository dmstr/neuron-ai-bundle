<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:52:25 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\DependencyInjection;

use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Adds directories of the bundle to the directories API Platform scans for
 * resource classes (`api_platform.resource_class_directories`).
 *
 * API Platform finds `src/Entity` of every registered bundle by itself; the
 * bundle's other resource directories (`src/Anonymous`, and
 * `src/Mcp/Server/Resource` with the knowledge MCP tools) need to be named.
 * They are not prepended to `api_platform.mapping.paths`: API Platform adds
 * the host application's default directories (`src/Entity`,
 * `src/ApiResource`, `config/api_platform`) only while that list is empty,
 * so a prepended path drops the resources of a host that relies on the
 * defaults. The parameter is what the mapping paths end up in, so appending
 * to it gives the same result for the bundle and leaves the host's own
 * configuration alone.
 *
 * Runs before API Platform's own passes that read the parameter
 * ({@see \ApiPlatform\Symfony\Bundle\DependencyInjection\Compiler\AttributeFilterPass},
 * priority 101); see {@see self::PRIORITY}.
 */
final readonly class ResourceClassDirectoriesPass implements CompilerPassInterface
{
    public const string PARAMETER = 'api_platform.resource_class_directories';

    /** Above every API Platform pass that reads {@see self::PARAMETER}. */
    public const int PRIORITY = 200;

    /**
     * @param list<string> $directories absolute paths of existing directories
     */
    public function __construct(private array $directories)
    {
    }

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::PARAMETER)) {
            return;
        }

        $directories = $container->getParameter(self::PARAMETER);
        if (!\is_array($directories)) {
            return;
        }

        foreach ($this->directories as $directory) {
            if (\in_array($directory, $directories, true)) {
                continue;
            }
            $directories[] = $directory;
            // As API Platform does for a mapping path: a new or changed
            // resource class in the directory rebuilds the container.
            $container->addResource(new DirectoryResource($directory, '/\.(xml|ya?ml|php)$/'));
        }

        $container->setParameter(self::PARAMETER, array_values($directories));
    }
}
