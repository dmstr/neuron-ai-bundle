<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:24:10 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Conversation;

use Dmstr\NeuronAiBundle\Entity\Collection;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Source of the context of a turn: the knowledge collections of a
 * conversation, an agent version or a stateless chat request.
 *
 * The turn runtime (conversations, chat, evaluation) depends on this port
 * only; {@see ContextRetriever} is the implementation over the knowledge
 * collections and the vector store.
 */
interface ContextSourceInterface
{
    /**
     * The search text of a turn: the user message and the earlier user
     * messages of $history the source takes into account.
     *
     * @param list<\NeuronAI\Chat\Messages\Message> $history
     */
    public function query(string $content, array $history): string;

    /**
     * The instruction text of paths without an agent (stateless chat,
     * conversations without an agent).
     */
    public function defaultInstruction(): string;

    /**
     * Loads Collection entities for full UUID strings (order kept, duplicates
     * removed). Entities are passed through.
     *
     * @param iterable<Collection|string> $collections
     *
     * @return list<Collection>
     *
     * @throws UnprocessableEntityHttpException for an invalid or unknown id
     */
    public function loadCollections(iterable $collections): array;

    /**
     * Retrieves, caps and expands the context chunks for $query.
     *
     * @param list<Collection>   $collections  empty = no retrieval
     * @param bool               $hybrid       keyword plus vector search, fused
     * @param float              $hybridWeight keyword share of the fusion, 0..1
     * @param ContextLimits|null $limits       the agent version's limits; null = the bundle cap, no expansion
     *
     * @return list<ContextChunk> the chunks to send, in ranking order
     */
    public function retrieve(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5, ?ContextLimits $limits = null): array;

    /**
     * The uncapped search result for $query, cut to $depth.
     *
     * @param list<Collection> $collections  empty = no retrieval
     * @param bool             $hybrid       keyword plus vector search, fused; scores are RRF scores then
     * @param float            $hybridWeight keyword share of the fusion, 0..1
     *
     * @return list<ContextChunk> at most $depth chunks, in ranking order; [] without collections or with $depth < 1
     */
    public function pool(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5): array;
}
