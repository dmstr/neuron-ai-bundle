<?php

// file generated with AI assistance: Claude Code - 2026-12-11 09:12:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation;

use Dmstr\NeuronAiBundle\Agent\Template\TemplateSet;
use Dmstr\NeuronAiBundle\Conversation\ContextChunk;
use Dmstr\NeuronAiBundle\Conversation\TurnRequest;
use Dmstr\NeuronAiBundle\Conversation\TurnTexts;
use Dmstr\NeuronAiBundle\Conversation\UserTurnLimit;
use Dmstr\NeuronAiBundle\Entity\Refs\ProviderModel;
use Dmstr\NeuronAiBundle\Provider\ModelOptions;
use Dmstr\NeuronAiBundle\Testing\CallbackTool;
use Dmstr\NeuronAiBundle\Testing\FakeProviderFactory;
use Dmstr\NeuronAiBundle\Testing\ProviderConnectionFixtures;
use NeuronAI\Chat\Messages\UserMessage;
use PHPUnit\Framework\TestCase;

/**
 * {@see TurnRequest::withContext()} lists every constructor argument by
 * hand: it must replace the context and keep every other field. The
 * request under test sets every argument to a value other than its
 * default, so a new field the test does not set fails here before it can
 * be lost after the retrieval.
 */
final class TurnRequestTest extends TestCase
{
    public function testWithContextKeepsEveryOtherField(): void
    {
        $request = self::request();
        $context = [new ContextChunk('Retrieved', 0.8, sourceUrl: 'https://example.org/b')];

        $copy = $request->withContext($context);

        self::assertSame($context, $copy->context);
        $fields = get_object_vars($request);
        unset($fields['context']);
        foreach ($fields as $name => $value) {
            self::assertSame($value, $copy->{$name}, $name);
        }
    }

    public function testTheRequestUnderTestSetsEveryArgument(): void
    {
        $request = self::request();

        $constructor = new \ReflectionMethod(TurnRequest::class, '__construct');
        foreach ($constructor->getParameters() as $parameter) {
            if (!$parameter->isDefaultValueAvailable()) {
                continue;
            }
            self::assertNotEquals($parameter->getDefaultValue(), $request->{$parameter->getName()}, $parameter->getName().' keeps its default; set it in request()');
        }
    }

    private static function request(): TurnRequest
    {
        $connection = ProviderConnectionFixtures::anthropic();

        return new TurnRequest(
            provider: 'anthropic',
            model: FakeProviderFactory::ANTHROPIC_MODEL,
            content: 'Question',
            history: [new UserMessage('Earlier')],
            tools: [new CallbackTool('search', 'Test tool search', static fn (): string => 'Result')],
            context: [new ContextChunk('Chunk text', 0.9, sourceUrl: 'https://example.org/a')],
            instructions: 'Be brief.',
            responseSchema: ['type' => 'object'],
            maxToolCalls: 3,
            terminalTools: ['search'],
            userTurnLimit: new UserTurnLimit(2, 2),
            modelOptions: new ModelOptions(temperature: 0.2),
            texts: new TurnTexts(new TemplateSet(), 'en'),
            contextInstruction: 'Use the context.',
            connection: $connection,
            providerModel: new ProviderModel($connection, FakeProviderFactory::ANTHROPIC_MODEL),
            threadId: 'thread-1',
            systemBlock: "<run-context>\n{\"id\": 42}\n</run-context>",
        );
    }
}
