<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Installation

[Documentation index](README.md) · [Package README](../README.md)

## Requirements

- PHP >= 8.5 with `ext-json`, `ext-mbstring` and `ext-pdo`; the spreadsheet extractor's dependency `phpoffice/phpspreadsheet` adds `ext-gd`, `ext-zip`, `ext-xml` and further standard extensions (`ext-dom`, `ext-fileinfo`, `ext-iconv`, `ext-simplexml`, `ext-xmlreader`, `ext-xmlwriter`, `ext-zlib`), which Composer checks on install
- Symfony 7.4 (FrameworkBundle, SecurityBundle, Messenger, Scheduler, RateLimiter, Lock), Doctrine ORM 3 with DBAL 3 and DoctrineMigrationsBundle, `gedmo/doctrine-extensions` (the audited fields are `#[Gedmo\Versioned]`)
- A database reached through the host's default DBAL connection: PostgreSQL (`ext-pdo_pgsql`) or MySQL >= 8.0.19 (`ext-pdo_mysql`, see [MySQL 8](databases.md#mysql-8)); MariaDB and other databases are not supported
- API Platform `^4.4.8`
- [`neuron-core/neuron-ai`](https://github.com/neuron-core/neuron-ai) `>=4.1.35 <4.2`: the releases before 4.1.34 carry the advisories PKSA-7sbw-27r2-rksy and PKSA-v9n6-t7d1-c4nb, which Composer blocks by default; the turn-closing of 4.1.17 and later is adapted, see [Conversations](conversations.md)
- For the knowledge base only: [`dmstr/neuron-pgvector-store`](https://github.com/dmstr/neuron-pgvector-store) (a `suggest` of this bundle, required by the host itself) and PostgreSQL with [pgvector](https://github.com/pgvector/pgvector) >= 0.8, see [Features by database and store](databases.md#features-by-database-and-store)
- The dmstr bundles it builds on, installed as dependencies: [`dmstr/api-configuration-bundle`](https://github.com/dmstr/api-configuration-bundle) `^0.9` (connections), [`dmstr/api-platform-utils-bundle`](https://github.com/dmstr/api-platform-utils-bundle) `^0.11` (secret encryption, custom actions, discovery documents filtered per caller), [`dmstr/openapi-json-schema-bundle`](https://github.com/dmstr/openapi-json-schema-bundle) `^0.7.0` (input schemas) and [`dmstr/symfony-job-queue-bundle`](https://github.com/dmstr/symfony-job-queue-bundle) `^0.8` (background jobs on Messenger)
- `symfony/lock` (required): the creation limit of anonymous conversations, the artifact quota and the `neuron` schedule use `lock.factory`; configure a store shared by all PHP processes
- With the knowledge base: an implementation of `Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface`, see [Host application ports](#host-application-ports)
- A security voter for the bundle's permissions, see [Permissions](permissions.md)
- Optional: [`dmstr/mcp-endpoint-bundle`](https://github.com/dmstr/mcp-endpoint-bundle) to serve the RAG tools over MCP (with the knowledge base), `lexik/jwt-authentication-bundle` for JWT authentication next to capability tokens and for `forward_jwt` MCP connections, `phpunit/phpunit` for the test helpers in `src/Testing/` (none of them is registered as a service)
## Steps

```bash
composer require dmstr/neuron-ai-bundle
```

A host that wants the knowledge base (PostgreSQL with pgvector only) requires the store package itself; the bundle lists it as a `suggest` only:

```bash
composer require dmstr/neuron-pgvector-store
```

Register the bundle in `config/bundles.php` after the bundles it builds on (Symfony Flex adds most of them):

```php
Dmstr\NeuronAiBundle\DmstrNeuronAiBundle::class => ['all' => true],
```

The bundle prepends its Doctrine ORM mapping (alias `DmstrNeuronAi`), its migrations path (namespace `Dmstr\NeuronAiBundle\Migrations`), the validation mapping `config/validator/ApiConfiguration.xml`, and the cache pool `cache.neuron_provider_tokens`, so the host application configures none of them. API Platform discovers the bundle's resources through the registered bundle (its `src/Entity` directory), and a compiler pass of the bundle adds its other resource directories to `api_platform.resource_class_directories`; the bundle does not touch `api_platform.mapping.paths`, so the application's own paths, or API Platform's default directories when the application sets none, stay as they are. Import the plain Symfony routes (streamed turn and resume, the single execution of an evaluation question, the share report of public conversations, the OpenAI-compatible chat API) below the API prefix:

```yaml
# config/routes/dmstr_neuron_ai.yaml
dmstr_neuron_ai:
    resource: '@DmstrNeuronAiBundle/config/routes.php'
    prefix: /api
```

Run the migrations afterwards (see [Migrations](migrations.md)):

```bash
bin/console doctrine:migrations:migrate --no-interaction
```

With the knowledge base installed, one piece of wiring is always the host's: it must alias `Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface` to its own implementation, because the bundle does not know where the documents of a collection live; the container does not compile without it (without the knowledge base the reindexer is not registered and no alias is needed; see [Host application ports](#host-application-ports) and [Reindex to another model](knowledge-base.md#reindex-to-another-model)). Anonymous conversations need more application wiring (an access policy, the security firewall, a cache pool, a worker consuming `scheduler_neuron`); see [Anonymous access](anonymous-and-public-access.md#anonymous-access). Agents need the api firewall to cover their routes and, optionally, an alias for the application's limit defaults; see [Agent application wiring](agents.md#agent-application-wiring). Evaluation and feedback need the api firewall, the permission map and an alias for the application's evaluation settings; see [Evaluation application wiring](evaluation.md#evaluation-application-wiring).

The bundles this one builds on expect a few things from the host application that they do not register themselves, among them the encryption key `dmstr_api_platform_utils.credential_encryption.key` (see [Connection secrets and encryption](provider-connections.md#connection-secrets-and-encryption)) and, while dmstr/api-platform-utils-bundle filters the discovery documents per caller (its default), `api_platform.serializer.hydra_prefix: true`, without which `/api/docs.jsonld` is answered without classes; see their READMEs.

**Custom actions.** Every operation of the bundle below a resource (a URI template deeper than `/resource` or `/resource/{id}`, such as `POST /agents/{id}/publish` or `POST /refs/provider_models/scan`) carries `extraProperties: ['custom_action' => true]` (`Dmstr\ApiPlatformUtils\Metadata\CustomAction::MARKER`), so dmstr/api-platform-utils-bundle announces it as `schema:Action` in `/api/docs.jsonld` and admin clients list it as an action. No other operation is marked; `tests/Unit/Metadata/CustomActionMarkerTest.php` guards the list.

**Foreign tables with unknown column types.** doctrine/migrations introspects the whole database of the connection (as far as `doctrine.dbal.schema_filter` lets it) before each migration, and the bundle's migrations describe their changes on that introspected schema through the Doctrine schema API. A table of the host with a column type DBAL does not know, for example the `vector` column of the store table, makes `doctrine:migrations:migrate` fail with `Unknown database type vector requested`. Such a host maps the type (`doctrine.dbal.mapping_types`, for example `vector: vector` together with the DBAL type of dmstr/neuron-pgvector-store) or keeps the table out of the introspection with a `schema_filter`; the test kernel of this bundle does both. The migrations write the type comments (`(DC2Type:…)`) through the schema API only when the host does not set `doctrine.dbal.disable_type_comments`.
## Host application ports

The bundle declares ten ports for what only the host application knows. One is mandatory with the knowledge base, the others have a default or are optional (the bundle injects them with `nullOnInvalid()` and degrades as described). The first five matter only with the knowledge base (`dmstr/neuron-pgvector-store` installed, see [Features by database and store](databases.md#features-by-database-and-store)): without it the services that use the first three are not registered, and the last two act on retrieved sources, which a turn without the knowledge base does not have.

| Port | Required | Knowledge base only | Without an alias |
| --- | --- | --- | --- |
| `Reindex\ReindexSourceInterface` | **yes**, with the knowledge base | yes | the container does not compile (no default, no `nullOnInvalid()`); enumerates and embeds the documents of a collection for the reindex, see [Reindex to another model](knowledge-base.md#reindex-to-another-model). Without the knowledge base no alias is needed |
| `Knowledge\CollectionContentPurgerInterface` | no | yes | only empty collections can be deleted (409 otherwise), see [Deleting a collection](knowledge-base.md#deleting-a-collection) |
| `Mcp\Server\CollectionDocumentCounterInterface` | no, default `Mcp\Server\CollectionDocumentCounter` | yes | `documentCount` of `rag_list_collections` is counted in the store table and `chunkCount` is unknown, see [Tools](mcp.md#tools) |
| `Retrieval\NeighbourSourceInterface` | no | yes | the neighbour expansion and the neighbours of `rag_get_context` are a no-op, see [Neighbour expansion](knowledge-base.md#neighbour-expansion) |
| `Retrieval\SourceFreshnessInterface` | no | yes | the sources of the agent chat carry no `checkedAt` and `changedAt`, see [Agent chat](agents.md#agent-chat) |
| `Anonymous\AnonymousAccessPolicyInterface` | no | no | anonymous creation and anonymous turns answer 503, see [Access policy](anonymous-and-public-access.md#access-policy) |
| `Agent\AgentLimitDefaultsInterface` | no | no | no application default between the version and the bundle default, see [Limit defaults](agents.md#limit-defaults) |
| `Agent\Preview\AgentPreviewRetentionInterface` | no | no | previews are never purged, every purge run logs a warning, see [Preview versions](agents.md#preview-versions) |
| `Artifact\ArtifactLimitsInterface` | no, default `Artifact\DefaultArtifactLimits` | no | the bundle's artifact limits apply, see [Artifact tools](artifacts.md) |
| `Evaluation\EvaluationSettingsInterface` | no | no | no judge, no human rating schema and no human rating comparison; feedback uses the bundle default of 30 submissions per subject and hour, see [Evaluation settings](evaluation.md#evaluation-settings) |

All names are relative to `Dmstr\NeuronAiBundle\`. A minimal host with the knowledge base aliases the mandatory port only (a host without it needs no alias at all):

```yaml
# config/services.yaml
services:
    Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface: '@Acme\Knowledge\DocumentReindexSource'
```

Further interfaces with a bundle default can be replaced for tests or other transports: `Mcp\McpTransportFactoryInterface`, `Security\CurrentJwtProviderInterface`, `Provider\ModelListerInterface`, `Provider\ModelDescriberInterface` and the service `ProviderFactory` (see [Test seams](test-seams.md)).

See also: [configuration.md](configuration.md), [databases.md](databases.md), [permissions.md](permissions.md), [upgrading.md](upgrading.md)
