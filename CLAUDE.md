<!-- file generated with AI assistance: Claude Code - 2026-11-25 21:40:43 UTC -->

# CLAUDE.md

This is a public open-source package maintained under github.com/dmstr.

Symfony bundle integrating the Neuron AI framework into an API Platform application, on PostgreSQL or MySQL 8: provider connections (`ollama`, `anthropic`) and their model catalogue, the optional knowledge base (embedding model registry, pgvector store wiring, knowledge collections; only with `dmstr/neuron-pgvector-store` installed, PostgreSQL only), the `mcp` connection type with its tool catalogue and the RAG tools over MCP, conversations with streaming and anonymous access, versioned agents, evaluation and feedback, the OpenAI-compatible chat API, document extraction and chunking, and test seams in `src/Testing/`. The host application owns documents, chunks and the vector store table and connects them through ports. See `README.md` for the concepts.

## Language policy

**Everything in this repository is in English**: commit messages, code, comments, documentation, test names and test data, and all communication about the repository (pull request titles and descriptions, code review, issues, and chat with the coding assistant). These packages are public and English-only; do not reference private projects, internal trackers or company internals.

## Requirements and tests

PHP >= 8.5 (see `composer.json`). The database is PostgreSQL or MySQL >= 8.0.19 (no MariaDB); the knowledge base needs `dmstr/neuron-pgvector-store` (`require-dev` and `suggest`) and PostgreSQL with pgvector. The PHPUnit suite (configuration `phpunit.dist.xml`) has two test suites:

- `unit` (`tests/Unit`): no kernel, no database. Run it with `vendor/bin/phpunit --testsuite unit`.
- `integration` (`tests/Integration`): boots the test kernel in `tests/Kernel` with the fakes of `src/Testing/` wired in. The schema is created by running the migrations, the bundle's own ones included. Without a server, run `vendor/bin/phpunit --testsuite integration --exclude-group database`.

Test groups: `database` needs the server from `DATABASE_URL` (PostgreSQL, with pgvector when the store package is installed, or MySQL); `knowledge-base` needs the store package and PostgreSQL with pgvector; `postgresql` tests what happens on PostgreSQL only (the data rewrites of the migrations). A test that needs the knowledge base goes into `knowledge-base`, a test of PostgreSQL-only behaviour into `postgresql`.

The GitHub workflow (`.github/workflows/tests.yml`) runs both suites in three forms: with the store on PostgreSQL with pgvector; with the store removed (`composer remove --dev`) on PostgreSQL without pgvector, `--exclude-group knowledge-base`; with the store removed on MySQL 8.4, `--exclude-group knowledge-base --exclude-group postgresql`. The form with the store also runs `tests/Migration/schema-equality.sh`, which migrates two empty PostgreSQL databases version by version, one from tag 0.2.0 and one from the checkout, and fails on the first version whose schema differs.

No test contacts a model server or an MCP server. Test helpers live only under `tests/` and `src/Testing/`; `src/Testing/` uses PHPUnit, which is a `suggest` of the package.

## Invariants

- The namespace `Dmstr\NeuronAiBundle`, the bundle class `DmstrNeuronAiBundle`, the configuration root `dmstr_neuron_ai`, the container parameters `dmstr_neuron_ai.*`, routes, operation names, console command names (prefix `neuron:`), stream event types and table names (`neuron_*`) are public API.
- The 38 migration classes `Dmstr\NeuronAiBundle\Migrations\Version20260930054249` to `Version20261201212304` and the migrations path in `DmstrNeuronAiBundle` never change: applications store the class names. The migrations create and change only `neuron_*` tables; the only foreign table they reference is `dmstr_api_configuration`, so they sort by class name after `Dmstr\ApiConfiguration\Migrations` and need no custom comparator. A new migration keeps a timestamp later than the existing ones.
- The first 37 versions (up to `Version20261120090000`, the content of 0.2.0) never change their PostgreSQL result: the schema comparison against tag 0.2.0 (`tests/Migration/schema-equality.sh`, run in the workflow) must stay green.
- A new migration uses the Doctrine schema API and supports PostgreSQL and MySQL 8; SQL only where the API cannot express the step, in one branch per platform, aborting on any other platform. `isTransactional()` is false on MySQL. On MySQL the ORM schema must match the migrations (`Doctrine\MySqlSchemaListener` for what the mapping cannot declare).
- A new column in a `neuron_*` table that holds a user or owner identifier compares exactly on both platforms: it gets a follow-up migration and an entry in `Doctrine\MySqlSchemaListener::BINARY_COLLATION_COLUMNS` (binary collation on MySQL); `tests/Unit/Doctrine/MySqlSchemaListenerTest.php` enforces it for column names ending in `subject`. Connection names (`dmstr_api_configuration.name`) are matched exactly in PHP through `Doctrine\ConnectionNames`.
- Filterable UUID relations of API resources declare `Filter\UuidAwareSearchFilter`, not the stock `SearchFilter`, which matches nothing for a plain UUID on MySQL.
- Hand-written SQL in the core branches through `Doctrine\SqlPlatform::isMySql()`, the one place that tells the platforms apart; it binds UUID parameters through the `uuid` type (lists through `SqlPlatform::uuidList()`) and timestamps in UTC (`SqlPlatform::utc()`, `utcNow()`).
- Whether the knowledge base is loaded is decided in one place, `DmstrNeuronAiBundle::knowledgeBaseInstalled()` (the store package is installed), when the container is built; it is no configuration option. Knowledge-base services are registered only in `registerKnowledgeBaseServices()`, their stand-ins in `registerNoKnowledgeBaseServices()`; every entry that accepts collections rejects them through `Knowledge\KnowledgeBaseAvailability` (422) without the knowledge base. With the store package on a database other than PostgreSQL the kernel does not boot (`Knowledge\KnowledgeBasePlatformCheck`).
- The bundle owns no document, chunk or vector store table: with the knowledge base, the store table (`store.table`) belongs to the host application and is excluded from the ORM schema (`Doctrine\ExcludeStoreTableListener`, registered only with the knowledge base).
- The bundle ships no implementation of `Reindex\ReindexSourceInterface`; with the knowledge base installed the host application aliases it, and the container does not compile without it. Without the knowledge base the reindexer is not registered and no alias is needed. Every other port has a default or is injected with `nullOnInvalid()`; keep it that way (see the port table in `README.md`).
- The bundle checks only permissions with `is_granted()`: the constants of `Dmstr\NeuronAiBundle\Security\Permissions`, tagged `za7_core.permission` in `config/services/security.php`, plus the owner attributes decided by `Security\ConversationVoter`. No `ROLE_*` name is checked in `src/` or `config/`; the host application maps permissions to roles through its own voter. The tag `za7_core.permission` and the parameters `za7_core.permissions` and `za7_core.permissions.registered` keep their names; a permission without a map entry is denied. A new permission gets a constant, a tag, a test and a README update in the same change.
- No fake or test fixture contacts a real provider, and secrets never appear in exception messages or logs.
- `neuron-core/neuron-ai` stays at `>=4.1.11 <4.1.17`: 4.1.17 adds `ClosesOpenTurn`, which inserts a synthetic assistant message when a terminal turn is replayed and changes the history the provider sees; lift the bound only together with support for it.
