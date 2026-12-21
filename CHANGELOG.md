<!-- file generated with AI assistance: Claude Code - 2026-11-25 21:40:43 UTC -->

# Changelog

All notable changes to this bundle. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versions follow [SemVer](https://semver.org/) and come from the Git tags.

## [0.9.0] - 2026-12-21

### Changed

- Requires `dmstr/api-platform-utils-bundle` `^0.12.0` (was `^0.11`); the 0.11 line is no longer allowed. 0.12.0 adds the invalidation of the cached OpenAPI document and fixes the UUID lookups on PostgreSQL; nothing changes for this bundle with the default configuration.

## [0.8.1] - 2026-12-15

### Changed

- `neuron-core/neuron-ai` `>=4.1.35 <4.2` (was `>=4.1.11 <4.1.17`). The start node that closes open turns (neuron-ai 4.1.17 and later) is adapted: `Conversation\TurnStartNode`, installed by `TurnAgent::entryNodes()`, keeps a history that ends in tool results (a turn a terminal tool ended) closed, so the provider sees the replayed terminal turn unchanged instead of an added "My previous response was interrupted before it was completed." Any other open turn is closed by upstream's rule.
- README restructured into Introduction, Installation, Configuration, Usage and Features; the sections moved to `docs/` by feature (installation, databases, configuration, permissions, provider connections, MCP, knowledge base, conversations, anonymous and public access, agents, rules and gates, OpenAI-compatible API, evaluation, artifacts, document extraction, test seams, console commands, migrations, development), with a new `docs/architecture.md` and `docs/upgrading.md`.
- The permission contract is described without depending on a specific platform: `docs/permissions.md` explains the `za7_core.permission` tag and shows a minimal voter that leaves the owner attributes to `Security\ConversationVoter`.
- The package description names the whole feature set.

### Security

- Installable again with Composer's default advisory blocking: every `neuron-core/neuron-ai` release the former bound allowed carries PKSA-7sbw-27r2-rksy and PKSA-v9n6-t7d1-c4nb (`MySQLWriteTool`/`PGSQLWriteTool` run any SQL the model sends, fixed in 4.1.34). The bundle does not use these tools.

### Fixed

- Documentation: public agents and the share report (since 0.4.0) are documented, including the access control rows they need; the migration count is 39 (`Version20261202120000` was missing); the route import names the share route; the container parameter `dmstr_neuron_ai.openai_compatible.owned_by` is listed; the PHP extensions required through `phpoffice/phpspreadsheet` are named.

## [0.8.0] - 2026-12-15

No action is needed on upgrade: no migration, no configuration change. A `Chat\ToolArgumentGuard` built without the new constructor argument decides exactly as in 0.7.0, and runs without a guard are unchanged.

### Added
- Allowed argument names per tool for the tool argument guard: `new ToolArgumentGuard($arguments, $allowed, $additionalArguments, $rewriter, $allowedArguments)` (new optional fifth constructor argument, default `[]`, exposed as `$allowedArguments`) maps a tool to the complete list of argument names its calls may carry. A call of such a tool with any other key in its inputs, also one the tool's schema does not declare, is refused by name only (a value `null`, `false`, `[]` or `0` counts as sent; a numeric JSON key is compared as its string). The check runs after the tool's entry in the map and before its project arguments, so a call refused by name never reaches the rewriter, and the guard checks the names again on a re-bound rewrite. The tool error names the argument only when it matches `[A-Za-z0-9_.-]` and has at most 64 characters (`Tool "<name>" is refused: the argument "<argument>" is not accepted in this run.`), otherwise `Tool "<name>" is refused: one of its arguments is not accepted in this run.`; never a value. The constructor rejects a list for a tool without a mapped argument, a list without the tool's mapped or additional arguments, empty or non-string names and a value that is not a list. A tool without a list, and the checks of the project arguments, are unchanged.

## [0.7.1] - 2026-12-15

### Changed

- Requires `dmstr/openapi-json-schema-bundle` `^0.7.0`; `^0.6` is no longer allowed. It installs only next to the releases of `dmstr/api-configuration-bundle` and `dmstr/symfony-job-queue-bundle` that allow 0.7 as well. Where the bundle queues a job with an operation name (reindex, replay, evaluation, scans), input that violates the schema is rejected by `dmstr/symfony-job-queue-bundle` with the dependency's `InputValidationException` instead of Symfony's `UnprocessableEntityHttpException`; status code (422) and message are unchanged.
- Development: `dmstr/mcp-endpoint-bundle` is required as `^0.2.1` instead of `^0.1.1` (`require-dev`), the first release that allows `dmstr/openapi-json-schema-bundle` 0.7; the knowledge MCP tools are tested against it.

## [0.7.0] - 2026-12-14

No action is needed on upgrade: no migration, no configuration change. A `Chat\ToolArgumentGuard` built without the two new constructor arguments decides exactly as in 0.6.0, and runs without a guard are unchanged.

### Added
- Additional project arguments per tool for the tool argument guard: `new ToolArgumentGuard($arguments, $allowed, $additionalArguments)` (new optional third constructor argument, default `[]`, exposed as `$additionalArguments`) lists, per mapped tool, further argument names that identify a tenant or project (a `target_project_id` next to `project_id`). After the mapped argument, each one is checked fail-closed: an argument the tool's schema does not declare refuses the call, absent or null passes, any other value gets the same check as the mapped argument (int or string, allowed as a string, on the cast value). The constructor rejects empty or non-string names, a non-list value, an entry for a tool without a mapped argument and the mapped argument itself. `ToolArgumentGuard::guardedArguments()` returns the mapped and the additional arguments of a tool.
- An input rewrite hook for the tool argument guard: the new interface `Chat\ToolInputRewriter` (`rewrite(string $tool, array $inputs): array`) is the new optional fourth constructor argument of `Chat\ToolArgumentGuard` (default null, exposed as `$rewriter`). `Chat\GuardedTool` hands it the bound inputs of a call the guard allowed and runs the tool with the result. A refused call and a call whose input the tool rejected while binding never reach the rewriter, so a rewrite never turns an invalid call into a valid one. The new exception `Chat\ToolInputRefused` refuses a call with its message as the tool error; any other exception refuses it with a generic reason, without its message. The result is checked by `ToolArgumentGuard::rewriteRefusal()`: same key set, guarded arguments strictly unchanged, every changed value keeps its type (a string stays a string, a list a list of the same length with elements of the same types, recursively). A changed result is bound again on the per-call clone and checked by the guard again before the tool runs. Every refusal is a tool error for the model only, as before.

## [0.6.0] - 2026-12-11

No action is needed on upgrade: no migration, no configuration change. Runs without the new option send the same system prompt as in 0.5.0.

### Added
- A per-run system block for PHP callers of `Chat\AgentRunner`: `new AgentRunOptions(systemBlock: $text)` (the new last constructor argument of `Chat\AgentRunOptions`, default null) gives one run an additional system block next to the agent version's instructions, for a caller that passes structured context of the run (an event, a record, the state of a process) without changing the version and without adding a message. The text reaches the answer call verbatim as a text block of its own in the system prompt: after the instructions block (neuron-ai's default instructions when the run has no instructions, context or schema instruction) and before the blocks added during the run (toolkit guidelines, the forced-close instruction). It is honoured by `run()`, `runVersion()`, `runConfigured()`, `execute()` and `executeConfigured()`; a pre-answer rule that answers still calls no provider, and the answer gates (injection guard, answerability check, follow-up questions) keep their own system prompt and never see the block. Null or a string that is empty after `trim()` means no block. The reported instructions (`TurnResult::$instructions`) stay the instructions text without the block, and nothing stored or returned by the REST API changes.
- Underneath, `Conversation\TurnRequest` has the new last constructor argument `systemBlock` (kept by `withContext()`) and `ChatService::chatConfigured()` the new optional parameter `$systemBlock`. Only the stateless agent run sets it: `POST /agents/{id}/chat`, the conversation turn and its stream reject a `systemBlock` body property with 422 as any unknown property, the OpenAI-compatible chat API ignores it, and the evaluation judge never sets it.

