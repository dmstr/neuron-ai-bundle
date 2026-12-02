<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use Dmstr\ApiPlatformUtils\Service\UuidResolver;
use Dmstr\NeuronAiBundle\Agent\AgentConfigurationValidator;
use Dmstr\NeuronAiBundle\Agent\LimitResolver;
use Dmstr\NeuronAiBundle\Agent\VersionTurnMapper;
use Dmstr\NeuronAiBundle\Conversation\ConversationReferences;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use Dmstr\NeuronAiBundle\Mcp\McpConnectionResolver;
use Dmstr\NeuronAiBundle\Mcp\McpToolFactory;
use Dmstr\NeuronAiBundle\Provider\Connection\ProviderConnectionResolver;
use Dmstr\NeuronAiBundle\Provider\ModelAvailabilityCheck;
use Dmstr\NeuronAiBundle\Provider\ProviderModelResolver;
use Dmstr\NeuronAiBundle\Testing\FakeMcpTransportFactory;
use Dmstr\NeuronAiBundle\Testing\FakeModelLister;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Kernel-free checks of the entries that name collections when the
 * knowledge base is not installed; each answers 422 with
 * {@see KnowledgeBaseUnavailableException::MESSAGE} before a collection is
 * looked up:
 *  - {@see ConversationReferences::collectionIds()}: `POST /conversations`
 *    with `collections` and an anonymous release with `collections`;
 *  - {@see AgentConfigurationValidator::validateForPublish()}: the publish
 *    of a candidate and its preview (agent chat and evaluation start with
 *    `target`/`candidate`), violation at `candidate/collections/<i>`;
 *  - {@see VersionTurnMapper::map()}: every turn on a pinned version with
 *    collections (conversation turn and stream, replay, agent chat, the
 *    OpenAI-compatible chat, the evaluation's turns), before anything else
 *    of the version is resolved.
 * Without collections these entries are not affected.
 */
final class EntriesWithoutKnowledgeBaseTest extends TestCase
{
    private const string COLLECTION = '0199a1b2-0000-7000-8000-0000000000c1';

    private int $lookups = 0;

    public function testConversationReferencesRejectCollections(): void
    {
        $references = $this->references(false);

        try {
            $references->collectionIds(['docs']);
            self::fail('Expected a 422.');
        } catch (KnowledgeBaseUnavailableException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $e->getMessage());
        }
        self::assertSame(0, $this->lookups, 'no collection is looked up');
    }

    public function testConversationReferencesWithoutCollectionsPass(): void
    {
        self::assertSame([], $this->references(false)->collectionIds([]));
    }

    public function testConversationReferencesWithTheKnowledgeBaseLookUpCollections(): void
    {
        try {
            $this->references(true)->collectionIds(['docs']);
            self::fail('Expected the unknown collection.');
        } catch (KnowledgeBaseUnavailableException) {
            self::fail('The knowledge base is installed.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertSame('Unknown collection "docs".', $e->getMessage());
        }
        self::assertGreaterThan(0, $this->lookups);
    }

    public function testThePublishReportsTheCollectionsAtTheirPath(): void
    {
        $candidate = ['collections' => ['docs', self::COLLECTION]] + Agent::candidateDefaults();

        try {
            $this->validator()->validateForPublish($candidate);
            self::fail('Expected a 422.');
        } catch (ValidationException $e) {
            $messages = [];
            foreach ($e->getConstraintViolationList() as $violation) {
                $messages[$violation->getPropertyPath()] = (string) $violation->getMessage();
            }
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $messages['candidate/collections/0'] ?? null);
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $messages['candidate/collections/1'] ?? null);
        }
        self::assertSame(0, $this->lookups, 'no collection is looked up');
    }

    public function testATurnOnAPinnedVersionWithCollectionsIsRejected(): void
    {
        $agent = new Agent()->setName('Support Bot')->setSlug('support');
        // No model entry exists either: the knowledge base is checked first.
        $version = new AgentVersion($agent, 1, ['collections' => [self::COLLECTION]] + Agent::candidateDefaults(), 'alice');

        try {
            $this->mapper(false)->map($version);
            self::fail('Expected a 422.');
        } catch (KnowledgeBaseUnavailableException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $e->getMessage());
        }
    }

    public function testAPinnedVersionWithoutCollectionsIsNotRejectedForThem(): void
    {
        $agent = new Agent()->setName('Support Bot')->setSlug('support');
        $version = new AgentVersion($agent, 1, Agent::candidateDefaults(), 'alice');

        try {
            $this->mapper(false)->map($version);
            self::fail('Expected the stale model reference.');
        } catch (KnowledgeBaseUnavailableException) {
            self::fail('A version without collections needs no knowledge base.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertStringContainsString('model', $e->getMessage());
        }
    }

    private function references(bool $knowledgeBase): ConversationReferences
    {
        $entityManager = $this->entityManager();

        return new ConversationReferences($entityManager, $this->connectionResolver($entityManager), new KnowledgeBaseAvailability($knowledgeBase));
    }

    private function validator(): AgentConfigurationValidator
    {
        $entityManager = $this->entityManager();
        $connectionResolver = $this->connectionResolver($entityManager);

        return new AgentConfigurationValidator(
            new ProviderModelResolver($this->iriConverter(), $this->uuidResolver()),
            new ModelAvailabilityCheck(new FakeModelLister()),
            new ConversationReferences($entityManager, $connectionResolver, new KnowledgeBaseAvailability(false)),
            $connectionResolver,
            $entityManager,
        );
    }

    private function mapper(bool $knowledgeBase): VersionTurnMapper
    {
        $entityManager = $this->entityManager();

        return new VersionTurnMapper(
            new ProviderConnectionResolver($entityManager, $this->iriConverter(), $this->uuidResolver()),
            $entityManager,
            $this->connectionResolver($entityManager),
            new McpToolFactory($entityManager, new FakeMcpTransportFactory()),
            new LimitResolver(),
            null,
            new MockClock(),
            4,
            null,
            knowledgeBase: new KnowledgeBaseAvailability($knowledgeBase),
        );
    }

    private function connectionResolver(EntityManagerInterface $entityManager): McpConnectionResolver
    {
        return new McpConnectionResolver($entityManager, $this->iriConverter(), $this->uuidResolver());
    }

    private function iriConverter(): IriConverterInterface
    {
        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getResourceFromIri')->willThrowException(new ItemNotFoundException('Not found'));

        return $iriConverter;
    }

    private function uuidResolver(): UuidResolver
    {
        $uuidResolver = $this->createStub(UuidResolver::class);
        $uuidResolver->method('findByPartialUuid')->willReturn(null);

        return $uuidResolver;
    }

    /**
     * Knows no entity; counts the lookups of collections.
     */
    private function entityManager(): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $repository->method('find')->willReturn(null);
        $repository->method('findOneBy')->willReturn(null);
        $collections = $this->createStub(EntityRepository::class);
        $collections->method('findOneBy')->willReturnCallback(function (): ?object {
            ++$this->lookups;

            return null;
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturnCallback(
            static fn (string $class): EntityRepository => Collection::class === $class ? $collections : $repository,
        );
        $entityManager->method('find')->willReturnCallback(function (string $class): ?object {
            if (Collection::class === $class) {
                ++$this->lookups;
            }

            return null;
        });

        return $entityManager;
    }
}
