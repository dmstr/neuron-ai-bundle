<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:44:32 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Retrieval;

use Dmstr\NeuronAiBundle\Embeddings\EmbeddingDocumentSchema;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use NeuronAI\RAG\Document;
use NeuronAI\RAG\VectorStore\SearchRequest;

/**
 * Store double: keeps the real scoping (forModel/withFilters/withTopK are
 * immutable clones, the filters validated against the embedding schema)
 * and answers search() and keywordSearch() from
 * scripts instead of PostgreSQL. The in-memory SQLite connection is never
 * used.
 */
final class ScriptedVectorStore extends PgVectorStore
{
    /**
     * @param \ArrayObject<int, array<string, mixed>> $calls   shared by all clones
     * @param array<string, list<Document>>           $results        hits per model
     * @param \ArrayObject<int, array<string, mixed>> $keywordCalls   shared by all clones
     * @param array<string, list<Document>>           $keywordResults keyword hits per model
     */
    public function __construct(
        private readonly \ArrayObject $calls,
        private readonly array $results,
        private readonly \ArrayObject $keywordCalls = new \ArrayObject(),
        private readonly array $keywordResults = [],
    ) {
        parent::__construct(new \PDO('sqlite::memory:'), 'embedding', schema: EmbeddingDocumentSchema::schema());
    }

    public function search(SearchRequest $request): iterable
    {
        $this->calls[] = [
            'model' => $this->model,
            'dimension' => $this->dimension,
            'filters' => $this->filters,
            'topK' => $request->topK ?? $this->topK,
            'length' => \count($request->embedding),
        ];

        return $this->scripted($this->results);
    }

    public function keywordSearch(string $query, string $language): iterable
    {
        self::assertValidKeywordLanguage($language);
        $this->keywordCalls[] = [
            'model' => $this->model,
            'filters' => $this->filters,
            'topK' => $this->topK,
            'query' => $query,
            'language' => $language,
        ];

        return $this->scripted($this->keywordResults);
    }

    /**
     * @param array<string, list<Document>> $results
     *
     * @return list<Document>
     */
    private function scripted(array $results): array
    {
        $hits = [];
        foreach ($results[$this->model] ?? [] as $document) {
            if (isset($this->filters['collection_id']) && $document->getMetadata()['collection_id'] !== $this->filters['collection_id']) {
                continue;
            }
            $hit = (clone $document)->addMetadata('model', (string) $this->model);
            $hits[] = $hit;
        }

        return \array_slice($hits, 0, $this->topK);
    }
}
