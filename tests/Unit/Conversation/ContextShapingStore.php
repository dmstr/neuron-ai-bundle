<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:44:32 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation;

use Dmstr\NeuronAiBundle\Embeddings\EmbeddingDocumentSchema;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use NeuronAI\RAG\Document;
use NeuronAI\RAG\VectorStore\SearchRequest;

/**
 * Store double: answers every vector search with the scripted hits in their
 * order, cut to the scoped top-k. The in-memory SQLite connection is never
 * used.
 */
final class ContextShapingStore extends PgVectorStore
{
    /**
     * @param list<Document> $hits
     */
    public function __construct(private readonly array $hits)
    {
        parent::__construct(new \PDO('sqlite::memory:'), 'embedding', schema: EmbeddingDocumentSchema::schema());
    }

    public function search(SearchRequest $request): iterable
    {
        return \array_slice(array_map(static fn (Document $hit): Document => clone $hit, $this->hits), 0, $request->topK ?? $this->topK);
    }
}
