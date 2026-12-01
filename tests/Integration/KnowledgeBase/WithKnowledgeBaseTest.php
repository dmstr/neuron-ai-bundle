<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\KnowledgeBase;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use Dmstr\NeuronAiBundle\Conversation\ContextRetriever;
use Dmstr\NeuronAiBundle\Conversation\ContextSourceInterface;
use Dmstr\NeuronAiBundle\Conversation\NoKnowledgeBaseContextSource;
use Dmstr\NeuronAiBundle\Doctrine\ExcludeStoreTableListener;
use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;
use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\Knowledge\CollectionLockGuard;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBasePlatformCheck;
use Dmstr\NeuronAiBundle\Knowledge\NoKnowledgeBaseResourceNameCollectionFactory;
use Dmstr\NeuronAiBundle\Reindex\CollectionReindexer;
use Dmstr\NeuronAiBundle\Retrieval\CollectionRetriever;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestKernel;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\RouterInterface;

/**
 * The test kernel with dmstr/neuron-pgvector-store installed (the default
 * variant): the knowledge base is registered as before, the Collection API
 * is a resource with its routes and OpenAPI paths, and the boot check of
 * the database platform passes on PostgreSQL and stops the boot on
 * another platform. No database is needed: nothing connects.
 */
final class WithKnowledgeBaseTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function knowledgeBaseServices(): iterable
    {
        foreach ([
            PgVectorStore::class,
            ExcludeStoreTableListener::class,
            CollectionRetriever::class,
            CollectionReindexer::class,
            CollectionLockGuard::class,
            DmstrNeuronAiBundle::PLATFORM_CHECK,
        ] as $id) {
            yield $id => [$id];
        }
    }

    #[DataProvider('knowledgeBaseServices')]
    public function testTheKnowledgeBaseIsRegistered(string $id): void
    {
        static::bootKernel();

        self::assertTrue(static::getContainer()->has($id), $id);
    }

    public function testTheTurnRuntimeRetrievesFromTheCollections(): void
    {
        static::bootKernel();
        $container = static::getContainer();

        // Not instantiated: the store connects to the database on creation.
        self::assertTrue($container->has(ContextRetriever::class));
        self::assertTrue($container->has(ContextSourceInterface::class));
        self::assertFalse($container->has(NoKnowledgeBaseContextSource::class));
        self::assertFalse($container->has(NoKnowledgeBaseResourceNameCollectionFactory::class));
        $availability = $container->get(KnowledgeBaseAvailability::class);
        self::assertInstanceOf(KnowledgeBaseAvailability::class, $availability);
        self::assertTrue($availability->isAvailable());
        self::assertInstanceOf(KnowledgeBasePlatformCheck::class, $container->get(DmstrNeuronAiBundle::PLATFORM_CHECK));
    }

    public function testTheCollectionApiExists(): void
    {
        static::bootKernel();
        $container = static::getContainer();
        $names = $container->get('api_platform.metadata.resource.name_collection_factory');
        self::assertInstanceOf(ResourceNameCollectionFactoryInterface::class, $names);
        $router = $container->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $factory = $container->get('api_platform.openapi.factory');
        self::assertInstanceOf(OpenApiFactoryInterface::class, $factory);

        self::assertContains(Collection::class, iterator_to_array($names->create(), false));
        $paths = array_keys($factory()->getPaths()->getPaths());
        foreach (['/api/admin/collections', '/api/admin/collections/{id}', '/api/admin/collections/{id}/reindex', '/api/admin/collections/{id}/reindex/cancel', '/api/admin/collections/{id}/lock', '/api/admin/collections/{id}/unlock'] as $path) {
            self::assertContains($path, $paths);
        }
        $router->getContext()->setMethod('POST');
        self::assertSame(Collection::OPERATION_REINDEX, $router->match('/api/admin/collections/0199aa00-0000-7000-8000-000000000001/reindex')['_route']);
    }

    public function testTheBootStopsOnAnotherDatabasePlatform(): void
    {
        $previous = $_ENV['DATABASE_URL'] ?? null;
        $_ENV['DATABASE_URL'] = 'mysql://app:app@127.0.0.1:3306/neuron_ai_test?serverVersion=8.0.32&charset=utf8mb4';

        try {
            static::bootKernel();
            self::fail('Expected the boot error.');
        } catch (\LogicException $e) {
            self::assertSame(KnowledgeBasePlatformCheck::message('Doctrine\DBAL\Platforms\MySQLPlatform'), $e->getMessage());
        } finally {
            if (null === $previous) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $previous;
            }
            static::ensureKernelShutdown();
        }
    }

    public function testWithoutTheKnowledgeBaseTheBootIgnoresThePlatform(): void
    {
        $previous = $_ENV['DATABASE_URL'] ?? null;
        $_ENV['DATABASE_URL'] = 'mysql://app:app@127.0.0.1:3306/neuron_ai_test?serverVersion=8.0.32&charset=utf8mb4';

        try {
            static::bootKernel(['environment' => TestKernel::ENV_NO_KNOWLEDGE_BASE]);
            self::assertFalse(static::getContainer()->has(DmstrNeuronAiBundle::PLATFORM_CHECK));
        } finally {
            if (null === $previous) {
                unset($_ENV['DATABASE_URL']);
            } else {
                $_ENV['DATABASE_URL'] = $previous;
            }
            static::ensureKernelShutdown();
        }
    }
}
