<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:52:25 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\DependencyInjection;

use Dmstr\NeuronAiBundle\DependencyInjection\ResourceClassDirectoriesPass;
use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Resource\DirectoryResource;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * The pass that names the bundle's resource directories outside
 * `src/Entity`: it appends to `api_platform.resource_class_directories`,
 * keeps what API Platform collected (the host's directories included) and
 * is registered by the bundle ahead of API Platform's passes.
 */
final class ResourceClassDirectoriesPassTest extends TestCase
{
    public function testDirectoriesAreAppendedAndTheHostsStay(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(ResourceClassDirectoriesPass::PARAMETER, ['/host/src/Entity', '/host/src/ApiResource']);

        (new ResourceClassDirectoriesPass([__DIR__]))->process($container);

        self::assertSame(
            ['/host/src/Entity', '/host/src/ApiResource', __DIR__],
            $container->getParameter(ResourceClassDirectoriesPass::PARAMETER),
        );
    }

    public function testAKnownDirectoryIsNotAddedTwice(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(ResourceClassDirectoriesPass::PARAMETER, [__DIR__]);

        (new ResourceClassDirectoriesPass([__DIR__]))->process($container);

        self::assertSame([__DIR__], $container->getParameter(ResourceClassDirectoriesPass::PARAMETER));
    }

    public function testTheDirectoryIsWatched(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter(ResourceClassDirectoriesPass::PARAMETER, []);

        (new ResourceClassDirectoriesPass([__DIR__]))->process($container);

        $watched = array_filter(
            $container->getResources(),
            static fn (object $resource): bool => $resource instanceof DirectoryResource && __DIR__ === $resource->getResource(),
        );
        self::assertCount(1, $watched);
    }

    public function testWithoutApiPlatformNothingHappens(): void
    {
        $container = new ContainerBuilder();

        (new ResourceClassDirectoriesPass([__DIR__]))->process($container);

        self::assertFalse($container->hasParameter(ResourceClassDirectoriesPass::PARAMETER));
    }

    /**
     * The bundle registers the pass for `src/Anonymous` (the error resource
     * of the turn gate). Without dmstr/mcp-endpoint-bundle in the kernel the
     * directory of the knowledge MCP tools is not named
     * (KnowledgeToolsRegistrationTest covers the case with it).
     */
    public function testTheBundleRegistersThePassForItsAnonymousDirectory(): void
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.bundles', ['DmstrNeuronAiBundle' => DmstrNeuronAiBundle::class]);
        $container->setParameter(ResourceClassDirectoriesPass::PARAMETER, []);
        $bundle = new DmstrNeuronAiBundle();
        $bundle->build($container);

        $passes = array_values(array_filter(
            $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
            static fn (object $pass): bool => $pass instanceof ResourceClassDirectoriesPass,
        ));
        self::assertCount(1, $passes);
        $passes[0]->process($container);

        $directories = $container->getParameter(ResourceClassDirectoriesPass::PARAMETER);
        self::assertIsArray($directories);
        self::assertSame(
            [realpath($bundle->getPath().'/src/Anonymous')],
            array_map(realpath(...), $directories),
        );
    }
}
