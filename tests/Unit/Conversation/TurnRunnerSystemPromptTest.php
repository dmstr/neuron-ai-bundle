<?php

// file generated with AI assistance: Claude Code - 2026-12-10 23:42:42 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation;

use Dmstr\NeuronAiBundle\Conversation\ContextChunk;
use Dmstr\NeuronAiBundle\Conversation\ContextInstructions;
use Dmstr\NeuronAiBundle\Conversation\ForcedClose;
use Dmstr\NeuronAiBundle\Conversation\StructuredAnswerValidator;
use Dmstr\NeuronAiBundle\Conversation\TurnRequest;
use Dmstr\NeuronAiBundle\Conversation\TurnResult;
use Dmstr\NeuronAiBundle\Conversation\TurnRunner;
use Dmstr\NeuronAiBundle\Embeddings\EmbeddingModelRegistry;
use Dmstr\NeuronAiBundle\Testing\CallbackTool;
use Dmstr\NeuronAiBundle\Testing\FakeProviderFactory;
use Dmstr\NeuronAiBundle\Testing\ProviderConnectionFixtures;
use Dmstr\NeuronAiBundle\Testing\RecordingStreamSink;
use Dmstr\NeuronAiBundle\Testing\ToolChoiceRequestRecord;
use NeuronAI\Chat\Messages\ContentBlocks\ContentBlockInterface;
use NeuronAI\Chat\Messages\ContentBlocks\TextContent;
use NeuronAI\Chat\Messages\SystemMessage;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Tools\Toolkits\AbstractToolkit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins the system prompt the provider receives from {@see TurnRunner}:
 * its content blocks (type, text, cache flag) for every combination of
 * caller instructions, retrieved context and response schema, without
 * any of them (the agent's default instructions), with a forced close of
 * the fallback mode and with toolkit guidelines, in run() and stream(),
 * plus the instructions the result reports. A request with a system block
 * gets it verbatim as a block of its own behind exactly the blocks of the
 * same request without one (neuron-ai's default instructions included) and
 * in front of the blocks added during the run; a null or blank block is no
 * block; the block is in no message and not in the reported instructions.
 */
final class TurnRunnerSystemPromptTest extends TestCase
{
    /** neuron-ai's default instructions of an agent that got none. */
    private const string NEURON_DEFAULT = 'Your are a helpful and friendly AI agent built with Neuron AI - the first agentic framework for the PHP ecosystem.';

    public const string GUIDELINES = 'Use the kit tool only when asked.';

    private const array SCHEMA = ['type' => 'object', 'properties' => ['a' => ['type' => 'string']]];

    /** A system block with surrounding whitespace and markup, which must arrive unchanged. */
    private const string BLOCK = "  <run-context>\n{\"event\": \"issue_opened\", \"id\": 42}\n</run-context>\n";

    private FakeProviderFactory $factory;

    protected function setUp(): void
    {
        $this->factory = new FakeProviderFactory(new EmbeddingModelRegistry([
            'nomic-embed-text' => ['provider' => 'ollama', 'dimension' => 768],
        ]));
    }

    public function testWithoutAnyPartTheAgentKeepsNeuronsDefaultInstructions(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->run($this->request());

        self::assertFalse($result->isFailed());
        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT], $this->promptBlocks(0));
    }

    public function testBlankCallerInstructionsCountAsNone(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(instructions: " \n "));

        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT], $this->promptBlocks(0));
    }

    public function testCallerInstructionsAreTrimmedIntoOneBlock(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(instructions: "  Be brief.\n"));

        self::assertSame('Be brief.', $result->instructions);
        self::assertSame(['Be brief.'], $this->promptBlocks(0));
    }

    public function testAllThreePartsAreJoinedInOneBlock(): void
    {
        $this->factory->queueAnswer('{"a":"x"}');
        $context = [new ContextChunk('Chunk text', 0.9, sourceUrl: 'https://example.org/a')];

        $result = $this->runner()->run($this->request(instructions: 'Be brief.', context: $context, responseSchema: self::SCHEMA));

        $expected = 'Be brief.'
            ."\n\n".ContextInstructions::LEGACY_INSTRUCTION."\n\n<context>\n[1] (https://example.org/a)\nChunk text\n</context>"
            ."\n\n".(new StructuredAnswerValidator())->instructionsFor(self::SCHEMA);
        self::assertFalse($result->isFailed());
        self::assertSame($expected, $result->instructions);
        self::assertSame([$expected], $this->promptBlocks(0));
    }

    public function testResponseSchemaAloneIsTheOnlyBlock(): void
    {
        $this->factory->queueAnswer('{"a":"x"}');

        $result = $this->runner()->run($this->request(responseSchema: self::SCHEMA));

        $expected = (new StructuredAnswerValidator())->instructionsFor(self::SCHEMA);
        self::assertSame($expected, $result->instructions);
        self::assertSame([$expected], $this->promptBlocks(0));
    }

    public function testForcedCloseAppendsItsInstructionAsASecondBlock(): void
    {
        $this->factory->queueToolCall('search', ['query' => 'a'])->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(instructions: 'Be brief.', tools: [self::tool('search')], maxToolCalls: 1, provider: 'ollama'));

        self::assertSame(ForcedClose::MODE_FALLBACK, $result->forcedMode);
        self::assertSame('Be brief.', $result->instructions);
        self::assertSame(['Be brief.'], $this->promptBlocks(0));
        self::assertSame(['Be brief.', ForcedClose::INSTRUCTION], $this->promptBlocks(1));
    }

    public function testForcedCloseWithoutInstructionsFollowsNeuronsDefault(): void
    {
        $this->factory->queueToolCall('search', ['query' => 'a'])->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(tools: [self::tool('search')], maxToolCalls: 1, provider: 'ollama'));

        self::assertSame(ForcedClose::MODE_FALLBACK, $result->forcedMode);
        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT], $this->promptBlocks(0));
        self::assertSame([self::NEURON_DEFAULT, ForcedClose::INSTRUCTION], $this->promptBlocks(1));
    }

    public function testToolkitGuidelinesFollowTheInstructionsAsASecondBlock(): void
    {
        $this->factory->queueAnswer('Answer');

        $this->runner()->run($this->request(instructions: 'Be brief.', tools: [self::toolkit()]));

        self::assertSame(['Be brief.', self::guidelinesBlock()], $this->promptBlocks(0));
    }

    public function testToolkitGuidelinesWithoutInstructionsFollowNeuronsDefault(): void
    {
        $this->factory->queueAnswer('Answer');

        $this->runner()->run($this->request(tools: [self::toolkit()]));

        self::assertSame([self::NEURON_DEFAULT, self::guidelinesBlock()], $this->promptBlocks(0));
    }

    public function testStreamSendsTheSameSystemPrompt(): void
    {
        $this->factory->queueAnswer('{"a":"x"}');

        $result = $this->runner()->stream($this->request(instructions: 'Be brief.', responseSchema: self::SCHEMA), new RecordingStreamSink(), messageId: 'msg-final');

        $expected = "Be brief.\n\n".(new StructuredAnswerValidator())->instructionsFor(self::SCHEMA);
        self::assertFalse($result->isFailed());
        self::assertSame($expected, $result->instructions);
        self::assertSame([$expected], $this->promptBlocks(0));
    }

    public function testStreamWithoutAnyPartKeepsNeuronsDefault(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->stream($this->request(), new RecordingStreamSink(), messageId: 'msg-final');

        self::assertInstanceOf(TurnResult::class, $result);
        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT], $this->promptBlocks(0));
    }

    public function testSystemBlockFollowsTheInstructionsAsABlockOfItsOwn(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(instructions: 'Be brief.', systemBlock: self::BLOCK));

        self::assertFalse($result->isFailed());
        self::assertSame('Be brief.', $result->instructions);
        self::assertSame(['Be brief.', self::BLOCK], $this->promptBlocks(0));
    }

    public function testSystemBlockFollowsAllThreePartsUnchanged(): void
    {
        $context = [new ContextChunk('Chunk text', 0.9, sourceUrl: 'https://example.org/a')];
        $this->factory->queueAnswer('{"a":"x"}')->queueAnswer('{"a":"x"}');

        $without = $this->runner()->run($this->request(instructions: 'Be brief.', context: $context, responseSchema: self::SCHEMA));
        $with = $this->runner()->run($this->request(instructions: 'Be brief.', context: $context, responseSchema: self::SCHEMA, systemBlock: self::BLOCK));

        self::assertFalse($with->isFailed());
        self::assertSame($without->instructions, $with->instructions);
        self::assertSame([...$this->promptBlocks(0), self::BLOCK], $this->promptBlocks(1));
        self::assertCount(2, $this->promptBlocks(1));
    }

    public function testSystemBlockFollowsTheResponseSchemaInstruction(): void
    {
        $this->factory->queueAnswer('{"a":"x"}');

        $result = $this->runner()->run($this->request(responseSchema: self::SCHEMA, systemBlock: self::BLOCK));

        $expected = (new StructuredAnswerValidator())->instructionsFor(self::SCHEMA);
        self::assertSame($expected, $result->instructions);
        self::assertSame([$expected, self::BLOCK], $this->promptBlocks(0));
    }

    public function testSystemBlockWithoutAnyPartFollowsNeuronsDefault(): void
    {
        $this->factory->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(systemBlock: self::BLOCK));

        self::assertFalse($result->isFailed());
        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT, self::BLOCK], $this->promptBlocks(0));
    }

    public function testForcedCloseFollowsTheSystemBlock(): void
    {
        $this->factory->queueToolCall('search', ['query' => 'a'])->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(instructions: 'Be brief.', tools: [self::tool('search')], maxToolCalls: 1, provider: 'ollama', systemBlock: self::BLOCK));

        self::assertSame(ForcedClose::MODE_FALLBACK, $result->forcedMode);
        self::assertSame('Be brief.', $result->instructions);
        self::assertSame(['Be brief.', self::BLOCK], $this->promptBlocks(0));
        self::assertSame(['Be brief.', self::BLOCK, ForcedClose::INSTRUCTION], $this->promptBlocks(1));
    }

    public function testForcedCloseWithoutInstructionsFollowsNeuronsDefaultAndTheSystemBlock(): void
    {
        $this->factory->queueToolCall('search', ['query' => 'a'])->queueAnswer('Answer');

        $result = $this->runner()->run($this->request(tools: [self::tool('search')], maxToolCalls: 1, provider: 'ollama', systemBlock: self::BLOCK));

        self::assertSame(ForcedClose::MODE_FALLBACK, $result->forcedMode);
        self::assertSame('', $result->instructions);
        self::assertSame([self::NEURON_DEFAULT, self::BLOCK], $this->promptBlocks(0));
        self::assertSame([self::NEURON_DEFAULT, self::BLOCK, ForcedClose::INSTRUCTION], $this->promptBlocks(1));
    }

    public function testToolkitGuidelinesFollowTheSystemBlock(): void
    {
        $this->factory->queueAnswer('Answer')->queueAnswer('Answer');

        $this->runner()->run($this->request(instructions: 'Be brief.', tools: [self::toolkit()], systemBlock: self::BLOCK));
        $this->runner()->run($this->request(tools: [self::toolkit()], systemBlock: self::BLOCK));

        self::assertSame(['Be brief.', self::BLOCK, self::guidelinesBlock()], $this->promptBlocks(0));
        self::assertSame([self::NEURON_DEFAULT, self::BLOCK, self::guidelinesBlock()], $this->promptBlocks(1));
    }

    public function testSystemBlockIsInNoMessage(): void
    {
        $this->factory->queueAnswer('Answer');

        $this->runner()->run($this->request(instructions: 'Be brief.', systemBlock: self::BLOCK));

        $record = array_values($this->factory->getChatProvider()->getRecorded())[0];
        self::assertInstanceOf(ToolChoiceRequestRecord::class, $record);
        self::assertSame(['Question'], array_map(static fn (Message $message): string => (string) $message->getContent(), array_values($record->messages)));
    }

    /**
     * @return iterable<string, array{string|null, string|null}>
     */
    public static function noBlocks(): iterable
    {
        foreach (['null' => null, 'empty' => '', 'blank' => " \n\t "] as $name => $block) {
            yield $name.' with instructions' => [$block, 'Be brief.'];
            yield $name.' without any part' => [$block, null];
        }
    }

    #[DataProvider('noBlocks')]
    public function testNullOrBlankSystemBlockIsNoBlock(?string $block, ?string $instructions): void
    {
        $this->factory->queueAnswer('Answer')->queueAnswer('Answer');

        $without = $this->runner()->run($this->request(instructions: $instructions));
        $with = $this->runner()->run($this->request(instructions: $instructions, systemBlock: $block));

        self::assertSame($without->instructions, $with->instructions);
        self::assertSame($this->promptBlocks(0), $this->promptBlocks(1));
        self::assertSame([$instructions ?? self::NEURON_DEFAULT], $this->promptBlocks(1));
    }

    private function runner(): TurnRunner
    {
        return new TurnRunner($this->factory, new StructuredAnswerValidator());
    }

    /**
     * @param list<mixed>               $tools
     * @param list<ContextChunk>        $context
     * @param array<string, mixed>|null $responseSchema
     */
    private function request(?string $instructions = null, array $tools = [], array $context = [], ?array $responseSchema = null, ?int $maxToolCalls = null, string $provider = 'anthropic', ?string $systemBlock = null): TurnRequest
    {
        return new TurnRequest(
            provider: $provider,
            connection: 'ollama' === $provider ? ProviderConnectionFixtures::ollama() : ProviderConnectionFixtures::anthropic(),
            model: 'ollama' === $provider ? FakeProviderFactory::OLLAMA_MODEL : FakeProviderFactory::ANTHROPIC_MODEL,
            content: 'Question',
            tools: $tools,
            context: $context,
            instructions: $instructions,
            responseSchema: $responseSchema,
            maxToolCalls: $maxToolCalls,
            systemBlock: $systemBlock,
        );
    }

    /**
     * The text blocks of the system prompt of the provider call at $index;
     * fails on a block that is not plain, uncached text.
     *
     * @return list<string>
     */
    private function promptBlocks(int $index): array
    {
        $records = array_values($this->factory->getChatProvider()->getRecorded());
        self::assertContainsOnlyInstancesOf(ToolChoiceRequestRecord::class, $records);
        self::assertArrayHasKey($index, $records);
        $prompt = $records[$index]->systemPrompt;
        self::assertInstanceOf(SystemMessage::class, $prompt);

        return array_map(static function (ContentBlockInterface $block): string {
            self::assertSame(TextContent::class, $block::class);
            self::assertFalse($block->isCached());

            return $block->content;
        }, $prompt->getContentBlocks());
    }

    private static function tool(string $name): CallbackTool
    {
        return new CallbackTool($name, 'Test tool '.$name, static fn (): string => 'Result '.$name);
    }

    private static function toolkit(): AbstractToolkit
    {
        return new class extends AbstractToolkit {
            public function guidelines(): string
            {
                return TurnRunnerSystemPromptTest::GUIDELINES;
            }

            public function provide(): array
            {
                return [new CallbackTool('kit_tool', 'Test tool kit_tool', static fn (): string => 'Result')];
            }
        };
    }

    private static function guidelinesBlock(): string
    {
        return '<TOOLS-GUIDELINES>'.\PHP_EOL.'# kit_tool'.\PHP_EOL.self::GUIDELINES.\PHP_EOL.'</TOOLS-GUIDELINES>';
    }
}
