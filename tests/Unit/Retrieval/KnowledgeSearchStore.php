<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:44:32 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Retrieval;

use Dmstr\NeuronAiBundle\Embeddings\EmbeddingDocumentSchema;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use NeuronAI\RAG\Document;
use NeuronAI\RAG\VectorStore\SearchRequest;

/**
 * Store double: answers every vector search with the scripted hits whose
 * collection_id matches the scoped filter (all of them without one), cut
 * to the scoped top-k, and records the query. The in-memory SQLite
 * connection is never used.
 */
final class KnowledgeSearchStore extends PgVectorStore
{
    /**
     * @param \ArrayObject<int, array<string, mixed>> $calls shared by all clones
     * @param list<Document>                          $hits
     */
    public function __construct(
        private readonly \ArrayObject $calls,
        private readonly array $hits,
    ) {
        parent::__construct(new \PDO('sqlite::memory:'), 'embedding', schema: EmbeddingDocumentSchema::schema());
    }

    public function search(SearchRequest $request): iterable
    {
        $this->calls[] = ['model' => $this->model, 'filters' => $this->filters, 'topK' => $request->topK ?? $this->topK];

        $hits = [];
        foreach ($this->hits as $document) {
            if (isset($this->filters['collection_id']) && $document->getMetadata()['collection_id'] !== $this->filters['collection_id']) {
                continue;
            }
            $hits[] = clone $document;
        }

        return \array_slice($hits, 0, $this->topK);
    }
}
