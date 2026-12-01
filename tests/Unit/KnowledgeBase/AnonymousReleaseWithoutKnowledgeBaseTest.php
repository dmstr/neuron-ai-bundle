<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use ApiPlatform\Metadata\Exception\ItemNotFoundException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\ApiPlatformUtils\Service\UuidResolver;
use Dmstr\NeuronAiBundle\Agent\AgentReferenceResolver;
use Dmstr\NeuronAiBundle\Agent\LimitResolver;
use Dmstr\NeuronAiBundle\Agent\VersionTurnMapper;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousAccessPolicy;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousAccessPolicyInterface;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousConversationCreator;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousCreationRateLimiter;
use Dmstr\NeuronAiBundle\Anonymous\CapabilityToken;
use Dmstr\NeuronAiBundle\Anonymous\ClientAddressHasher;
use Dmstr\NeuronAiBundle\Anonymous\SystemActor;
use Dmstr\NeuronAiBundle\Conversation\ConversationReferences;
use Dmstr\NeuronAiBundle\Conversation\ProviderSelection;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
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
use Psr\Log\AbstractLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

/**
 * The anonymous release (`AnonymousAccessPolicy`, `POST
 * /conversations/anonymous` with `anonymous.input.json`) without the
 * knowledge base: a release that names collections, or whose agent's
 * current version has collections, answers 422 `misconfigured (...)` with
 * the knowledge-base message, logged at error, and stores nothing (not the
 * 503 of a release that stopped resolving).
 */
final class AnonymousReleaseWithoutKnowledgeBaseTest extends TestCase
{
    private ?Agent $agent = null;

    private int $persisted = 0;

    /** @var list<string> */
    private array $errors = [];

    public function testReleasedCollectionsAnswer422(): void
    {
        $this->assertRefused($this->creator($this->policy(collections: ['docs'])), 'collections');
    }

    public function testAnAgentVersionWithCollectionsAnswers422(): void
    {
        $this->agent = new Agent()->setName('Support Bot')->setSlug('support');
        $this->agent->setCurrentVersion(new AgentVersion($this->agent, 1, ['collections' => ['0199a1b2-0000-7000-8000-0000000000c1']] + Agent::candidateDefaults(), 'alice'));

        $this->assertRefused($this->creator($this->policy(agent: 'support')), 'agent');
    }

    /**
     * Collects the error log lines of the creator (called by its logger).
     */
    public function recordError(string $message): void
    {
        $this->errors[] = $message;
    }

    private function assertRefused(AnonymousConversationCreator $creator, string $setting): void
    {
        try {
            $creator->create('2001:db8::7');
            self::fail('Expected a 422.');
        } catch (UnprocessableEntityHttpException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(\sprintf('Anonymous conversations are misconfigured (%s): %s', $setting, KnowledgeBaseUnavailableException::MESSAGE), $e->getMessage());
        }

        self::assertSame(0, $this->persisted, 'nothing is stored');
        self::assertSame(['The release of anonymous conversations is invalid ({setting}): {message}'], $this->errors);
    }

    /**
     * @param list<string> $collections
     */
    private function policy(array $collections = [], ?string $agent = null): AnonymousAccessPolicyInterface
    {
        $policy = new AnonymousAccessPolicy(
            collections: $collections,
            mcpConnections: [],
            model: null,
            retentionDays: 30,
            creationsPerAddressAndHour: 20,
            maxTurnsPerConversation: 10,
            maxTokensPerConversation: 100000,
            deletionDelayDays: 7,
            agent: $agent,
        );

        $stub = $this->createStub(AnonymousAccessPolicyInterface::class);
        $stub->method('current')->willReturn($policy);

        return $stub;
    }

    private function creator(AnonymousAccessPolicyInterface $policy): AnonymousConversationCreator
    {
        $entityManager = $this->entityManager();
        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getResourceFromIri')->willThrowException(new ItemNotFoundException('Not found'));
        $uuidResolver = $this->createStub(UuidResolver::class);
        $uuidResolver->method('findByPartialUuid')->willReturn(null);
        $connectionResolver = new McpConnectionResolver($entityManager, $iriConverter, $uuidResolver);
        $knowledgeBase = new KnowledgeBaseAvailability(false);

        $logger = new class($this) extends AbstractLogger {
            public function __construct(private readonly AnonymousReleaseWithoutKnowledgeBaseTest $test)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                if ('error' === $level) {
                    $this->test->recordError((string) $message);
                }
            }
        };

        return new AnonymousConversationCreator(
            $policy,
            new ClientAddressHasher('test-key'),
            new AnonymousCreationRateLimiter(new CacheStorage(new ArrayAdapter())),
            new CapabilityToken(),
            new ConversationReferences($entityManager, $connectionResolver, $knowledgeBase),
            new ProviderSelection(new ProviderModelResolver($iriConverter, $uuidResolver), new ModelAvailabilityCheck(new FakeModelLister())),
            new SystemActor(new TokenStorage()),
            $entityManager,
            4,
            $logger,
            agentResolver: new AgentReferenceResolver($entityManager),
            turnMapper: new VersionTurnMapper(
                new ProviderConnectionResolver($entityManager, $iriConverter, $uuidResolver),
                $entityManager,
                $connectionResolver,
                new McpToolFactory($entityManager, new FakeMcpTransportFactory()),
                new LimitResolver(),
                null,
                new MockClock(),
                4,
                null,
                knowledgeBase: $knowledgeBase,
            ),
        );
    }

    private function entityManager(): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturn([]);
        $repository->method('find')->willReturn(null);
        $repository->method('findOneBy')->willReturnCallback(fn (array $criteria): ?Agent => null !== $this->agent && $this->agent->getSlug() === ($criteria['slug'] ?? null) ? $this->agent : null);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('persist')->willReturnCallback(function (): void {
            ++$this->persisted;
        });

        return $entityManager;
    }
}