## [0.5.0] - 2026-12-08

Upgrade: raise the constraint on this bundle and update the four dmstr bundles below together with it (`composer update 'dmstr/*'`). Set `api_platform.serializer.hydra_prefix: true`, or switch the per-caller filter of dmstr/api-platform-utils-bundle off (`dmstr_api_platform_utils.discovery.filter_operations_by_security: false`); otherwise `/api/docs.jsonld` is answered without classes. Run `bin/console cache:pool:clear cache.app` after the update, as dmstr/api-configuration-bundle 0.8.0 asks. No migration of this bundle. A host coming from 0.3.x also follows the upgrade note of 0.4.0.

### Changed
- A host that serves the knowledge base as MCP tools needs `dmstr/mcp-endpoint-bundle` 0.1.1 or later, the first release that installs next to `dmstr/openapi-json-schema-bundle` 0.6; the development requirement is `^0.1.1`.

- **Breaking:** the dmstr dependencies are raised to `dmstr/api-configuration-bundle` `^0.9` (was `^0.7`), `dmstr/api-platform-utils-bundle` `^0.11` (was `^0.6`), `dmstr/openapi-json-schema-bundle` `^0.6` (was `^0.5`) and `dmstr/symfony-job-queue-bundle` `^0.8` (was `^0.6`). A host that pins an older version of one of them stays on 0.4.0. What these releases change for clients and hosts is in their changelogs; the parts that reach the bundle's API are listed here.
- The 25 operations of the bundle below a resource (every URI template deeper than `/resource` or `/resource/{id}`: the agent actions `publish`, `rollback` and `chat`, the conversation turn, cancel, replay and replay run, the anonymous and public conversation starts, the message list of a conversation, the collection reindex, cancel, lock and unlock, the evaluation start, cancel, compare, evaluate and rate, the scans and syncs of the MCP tool and provider model catalogues and the options schema of a provider model) carry `extraProperties: ['custom_action' => true]` (`Dmstr\ApiPlatformUtils\Metadata\CustomAction::MARKER`). dmstr/api-platform-utils-bundle 0.8 and later announce an operation as `schema:Action` in `/api/docs.jsonld` only with this marker, so these operations keep `@type` `schema:Action` and their operation name as `hydra:title`, and admin clients keep listing them as actions; without the marker they would have lost both. No other operation is marked, and none was an action before. `tests/Unit/Metadata/CustomActionMarkerTest.php` guards the list.
- Discovery documents follow dmstr/api-platform-utils-bundle 0.9 to 0.11: the OpenAPI document, `/api/docs.jsonld`, the entrypoint `/api` and `/api/contexts/Entrypoint` show each caller only the bundle's operations its permissions allow, and they are sent `Cache-Control: private` with `Vary: Authorization`. An anonymous caller, or one without the `neuronai:*` permissions, sees fewer or none of the bundle's operations; the operations themselves, their security and their responses are unchanged. Clients reload these documents after login.
- The job queue validates the job input of the two scans that are queued with an operation name, `mcp_tool_scan` and `provider_model_scan`, against the bundle's scan schemas through the input-schema resolver chain (dmstr/symfony-job-queue-bundle 0.7). The bundle still validates the request body itself first, so the scan endpoints answer as before: malformed JSON 400, a schema violation or an unusable connection 422, and no job is created. The other jobs of the bundle (reindex, evaluation start and evaluate, replay) are queued without an operation name and are not validated by the job queue, as before.
- Tests: `phpunit.dist.xml` sets `memory_limit` to 512M (the integration suite peaks near 200 MB) and ignores indirect deprecations, that is deprecations third-party code raises in third-party code (dmstr/api-platform-utils-bundle 0.11 calls `SplObjectStorage::contains()` and `attach()`, deprecated in PHP 8.5); deprecations raised in or through `src/` still fail the run.

