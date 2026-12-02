<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:44:32 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation;

use Dmstr\NeuronAiBundle\Embeddings\EmbeddingDocumentSchema;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use NeuronAI\RAG\Document;
use NeuronAI\RAG\VectorStore\SearchRequest;

/**
 * Store double answering every search with the scripted hits, cut to the
 * requested top-k. The in-memory SQLite connection is never used.
 */
final class CapTestVectorStore extends PgVectorStore
{
    /**
     * @param \Closure(): list<Document> $hits
     */
    public function __construct(private readonly \Closure $hits)
    {
        parent::__construct(new \PDO('sqlite::memory:'), 'embedding', schema: EmbeddingDocumentSchema::schema());
    }

    public function search(SearchRequest $request): iterable
    {
        $hits = [];
        foreach (($this->hits)() as $document) {
            $hits[] = (clone $document)->addMetadata('model', (string) $this->model);
        }

        return \array_slice($hits, 0, $request->topK ?? $this->topK);
    }
}
