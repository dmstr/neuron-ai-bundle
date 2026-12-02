<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:52:25 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use Dmstr\NeuronAiBundle\Anonymous\ConversationLimitException;
use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestKernel;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * How the bundle's resources reach API Platform in a compiled kernel: the
 * bundle sets no `api_platform.mapping.paths` (DmstrNeuronAiBundlePrependTest),
 * `src/Entity` is found through the registered bundle and `src/Anonymous`
 * through the bundle's compiler pass, so the resource classes of both are
 * resource names. No database.
 */
final class ResourceDirectoriesTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{0: string}>
     */
    public static function environments(): iterable
    {
        yield 'with knowledge base wiring' => [TestKernel::ENV_WITH_VOTER];
        yield 'without knowledge base' => [TestKernel::ENV_NO_KNOWLEDGE_BASE];
    }

    #[DataProvider('environments')]
    public function testEntityAndAnonymousDirectoriesAreResourceClassDirectories(string $environment): void
    {
        static::bootKernel(['environment' => $environment]);
        $container = static::getContainer();
        $src = (new DmstrNeuronAiBundle())->getPath().'/src';

        $directories = $container->getParameter('api_platform.resource_class_directories');
        self::assertIsArray($directories);
        $directories = array_map(realpath(...), $directories);

        self::assertContains(realpath($src.'/Entity'), $directories);
        self::assertContains(realpath($src.'/Anonymous'), $directories);
    }

    #[DataProvider('environments')]
    public function testResourceClassesOfBothDirectoriesAreResourceNames(string $environment): void
    {
        static::bootKernel(['environment' => $environment]);
        $factory = static::getContainer()->get('api_platform.metadata.resource.name_collection_factory');
        self::assertInstanceOf(ResourceNameCollectionFactoryInterface::class, $factory);

        $names = iterator_to_array($factory->create(), false);

        self::assertContains(Agent::class, $names);
        self::assertContains(Conversation::class, $names);
        self::assertContains(ConversationLimitException::class, $names);
    }
}
