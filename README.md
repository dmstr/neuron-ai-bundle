<!-- file generated with AI assistance: Claude Code - 2026-11-25 21:28:51 UTC -->

# dmstr/neuron-ai-bundle

[![Packagist](https://img.shields.io/packagist/v/dmstr/neuron-ai-bundle)](https://packagist.org/packages/dmstr/neuron-ai-bundle) [![Tests](https://github.com/dmstr/neuron-ai-bundle/actions/workflows/tests.yml/badge.svg)](https://github.com/dmstr/neuron-ai-bundle/actions/workflows/tests.yml) [![License](https://img.shields.io/packagist/l/dmstr/neuron-ai-bundle)](LICENSE)

Integrates the [Neuron AI](https://github.com/neuron-core/neuron-ai) framework into a Symfony and API Platform application: chat with models of `ollama` and `anthropic` connections, MCP tools, persisted and streamed conversations, versioned agents with rules and answer gates, anonymous and public chats, evaluation and feedback, and an OpenAI-compatible chat API. An optional knowledge base adds retrieval over pgvector. The bundle owns only its `neuron_*` tables; the documents, chunks and vector store of the knowledge base stay with the host application, which connects them through ports.

## Installation

Requirements: PHP >= 8.5, Symfony 7.4 (FrameworkBundle, SecurityBundle, Messenger, Scheduler, RateLimiter, Lock), API Platform `^4.4.8`, Doctrine ORM 3 with DBAL 3 and DoctrineMigrationsBundle, PostgreSQL or MySQL >= 8.0.19, `neuron-core/neuron-ai` `>=4.1.11 <4.1.17`, [dmstr/api-configuration-bundle](https://github.com/dmstr/api-configuration-bundle), [dmstr/api-platform-utils-bundle](https://github.com/dmstr/api-platform-utils-bundle), [dmstr/openapi-json-schema-bundle](https://github.com/dmstr/openapi-json-schema-bundle) and [dmstr/symfony-job-queue-bundle](https://github.com/dmstr/symfony-job-queue-bundle); for the knowledge base [dmstr/neuron-pgvector-store](https://github.com/dmstr/neuron-pgvector-store) and PostgreSQL with pgvector >= 0.8. Details and PHP extensions: [docs/installation.md](docs/installation.md).

```bash
composer require dmstr/neuron-ai-bundle
composer require dmstr/neuron-pgvector-store   # only for the knowledge base
```

Symfony Flex registers the bundle. Without Flex, add it to `config/bundles.php` after the bundles it builds on:

```php
Symfony\Bundle\FrameworkBundle\FrameworkBundle::class => ['all' => true],
Symfony\Bundle\SecurityBundle\SecurityBundle::class => ['all' => true],
Doctrine\Bundle\DoctrineBundle\DoctrineBundle::class => ['all' => true],
Doctrine\Bundle\MigrationsBundle\DoctrineMigrationsBundle::class => ['all' => true],
ApiPlatform\Symfony\Bundle\ApiPlatformBundle::class => ['all' => true],
Dmstr\OpenApiJsonSchema\OpenApiJsonSchemaBundle::class => ['all' => true],
Dmstr\ApiPlatformUtils\ApiPlatformUtilsBundle::class => ['all' => true],
Dmstr\ApiConfiguration\ApiConfigurationBundle::class => ['all' => true],
Dmstr\SymfonyJobQueue\SymfonyJobQueueBundle::class => ['all' => true],
Dmstr\NeuronAiBundle\DmstrNeuronAiBundle::class => ['all' => true],
```

Import the plain routes (stream, evaluation execute, public share report, OpenAI-compatible API) below the API prefix, then run the migrations:

```yaml
# config/routes/dmstr_neuron_ai.yaml
dmstr_neuron_ai:
    resource: '@DmstrNeuronAiBundle/config/routes.php'
    prefix: /api
```

```bash
bin/console doctrine:migrations:migrate --no-interaction
```

## Configuration

Every key of `dmstr_neuron_ai` has a default. Most hosts set only the key for anonymous and public chats and, with the knowledge base, the name of their store table:

```yaml
dmstr_neuron_ai:
    anonymous:
        address_hash_key: '%env(ANONYMOUS_ADDRESS_HASH_KEY)%'
    store:
        table: 'embedding'   # default neuron_documents
```

| Env var (name is the host's choice) | Purpose |
|---|---|
| `ANONYMOUS_ADDRESS_HASH_KEY` | HMAC key for client addresses and share ids; empty refuses anonymous creation and public shares |
| `CREDENTIALS_ENCRYPTION_KEY` | key of `dmstr_api_platform_utils.credential_encryption.key`, encrypts connection secrets |

With the knowledge base the host must alias `Dmstr\NeuronAiBundle\Reindex\ReindexSourceInterface`; the other nine ports are optional ([docs/installation.md](docs/installation.md#host-application-ports)). Full tree, container parameters and workers: [docs/configuration.md](docs/configuration.md).

Every operation checks a permission of the form `neuronai:<resource>:<action>`, never a role:

| Permissions | Grant |
|---|---|
| `neuronai:conversation:list`, `create`, `read_any`, `delete_any`, `read_payload`, `read_eval` | conversations and their records |
| `neuronai:agent:read`, `write`, `chat`, `chat_candidate` | agents, versions, agent chat, OpenAI-compatible API |
| `neuronai:collection:read`, `write`, `lock`, `unlock`; `neuronai:knowledge:read` | knowledge collections and knowledge tools |
| `neuronai:provider_model:read`, `write`; `neuronai:mcp_tool:read`, `write`; `neuronai:mcp_connection:use_restricted` | catalogues and restricted MCP connections |
| `neuronai:eval:read`, `write`, `rate`, `compare`; `neuronai:feedback:read`, `submit_reviewer`, `review` | evaluation and feedback |
| `neuronai:artifact:write` | artifact write tools of agents |

The application needs a security voter that decides these permissions. Without one, every authenticated request gets 403, administrators included. [docs/permissions.md](docs/permissions.md) describes the voter contract and shows a minimal voter.

## Usage

```bash
# Register an Ollama server and fill the model catalogue
bin/console neuron:provider:connection:seed ollama-local --type=ollama \
  --config='{"url": "http://localhost:11434/api"}'
bin/console neuron:provider-models:scan --connection=ollama-local

# Create an agent on a catalogue model, publish it, chat with it
curl -X POST https://example.com/api/agents -H "Authorization: Bearer $TOKEN" \
  -H 'Content-Type: application/ld+json' -d '{"name": "Helpdesk",
  "slug": "helpdesk", "candidate": {"model": "/api/refs/provider_models/<uuid>",
  "languages": ["en"], "defaultLanguage": "en",
  "instructions": {"en": "Answer briefly."}}}'
curl -X POST https://example.com/api/agents/<id>/publish \
  -H "Authorization: Bearer $TOKEN"
curl -X POST https://example.com/api/agents/<id>/chat \
  -H "Authorization: Bearer $TOKEN" -H 'Content-Type: application/ld+json' \
  -d '{"messages": [{"role": "user", "content": "Hello"}]}'
```

| Entry point | Purpose |
|---|---|
| `/api/conversations`, `/api/messages` | persisted conversations and their records; turns via `POST /api/conversations/{id}/messages` |
| `POST`, `GET /api/conversations/{id}/stream` | streamed turn (server-sent events) and resume |
| `POST /api/conversations/anonymous`, `POST /api/public/agents/{slug}/conversations` | anonymous and public chats with a capability token |
| `GET /api/public/shares/{share}` | read-only share report of a public conversation |
| `/api/agents`, `/api/agent_versions` | agents, publish, rollback, agent chat |
| `GET /api/v1/models`, `POST /api/v1/chat/completions` | OpenAI-compatible chat API on the published agents |
| `/api/eval_questions`, `/api/eval_runs`, `/api/eval_results`, `/api/feedback` | evaluation and feedback |
| `/api/refs/provider_models`, `/api/refs/mcp_tools`, `/api/admin/collections` | catalogues and knowledge collections |
| `Chat\AgentRunner`, `Chat\ChatService` | turns from PHP code, without a request |
| `neuron:*` console commands | seed connections, scan catalogues, purges, imports ([docs/console-commands.md](docs/console-commands.md)) |

## Features

- Provider connections `ollama` and `anthropic` with a model catalogue per connection ([docs/provider-connections.md](docs/provider-connections.md))
- MCP servers as the `mcp` connection type, with a tool catalogue and RAG tools over MCP ([docs/mcp.md](docs/mcp.md))
- Persisted conversations with a bounded tool loop, terminal tools, structured outputs, streaming, resume and cancel ([docs/conversations.md](docs/conversations.md))
- Anonymous conversations with a capability token, limits and a scheduled purge; public agents by slug with share reports ([docs/anonymous-and-public-access.md](docs/anonymous-and-public-access.md))
- Versioned agents with publish, rollback, previews, an agent runner and a tool argument guard with allowed values and argument names per tool ([docs/agents.md](docs/agents.md))
- Pre-answer rules, output templates and answer gates per agent version ([docs/agent-rules-and-gates.md](docs/agent-rules-and-gates.md))
- OpenAI-compatible chat API on the published agents ([docs/openai-compatible-api.md](docs/openai-compatible-api.md))
- Evaluation of agent versions with batch runs, an AI judge, human ratings, comparison and replay; feedback ([docs/evaluation.md](docs/evaluation.md))
- Optional knowledge base: embedding model registry, collections, reindex, hybrid search ([docs/knowledge-base.md](docs/knowledge-base.md))
- Everything except the knowledge base also on MySQL 8 ([docs/databases.md](docs/databases.md))
- Artifact tools, document extraction and heading-aware chunking ([docs/artifacts.md](docs/artifacts.md), [docs/document-extraction.md](docs/document-extraction.md))
- Test seams, so no host test contacts a model or MCP server ([docs/test-seams.md](docs/test-seams.md))

## Documentation

Detailed documentation: [docs/README.md](docs/README.md), overview in [docs/architecture.md](docs/architecture.md). Changes per release: [CHANGELOG.md](CHANGELOG.md).

## License

MIT, see [LICENSE](LICENSE).
