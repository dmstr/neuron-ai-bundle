<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Knowledge base

[Documentation index](README.md) · [Package README](../README.md)

## Embedding model registry

Applies only with the knowledge base (`dmstr/neuron-pgvector-store` installed, PostgreSQL with pgvector). Without it the registry service and its configuration still exist, but nothing embeds.

The embedding model is a property of each [knowledge collection](#knowledge-collections), chosen as an entry of the [model catalogue](provider-connections.md#model-catalogue) that names the `ollama` connection; `embeddings.models` lists the models a collection may use, with what the store, the retriever and the validator need to know about them (the endpoint is the entry's connection). A registered name is the vector label of the model: it matches the catalogue name exactly or with or without `:latest` (`EmbeddingModelRegistry::findEquivalent()`, `forEntry()`), so `nomic-embed-text` covers the entry `nomic-embed-text:latest`, and the store rows and indexes are keyed by the registered name. Each entry has five keys:

| Key | Meaning |
|---|---|
| `provider` | connection type that serves the model; only `ollama` exists so far (default); a collection's embedding connection must be of this type |
| `dimension` | length of the model's vectors, required, 1 to 2000 (the limit of HNSW indexes) |
| `query_prefix` | task prefix prepended to search queries, default `''` |
| `document_prefix` | task prefix prepended to indexed content, default `''` |
| `context_length` | context length in tokens, default `null` (provider default); sent to Ollama as `options.num_ctx` |

Validation rules:

- A model name (the map key) must match `^[A-Za-z0-9][A-Za-z0-9._:/-]*$` and have at most 190 characters, because the vector store inlines it into SQL; the dimension must be within 1..2000. Violations fail the configuration processing (container compilation) with "Invalid embedding models: …".
- `provider` accepts only `ollama`.

`models` has a default value rather than defaults per entry: an app that sets `models` replaces the default map as a whole, so repeat the `nomic-embed-text`, `mxbai-embed-large` and `bge-m3` entries if you add a model and still want them. Note the trailing space in the prefixes. A host application can also use a model's `context_length` as the length guard of the chunks it embeds (for example four characters per token).

**Choosing a model.** Retrieval quality depends on the embedding model more than on chunk size. On a German corpus (31 documents, 21 questions, plain vector search, `ollama pull` models, same chunking; a private corpus, so the numbers cannot be reproduced from this repository) the share of questions whose answer was the first hit was: `bge-m3` 19, `nomic-embed-text` 13, `mxbai-embed-large` 10. `nomic-embed-text` and `mxbai-embed-large` are trained mostly on English; `bge-m3` is multilingual and found paraphrased questions using a synonym of the document's term that the others missed. Use `bge-m3` for German content. Chunk size 600 against 1500 gave two more first hits with `bge-m3` and halves the context sent to the model. The document title (`Document.metadata.title`) is written in front of the embedded text, so a chunk of a page without headings still carries what the document is about.

Changing a model's prefixes, provider or dimension changes its vectors: reindex the collections that use it (see [Reindex to another model](#reindex-to-another-model)).
## Store table

Applies only with the knowledge base (`dmstr/neuron-pgvector-store` installed, PostgreSQL with pgvector); without it the bundle neither reads nor writes a store table, and `store.table` has no effect.

The store table (`store.table`) is model-agnostic: it holds the vectors of several models side by side in the dimensionless column `vector`, every row carries the name of its model in the column `model`, and every model gets one partial HNSW expression index, `idx_<table>_vector_<hash>` with `<hash>` being the first 12 hex characters of `sha1(<model>)`. The store API (`forModel()`, `ensureModelIndex()`, `deleteByModel()`, `countBy()`) is described in the [dmstr/neuron-pgvector-store README](https://github.com/dmstr/neuron-pgvector-store#readme). The service is built with the neuron-ai document schema `Embeddings\EmbeddingDocumentSchema`: the metadata keys `collection_id` and `topic` are filterable (the store adds its column `model`), so the collection scope of the retriever and the deletes per collection are validated against it, and a filter on any other key fails with a `DocumentSchemaException`. It requires pgvector >= 0.8 (for example the image `pgvector/pgvector:0.8.6-pg16`). Keyword search for [hybrid search](#hybrid-search) uses one full-text GIN expression index per language, `idx_<table>_fts_german` and `idx_<table>_fts_english`, on the same table; they cover all models, so no index is created at runtime for them.

The store table is created neither by the ORM nor by this bundle's migrations: it belongs to the host application (see [Migrations](migrations.md)). The name comes from `store.table` (default `neuron_documents`, the default of dmstr/neuron-pgvector-store); an application whose vector rows are `Embedding` entities of its own typically sets `embedding`. The host's migrations create the table as `PgVectorStore::setupTable()` does, with the two full-text indexes and the vector index of its first model; in a standalone setup, call `setupTable()` once instead (it runs `CREATE EXTENSION IF NOT EXISTS vector` and creates the table with its metadata, source and full-text indexes, but no vector index). The vector indexes of the models are created at runtime by `Embeddings\EmbeddingIndexManager` (idempotent, `CREATE INDEX IF NOT EXISTS`):

- when a collection is created, by the entity listener `Doctrine\CollectionEmbeddingListener` (`postPersist`), so the first search of a new model already has an index;
- at the start of a reindex run, for the target model;
- by `bin/console neuron:embedding:index:sync`, which creates the missing indexes of all current and pending models of all collections and never drops one. Run it on deploy or after restoring a dump without the runtime-created indexes; it exits 1 when a collection uses a model that is not registered (the indexes of the registered models are created anyway).

The bundle registers a `postGenerateSchema` listener (`Doctrine\ExcludeStoreTableListener`) that removes this table from the schema the ORM generates, because the ORM schema tool ignores the DBAL `schema_filter` for mapped tables and would otherwise compare the table even when the app maps it onto a read-only entity. Exclude the table in the application's `doctrine.dbal.schema_filter` as well, so `doctrine:schema:update` does not propose to drop it.
## Knowledge collections

Applies only with the knowledge base (`dmstr/neuron-pgvector-store` installed, PostgreSQL with pgvector). Without it `Entity\Collection` stays ORM-mapped and its table exists, but the resource below has no route and no OpenAPI path, and every request that names collections answers 422 (see [Features by database and store](databases.md#features-by-database-and-store)).

`Dmstr\NeuronAiBundle\Entity\Collection` (table `neuron_collection`) is a named set of documents that share one embedding space. Fields: `id` (UUID), `name` (unique, lowercase letters, digits and dashes, not starting with a dash, max. 190 characters), `description` (optional), `embeddingModel` (the catalogue entry, IRI), `embeddingModelName` (read-only, the registered name), `embeddingConnection` (read-only), `embeddingDimension`, `pendingEmbeddingModel`, `pendingEmbeddingModelName` and `pendingEmbeddingConnection` (read-only), `reindexJobId` (read-only), `keywordLanguage`, `lockedAt`, `lockedBy` and `locked` (read-only, see [Lock](#lock)), `createdAt`, `updatedAt`.

The API Platform resource lives under the `/admin` route prefix:

| Operation | Route | Access |
|---|---|---|
| list (30 per page, filters `?name=` and `?embeddingProviderConnection=` exact, `?search=` name contains the term, case-insensitive, `Filter\CollectionSearchFilter`, the type-ahead of the agent's collections picker) | `GET /api/admin/collections` | `neuronai:collection:read` |
| read | `GET /api/admin/collections/{id}` | `neuronai:collection:read` |
| create | `POST /api/admin/collections` | `neuronai:collection:write` |
| replace / update | `PUT`, `PATCH /api/admin/collections/{id}` | `neuronai:collection:write` |
| delete, with its content (see [Deleting a collection](#deleting-a-collection)) | `DELETE /api/admin/collections/{id}` | `neuronai:collection:write` |
| reindex to another model | `POST /api/admin/collections/{id}/reindex` | `neuronai:collection:write` |
| cancel the pending reindex | `POST /api/admin/collections/{id}/reindex/cancel` | `neuronai:collection:write` |
| lock | `POST /api/admin/collections/{id}/lock` | `neuronai:collection:lock` |
| unlock | `POST /api/admin/collections/{id}/unlock` | `neuronai:collection:unlock` |

The class-level constraint `Validator\ValidEmbeddingModel` checks the model reference against the model catalogue and the [registry](#embedding-model-registry) (`Embeddings\EmbeddingModelResolver`). There is no default model:

- `embeddingModel` is required on create: the IRI (`/api/refs/provider_models/<uuid>`) or the full or partial UUID of an entry of the [model catalogue](provider-connections.md#model-catalogue), resolved by `Provider\ProviderModelResolver` with the capability `embedding`: available, on an active `ollama` [provider connection](provider-connections.md), not known to lack `embedding`. Its name must match a registered model exactly or with or without `:latest`. Every problem answers 422 on `embeddingModel`; a missing reference and a name the registry does not know list the known models. A model name is no reference. Pick the entry from the field's `x-collection` (`ProviderModel::EMBEDDING_MODEL_COLLECTION_URL`, the available entries with `embedding` of active connections; never-described entries are not offered there, but a reference to them is accepted) or with `GET /api/refs/provider_models?apiConfiguration=<connection IRI>&name=nomic-embed-text:latest`.
- The collection stores the entry (`embedding_model_id`), its connection (`embedding_connection_id`) and the registered name as the label (`embedding_model`), all with foreign keys without cascade where they reference. The representation shows the entry's IRI as `embeddingModel`, the label as `embeddingModelName` and the connection's name as `embeddingConnection`; the last two are read-only, and a request that sends them changes nothing. Every collection has an entry (`embedding_model_id` is NOT NULL); a collection without a provider connection cannot get one, and the migration that introduced the column aborts while such a collection exists (see [Migrations](migrations.md)).
- `embeddingDimension` is optional and derived from the registry. A given value must equal the registered dimension of the model, otherwise 422 on `embeddingDimension`.
- The model of a stored collection cannot be changed through `PUT` or `PATCH`: another entry, also one of the same label on another connection, answers 422 on `embeddingModel` with "Changing the embedding model requires a reindex: POST /api/admin/collections/{id}/reindex with the "model" to switch to.". Sending back the current entry (IRI or UUID, also after it became unavailable) is no change.
- `pendingEmbeddingModel` (the IRI of the target entry), `pendingEmbeddingModelName` and `pendingEmbeddingConnection` are the target of a running reindex and `reindexJobId` the id of the job of the last reindex (no foreign key); they are set by the reindex only.
- `keywordLanguage` is the PostgreSQL text search configuration of the collection's keyword part of [hybrid search](#hybrid-search): `german` (default for new collections) or `english`; any other value answers 422. It is writable on create, `PUT` and `PATCH`. A change needs no reindex, because the full-text indexes are per language expression and not stored per row: the next search uses the other index. The migration that added the column (`Version20261004090000`) set `english` on every collection that existed then; set `german` where such a collection holds German text. Vector-only searches ignore the field.

### Lock

A locked collection is a finished corpus that must not change, for example the knowledge base behind a published agent or an evaluation baseline. Locking freezes the collection and its content, while every read keeps working: listing, search, `rag_search` and the other RAG tools, retrieval in conversations and evaluation runs.

- **Lock:** `POST /api/admin/collections/{id}/lock` (`neuronai:collection:lock`, no body, 200 with the collection) sets `lockedAt` and `lockedBy`, the user identifier of the token (for a JWT its subject). Locking a locked collection changes nothing and answers 200, so a client can repeat the call safely.
- **Unlock:** `POST /api/admin/collections/{id}/unlock` (200 with the collection, idempotent as well) clears both fields. It requires the permission `neuronai:collection:unlock`, which the application maps separately from `neuronai:collection:lock` in `za7_core.permissions`, for example to a role held by a few named people but not by every administrator. Keeping lock and unlock apart means an administrator, or an agent acting with an administrator's token, can freeze a collection but cannot undo the freeze.
- **No unlock over MCP:** there is deliberately no MCP tool that unlocks a collection. The permission alone would not guarantee this, because a token that holds it also passes the MCP endpoints; the guarantee comes from the missing tool.
- **Audit:** `lockedAt` and `lockedBy` are `#[Gedmo\Versioned]` on the loggable entity, so every lock and unlock is in the audit log with its actor. `locked` is the derived flag (`lockedAt` is set). All three fields are read-only; a request that sends them changes nothing.

A write to a locked collection or to its content answers **423 Locked** with the message `Collection "<name>" is locked` (`Knowledge\CollectionLockedException`, an `HttpException`; API Platform renders a problem document, over MCP it becomes a tool error with the same message). 423 is used instead of the 409 of other refusals, because it tells a client exactly why the write failed and that retrying will not help until someone unlocks. The paths that refuse:

- the collection itself: `PUT`, `PATCH` and `DELETE`, and every other change through the EntityManager (console, application code), by the Doctrine entity listener `Doctrine\CollectionLockListener` (`preUpdate`, `preRemove`); only the lock fields themselves may change, so unlocking works;
- the content, through `Knowledge\CollectionLockGuard::assertWritable()`: the bundle calls it at the start of a reindex, and the host application calls it at each of its own content write paths (ingest, document upload, deletion of a document or chunk, extraction, re-embedding, import sinks; an import checks once per run and again for every item, so a lock set during an import stops it before the next item while the items imported so far stay).

The guard reads `locked_at` from the database row instead of the loaded entity, because a long-running messenger worker holds entities loaded before the lock was set or cleared; the row is the only state every process agrees on.

Background work follows one rule: what waits refuses, what runs finishes. The document jobs belong to the host application, which follows the same rule.

- **Waiting document jobs** (extraction, embedding of an upload) check the lock when they start. A locked collection ends the job `failed` with `Collection "<name>" is locked` in `resultData.error`, without a retry and without touching the document or its chunks, because the usual failure path would remove the chunks of an extraction.
- **Running document jobs** finish. Checking the lock in the middle of an extraction would leave half-written chunks, which is worse than one document that completes after the lock.
- **Reindex:** `POST .../reindex` refuses a locked collection, and a waiting reindex job refuses it before any work. A lock set during a run ends it at the next checkpoint or at the swap: the rows written for the pending model (the shadow index) are deleted, the collection keeps its current model and its pending model, and the job ends `failed` without a retry. `POST .../reindex/cancel` stays allowed on a locked collection, because it only discards an unfinished reindex.
- **Bulk re-embedding** in the host application (for example a console command) skips the chunks of locked collections and reports them; a requested model switch of a locked collection fails, because it does not happen.
- **Not checked:** the embedding of a single chunk writes only derived data, and a check there would put messages of a lock set in flight into retry loops; the paths that create embedding work are checked instead. `neuron:embedding:index:sync` changes the schema, not the content, and stays allowed.

### Deleting a collection

`DELETE /api/admin/collections/{id}` (`State\CollectionDeleteProcessor`) deletes the collection together with its content, so no rows or files of a deleted collection are left behind and the foreign keys (`RESTRICT`) no longer turn the deletion into a database error. In this order:

1. **423 Locked** for a locked collection, before anything is deleted.
2. **409 Conflict** while a reindex is pending or running, because its job would write rows for a collection that is gone; cancel it first with `POST .../reindex/cancel`.
3. **One transaction** with the content purge of the application (documents, chunks, and the vector rows of the collection for every embedding model: current, pending and leftovers of an earlier reindex), the removal of the collection's id from the scope of every MCP endpoint (`Dmstr\McpEndpoint\Scope\ScopePruner`, only when dmstr/mcp-endpoint-bundle is installed, audited through Gedmo) and the removal of the collection itself (audited). A content write that races the deletion rolls everything back and answers 409.
4. **After the commit**, the stored files of the documents are deleted. Files go last on purpose: a rollback must not leave document rows whose files are gone, while a file left behind by a failed deletion is harmless and only logged.

The scope pruning is called from the processor and not from a Doctrine listener, because a flush inside a flush is not allowed and the processor is the one deletion path of a collection (REST, admin UI, MCP).

**Ports for the host application.** The bundle does not know where an application keeps documents and chunks, so two optional ports let the application take over:

- `Knowledge\CollectionContentPurgerInterface::purge(Collection): CollectionPurgeReport` deletes the database rows of the content in one transaction (nested into the caller's), does not check the lock (the caller does), and returns a `Knowledge\CollectionPurgeReport` whose `afterCommit()` deletes the files. Without an alias the bundle deletes only empty collections and answers 409 for a collection with content (`Collection "<name>" still has content … no content purger is configured`), which is the behaviour of the bundle used standalone.
- `Mcp\Server\CollectionDocumentCounterInterface` (`count()` and `countChunks()`) supplies `documentCount` and `chunkCount` of `rag_list_collections` (see [Tools](mcp.md#tools)). The bundle aliases it to its store counter `Mcp\Server\CollectionDocumentCounter`, which counts in the vector table and knows no chunk count.

An application that keeps documents and chunks in tables of its own aliases both:

```yaml
# config/services.yaml
services:
    Dmstr\NeuronAiBundle\Knowledge\CollectionContentPurgerInterface: '@Acme\Knowledge\CollectionContentPurger'
    Dmstr\NeuronAiBundle\Mcp\Server\CollectionDocumentCounterInterface: '@Acme\Knowledge\DocumentRowCounter'
```

### Reindex to another model

A model change embeds every document of the collection with the new model, which may be on another embedding connection, and switches the collection over in one step, all or nothing.

| Route | Body | Answer |
|---|---|---|
| `POST /api/admin/collections/{id}/reindex` | `{"model": "<reference>"}` (`src/Entity/Collection/reindex.input.json`: `model` required, 1 to 190 characters, the IRI or full or partial UUID of a catalogue entry; no other properties) | 201 with the queued `Job` |
| `POST /api/admin/collections/{id}/reindex/cancel` | none | 200 with the collection |

Both require `neuronai:collection:write` (403 otherwise) and answer 404 for an unknown collection. The reindex validates the raw body itself, like the MCP tool scan: malformed JSON answers 400, `connection` (no input: the entry names the connection) 422 at `connection`, a schema violation (missing `model`, another property) 422. Everything else about the target answers 422 at `model`: a reference that does not resolve to an entry usable for embeddings (as for `embeddingModel` on create), a name the registry does not know, the collection's current label, and a different model while another one is pending. The current label on another connection is refused as well: the stored vectors are labelled by the registered name only, so a reindex to the same label would skip every document, and the same model may yield other vectors on another server. The `model` field of the request body carries the same `x-collection` as `embeddingModel` (`OpenApi\PickerSchemaResolver` on top of the static file). Cancel answers 422 when no reindex is pending.

The reindex sets the entry as the collection's pending model (`pendingEmbeddingModel`), its registered name as `pendingEmbeddingModelName` and its connection as `pendingEmbeddingConnection`, and queues a job of type `collection_reindex` (input `{"collection": "<uuid>", "model": "<label>", "providerModel": "<entry uuid>"}`; the job processor compares `model` with the pending label); the job id is stored as `reindexJobId`. The job processor `JobProcessor\CollectionReindexJobProcessor` runs `Reindex\CollectionReindexer` and writes progress and `resultData` every 25 documents and at the end:

```json
{"total": 120, "done": 95, "skipped": 23, "chunks": 131, "failed": [{"sourceType": "chunk", "sourceName": "0199…", "error": "…"}], "cancelled": false}
```

`done` and `chunks` count this run, `skipped` the documents that already had rows of the target model, `failed` the documents whose embedding threw.

Semantics:

- **Dual write.** While a model is pending, the app embeds new and changed documents for both the current and the pending model. Searches keep using the current model until the swap.
- **Resumable.** A document that already has rows of the target model is skipped, so running the reindex again after a failure or an interruption only embeds what is missing.
- **All or nothing.** Only when every document succeeded is the collection switched over, in one transaction that locks and re-reads the collection row: the entry, the connection, the label and `embeddingDimension` become the target's, the pending fields and `reindexJobId` are cleared. Afterwards the old model's rows of the collection are deleted.
- **Failure.** When documents failed, the job fails with the report in `resultData`, the pending model is kept and messenger may retry it. Resume by posting the same model again (allowed while it is pending).
- **Cancel.** Cancel clears the pending model and the job id and deletes the pending model's rows of the collection. A running job notices the cancel at its next checkpoint (every 25 documents and before the swap), ends without swapping (`cancelled: true`) and removes the rows it wrote after the cancel.
- **Probe.** Before the run, a probe text is embedded and its length compared with the registered dimension. A mismatch is a registry error: the pending model is cancelled and the job fails. Provider errors (model server down) keep the pending model for a retry.
- **Stale jobs.** A job whose model is no longer pending, or whose collection points to another job, ends as a no-op (`resultData.skipped`); this covers a redelivered message after completion or cancel.

The bundle ships no synchronous reindex command; a host application can run `Reindex\CollectionReindexer` (`start()`, `run()` with a progress callback, `cancel()`) from a console command of its own, which then follows the rules of the API and resumes when run again. The per-model indexes of current and pending models are created with:

```bash
bin/console neuron:embedding:index:sync
```

**Port for the host application.** The bundle does not know where documents live. The host application implements `Reindex\ReindexSourceInterface` and aliases it in its `config/services.yaml`; with the knowledge base installed the container does not compile without the alias:

```php
interface ReindexSourceInterface
{
    /** @return iterable<array{string, string}> (sourceType, sourceName) in a stable order */
    public function enumerate(Collection $collection): iterable;

    /** Embeds one document with $model through the ollama connection $connection (the reindex target), replacing that model's rows of it; returns the chunk count. */
    public function embed(Collection $collection, string $sourceType, string $sourceName, ApiConfiguration $connection, string $model): int;
}
```

```yaml
services:
    Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface: '@Acme\Knowledge\DocumentReindexSource'
```

The `(sourceType, sourceName)` pair must be the store's source group of the document's chunks, because the reindexer counts the target model's rows by it to skip finished documents. A typical implementation enumerates the chunks of the collection ordered by creation time and id, and embeds each through the same code path as its ingest, with embedding ids that include the model (for example `chunk-<n>/<model>`), so every model has its own rows.

Known limits:

- One reindex per collection at a time; a different model can only be queued after the pending one is finished or cancelled.
- An embed message that is in flight during the swap can leave rows of the old model behind; a full re-embedding of the collection cleans them up.
- Memory grows with very large collections, because the reindexer does not detach the documents it has processed.
## Embeddings per model

This section and its subsections apply only with the knowledge base (`dmstr/neuron-pgvector-store` installed, PostgreSQL with pgvector); without it none of the services below is registered.

Embeddings providers are resolved per (embedding connection, model) pair: the connection is the collection's `ollama` [provider connection](provider-connections.md) (the connection of its catalogue entry), the model the registered name, the vector label; there is no `EmbeddingsProviderInterface` container service.

- `ProviderFactory::embeddingsProvider(ApiConfiguration $connection, string $model): EmbeddingsProviderInterface` returns the undecorated provider (Ollama at the connection's `url` with the model name and, if set, `options.num_ctx` from `context_length`); a non-`ollama` connection, an unregistered model or a model of another provider throws `InvalidArgumentException`.
- `Embeddings\EmbeddingsProviderLocator::for(ApiConfiguration $connection, string $model): EmbeddingsProviderInterface` wraps it in `Embeddings\PrefixedEmbeddingsProvider` with the model's `query_prefix` and `document_prefix` and caches one instance per (connection, model); an inactive or non-`ollama` connection throws `EmbeddingConnectionException`. Callers use the locator, not the factory. The locator goes through the `ProviderFactory` service id, so an app replacement (such as the testing fake) is used.

`PrefixedEmbeddingsProvider`:

- `embedText()` is meant for search queries and prepends the query prefix.
- `embedDocument()` / `embedDocuments()` embed the document's content with the document prefix prepended and set the vector with `setEmbedding()`. The document's content is not changed, so stored content stays free of prefixes.
- Empty prefixes mean pass-through.

```php
$vector = $locator->for($collection->getEmbeddingProviderConnection(), $collection->getEmbeddingModel())->embedText('hallo');
```

`Retrieval\CollectionRetriever` searches across collections that may use different models:

```php
/** @param list<Collection> $collections @param array<string, scalar> $filters */
public function search(string $query, array $collections, int $topK, array $filters = [], bool $hybrid = false, float $hybridWeight = 0.5): array; // list<Document>
```

Without `$hybrid` (the default) it runs the vector search:

- The query is embedded once per distinct (embedding connection, model) pair, with that model's query prefix, through that connection.
- With collections given, it runs one store query per collection, scoped to the collection's current model and filtered by its metadata `collection_id`; a collection without or with an inactive connection fails the search (422). With an empty list it runs one query per model in use without a collection filter when all collections of that model share one active connection, and one filtered query per collection when collections of the same model use different connections, because the stored rows are labelled by the model only and a query vector of one server must not rank another server's vectors; collections without or with an inactive connection are skipped there. `$filters` are added as metadata containment filters.
- The hits are merged by score descending and cut to `$topK`; every document carries `collection_id` and `model` in its metadata.
- Scores are `1 − cosine distance` within one model. Scores of different models are not comparable, so a merged list across models is only a rough ranking.
- Chunks of a model that no collection uses as its current model (for example left over after a reindex) are invisible.

Changing a model's prefixes or a collection's model changes the vectors: reindex the collection (see [Reindex to another model](#reindex-to-another-model)).

### Hybrid search

With `$hybrid` true and collections given, `CollectionRetriever::search()` combines keyword and vector search:

- **Lists.** Per collection it runs a vector list (`search()` with a `SearchRequest`) and a keyword list (`PgVectorStore::keywordSearch()` in the collection's `keywordLanguage`, terms ORed, ranked by `ts_rank_cd`, see the [store README](https://github.com/dmstr/neuron-pgvector-store#keyword-search)), both scoped to the collection's current model and metadata filters, each with `CollectionRetriever::candidates($topK)` = max(2 × depth, 20) entries. The keyword side needs no embedding: there is still one query embedding per distinct model.
- **Fusion.** All lists of all collections, across languages and embedding models, are fused by weighted reciprocal rank fusion (`Retrieval\RankFusion::fuse()`, a pure function, k = 60): a chunk scores `w / (60 + r_kw) + (1 − w) / (60 + r_vec)`, summed over the lists that contain it, with its 1-based rank in each list and `w` = `hybridWeight` (keyword lists weigh `w`, vector lists `1 − w`). A chunk found by both retrievers is one chunk. Chunks whose fused score is 0 (only in lists of weight 0) are dropped. The result is sorted by score descending, ties by id ascending, and cut to the depth. Weight 0 reproduces the vector ranks, weight 1 the keyword ranks.
- **Scores.** With hybrid on, the `score` of a returned document is its RRF score (a small positive number, at most about 1/61 per list), not a cosine similarity. That value reaches `ContextChunk::$score` and with it `Message.sources` of a turn, the `sources` stream event and the `sources` of `agent_chat`. Without hybrid the scores stay `1 − cosine distance`.
- **Hybrid off is the vector path.** `$hybrid` false runs exactly the vector search above (same ids, order and scores); a hybrid weight is then ignored. A weight outside 0..1 throws `InvalidArgumentException`. Without collections hybrid falls back to the vector search.

**Which paths are hybrid-capable.** The setting comes from an agent version only: `ContextRetriever::pool()` and `retrieve()` take `$hybrid` and `$hybridWeight`, and the synchronous and streamed turns of agent conversations, `agent_chat` and the evaluation measurement (`BatchRunner`, through `Agent\RetrievalScope`) pass the values of the pinned version. Paths without an agent stay vector-only: `/api/search`, the stateless `/chat` and conversations created without an agent.

**Limitations.**

- **Cross-language questions.** A collection is searched in its own text search configuration; a German question finds English keyword hits only through shared tokens such as codes and names.
- **Language per collection.** One language per collection; a mixed-language collection uses one configuration for all its chunks.
- **Context shaping applies after the fusion.** The fused pool is capped and expanded like the vector pool (see [Context shaping](#context-shaping)); the cap does not look at scores.

### Knowledge search

`Retrieval\KnowledgeSearch` is the search composition behind a host application's search operation (for example `POST /api/search`) and the MCP tool `rag_search` (see [RAG tools over MCP](mcp.md#rag-tools-over-mcp)): it resolves the collection references, runs `CollectionRetriever::search()` and returns the hits as `Conversation\ContextChunk`, the same chunk shape a turn stores in `Message.sources` and the stateless chat returns as `sources`.

```php
/** @param list<string> $collections collection UUIDs or names, empty = all collections */
public function search(string $query, array $collections = [], int $k = 5, ?string $topic = null, bool $hybrid = false, float $hybridWeight = 0.5): array; // list<ContextChunk>
```

- **Filters.** `$topic` becomes the metadata filter `topic`; null or an empty string means no topic filter.
- **Collection names.** A chunk's `collectionName` comes from the resolved collections, and for hits of other collections (search without references) from one name lookup; a hit whose collection no longer exists has no name.
- **No cap, no expansion.** Unlike `ContextRetriever::pool()` the result is only cut to `$k`. `$k` is not clamped; the caller validates it (for example 1 to 50).
- **Errors.** An unknown reference fails before any embedding; the retriever's errors pass through (`EmbeddingConnectionException`, 422; `InvalidArgumentException` for a hybrid weight outside 0..1).

`Retrieval\CollectionReferenceResolver` is the one resolver of collection references, used by the knowledge search, the app's stateless chat and document upload. A reference is a collection UUID (any RFC 4122 spelling) or an exact collection name; IRIs are not references, a caller that accepts them strips the prefix first.

```php
/** @param list<string> $refs */
public function resolve(array $refs): array;           // list<string> collection ids (RFC 4122)
public function collections(array $refs): array;       // list<Collection>
public function collection(string $ref): Collection;
public function namesByIds(iterable $ids): array;       // array<string, string> id => name, one query
```

- `resolve()` and `collections()` return one entry per reference in the given order and keep duplicates.
- A reference that matches no collection throws `Retrieval\UnknownCollectionReferenceException`, an `UnprocessableEntityHttpException` (422) with the detail `Collection "<reference>" not found` and the reference in `$reference`, so a caller can catch it and answer differently (for example "not found" in an MCP tool).
- `namesByIds()` ignores null, non-UUID and deleted ids; without any valid UUID it runs no query.

### Context shaping

An agent version controls the context its turns send: how many retrieved chunks and characters, whether hits from uploaded documents are widened by their neighbours, and the instruction text in front of the context block. `ContextRetriever::retrieve()` is `expand(cap(pool()))`:

1. **Pool.** The search result cut to the retrieval depth (vector or [hybrid](#hybrid-search)), as the evaluation measures it.
2. **Cap.** `ContextRetriever::cap()` keeps chunks in ranking order until `contextMaxChunks` chunks or `contextMaxChars` characters are reached; a first chunk that alone exceeds the character budget is shortened to it, so a turn never loses all context to one oversized chunk.
3. **Expansion.** `Conversation\ContextExpander` widens the kept hits by their neighbours within the separate budget `contextExpansionMaxChars` (see [Neighbour expansion](#neighbour-expansion)).

The version values travel as `Conversation\ContextLimits` (`maxChunks`, `maxChars`, `expansionMaxChars`) on the `TurnConfiguration` that `Agent\VersionTurnMapper` builds, so the synchronous turn, the streamed turn and `agent_chat` of one version send the same context and instruction. The hard total is `contextMaxChars + contextExpansionMaxChars` (21000 with the defaults): the cap never lets the hits exceed the first, and the expansion never adds more than the second. Paths without an agent (conversations created without an agent, the stateless `/chat`) pass no limits: they keep the bundle cap `turn.context_max_chunks`/`turn.context_max_chars` and expand nothing.

| Key | New version (schema default) | Version stored without the key |
|---|---|---|
| `contextMaxChunks` | 10 | `turn.context_max_chunks` (8) |
| `contextMaxChars` | 15000 | `turn.context_max_chars` (6000) |
| `contextExpansionMaxChars` | 6000 | 0, no expansion |
| `contextInstructions` | `{}`, the bundle default | the legacy text `ContextRetriever::LEGACY_INSTRUCTION` |

The four keys are fixed by the version: in the body of `agent_chat` or of the creation of an agent conversation they answer 422 like the other version-fixed keys.

#### Stored versions

`AgentConfiguration::fromArray()` fills a missing key with its schema default, which for these keys would change the context of every version stored without them. `VersionTurnMapper` therefore reads each key on the raw stored configuration (`array_key_exists` on `AgentVersion::getConfiguration()`): a version stored without the key keeps the legacy value of the table above, per key. Such a version sends exactly the context and instruction it sent before, and with an explicit `retrievalDepth` null it still retrieves `store.top_k` chunks (see [Candidate schema](agents.md#candidate-schema)). A candidate published now always stores all four keys, so it gets the new defaults unless the candidate sets other values.

#### Neighbour expansion

A hit from an uploaded or crawled document gets the chunk directly before and directly after it in document order (chunk index − 1 and + 1), merged as `before + "\n\n" + hit + "\n\n" + after` with only the parts that were added. The bundle knows only the chunk id of a hit (embedding metadata `chunk_id`), so the lookup is a port: `Retrieval\NeighbourSourceInterface::neighbours(string $chunkId): array{before: ?Neighbour, after: ?Neighbour}`, with `Retrieval\Neighbour` holding the neighbour's chunk id and text. The application implements and aliases it; without an alias the expansion is a no-op. A typical implementation returns neighbours for uploaded and crawled documents and none for chunks without a document order; crawled pages need them as well, because, for example, the date of a calendar entry stands above the event heading and ends the previous chunk. The neighbour text is the neighbour's whole chunk content; other split parts of the hit's own chunk are not neighbours.

- **Order.** Hits are walked in rank order and `before` is tried before `after`, so the budget goes to the best hits first.
- **No duplicates.** A neighbour that is already in the context, as a hit or as a neighbour added for an earlier hit, is skipped.
- **Never cut.** A neighbour costs its length plus the two-character separator; one that does not fit the remaining budget is skipped whole, and a later, smaller neighbour may still fit.
- **The list stays.** Expansion changes only the content of a hit: count, order, score and metadata stay as retrieved. `sources[].content` (in `Message.sources`, the `sources` stream event and the `sources` of `agent_chat`) is the merged text as sent to the model.
- **Edges.** The first and last chunk of a document have one neighbour; a deleted neighbour is missing; an unknown or invalid chunk id has none.

#### Instruction

The context block of the system prompt starts with an instruction text, used literally (no placeholders). The bundle option `turn.context_instruction` (default `ContextRetriever::DEFAULT_INSTRUCTION`: answer only from the context, say so when it does not contain the answer, answer in the language of the question, reference sources as `[n]`) applies to paths without an agent. An agent version takes the text of `contextInstructions` for the effective language of the turn, else for its `defaultLanguage`, else the bundle option; an empty text counts as missing. A version stored without `contextInstructions` keeps the legacy text (`ContextRetriever::LEGACY_INSTRUCTION`), byte for byte.

#### Measurement

The evaluation measures `pool()`: fused, cut to the depth, uncapped and unexpanded (see [Retrieval metrics](evaluation.md#retrieval-metrics)). `Agent\RetrievalScope` carries collections, depth and the hybrid setting, not the cap or the expansion, so a neighbour can never turn a measured miss into a hit, and two versions that differ only in their context keys measure the same recall and MRR.

See also: [databases.md](databases.md), [configuration.md](configuration.md), [mcp.md](mcp.md), [document-extraction.md](document-extraction.md)
