<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use Dmstr\NeuronAiBundle\Conversation\ContextInstructions;
use Dmstr\NeuronAiBundle\Conversation\ContextLimits;
use Dmstr\NeuronAiBundle\Conversation\NoKnowledgeBaseContextSource;
use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use NeuronAI\Chat\Messages\UserMessage;
use PHPUnit\Framework\TestCase;

/**
 * The context source of the turn runtime without the knowledge base. It is
 * what the conversation turn and stream (stored collections of a
 * conversation, `turn.input.json`), the stateless chat and the evaluation's
 * retrieval measurement load collections through: neutral without
 * collections, a 422 for every named collection, never an empty result
 * for them.
 */
final class NoKnowledgeBaseContextSourceTest extends TestCase
{
    public function testWithoutCollectionsItIsNeutral(): void
    {
        $source = new NoKnowledgeBaseContextSource('Use the context.', 1);
        $history = [new UserMessage('first question'), new UserMessage('second question')];

        self::assertSame([], $source->loadCollections([]));
        self::assertSame([], $source->retrieve('query', [], 4));
        self::assertSame([], $source->retrieve('query', [], 4, true, 0.3, new ContextLimits(2, 100, 0)));
        self::assertSame([], $source->pool('query', [], 4));
        self::assertSame('Use the context.', $source->defaultInstruction());
        self::assertStringContainsString('now', $source->query('now', $history));
        self::assertStringContainsString('second question', $source->query('now', $history));
        self::assertStringNotContainsString('first question', $source->query('now', $history));
    }

    public function testDefaultInstructionIsTheBundleDefault(): void
    {
        self::assertSame(ContextInstructions::DEFAULT_INSTRUCTION, new NoKnowledgeBaseContextSource()->defaultInstruction());
    }

    public function testLoadingStoredCollectionsIsRejected(): void
    {
        $this->expectException(KnowledgeBaseUnavailableException::class);
        $this->expectExceptionMessage(KnowledgeBaseUnavailableException::MESSAGE);

        new NoKnowledgeBaseContextSource()->loadCollections(['0199a1b2-0000-7000-8000-000000000001']);
    }

    public function testLoadingCollectionEntitiesIsRejected(): void
    {
        $this->expectException(KnowledgeBaseUnavailableException::class);

        new NoKnowledgeBaseContextSource()->loadCollections([new Collection()->setName('docs')]);
    }

    public function testRetrievingFromCollectionsIsRejected(): void
    {
        $this->expectException(KnowledgeBaseUnavailableException::class);

        new NoKnowledgeBaseContextSource()->retrieve('query', [new Collection()->setName('docs')], 4);
    }

    public function testThePoolOfCollectionsIsRejected(): void
    {
        $this->expectException(KnowledgeBaseUnavailableException::class);

        new NoKnowledgeBaseContextSource()->pool('query', [new Collection()->setName('docs')], 4);
    }
}
