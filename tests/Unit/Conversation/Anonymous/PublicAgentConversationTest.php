<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:30:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation\Anonymous;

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
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Anonymous\ConversationCloser;
use Dmstr\NeuronAiBundle\Conversation\ConversationStatus;
use Dmstr\NeuronAiBundle\Conversation\TurnPersistence;
use Dmstr\NeuronAiBundle\Stream\StreamEventStore;
use Doctrine\DBAL\Connection;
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
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;

/**
 * Kernel-free checks of public agents
 * ({@see AnonymousConversationCreator::createForPublicAgent()} and the turn
 * gate {@see TurnPersistence::gate()}): an agent that is not public answers
 * 404 and stores nothing; starts and questions are limited per agent and
 * client address, with the agent's own limit over the policy's (429); a
 * public conversation offers MCP tools only when its agent opted in.
 */
final class PublicAgentConversationTest extends TestCase
{
    private const string ADDRESS = '2001:db8::7';

    private ?Agent $agent = null;

    private int $persisted = 0;

    private AnonymousCreationRateLimiter $limiter;

    protected function setUp(): void
    {
        $this->limiter = new AnonymousCreationRateLimiter(new CacheStorage(new ArrayAdapter()));
    }

    public function testUnknownAgentAnswers404(): void
    {
        $this->assertNotFound('nobody');
    }

    public function testAgentThatIsNotPublicAnswers404(): void
    {
        $this->agent = $this->publishedAgent();

        $this->assertNotFound('support');
    }

    public function testDisabledPublicAgentAnswers404(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true)->setEnabled(false);

        $this->assertNotFound('support');
    }

    public function testUnpublishedPublicAgentAnswers404(): void
    {
        $this->agent = new Agent()->setName('Support Bot')->setSlug('support')->setPublicAccess(true);

        $this->assertNotFound('support');
    }

    public function testStartsAreLimitedPerAgentAndAddressWithTheAgentLimit(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true)->setPublicCallsPerAddressAndHour(1);
        $this->limiter->consume($this->agent->getId().':'.new ClientAddressHasher('test-key')->hash(self::ADDRESS), 1);

        $this->expectException(TooManyRequestsHttpException::class);
        $this->creator($this->policy())->createForPublicAgent('support', self::ADDRESS);
    }

    public function testQuestionsAreLimitedPerAddressWithTheAgentLimit(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true)->setPublicCallsPerAddressAndHour(2);
        $callLimiter = new AnonymousCreationRateLimiter(new CacheStorage(new ArrayAdapter()), null, AnonymousCreationRateLimiter::PUBLIC_CALL_ID, 'Too many requests.');
        $persistence = $this->persistence($callLimiter);
        $conversation = $this->publicConversation();

        $persistence->gate($conversation, null);
        $persistence->gate($conversation, null);

        $this->expectException(TooManyRequestsHttpException::class);
        $this->expectExceptionMessage('Too many requests.');
        $persistence->gate($conversation, null);
    }

    public function testStartsAndQuestionsShareOneCallLimit(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true)->setPublicCallsPerAddressAndHour(2);
        $addressHash = new ClientAddressHasher('test-key')->hash(self::ADDRESS);
        // The start, counted by the creator under the same key.
        $this->limiter->consume($this->agent->getId().':'.$addressHash, 2);
        $conversation = $this->publicConversation()->setAddressHash($addressHash);
        $persistence = $this->persistence($this->limiter);

        $persistence->gate($conversation, null);

        $this->expectException(TooManyRequestsHttpException::class);
        $persistence->gate($conversation, null);
    }

    public function testAgentSwitchedOffRefusesFurtherQuestions(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true);
        $conversation = $this->publicConversation();
        $this->agent->setPublicAccess(false);

        $this->expectException(AccessDeniedHttpException::class);
        $this->persistence(null)->gate($conversation, null);
    }

    public function testPublicConversationOffersMcpToolsOnlyWithTheOptIn(): void
    {
        $this->agent = $this->publishedAgent()->setPublicAccess(true);
        $public = $this->publicConversation();
        $anonymous = $this->publicConversation()->setOrigin(null);

        self::assertFalse(TurnPersistence::offersMcpTools($public, true), 'public access alone releases no MCP tools');
        self::assertFalse(TurnPersistence::offersMcpTools($anonymous, true));

        $this->agent->setPublicMcpTools(true);

        self::assertTrue(TurnPersistence::offersMcpTools($public, true));
        self::assertFalse(TurnPersistence::offersMcpTools($anonymous, true), 'the opt-in is for public conversations only');
    }

    private function assertNotFound(string $slug): void
    {
        try {
            $this->creator($this->policy())->createForPublicAgent($slug, self::ADDRESS);
            self::fail('Expected a 404.');
        } catch (NotFoundHttpException $e) {
            self::assertSame(404, $e->getStatusCode());
        }

        self::assertSame(0, $this->persisted, 'nothing is stored');
    }

    private function publicConversation(): Conversation
    {
        \assert(null !== $this->agent);

        return new Conversation()
            ->setAnonymous(true)
            ->setOrigin(Conversation::ORIGIN_PUBLIC)
            ->setAddressHash('hash')
            ->setAgentVersion($this->agent->getCurrentVersion())
            ->setStatus(ConversationStatus::ACTIVE);
    }

    private function persistence(?AnonymousCreationRateLimiter $turnLimiter): TurnPersistence
    {
        $connection = $this->createStub(Connection::class);

        return new TurnPersistence(
            $this->entityManager(),
            $connection,
            new StreamEventStore($connection),
            new ConversationCloser(new MockClock()),
            new MockClock(),
            $this->policy(),
            publicCallRateLimiter: $turnLimiter,
        );
    }

    private function policy(): AnonymousAccessPolicyInterface
    {
        $policy = new AnonymousAccessPolicy(
            collections: [],
            mcpConnections: [],
            model: null,
            retentionDays: 30,
            creationsPerAddressAndHour: 20,
            maxTurnsPerConversation: 10,
            maxTokensPerConversation: 100000,
            deletionDelayDays: 7,
            publicCallsPerAddressAndHour: 120,
        );

        $stub = $this->createStub(AnonymousAccessPolicyInterface::class);
        $stub->method('current')->willReturn($policy);

        return $stub;
    }

    private function publishedAgent(): Agent
    {
        $agent = new Agent()->setName('Support Bot')->setSlug('support');
        $agent->setCurrentVersion(new AgentVersion($agent, 1, Agent::candidateDefaults(), 'alice'));

        return $agent;
    }

    private function creator(AnonymousAccessPolicyInterface $policy): AnonymousConversationCreator
    {
        $entityManager = $this->entityManager();
        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getResourceFromIri')->willThrowException(new ItemNotFoundException('Not found'));
        $uuidResolver = $this->createStub(UuidResolver::class);
        $uuidResolver->method('findByPartialUuid')->willReturn(null);
        $connectionResolver = new McpConnectionResolver($entityManager, $iriConverter, $uuidResolver);


        return new AnonymousConversationCreator(
            $policy,
            new ClientAddressHasher('test-key'),
            $this->limiter,
            new CapabilityToken(),
            new ConversationReferences($entityManager, $connectionResolver),
            new ProviderSelection(new ProviderModelResolver($iriConverter, $uuidResolver), new ModelAvailabilityCheck(new FakeModelLister())),
            new SystemActor(new TokenStorage()),
            $entityManager,
            4,
            null,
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
            ),
            publicCallRateLimiter: $this->limiter,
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
