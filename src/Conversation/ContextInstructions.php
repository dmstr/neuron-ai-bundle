<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:24:10 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Conversation;

/**
 * The instruction text in front of the context block and the context
 * section of the system prompt, independent of any knowledge source.
 *
 * {@see LEGACY_INSTRUCTION} is used for agent versions stored without
 * context shaping keys, {@see DEFAULT_INSTRUCTION} is the default of the
 * bundle option `turn.context_instruction` for paths without an agent; an
 * agent version may bring its own `contextInstructions` text.
 * {@see ContextRetriever} keeps its constants and its `instructionsFor()`
 * as aliases of these.
 */
final class ContextInstructions
{
    /**
     * The RAG instruction from before context shaping, kept byte for byte for agent
     * versions stored without `contextInstructions`.
     */
    public const string LEGACY_INSTRUCTION = 'Use the following context from the knowledge collections to answer. If the context does not contain the answer, say so. Reference sources as [n].';

    /**
     * Default of the bundle option `turn.context_instruction`: answer from
     * the context only and in the language of the question.
     */
    public const string DEFAULT_INSTRUCTION = 'Answer only from the following context from the knowledge collections. If the context does not contain the answer, say so instead of using other knowledge. Answer in the language of the question. Reference sources as [n].';

    private function __construct()
    {
    }

    /**
     * The context section of the system prompt for the given chunks: the
     * instruction text, then the numbered chunks in a `<context>` block;
     * empty string without chunks. The text is used literally (no
     * placeholders).
     *
     * @param list<ContextChunk> $chunks
     * @param string             $instruction the resolved instruction text ({@see TurnRequest::$contextInstruction})
     */
    public static function instructionsFor(array $chunks, string $instruction = self::LEGACY_INSTRUCTION): string
    {
        if ([] === $chunks) {
            return '';
        }

        $blocks = [];
        foreach ($chunks as $i => $chunk) {
            $blocks[] = sprintf("[%d] (%s)\n%s", $i + 1, $chunk->sourceUrl ?? $chunk->filename ?? 'unknown', $chunk->content);
        }

        return $instruction."\n\n<context>\n".implode("\n\n", $blocks)."\n</context>";
    }
}
