<?php

// file generated with AI assistance: Claude Code - 2026-12-02 15:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation\Anonymous;

use Dmstr\NeuronAiBundle\Anonymous\AnonymousAccessPolicy;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousAccessPolicyInterface;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousCreationRateLimiter;
use Dmstr\NeuronAiBundle\Anonymous\ClientAddressHasher;
use Dmstr\NeuronAiBundle\Anonymous\ShareToken;
use Dmstr\NeuronAiBundle\Controller\PublicShareController;
use Dmstr\NeuronAiBundle\Conversation\MessageKind;
use Dmstr\NeuronAiBundle\Conversation\MessageStatus;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Message;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\Storage\CacheStorage;

/**
 * Share ids ({@see ShareToken}) and the read-only report of a public
 * conversation ({@see PublicShareController}).
 */
final class PublicShareTest extends TestCase
{
    private const string ID = '0193a5b2-7c4d-4e8f-9a1b-2c3d4e5f6a7b';

    private ShareToken $shares;

    private ?Conversation $conversation = null;

    /** @var list<Message> */
    private array $messages = [];

    protected function setUp(): void
    {
        $this->shares = new ShareToken('test-key');
    }

    public function testShareRoundTrips(): void
    {
        $share = $this->shares->create(self::ID);

        self::assertStringStartsWith('sh_'.self::ID.'.', $share);
        self::assertSame(self::ID, $this->shares->verify($share));
    }

    public function testTamperedOrForeignShareIsRejected(): void
    {
        $share = $this->shares->create(self::ID);
        $other = '0193a5b2-7c4d-4e8f-9a1b-2c3d4e5f6a7c';

        self::assertNull($this->shares->verify(str_replace(self::ID, $other, $share)));
        self::assertNull(new ShareToken('other-key')->verify($share));
        self::assertNull($this->shares->verify('sh_nonsense'));
        self::assertNull($this->shares->verify(''));
    }

    public function testReportReturnsLatestAnswerOnly(): void
    {
        $this->publicConversation();
        $this->answer(2, MessageKind::TEXT, 'First', null);
        $this->answer(4, MessageKind::SCHEMA, '{}', ['kind' => 'recommendation', 'product' => 'LX 151']);
        $this->answer(5, MessageKind::TOOL_CALL, null, null);

        $body = $this->report();

        self::assertSame('de', $body['language']);
        self::assertSame(['content' => '{}', 'structured' => ['kind' => 'recommendation', 'product' => 'LX 151']], $body['answer']);
    }

    public function testKindFilterPicksMatchingAnswer(): void
    {
        $this->publicConversation();
        $this->answer(2, MessageKind::SCHEMA, '{}', ['kind' => 'recommendation']);
        $this->answer(4, MessageKind::TEXT, 'Anything else?', null);

        self::assertSame(['kind' => 'recommendation'], $this->report('recommendation')['answer']['structured']);
    }

    public function testNoMatchingAnswerAnswers404(): void
    {
        $this->publicConversation();
        $this->answer(2, MessageKind::TEXT, 'Hi', null);

        $this->expectException(NotFoundHttpException::class);
        $this->report('recommendation');
    }

    public function testInvalidShareAnswers404(): void
    {
        $this->publicConversation();

        $this->expectException(NotFoundHttpException::class);
        $this->controller()->report(new Request(server: ['REMOTE_ADDR' => '203.0.113.9']), 'sh_'.self::ID.'.'.str_repeat('A', 43));
    }

    public function testConversationThatIsNotPublicAnswers404(): void
    {
        $this->publicConversation()->setOrigin(null);

        $this->expectException(NotFoundHttpException::class);
        $this->report();
    }

    public function testAgentNoLongerPublicAnswers404(): void
    {
        $this->publicConversation()->getAgentVersion()?->getAgent()->setPublicAccess(false);

        $this->expectException(NotFoundHttpException::class);
        $this->report();
    }

    public function testReadsCountOnTheCallLimit(): void
    {
        $this->publicConversation()->getAgentVersion()?->getAgent()->setPublicCallsPerAddressAndHour(1);
        $this->answer(2, MessageKind::TEXT, 'Hi', null);
        $controller = $this->controller();

        $this->report(controller: $controller);
        $this->expectException(TooManyRequestsHttpException::class);
        $this->report(controller: $controller);
    }

    private function publicConversation(): Conversation
    {
        $agent = new Agent()->setName('Support Bot')->setSlug('support')->setPublicAccess(true);
        $version = new AgentVersion($agent, 1, Agent::candidateDefaults(), 'alice');
        $agent->setCurrentVersion($version);

        return $this->conversation = new Conversation()
            ->setAgentVersion($version)
            ->setAnonymous(true)
            ->setOrigin(Conversation::ORIGIN_PUBLIC)
            ->setLanguage('de');
    }

    private function answer(int $sequence, string $kind, ?string $content, mixed $structured): void
    {
        $this->messages[] = new Message()
            ->setConversation($this->conversation ?? throw new \LogicException('No conversation.'))
            ->setSequence($sequence)
            ->setRole(Message::SPEAKER_ASSISTANT)
            ->setKind($kind)
            ->setStatus(MessageStatus::COMPLETE)
            ->setContent($content)
            ->setStructured($structured);
    }

    /**
     * @return array<string, mixed>
     */
    private function report(?string $kind = null, ?PublicShareController $controller = null): array
    {
        $id = (string) $this->conversation?->getId();
        $request = new Request(null === $kind ? [] : ['kind' => $kind], server: ['REMOTE_ADDR' => '203.0.113.9']);
        $response = ($controller ?? $this->controller())->report($request, $this->shares->create($id));

        return json_decode((string) $response->getContent(), true, 16, \JSON_THROW_ON_ERROR);
    }

    private function controller(): PublicShareController
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(function (): array {
            $messages = $this->messages;
            usort($messages, static fn (Message $a, Message $b): int => $b->getSequence() <=> $a->getSequence());

            return $messages;
        });

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);
        $entityManager->method('find')->willReturnCallback(
            fn (string $class, mixed $id): ?Conversation => null !== $this->conversation && (string) $id === (string) $this->conversation->getId() ? $this->conversation : null,
        );

        $policy = $this->createStub(AnonymousAccessPolicyInterface::class);
        $policy->method('current')->willReturn(new AnonymousAccessPolicy(
            collections: [],
            mcpConnections: [],
            model: null,
            retentionDays: 30,
            creationsPerAddressAndHour: 20,
            maxTurnsPerConversation: 10,
            maxTokensPerConversation: 100000,
            deletionDelayDays: 7,
            publicCallsPerAddressAndHour: 120,
        ));

        return new PublicShareController(
            $this->shares,
            $entityManager,
            new ClientAddressHasher('test-key'),
            $policy,
            new AnonymousCreationRateLimiter(new CacheStorage(new ArrayAdapter())),
        );
    }
}
