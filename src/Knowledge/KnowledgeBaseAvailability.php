<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Knowledge;

/**
 * Whether the knowledge base (collections, embeddings, vector store,
 * retrieval, reindex) is installed, as decided once by
 * {@see \Dmstr\NeuronAiBundle\DmstrNeuronAiBundle::knowledgeBaseInstalled()}
 * when the container is built, and the one rejection of every entry that
 * names knowledge collections without it.
 *
 * The services that accept collections (agent candidate and publish,
 * conversation creation, anonymous release, the pinned version of a turn,
 * evaluation start) take this service as an optional argument; without it
 * they behave as with an installed knowledge base.
 */
final class KnowledgeBaseAvailability
{
    /** The Composer package the knowledge base needs. */
    public const string STORE_PACKAGE = 'dmstr/neuron-pgvector-store';

    public function __construct(
        private readonly bool $available = true,
    ) {
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }

    /**
     * Passes without collections, or with an installed knowledge base.
     *
     * @param iterable<mixed> $collections collection references, ids or entities
     *
     * @throws KnowledgeBaseUnavailableException when $collections names at least one collection and the knowledge base is not installed (422)
     */
    public function assertCollectionsAllowed(iterable $collections): void
    {
        if ($this->available) {
            return;
        }

        foreach ($collections as $ignored) {
            throw new KnowledgeBaseUnavailableException();
        }
    }
}
