<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Configuration

[Documentation index](README.md) · [Package README](../README.md)

Configuration root `dmstr_neuron_ai`. Every key is optional; the block shows the defaults, except `anonymous.address_hash_key`, whose default is `''` and which the example reads from an env var.

```yaml
dmstr_neuron_ai:
    embeddings:
        # Registry of the embedding models a collection may use. The default
        # map is shown; setting `models` replaces it as a whole.
        models:
            nomic-embed-text:
                provider: 'ollama'
                dimension: 768
                query_prefix: 'search_query: '
                document_prefix: 'search_document: '
                context_length: null
            mxbai-embed-large:
                provider: 'ollama'
                dimension: 1024
                query_prefix: 'Represent this sentence for searching relevant passages: '
                document_prefix: ''
                context_length: null
            # Multilingual (100+ languages), no task prefixes. The best of the
            # three on German text, see "Choosing a model" in knowledge-base.md.
            bge-m3:
                provider: 'ollama'
                dimension: 1024
                query_prefix: ''
                document_prefix: ''
                context_length: null
    store:
        table: 'neuron_documents'
        top_k: 4
    # Limits of a conversation turn and of the stateless chat.
    turn:
        deadline_seconds: 120
        context_max_chunks: 8
        context_max_chars: 6000
        # Instruction in front of the retrieved context for paths without an
        # agent and agent versions without a text of their own (default shown).
        context_instruction: 'Answer only from the following context from the knowledge collections. If the context does not contain the answer, say so instead of using other knowledge. Answer in the language of the question. Reference sources as [n].'
        # Earlier user messages searched together with the current one
        # (0 = the message alone).
        retrieval_history_messages: 2
        history_context_window: 200000
        # Executed tool calls per turn after which the model must answer
        # without tools; leave the key out for unbounded (the default).
        # max_tool_calls_default: 8
    # Model catalogue of the provider connections.
    provider_models:
        # Ollama `POST /show` calls per connection and scan (default shown).
        max_describe_calls: 200
    # Anonymous conversations (public creation with a capability token).
    anonymous:
        # Key of the HMAC over client addresses; empty refuses anonymous creation.
        address_hash_key: '%env(ANONYMOUS_ADDRESS_HASH_KEY)%'
        # Cache pool holding the creation counters (shared by all php containers).
        rate_limiter_cache_pool: 'cache.rate_limiter'
        # Interval of the scheduled purge (schedule `neuron`).
        purge_interval: '15 minutes'
    # Preview versions of agents (frozen candidates for test chats and evaluations).
    agent_previews:
        # Interval of the scheduled purge of previews past their retention (schedule `neuron`).
        purge_interval: '1 day'
    # Storage root of the artifact files (one folder per user); must exist and be writable.
    artifacts:
        root: '%kernel.project_dir%/var/artifacts'
    # OpenAI-compatible chat API: `owned_by` in the model list of GET /api/v1/models.
    openai_compatible:
        owned_by: 'dmstr'
```

