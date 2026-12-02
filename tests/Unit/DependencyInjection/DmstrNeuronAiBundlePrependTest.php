<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:52:25 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\DependencyInjection;

use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;

/**
 * What the bundle prepends to the configuration of other extensions: its
 * Doctrine mapping, its migrations path and framework settings, and nothing
 * for API Platform. Runs the extension's prepend step on a bare
 * ContainerBuilder; no kernel, no database.
 */
final class DmstrNeuronAiBundlePrependTest extends TestCase
{
    /**
     * API Platform adds the host application's default resource directories
     * (`src/Entity`, `src/ApiResource`, `config/api_platform`) only while
     * `api_platform.mapping.paths` is empty. A path prepended by the bundle
     * makes the list non-empty, and a host that relies on the defaults loses
     * all of its own resources (every route answers 404). The bundle's
     * resource directories reach API Platform without a mapping path
     * (ResourceClassDirectoriesPassTest, ResourceDirectoriesTest).
     */
    public function testNoApiPlatformConfigurationIsPrepended(): void
    {
        self::assertSame([], self::prepend()->getExtensionConfig('api_platform'));
    }

    public function testDoctrineMappingAndMigrationsPathArePrepended(): void
    {
        $container = self::prepend();
        $entityDir = (new DmstrNeuronAiBundle())->getPath().'/src/Entity';

        $doctrine = $container->getExtensionConfig('doctrine');
        self::assertCount(1, $doctrine);
        $mapping = $doctrine[0]['orm']['mappings']['DmstrNeuronAi'] ?? null;
        self::assertIsArray($mapping);
        self::assertSame(realpath($entityDir), realpath($mapping['dir']));
        self::assertSame('Dmstr\\NeuronAiBundle\\Entity', $mapping['prefix']);

        $migrations = $container->getExtensionConfig('doctrine_migrations');
        self::assertCount(1, $migrations);
        self::assertArrayHasKey('Dmstr\\NeuronAiBundle\\Migrations', $migrations[0]['migrations_paths']);
    }

    private static function prepend(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new DmstrNeuronAiBundle())->getContainerExtension();
        self::assertInstanceOf(PrependExtensionInterface::class, $extension);
        $extension->prepend($container);

        return $container;
    }
}
