<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\KnowledgeBase;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\ResourceClassResolverInterface;
use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use Dmstr\NeuronAiBundle\Command\EmbeddingIndexSyncCommand;
use Dmstr\NeuronAiBundle\Conversation\ContextRetriever;
use Dmstr\NeuronAiBundle\Conversation\ContextSourceInterface;
use Dmstr\NeuronAiBundle\Conversation\NoKnowledgeBaseContextSource;
use Dmstr\NeuronAiBundle\Conversation\ConversationReferences;
use Dmstr\NeuronAiBundle\Doctrine\CollectionEmbeddingListener;
use Dmstr\NeuronAiBundle\Doctrine\CollectionLockListener;
use Dmstr\NeuronAiBundle\Doctrine\ExcludeStoreTableListener;
use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;
use Dmstr\NeuronAiBundle\Embeddings\EmbeddingIndexManager;
use Dmstr\NeuronAiBundle\Embeddings\EmbeddingModelRegistry;
use Dmstr\NeuronAiBundle\Embeddings\EmbeddingsProviderLocator;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\JobProcessor\CollectionReindexJobProcessor;
use Dmstr\NeuronAiBundle\Knowledge\CollectionLockGuard;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use Dmstr\NeuronAiBundle\Reindex\CollectionReindexer;
use Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface;
use Dmstr\NeuronAiBundle\Retrieval\CollectionReferenceResolver;
use Dmstr\NeuronAiBundle\Retrieval\CollectionRetriever;
use Dmstr\NeuronAiBundle\Retrieval\KnowledgeSearch;
use Dmstr\NeuronAiBundle\State\CollectionDeleteProcessor;
use Dmstr\NeuronAiBundle\State\CollectionReindexProcessor;
use Dmstr\NeuronAiBundle\Tests\Kernel\NoKnowledgeBaseNeuronAiBundle;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestKernel;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Routing\RouterInterface;

/**
 * The test kernel as without dmstr/neuron-pgvector-store
 * ({@see TestKernel::ENV_NO_KNOWLEDGE_BASE}, the bundle subclass
 * {@see NoKnowledgeBaseNeuronAiBundle} overrides the one detection): the
 * container compiles and passes the lint without a host alias of
 * {@see ReindexSourceInterface}, nothing of the knowledge base is
 * registered, the Collection API has no route, no OpenAPI path and is no
 * API resource, the entity stays ORM-mapped, and the turn runtime gets the
 * context source that rejects named collections. No database is needed.
 */
final class WithoutKnowledgeBaseTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    protected function setUp(): void
    {
        static::bootKernel(['environment' => TestKernel::ENV_NO_KNOWLEDGE_BASE]);
    }

    public function testTheContainerCompilesWithoutAReindexSource(): void
    {
        $application = new Application(static::$kernel ?? self::fail('No kernel.'));
        $application->setAutoExit(false);
        $output = new BufferedOutput();
        $exitCode = $application->run(new ArrayInput(['command' => 'lint:container']), $output);

        self::assertSame(0, $exitCode, $output->fetch());
        self::assertFalse(static::getContainer()->has(ReindexSourceInterface::class));
        self::assertInstanceOf(NoKnowledgeBaseNeuronAiBundle::class, static::$kernel->getBundle('DmstrNeuronAiBundle'));
    }

    /**
     * @return iterable<string, array{0: string}>
     */
    public static function knowledgeBaseServices(): iterable
    {
        foreach ([
            PgVectorStore::class,
            'dmstr_neuron_ai.pdo',
            ExcludeStoreTableListener::class,
            EmbeddingsProviderLocator::class,
            EmbeddingIndexManager::class,
            EmbeddingIndexSyncCommand::class,
            CollectionEmbeddingListener::class,
            CollectionRetriever::class,
            ContextRetriever::class,
            CollectionReferenceResolver::class,
            KnowledgeSearch::class,
            CollectionReindexer::class,
            CollectionReindexProcessor::class,
            CollectionReindexJobProcessor::class,
            CollectionLockGuard::class,
            CollectionLockListener::class,
            CollectionDeleteProcessor::class,
            DmstrNeuronAiBundle::PLATFORM_CHECK,
        ] as $id) {
            yield $id => [$id];
        }
    }

    #[DataProvider('knowledgeBaseServices')]
    public function testNothingOfTheKnowledgeBaseIsRegistered(string $id): void
    {
        self::assertFalse(static::getContainer()->has($id), $id);
    }

    public function testTheTurnRuntimeRejectsCollections(): void
    {
        $container = static::getContainer();
        $source = $container->get(ContextSourceInterface::class);

        self::assertInstanceOf(NoKnowledgeBaseContextSource::class, $source);
        self::assertSame($container->getParameter('dmstr_neuron_ai.turn.context_instruction'), $source->defaultInstruction());
        self::assertSame([], $source->loadCollections([]));

        $availability = $container->get(KnowledgeBaseAvailability::class);
        self::assertInstanceOf(KnowledgeBaseAvailability::class, $availability);
        self::assertFalse($availability->isAvailable());

        $references = $container->get(ConversationReferences::class);
        self::assertInstanceOf(ConversationReferences::class, $references);
        $this->expectException(KnowledgeBaseUnavailableException::class);
        $references->collectionIds(['docs']);
    }

    public function testTheTurnRuntimeAndProviderServicesStay(): void
    {
        $container = static::getContainer();

        self::assertTrue($container->has(EmbeddingModelRegistry::class));
        self::assertTrue($container->has(\Dmstr\NeuronAiBundle\Chat\ChatService::class));
        self::assertTrue($container->has(\Dmstr\NeuronAiBundle\Conversation\ConversationTurnService::class));
        self::assertTrue($container->has(\Dmstr\NeuronAiBundle\Evaluation\BatchRunner::class));
    }

    public function testNoCollectionRouteExists(): void
    {
        $router = static::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        $collectionRoutes = [];
        foreach ($router->getRouteCollection() as $name => $route) {
            if (str_contains($route->getPath(), '/collections')) {
                $collectionRoutes[] = $name.' '.$route->getPath();
            }
        }

        self::assertSame([], $collectionRoutes);
        // Routes of the turn runtime are still there.
        self::assertNotNull($router->getRouteCollection()->get('conversation_anonymous'));
    }

    public function testCollectionIsNoApiResource(): void
    {
        $container = static::getContainer();
        $names = $container->get('api_platform.metadata.resource.name_collection_factory');
        self::assertInstanceOf(ResourceNameCollectionFactoryInterface::class, $names);
        $resolver = $container->get('api_platform.resource_class_resolver');
        self::assertInstanceOf(ResourceClassResolverInterface::class, $resolver);

        $classes = iterator_to_array($names->create(), false);
        self::assertNotContains(Collection::class, $classes);
        self::assertContains(Agent::class, $classes);
        self::assertFalse($resolver->isResourceClass(Collection::class));
    }

    public function testTheOpenApiDocumentHasNoCollectionPath(): void
    {
        $factory = static::getContainer()->get('api_platform.openapi.factory');
        self::assertInstanceOf(OpenApiFactoryInterface::class, $factory);

        $paths = array_keys($factory()->getPaths()->getPaths());

        self::assertSame([], array_values(array_filter($paths, static fn (string $path): bool => str_contains($path, '/collections'))));
        self::assertContains('/api/conversations/anonymous', $paths);
    }

    public function testTheCollectionEntityStaysMapped(): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        self::assertSame('neuron_collection', $entityManager->getClassMetadata(Collection::class)->getTableName());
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

// - revised 2026-12-01 (platform test from WithKnowledgeBaseTest)
