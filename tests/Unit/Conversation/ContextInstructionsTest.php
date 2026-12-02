<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:24:10 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation;

use Dmstr\NeuronAiBundle\Conversation\ContextChunk;
use Dmstr\NeuronAiBundle\Conversation\ContextInstructions;
use Dmstr\NeuronAiBundle\Conversation\ContextRetriever;
use Dmstr\NeuronAiBundle\Conversation\ContextSourceInterface;
use Dmstr\NeuronAiBundle\Entity\KeywordLanguages;
use PHPUnit\Framework\TestCase;

/**
 * The store-free home of the context instructions: ContextRetriever keeps
 * its constants and instructionsFor() as aliases with the same values and
 * output, implements the context source port, and the keyword languages
 * of the bundle are the ones the pgvector store accepts.
 */
final class ContextInstructionsTest extends TestCase
{
    public function testRetrieverConstantsAreTheInstructionsConstants(): void
    {
        self::assertSame(ContextInstructions::LEGACY_INSTRUCTION, ContextRetriever::LEGACY_INSTRUCTION);
        self::assertSame(ContextInstructions::DEFAULT_INSTRUCTION, ContextRetriever::DEFAULT_INSTRUCTION);
    }

    public function testInstructionsForWithoutChunksIsEmpty(): void
    {
        self::assertSame('', ContextInstructions::instructionsFor([]));
        self::assertSame('', ContextInstructions::instructionsFor([], 'Custom.'));
    }

    public function testInstructionsForNumbersTheChunksAfterTheInstruction(): void
    {
        $chunks = [
            new ContextChunk(content: 'First.', score: 0.9, sourceUrl: 'https://example.org/a'),
            new ContextChunk(content: 'Second.', score: 0.8, filename: 'b.pdf'),
            new ContextChunk(content: 'Third.', score: 0.7),
        ];

        $expected = ContextInstructions::LEGACY_INSTRUCTION."\n\n<context>\n"
            ."[1] (https://example.org/a)\nFirst.\n\n"
            ."[2] (b.pdf)\nSecond.\n\n"
            ."[3] (unknown)\nThird.\n</context>";

        self::assertSame($expected, ContextInstructions::instructionsFor($chunks));
        self::assertSame($expected, ContextRetriever::instructionsFor($chunks));
        self::assertSame(
            ContextInstructions::instructionsFor($chunks, 'Custom.'),
            ContextRetriever::instructionsFor($chunks, 'Custom.'),
        );
    }

    public function testRetrieverIsAContextSource(): void
    {
        self::assertTrue(is_subclass_of(ContextRetriever::class, ContextSourceInterface::class));
    }

    public function testKeywordLanguagesAreGermanAndEnglish(): void
    {
        self::assertSame(['german', 'english'], KeywordLanguages::ALL);
    }
}
