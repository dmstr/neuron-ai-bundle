<?php

// file generated with AI assistance: Claude Code - 2026-12-11 09:12:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Chat;

use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\ApiPlatformUtils\Service\UuidResolver;
use Dmstr\NeuronAiBundle\Agent\AgentConfiguration;
use Dmstr\NeuronAiBundle\Agent\Rule\RuleSet;
use Dmstr\NeuronAiBundle\Agent\Template\TemplateSet;
use Dmstr\NeuronAiBundle\Agent\TurnConfiguration;
use Dmstr\NeuronAiBundle\Agent\VersionTurnMapper;
use Dmstr\NeuronAiBundle\Chat\AgentRunner;
use Dmstr\NeuronAiBundle\Chat\AgentRunOptions;
use Dmstr\NeuronAiBundle\Chat\ChatService;
use Dmstr\NeuronAiBundle\Conversation\ContextChunk;
use Dmstr\NeuronAiBundle\Conversation\ContextInstructions;
use Dmstr\NeuronAiBundle\Conversation\ContextLimits;
use Dmstr\NeuronAiBundle\Conversation\ContextSourceInterface;
use Dmstr\NeuronAiBundle\Conversation\Gate\AnswerabilityCheck;
use Dmstr\NeuronAiBundle\Conversation\Gate\FollowUpGenerator;
use Dmstr\NeuronAiBundle\Conversation\Gate\InjectionGuard;
use Dmstr\NeuronAiBundle\Conversation\NoKnowledgeBaseContextSource;
use Dmstr\NeuronAiBundle\Conversation\ProviderSelection;
use Dmstr\NeuronAiBundle\Conversation\RetrievalQuery;
use Dmstr\NeuronAiBundle\Conversation\StructuredAnswerValidator;
use Dmstr\NeuronAiBundle\Conversation\TurnRunner;
use Dmstr\NeuronAiBundle\Embeddings\EmbeddingModelRegistry;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
use Dmstr\NeuronAiBundle\Mcp\McpConnectionResolver;
use Dmstr\NeuronAiBundle\Mcp\McpToolFactory;
use Dmstr\NeuronAiBundle\Provider\ModelAvailabilityCheck;
use Dmstr\NeuronAiBundle\Provider\ProviderModelResolver;
use Dmstr\NeuronAiBundle\Testing\FakeMcpTransportFactory;
use Dmstr\NeuronAiBundle\Testing\FakeModelLister;
use Dmstr\NeuronAiBundle\Testing\FakeProviderFactory;
use Dmstr\NeuronAiBundle\Testing\ProviderConnectionFixtures;
use Doctrine\ORM\EntityManagerInterface;
use NeuronAI\Chat\Messages\ContentBlocks\ContentBlockInterface;
use NeuronAI\Chat\Messages\ContentBlocks\TextContent;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\SystemMessage;
use NeuronAI\Testing\RequestRecord;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Kernel-free runs of {@see AgentRunner} with
 * {@see AgentRunOptions::$systemBlock} (the real {@see ChatService} on the
 * real turn runner with the bundle's FakeProviderFactory): the block
 * reaches the answer call verbatim as a system block of its own behind
 * exactly the blocks of the same run without it, also when the run has
 * retrieved context (the block survives {@see \Dmstr\NeuronAiBundle\Conversation\TurnRequest::withContext()}),
 * and it is in no message. The injection guard, the answerability check
 * and the follow-up questions receive only their own system prompt; a
 * pre-answer rule that answers calls no provider; a null or blank block
 * is the run without the option.
 */
final class AgentRunnerSystemBlockTest extends TestCase
{
    private const string INSTRUCTIONS = 'Du bist hilfreich.';

    private const string QUESTION = 'Welche Farbe?';

    private const string HOURS = 'Geöffnet von 9 bis 17 Uhr.';

    /** Structured context of the run, with surrounding whitespace that must arrive unchanged. */
    private const string BLOCK = "\n<run-context>\n{\"event\": \"issue_opened\", \"project\": \"acme/app\", \"id\": 42}\n</run-context>  ";

    private const string COLLECTION = '0199a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a5b';

    private FakeProviderFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new FakeProviderFactory(new EmbeddingModelRegistry([
            'nomic-embed-text' => ['provider' => 'ollama', 'dimension' => 768],
        ]));
    }

    public function testBlockIsASystemBlockOfItsOwnBehindTheInstructions(): void
    {
        $this->factory->queueAnswer('Blau');

        $result = $this->runner()->runConfigured(self::configuration(), self::ask(), new AgentRunOptions(systemBlock: self::BLOCK));

        self::assertSame('Blau', $result->answer);
        self::assertSame([self::INSTRUCTIONS, self::BLOCK], self::blocks($this->record(0)));
        self::assertSame([self::QUESTION], self::messages($this->record(0)));
    }

    public function testBlockReachesTheAnswerCallWithRetrievedContext(): void
    {
        $configuration = self::configuration(collections: [self::COLLECTION]);
        $this->factory->queueAnswer('Blau')->queueAnswer('Blau');

        $without = $this->runner(self::contextSource())->runConfigured($configuration, self::ask());
        $with = $this->runner(self::contextSource())->runConfigured($configuration, self::ask(), new AgentRunOptions(systemBlock: self::BLOCK));

        $instructions = self::INSTRUCTIONS."\n\n".ContextInstructions::LEGACY_INSTRUCTION."\n\n<context>\n[1] (https://example.org/manual)\nDie Spindel ist blau.\n</context>";
        self::assertSame([$instructions], self::blocks($this->record(0)));
        self::assertSame([$instructions, self::BLOCK], self::blocks($this->record(1)));
        self::assertSame($without->sources, $with->sources);
        self::assertCount(1, $with->sources);
        self::assertSame([self::QUESTION], self::messages($this->record(1)));
    }

    public function testBlockWithoutInstructionsFollowsNeuronsDefault(): void
    {
        $this->factory->queueAnswer('Blau')->queueAnswer('Blau');

        $this->runner()->runConfigured(self::configuration(instructions: ''), self::ask());
        $this->runner()->runConfigured(self::configuration(instructions: ''), self::ask(), new AgentRunOptions(systemBlock: self::BLOCK));

        $default = self::blocks($this->record(0));
        self::assertCount(1, $default);
        self::assertSame([...$default, self::BLOCK], self::blocks($this->record(1)));
    }

    public function testExecuteConfiguredCarriesTheBlockToo(): void
    {
        $this->factory->queueAnswer('Blau');

        $run = $this->runner()->executeConfigured(self::configuration(), self::ask(), new AgentRunOptions(rules: false, gates: false, systemBlock: self::BLOCK));

        self::assertSame('Blau', $run->chat['answer'] ?? null);
        self::assertSame([self::INSTRUCTIONS, self::BLOCK], self::blocks($this->record(0)));
    }

    public function testGatesReceiveOnlyTheirOwnSystemPrompt(): void
    {
        $configuration = self::configuration(collections: [self::COLLECTION], injectionGuard: true, answerabilityCheck: true, followUps: true);
        $provider = $this->factory->getChatProvider();
        $this->factory->queueAnswer('{"injection": false, "reason": "A plain question."}');
        $this->factory->queueAnswer('{"answerable": true, "reason": "The context names the colour."}');
        $this->factory->queueAnswer('Blau');
        $this->factory->queueAnswer('{"followUps": ["Welche Farbe hat der Motor?"]}');

        $result = $this->runner(self::contextSource())->runConfigured($configuration, self::ask(), new AgentRunOptions(systemBlock: self::BLOCK));

        self::assertSame('Blau', $result->answer);
        self::assertNull($result->gate);
        self::assertSame(['Welche Farbe hat der Motor?'], $result->followUps);
        $provider->assertCallCount(4);
        self::assertSame([InjectionGuard::SYSTEM_PROMPT], self::blocks($this->record(0)));
        self::assertSame([AnswerabilityCheck::SYSTEM_PROMPT], self::blocks($this->record(1)));
        self::assertSame(self::BLOCK, self::blocks($this->record(2))[1] ?? null);
        self::assertCount(2, self::blocks($this->record(2)));
        self::assertSame([FollowUpGenerator::SYSTEM_PROMPT], self::blocks($this->record(3)));
        foreach ([0, 1, 3] as $gate) {
            foreach (self::messages($this->record($gate)) as $message) {
                self::assertStringNotContainsString('issue_opened', $message);
            }
        }
    }

    public function testAnsweringRuleCallsNoProviderWithABlock(): void
    {
        $result = $this->runner()->runConfigured(self::configuration(rules: self::hoursRule()), [['role' => 'user', 'content' => 'Wann sind die Öffnungszeiten?']], new AgentRunOptions(systemBlock: self::BLOCK));

        self::assertSame(self::HOURS, $result->answer);
        self::assertSame('hours', $result->rule['name'] ?? null);
        $this->factory->getChatProvider()->assertNothingSent();
        self::assertSame([], $this->factory->getRequestedProviders());
    }

    /**
     * @return iterable<string, array{string|null}>
     */
    public static function noBlocks(): iterable
    {
        yield 'null' => [null];
        yield 'empty' => [''];
        yield 'blank' => [" \n\t "];
    }

    #[DataProvider('noBlocks')]
    public function testNullOrBlankBlockIsTheRunWithoutTheOption(?string $block): void
    {
        $this->factory->queueAnswer('Blau')->queueAnswer('Blau');

        $this->runner()->runConfigured(self::configuration(), self::ask());
        $this->runner()->runConfigured(self::configuration(), self::ask(), new AgentRunOptions(systemBlock: $block));

        self::assertSame([self::INSTRUCTIONS], self::blocks($this->record(0)));
        self::assertSame(self::blocks($this->record(0)), self::blocks($this->record(1)));
        self::assertSame(self::messages($this->record(0)), self::messages($this->record(1)));
    }

    public function testOptionIsTheLastNamedArgumentAndOffByDefault(): void
    {
        self::assertNull(new AgentRunOptions()->systemBlock);
        self::assertSame(self::BLOCK, new AgentRunOptions(toolGuard: null, systemBlock: self::BLOCK)->systemBlock);

        $parameters = new \ReflectionMethod(AgentRunOptions::class, '__construct')->getParameters();
        self::assertSame('systemBlock', $parameters[array_key_last($parameters)]->getName());
    }

    private function runner(?ContextSourceInterface $contextSource = null): AgentRunner
    {
        return new AgentRunner(new \ReflectionClass(VersionTurnMapper::class)->newInstanceWithoutConstructor(), $this->chatService($contextSource ?? new NoKnowledgeBaseContextSource()));
    }

    private function chatService(ContextSourceInterface $contextSource): ChatService
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $iriConverter = $this->createStub(IriConverterInterface::class);
        $uuidResolver = $this->createStub(UuidResolver::class);
        $uuidResolver->method('findByPartialUuid')->willReturn(null);

        return new ChatService(
            new TurnRunner($this->factory, new StructuredAnswerValidator()),
            $this->factory,
            new McpConnectionResolver($entityManager, $iriConverter, $uuidResolver),
            new McpToolFactory($entityManager, new FakeMcpTransportFactory()),
            $contextSource,
            new ProviderSelection(
                new ProviderModelResolver($iriConverter, $uuidResolver),
                new ModelAvailabilityCheck(new FakeModelLister()),
            ),
        );
    }

    /**
     * A context source that retrieves one chunk for any query, so the
     * stateless turn goes through the retrieval stage.
     */
    private static function contextSource(): ContextSourceInterface
    {
        return new class implements ContextSourceInterface {
            public function query(string $content, array $history): string
            {
                return RetrievalQuery::of($content, $history, 0);
            }

            public function defaultInstruction(): string
            {
                return ContextInstructions::LEGACY_INSTRUCTION;
            }

            public function loadCollections(iterable $collections): array
            {
                return [];
            }

            public function retrieve(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5, ?ContextLimits $limits = null): array
            {
                return [new ContextChunk('Die Spindel ist blau.', 0.9, sourceUrl: 'https://example.org/manual')];
            }

            public function pool(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5): array
            {
                return $this->retrieve($query, $collections, $depth, $hybrid, $hybridWeight);
            }
        };
    }

    private function record(int $index): RequestRecord
    {
        $records = array_values($this->factory->getChatProvider()->getRecorded());
        self::assertArrayHasKey($index, $records);
        self::assertInstanceOf(RequestRecord::class, $records[$index]);

        return $records[$index];
    }

    /**
     * The text blocks of the call's system prompt; fails on any other block.
     *
     * @return list<string>
     */
    private static function blocks(RequestRecord $record): array
    {
        self::assertInstanceOf(SystemMessage::class, $record->systemPrompt);

        return array_map(static function (ContentBlockInterface $block): string {
            self::assertSame(TextContent::class, $block::class);

            return $block->content;
        }, array_values($record->systemPrompt->getContentBlocks()));
    }

    /**
     * @return list<string>
     */
    private static function messages(RequestRecord $record): array
    {
        return array_map(static fn (Message $message): string => (string) $message->getContent(), array_values($record->messages));
    }

    private static function hoursRule(): RuleSet
    {
        return RuleSet::fromConfiguration(
            AgentConfiguration::fromArray(['rules' => [
                ['name' => 'hours', 'match' => ['type' => 'keywords', 'keywords' => ['öffnungszeiten']], 'outcome' => 'answer', 'template' => 'hours'],
            ]])->rules,
            new TemplateSet(['hours' => ['de' => self::HOURS]], 'de'),
            [],
        );
    }

    /**
     * @param list<string> $collections
     */
    private static function configuration(string $instructions = self::INSTRUCTIONS, array $collections = [], RuleSet $rules = new RuleSet(), bool $injectionGuard = false, bool $answerabilityCheck = false, bool $followUps = false): TurnConfiguration
    {
        $agent = new Agent()->setName('Support Bot')->setSlug('support');

        return new TurnConfiguration(
            version: new AgentVersion($agent, 1, Agent::candidateDefaults(), 'alice'),
            provider: 'anthropic',
            model: FakeProviderFactory::ANTHROPIC_MODEL,
            instructions: $instructions,
            responseSchema: null,
            collections: $collections,
            retrievalDepth: 4,
            tools: [],
            mcpConnections: [],
            terminalTools: [],
            maxToolCalls: null,
            maxUserTurns: null,
            modelOptions: null,
            language: 'de',
            rules: $rules,
            injectionGuard: $injectionGuard,
            answerabilityCheck: $answerabilityCheck,
            followUps: $followUps,
            connection: ProviderConnectionFixtures::anthropic(),
        );
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    private static function ask(): array
    {
        return [['role' => 'user', 'content' => self::QUESTION]];
    }
}
