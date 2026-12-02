<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Conversation;

use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;

/**
 * The context source of the turn runtime when the knowledge base is not
 * installed (no `dmstr/neuron-pgvector-store`).
 *
 * Without collections it is neutral: no context, the search text as
 * {@see ContextRetriever} builds it, and the configured
 * `turn.context_instruction` as {@see defaultInstruction()}. Any request
 * that names collections is rejected with
 * {@see KnowledgeBaseUnavailableException} (422) instead of running without
 * retrieval.
 */
final class NoKnowledgeBaseContextSource implements ContextSourceInterface
{
    private readonly KnowledgeBaseAvailability $availability;

    /**
     * @param string $defaultInstruction bundle option `turn.context_instruction`, for paths without an agent
     * @param int    $historyMessages    bundle option `turn.retrieval_history_messages` ({@see query()})
     */
    public function __construct(
        private readonly string $defaultInstruction = ContextInstructions::DEFAULT_INSTRUCTION,
        private readonly int $historyMessages = 0,
    ) {
        $this->availability = new KnowledgeBaseAvailability(false);
    }

    /**
     * @param list<\NeuronAI\Chat\Messages\Message> $history
     */
    public function query(string $content, array $history): string
    {
        return RetrievalQuery::of($content, $history, $this->historyMessages);
    }

    public function defaultInstruction(): string
    {
        return $this->defaultInstruction;
    }

    /**
     * @param iterable<\Dmstr\NeuronAiBundle\Entity\Collection|string> $collections
     *
     * @return list<\Dmstr\NeuronAiBundle\Entity\Collection> always empty
     *
     * @throws KnowledgeBaseUnavailableException for any collection (422)
     */
    public function loadCollections(iterable $collections): array
    {
        $this->availability->assertCollectionsAllowed($collections);

        return [];
    }

    /**
     * @throws KnowledgeBaseUnavailableException for any collection (422)
     */
    public function retrieve(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5, ?ContextLimits $limits = null): array
    {
        $this->availability->assertCollectionsAllowed($collections);

        return [];
    }

    /**
     * @throws KnowledgeBaseUnavailableException for any collection (422)
     */
    public function pool(string $query, array $collections, int $depth, bool $hybrid = false, float $hybridWeight = 0.5): array
    {
        $this->availability->assertCollectionsAllowed($collections);

        return [];
    }
}
