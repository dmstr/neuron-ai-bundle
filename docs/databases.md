<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Databases and the knowledge base

[Documentation index](README.md) · [Package README](../README.md)

## Features by database and store

The knowledge base is decided once, when the container is built: it is loaded when `dmstr/neuron-pgvector-store` is installed (`DmstrNeuronAiBundle::knowledgeBaseInstalled()`); there is no configuration option for it. Everything else runs on PostgreSQL and on MySQL 8.

| Feature area | PostgreSQL with store | PostgreSQL without store | MySQL 8 without store |
|---|---|---|---|
| [Provider connections](provider-connections.md) and [model catalogue](provider-connections.md#model-catalogue) | yes | yes | yes |
| [MCP connections](mcp.md#mcp-servers-as-the-mcp-connection-type) and [tool catalogue](mcp.md#tool-catalogue) | yes | yes | yes |
| [Conversations](conversations.md), turns and [streaming](conversations.md#streaming) | yes, with retrieval | yes, without retrieval | yes, without retrieval |
| [Agents and versions](agents.md), agent chat, agent runner | yes | yes, versions without knowledge collections | yes, versions without knowledge collections |
| [Anonymous access](anonymous-and-public-access.md#anonymous-access) | yes | yes, releases without knowledge collections | yes, releases without knowledge collections |
| [Artifact tools](artifacts.md) | yes | yes | yes |
| [Evaluation](evaluation.md#evaluation) and [feedback](evaluation.md#feedback) | yes, all modes | mode `agent`, judge, human rating, comparison, replay, feedback; mode `retrieval` and retrieval-only runs answer 422 | as PostgreSQL without store |
| [OpenAI-compatible chat API](openai-compatible-api.md) and the stateless chat | yes | yes, without knowledge collections | yes, without knowledge collections |
| [Knowledge collections](knowledge-base.md#knowledge-collections) (`/api/admin/collections`, lock, delete) | yes | no | no |
| [Embeddings per model](knowledge-base.md#embeddings-per-model) and the index sync (`neuron:embedding:index:sync`) | yes | no | no |
| Retrieval and [hybrid search](knowledge-base.md#hybrid-search), [knowledge search](knowledge-base.md#knowledge-search) | yes | no | no |
| [Reindex to another model](knowledge-base.md#reindex-to-another-model) | yes | no | no |
| [RAG tools over MCP](mcp.md#rag-tools-over-mcp) | yes, with dmstr/mcp-endpoint-bundle | no | no |

With the store installed and a default Doctrine connection that is not PostgreSQL, the kernel refuses to boot with a `\LogicException` that names the platform (`Knowledge\KnowledgeBasePlatformCheck`, run on every kernel boot without connecting to the database).

Without the store the bundle registers no vector store, embedding (locator, index manager, `neuron:embedding:index:sync`), retrieval, reindex, collection lock or knowledge MCP service. `Entity\Collection` stays ORM-mapped and its table is created by the migrations, but it is no API resource: `/api/admin/collections` has no route and no OpenAPI path. The host needs no alias for `Reindex\ReindexSourceInterface`, and the turn runtime runs on `Conversation\NoKnowledgeBaseContextSource`, without retrieval. Every request that names knowledge collections answers 422 (`Knowledge\KnowledgeBaseUnavailableException`) instead of running without retrieval: agent candidates and publish, conversation creation, anonymous releases, turns on a pinned agent version that has collections, evaluation starts and stateless chats.
## MySQL 8

The core of the bundle, everything except the knowledge base, runs on MySQL 8; the GitHub workflow runs the suites on MySQL 8.4 without the store (see [Testing](development.md#testing)).

- **Version.** MySQL >= 8.0.19: the artifact upsert uses the row alias of `INSERT ... ON DUPLICATE KEY UPDATE` (`VALUES (...) AS incoming`), which MySQL has since 8.0.19, and the unique text keys and owner subjects use the collation `utf8mb4_0900_bin` (since 8.0.17). The bundle does not check the server version itself; name it in the connection URL (`serverVersion=8.4.11`), so DBAL picks the matching platform.
- **MariaDB is not supported.** It lacks `BIN_TO_UUID()` and the row alias of the upsert. `Doctrine\SqlPlatform`, through which the hand-written SQL of the core decides its platform, throws a `\LogicException` for MariaDB and every platform other than PostgreSQL and MySQL, on the first such statement (for example the turn lock). The migrations do not refuse MariaDB, because DBAL's MariaDB platform belongs to the MySQL family; do not run them there.
- **Connection in `utf8mb4`.** Use `charset=utf8mb4` in the URL and create the tables in `utf8mb4` as well: with a charset in the URL DoctrineBundle sets no default table options, and DBAL 3 then creates tables in `utf8` (utf8mb3). Set `doctrine.dbal.default_table_options` (`charset: utf8mb4`, a `utf8mb4` collation such as `utf8mb4_unicode_ci`), as the test kernel does.
- **UUIDs** are `BINARY(16)` columns (the Symfony `uuid` type); the API shows them as RFC 4122 strings as on PostgreSQL.
- **JSON fields.** MySQL stores JSON columns in its binary format and does not keep the key order of an object, so the JSON fields of a response (for example `requestData` of an evaluation question or the payloads of the catalogues) can list their keys in another order than they were written. The values are the same.
- **Timestamps** (`datetimetz`) are `DATETIME` columns without a zone. The hand-written SQL of the bundle writes and compares them in UTC; the ORM writes a date in the zone of its PHP object. Run the PHP processes of the host with the default timezone UTC (`date.timezone = UTC`), so both agree.
- **Binary collation of unique text keys and owner subjects.** Eleven columns use `utf8mb4_0900_bin` (`Doctrine\MySqlSchemaListener::BINARY_COLLATION_COLUMNS`): the unique text keys `neuron_agent.slug`, `neuron_collection.name`, `neuron_eval_question.key`, `neuron_provider_model.name`, `neuron_mcp_tool.name`, `neuron_artifact.owner_subject` and `neuron_artifact.path_lower`, and the owner subjects `neuron_conversation.owner_subject`, `neuron_conversation_replay.owner_subject`, `neuron_eval_run.owner_subject` and `neuron_feedback.subject`. They order byte-wise and compare exactly (case, accents and trailing spaces count), as PostgreSQL does. The owner subjects are in the list because ownership is exact, byte-wise equality: subjects that differ only in case, an accent or a trailing space are different owners on MySQL as on PostgreSQL, so `Alice` never sees the conversations of `alice`. An ordering by one of these columns therefore follows the bytes, not the language, and an exact match (`=`) is case-sensitive.
- **Connection names.** The names of provider and MCP connections live in `dmstr_api_configuration`, a table of dmstr/api-configuration-bundle whose collation the bundle does not change. The bundle compares them exactly in PHP instead: the uniqueness validators of provider and MCP connections, the resolution of a connection by name (`Provider\Connection\ProviderConnectionResolver`, `Mcp\McpConnectionResolver`) and the seed commands `neuron:provider:connection:seed` and `neuron:mcp:connection:seed`. `main` and `Main` are two connections on MySQL as on PostgreSQL.
- **Search filters on UUID relations.** API Platform's `SearchFilter` binds a plain UUID value of a UUID relation (`?conversation=<uuid>`) as text, which matches nothing on `BINARY(16)`, without an error. The bundle's resources with filterable UUID relations therefore declare `Filter\UuidAwareSearchFilter`, which delegates to the stock filter and binds UUID values through the `uuid` type; the filter parameters in OpenAPI and Hydra are unchanged.
- **Exact filters on free-text columns.** `exact` list filters on text columns without the binary collation (for example `?assignee=` of suggestions) compare with the collation of the table, so on MySQL they match case- and accent-insensitively, unlike PostgreSQL.
- **Generated columns.** The migration `Version20261201212304` (MySQL only) adds the STORED generated columns `neuron_agent_version.published_version_number` and `preview_candidate_hash` with the unique indexes `uniq_neuron_agent_version_agent_number` and `uniq_neuron_agent_version_agent_hash` (the partial unique indexes of PostgreSQL), and `neuron_artifact.path_lower_hash` (the binary SHA-256 of `path_lower`) with the unique index `uniq_neuron_artifact_owner_path_lower`, because `(owner_subject, path_lower)` exceeds the 3072 bytes of an InnoDB key in `utf8mb4`. The database maintains them, the ORM never writes them; `Doctrine\MySqlSchemaListener` adds the same columns, indexes and collations to the schema the ORM generates, so the schema diff stays empty.
- **Turn lock.** The turn lock is a MySQL user-level lock (`GET_LOCK()`, `IS_USED_LOCK()`), which is server-wide, not per database: its name is `neuron_turn:<16 hex digits of the SHA-256 of the database name>:<32 hex digits of the conversation UUID>`, so two databases on one server never block each other. Like the PostgreSQL advisory lock it belongs to the database session and does not work behind a transaction-pooling connection pooler.
- **DDL is not transactional.** MySQL commits every DDL statement implicitly, so the migrations run without a transaction there; a migration that fails halfway leaves the statements before the failure applied.

See also: [installation.md](installation.md), [migrations.md](migrations.md), [knowledge-base.md](knowledge-base.md)