`embeddings.models` is a map node and takes no env placeholder as a whole; its validation rules and the choice between the models are in [Embedding model registry](knowledge-base.md#embedding-model-registry). `turn.max_tool_calls_default` is an integer node with minimum 1 and no default value: leave the key out for unbounded turns, because an explicit `null` is rejected by the integer node. The turn keys are described in [Conversations](conversations.md), the `anonymous` keys in [Anonymous access](anonymous-and-public-access.md#anonymous-access). `provider_models.max_describe_calls` (integer, minimum 1, default 200) caps the Ollama `POST /show` calls per connection and describe call (see [Model descriptions](provider-connections.md#model-descriptions)); models over the budget keep the values a catalogue already holds for them. `anonymous.purge_interval` and `agent_previews.purge_interval` are anything `RecurringMessage::every()` accepts: a relative date string (`15 minutes`), an ISO 8601 duration (`PT15M`) or seconds. The retention of previews is no bundle option but a runtime value of the application (see [Preview versions](agents.md#preview-versions)). `artifacts.root` is described in [Artifact tools](artifacts.md). The value of `owned_by` in the model list of `GET /api/v1/models` is the option `dmstr_neuron_ai.openai_compatible.owned_by` (default `dmstr`, see [OpenAI-compatible chat API](openai-compatible-api.md)).

Chat and embedding endpoints, credentials and models are not configured here: endpoints and credentials are [provider connections](provider-connections.md) (`ollama`, `anthropic`), and every agent candidate, chat request, conversation, anonymous release and collection names its model explicitly as an entry of the [model catalogue](provider-connections.md#model-catalogue), which names its connection; there is no default provider, connection or model. MCP servers are `mcp` connections (see [MCP servers as the `mcp` connection type](mcp.md#mcp-servers-as-the-mcp-connection-type)).
## Container parameters

The bundle exposes these container parameters:

| Parameter | Type |
|---|---|
| `dmstr_neuron_ai.store.top_k` | int |
| `dmstr_neuron_ai.turn.deadline_seconds`, `.turn.context_max_chunks`, `.turn.context_max_chars`, `.turn.retrieval_history_messages`, `.turn.history_context_window` | int |
| `dmstr_neuron_ai.turn.context_instruction` | string |
| `dmstr_neuron_ai.turn.max_tool_calls_default` | int or null (null = unbounded) |
| `dmstr_neuron_ai.provider_models.max_describe_calls` | int |
| `dmstr_neuron_ai.anonymous.address_hash_key`, `.anonymous.rate_limiter_cache_pool`, `.anonymous.purge_interval` | string |
| `dmstr_neuron_ai.agent_previews.purge_interval` | string |
| `dmstr_neuron_ai.artifacts.root` | string |
| `dmstr_neuron_ai.openai_compatible.owned_by` | string |

The model map is not a parameter; read it through the `Embeddings\EmbeddingModelRegistry` service (`get($name)`, `has($name)`, `names()`, `all()`, `findEquivalent($catalogueName)`, `forEntry($entry)`).

## Environment variables

The bundle reads no environment variable itself. A host typically supplies two secrets through env placeholders:

| Variable (name is the host's choice) | Used as | Needed for |
|---|---|---|
| `ANONYMOUS_ADDRESS_HASH_KEY` | `dmstr_neuron_ai.anonymous.address_hash_key` | the HMAC over client addresses and the signature of share ids; empty refuses anonymous creation and public shares |
| `CREDENTIALS_ENCRYPTION_KEY` | `dmstr_api_platform_utils.credential_encryption.key` (dmstr/api-platform-utils-bundle) | the encrypted secrets of provider and MCP connections, see [Connection secrets and encryption](provider-connections.md#connection-secrets-and-encryption) |

## Prepended configuration

The bundle prepends, so the host configures none of them: the Doctrine ORM mapping of `src/Entity` (alias `DmstrNeuronAi`), the migrations path (namespace `Dmstr\NeuronAiBundle\Migrations`), the validation mapping `config/validator/ApiConfiguration.xml` and the cache pool `cache.neuron_provider_tokens` (adapter `cache.app`). It does not touch `api_platform.mapping.paths`, see [Installation](installation.md#steps).

## Messenger and scheduler

- The transport `scheduler_neuron` (schedule `neuron`) carries the purges of anonymous conversations and agent previews; a worker of the application must consume it, see [Retention and purge](anonymous-and-public-access.md#retention-and-purge).
- Background jobs (reindex, evaluation runs and judge evaluations, conversation replays, catalogue scans) run on the job queue of [dmstr/symfony-job-queue-bundle](https://github.com/dmstr/symfony-job-queue-bundle); a worker consumes its transport (`async` in the examples), see [Evaluation application wiring](evaluation.md#evaluation-application-wiring).
- `cache.app` and `lock.factory` must be shared by all PHP processes (for example Redis), see [Installation](installation.md#requirements).

See also: [installation.md](installation.md), [permissions.md](permissions.md), [knowledge-base.md](knowledge-base.md)