### Fixed
- `ShareToken` (public conversations, since 0.4.0) no longer throws in its constructor when `anonymous.address_hash_key` is empty; the key is checked when a share is created or verified, like `ClientAddressHasher`. A host without the key and with anonymous creation switched off got a 500 instead of the 403 on `POST /conversations/anonymous`, because the container could not build the creation service.

## [0.4.0] - 2026-12-03

Upgrade: run `doctrine:migrations:migrate` (`Version20261202120000`, three agent columns, both switches off for existing agents) and raise the constraint on this bundle to `^0.4`. A host that builds its own `AnonymousAccessPolicy` can pass `publicCallsPerAddressAndHour`; the argument is optional. Clients of anonymous conversations get fewer fields, see Changed.

### Added

- Public agents: an agent with `publicAccess` can be chatted with by its slug without credentials. `POST /public/agents/{slug}/conversations` (optional body `{"language": "<tag>"}`, one of the agent's languages) starts an anonymous conversation and returns its capability token and a read-only `share` id; turns and the stream use the existing anonymous routes. RAG collections of the agent version work in public conversations; its MCP tools only when the agent also has `publicMcpTools` on, and never those of a restricted connection (`restricted: true` or `auth_type: client_credentials`), which are left out with a warning. Not public, disabled or unknown: 404.
- One call limit per client address and public agent (new conversations plus turns, sliding hour, 429 with `Retry-After`): `publicCallsPerAddressAndHour` on the agent, the global anonymous setting as default. The migration `Version20261202120000` adds `public_access`, `public_calls_per_address_and_hour` and `public_mcp_tools` to the agents (both switches off for existing agents).
- `GET /public/shares/{share}`: the latest complete answer of a public conversation (`language`, `answer.content`, `answer.structured`), optionally filtered by `?kind=` on `structured.kind`; counts on the call limit. Share ids are HMAC-signed with `dmstr_neuron_ai.anonymous.address_hash_key`, nothing is stored.

### Changed

- **Breaking:** capability-token callers see public fields only: messages without provider, model, usage, tool input and results, errors and response schema, sources reduced to the keys of the public stream, and no reasoning or tool-call messages; conversations without provider, model, collections, MCP connections, agent version, owner, token usage and connection. The anonymous and public start responses use the same reduced conversation. A client that read these fields from an anonymous conversation gets them no longer.
- **Breaking:** the stream of every anonymous conversation, not only of a public one, carries only the events a visitor needs, through an allowlist: `reasoning`, `tool_call`, `tool_result` and any type a later version adds are dropped; `done` has no provider, model, connection or usage; `terminal_tool`, `rule`, `limit` and `turn_limit` keep the answer or reason but not the tool name, call id, rule name, match or tool-call counts; every listed type keeps only its documented keys; `error` has a generic message. The stored events stay complete.

## [0.3.2] - 2026-12-02

No action is needed on upgrade.

### Fixed

- Disabled anonymous creation without an address hash key: `Anonymous\ClientAddressHasher` rejected an empty `anonymous.address_hash_key` in its constructor, so in a host that disables anonymous conversations (creation limit 0 in its `AnonymousAccessPolicy`) and therefore sets no key, the creation service could not be built and `POST /conversations/anonymous` answered 500 instead of the 403 of the disabled creation. The empty key is now rejected when an address is hashed, which the creation does only after the limit check; with creation enabled and an empty key the request still fails instead of hashing with a guessable key.

## [0.3.1] - 2026-12-02

No action is needed on upgrade.

### Fixed

- Host application resources: the bundle prepended its resource directories to `api_platform.mapping.paths`. API Platform adds the application's default resource directories (`src/Entity`, `src/ApiResource`, `config/api_platform`) only while that list is empty, so an application that relied on these defaults lost all of its own API Platform resources, and their routes answered 404. The bundle no longer touches `api_platform.mapping.paths`: API Platform discovers `src/Entity` through the registered bundle, and the new compiler pass `DependencyInjection\ResourceClassDirectoriesPass` appends the bundle's other resource directories (`src/Anonymous`, and `src/Mcp/Server/Resource` with the knowledge base and dmstr/mcp-endpoint-bundle) to `api_platform.resource_class_directories`. The bundle's resources, routes and OpenAPI paths are unchanged. An application that added its own `api_platform.mapping.paths` as a workaround can keep or drop it.

## [0.3.0] - 2026-12-02

### Changed

- **Breaking:** dmstr/neuron-pgvector-store moves from `require` to `require-dev` and `suggest`, and the knowledge base loads only when the package is installed. A host application that uses the knowledge base on PostgreSQL has to require `dmstr/neuron-pgvector-store` itself; existing hosts raise their constraint on this bundle to `^0.3`.
- The 37 migrations `Version20260930054249` to `Version20261120090000` describe their changes through the Doctrine schema API, with one SQL branch per platform where the API cannot give the same result (column order, renames, data rewrites, partial unique indexes). Class names and order are unchanged, so an existing installation runs no executed version again and misses none; on PostgreSQL the schema after each version equals that of 0.2.0, which the GitHub Action checks version by version (`tests/Migration/schema-equality.sh`). The rewrites of legacy rows run on PostgreSQL only. On MySQL the migrations run without a transaction (`isTransactional()` is false), because DDL commits implicitly there.
- Host note: doctrine/migrations introspects the whole database before each migration, and the migrations describe their changes on that introspected schema. A host with a table of a column type DBAL does not know (for example the `vector` column of the store table) needs that type in `doctrine.dbal.mapping_types` or the table outside its `schema_filter`, otherwise `doctrine:migrations:migrate` can fail with `Unknown database type vector requested`. The schema API writes the type comments (`(DC2Type:…)`) only when the host does not set `doctrine.dbal.disable_type_comments`.
- The hand-written SQL of the core (turn lock, artifact upsert, stream events, model filters, the provider connection delete guard, run aggregates, the purges) decides its platform through `Doctrine\SqlPlatform`, binds UUID parameters through the `uuid` type and timestamps in UTC; the PostgreSQL statements stay as they were.
- Without dmstr/neuron-pgvector-store the bundle registers no vector store, embedding (locator, index manager, `neuron:embedding:index:sync`), retrieval, reindex, collection lock or knowledge MCP service; `Entity\Collection` stays ORM-mapped but is no API resource, so `/api/admin/collections` has no route and no OpenAPI path; the host needs no alias for `Reindex\ReindexSourceInterface`; the turn runtime runs on `Conversation\NoKnowledgeBaseContextSource`, without retrieval.
- Without dmstr/neuron-pgvector-store every request that names knowledge collections answers 422 (`Knowledge\KnowledgeBaseUnavailableException`) instead of running without retrieval: agent candidates and publish, conversation creation, anonymous releases, turns on a pinned agent version, evaluation starts and stateless chats.
- With dmstr/neuron-pgvector-store installed and a default Doctrine connection that is not PostgreSQL, the kernel refuses to boot with a `\LogicException` that names the platform.
- Host note: `Retrieval\CollectionReferenceResolver::namesByIds()` asks the entity manager's connection for its platform, so a host's own test double of the entity manager needs a `getConnection()` that returns a connection with a database platform. Constructor and signature are unchanged.
- The turn runtime (chat, conversations, evaluation) depends on `Conversation\ContextSourceInterface` instead of `Conversation\ContextRetriever`. No behaviour change with the knowledge base installed.
- The PHPUnit suites and the GitHub Action run in three forms: with dmstr/neuron-pgvector-store on PostgreSQL with pgvector, with the package removed on PostgreSQL without the extension, and with the package removed on MySQL 8.4. Tests that need the knowledge base are in the group `knowledge-base`, which the runs without the package exclude; tests of what happens on PostgreSQL only (the data rewrites of the migrations) are in the group `postgresql`, which the MySQL run excludes as well.

### Added

- MySQL 8 support for everything except the knowledge base, MySQL >= 8.0.19 (the artifact upsert uses the row alias of `INSERT ... ON DUPLICATE KEY UPDATE`); supported and tested in the GitHub Action on MySQL 8.4. MariaDB is not supported. On MySQL the turn lock is a user-level lock (`GET_LOCK()`) whose name carries a prefix per database, UUIDs are `BINARY(16)`, timestamps are `DATETIME` written in UTC by the bundle's own SQL (run the host with the PHP default timezone UTC), JSON objects come back with the key order of MySQL, and eleven columns use the binary collation `utf8mb4_0900_bin`: the text columns of the unique keys and the owner subjects of conversations, replays, evaluation runs and feedback, because ownership is exact, byte-wise equality, so subjects that differ only in case, an accent or a trailing space are different owners on MySQL as on PostgreSQL. Connection names in `dmstr_api_configuration`, whose collation the bundle does not change, are compared exactly in PHP (uniqueness validators, name resolution, seed commands), so `main` and `Main` can coexist on MySQL as on PostgreSQL. Connect with `charset=utf8mb4` and set `utf8mb4` default table options; see the README section "MySQL 8".
- The migration `Version20261201212304`, MySQL only: STORED generated columns with unique indexes for the two partial unique indexes of the agent versions and for the artifact path key, and the binary collation of the unique text keys and the owner subjects. On PostgreSQL it runs no statement and is recorded as executed.
- `Doctrine\MySqlSchemaListener`, which adds the generated columns, their indexes and the collations to the schema the ORM generates on MySQL, so the schema diff stays empty there; `Doctrine\SqlPlatform` (internal), the one place that tells the platforms apart.
- `Filter\UuidAwareSearchFilter`, API Platform's search filter with UUID values bound through the `uuid` type: the stock filter binds a plain UUID value of a UUID relation as text, which matches nothing on the `BINARY(16)` columns of MySQL. The bundle's resources with filterable UUID relations use it; the filter parameters in OpenAPI and Hydra are unchanged.

- `Knowledge\KnowledgeBaseAvailability` (whether the knowledge base is installed, and the one rejection of named collections without it) and `Knowledge\KnowledgeBaseUnavailableException` (422).
- `Conversation\ContextSourceInterface`, the port of the turn runtime for the context of a turn, implemented by `Conversation\ContextRetriever` and, without the knowledge base, `Conversation\NoKnowledgeBaseContextSource`.
- `Conversation\ContextInstructions`, the context instructions independent of any knowledge source (`ContextRetriever` keeps its constants as aliases), and `Entity\KeywordLanguages`, the allowed keyword languages of a collection without the store package.

## [0.2.0] - 2026-11-28

### Added

- The agent runner `Chat\AgentRunner` (service id = class name): one stateless turn on an agent version without HTTP request, security token or user, with the rules, gates and `Chat\AgentChatResult` of `POST /agents/{id}/chat`, for queue workers and commands. Entries `run()`, `runVersion()` and `runConfigured()`, and `execute()` and `executeConfigured()` returning the raw result; headless callers get the exceptions of the agent chat.
- The run options `Chat\AgentRunOptions` (`variables`, `language`, `maxToolCalls`, `rules`, `gates`, `toolGuard`) and the raw result `Chat\AgentRunResult` (configuration, and either the deciding rule outcome or the array of `ChatService::chatConfigured()`).
- The per-run tool argument guard `Chat\ToolArgumentGuard` with the wrapper `Chat\GuardedTool`: per tool the one argument that names the tenant or project of a call and the allowed values; a call outside them is refused before the tool runs (an MCP tool neither connects nor sends) and returned to the model as a tool error. Unrelated to restricted MCP connections and retrieval scopes.
- `Agent\TurnConfiguration::withTools()`: a copy of the configuration with another tool list.

### Changed

- `Chat\AgentChat` and `Evaluation\Judge` run on `Chat\AgentRunner`; their constructors take it as an optional last argument and build one from their other arguments without it. No behaviour change.

## [0.1.0] - 2026-11-25

Initial public release.

### Added

- Provider connections of the types `ollama` (chat and embeddings, authentication `none`, `bearer` or `client_credentials`) and `anthropic` (chat) on dmstr/api-configuration-bundle, with health probes, the seed command `neuron:provider:connection:seed`, the delete guard `Doctrine\ProviderConnectionDeleteGuard` and an optional allow-list `tool_models` per connection.
- The model catalogue `Entity\Refs\ProviderModel` under `/api/refs/provider_models` (scan, sync, capabilities, options schema) with the commands `neuron:provider-models:scan` and `neuron:provider-models:sync`.
- The embedding model registry (`embeddings.models`, default `nomic-embed-text`, `mxbai-embed-large`, `bge-m3`) with per-model task prefixes, model-agnostic pgvector store wiring through dmstr/neuron-pgvector-store, per-model vector indexes (`neuron:embedding:index:sync`) and hybrid search (reciprocal rank fusion of keyword and vector lists).
- Knowledge collections under `/api/admin/collections` with lock and unlock, delete with content and reindex to another model.
- The `mcp` connection type (authentication `none`, `bearer`, `header`, `client_credentials`, `forward_jwt`; restricted connections), the tool catalogue `Entity\Refs\McpTool` under `/api/refs/mcp_tools` with scan and sync, the seed command `neuron:mcp:connection:seed`, and the RAG tools `rag_list_collections`, `rag_search` and `rag_get_context` for dmstr/mcp-endpoint-bundle.
- Conversations with persisted messages, a bounded tool loop, terminal tools, a user-turn limit, structured outputs, streaming with resume and cancel, and anonymous conversations with a capability token, limits and a scheduled purge (`neuron:anonymous:purge`).
- Agents and versions with publish, rollback and preview versions (`neuron:agent:previews:purge`), model options, pre-answer rules, output templates, answer gates (prompt-injection guard, answerability check, follow-up suggestions), context shaping, an agent chat and artifact tools.
- An OpenAI-compatible chat API (`GET /api/v1/models`, `POST /api/v1/chat/completions`) on the published agents; the `owned_by` value of the model list is the bundle option `dmstr_neuron_ai.openai_compatible.owned_by` with the default `dmstr`.
- Evaluation of agent versions: questions (`neuron:eval:questions:import`), batch and retrieval-only runs with retrieval metrics, single executions, an AI judge, human ratings, run comparison and conversation replay; feedback on conversations and messages with review.
- The stateless chat service `Chat\ChatService` on the shared turn runner, and kernel-free document extraction (text with frontmatter, PDF, spreadsheets) and heading-aware chunking.
- The host application ports, among them the mandatory `Reindex\ReindexSourceInterface`; see the README.
- The permissions `neuronai:<resource>:<action>` (`Security\Permissions`), announced at the container tag `za7_core.permission`; the host application maps them to roles in `za7_core.permissions` and provides the voter.
- The test seams in `Dmstr\NeuronAiBundle\Testing` (fake provider factory, embeddings, model lister and describer, MCP transport, JWT provider, fixture mode). `Testing\ConfigSecretsFixture` uses a neutral, publicly known insecure test key.
- The 37 migrations of the namespace `Dmstr\NeuronAiBundle\Migrations` (`Version20260930054249` to `Version20261120090000`, PostgreSQL), which create and change only the `neuron_*` tables.
- PHPUnit suites `unit` and `integration` (test kernel with neutral test roles and in-memory port doubles, PostgreSQL with pgvector for the group `database`) and a GitHub Action.

### Requirements

- Licence: MIT.
- PHP >= 8.5, Symfony 7.4, `api-platform/core` >=4.4.8 (^4.4.8), Doctrine ORM 3, Doctrine DBAL 3, PostgreSQL with pgvector >= 0.8, `dmstr/neuron-pgvector-store` ^0.1.
- `neuron-core/neuron-ai` `>=4.1.11 <4.1.17`: 4.1.17 adds `ClosesOpenTurn`, which inserts a synthetic assistant message when a terminal turn is replayed and changes the history the provider sees; not supported yet.
- `dmstr/api-configuration-bundle` ^0.7, `dmstr/api-platform-utils-bundle` ^0.6, `dmstr/openapi-json-schema-bundle` ^0.5, `dmstr/symfony-job-queue-bundle` ^0.6.
- `symfony/lock` is required (no longer optional): the creation limit of anonymous conversations, the artifact quota and the `neuron` schedule use `lock.factory`.
- Suggested: `phpunit/phpunit` for the test helpers in `src/Testing/`, `dmstr/mcp-endpoint-bundle` for the RAG tools, `lexik/jwt-authentication-bundle` for JWT authentication next to capability tokens.

[Unreleased]: https://github.com/dmstr/neuron-ai-bundle/compare/0.9.0...HEAD
[0.9.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.8.1...0.9.0
[0.8.1]: https://github.com/dmstr/neuron-ai-bundle/compare/0.8.0...0.8.1
[0.8.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.7.1...0.8.0
[0.7.1]: https://github.com/dmstr/neuron-ai-bundle/compare/0.7.0...0.7.1
[0.7.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.6.0...0.7.0
[0.6.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.5.0...0.6.0
[0.5.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.4.0...0.5.0
[0.4.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.3.2...0.4.0
[0.3.2]: https://github.com/dmstr/neuron-ai-bundle/compare/0.3.1...0.3.2
[0.3.1]: https://github.com/dmstr/neuron-ai-bundle/compare/0.3.0...0.3.1
[0.3.0]: https://github.com/dmstr/neuron-ai-bundle/compare/0.2.0...0.3.0
[0.2.0]: https://github.com/dmstr/neuron-ai-bundle/releases/tag/0.2.0
[0.1.0]: https://github.com/dmstr/neuron-ai-bundle/releases/tag/0.1.0
