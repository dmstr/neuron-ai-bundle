<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Provider connections

[Documentation index](README.md) · [Package README](../README.md)

Endpoints and credentials of chat and embedding providers are connections of [dmstr/api-configuration-bundle](https://github.com/dmstr/api-configuration-bundle), managed through `/api/admin/api_configurations` like `mcp` connections. Two types exist (`Provider\ProviderType`):

| Type | Serves | Fields of `configJson` |
| --- | --- | --- |
| `ollama` | chat and the embeddings of collections | `url` (required, with the `/api` suffix, e.g. `http://localhost:11434/api`), `timeout`, `auth_type` (`none` default, `bearer`, `client_credentials`), `token` (`bearer` only, `writeOnly`), `token_url` (`client_credentials` only, `https://` required), `client_id`, `client_secret` (`writeOnly`) and `scope` (optional) for `client_credentials`; see [Authentication of ollama connections](#authentication-of-ollama-connections); `tool_models` (optional, see [Allow-list of tool models](#allow-list-of-tool-models)) |
| `anthropic` | chat | `api_key` (required, `writeOnly`: encrypted at rest, masked as `********`), `base_url` (default `https://api.anthropic.com/v1/`), `max_tokens` (output limit when a version sets none, default 8192), `timeout`, `tool_models` (optional, see [Allow-list of tool models](#allow-list-of-tool-models)) |

`timeout` (1 to 600 seconds) is the HTTP timeout of chat requests, capped at `turn.deadline_seconds`. The discriminators (`<type>: true`, `type`, `endpoint_type: rest`) follow the convention of the `mcp` type. Each type is one class (`Provider\Connection\OllamaConnectionType`, `AnthropicConnectionType`) that registers the schema branch (`SchemaProviderInterface`) and the health probe (`HealthProbeInterface`); there is no `ApiExtensionInterface` client, the bundle needs none for validation, masking or health.

- **Names** are unique across both provider types (`Validator\ProviderConnectionNameUnique`, 422 at `name`), so a reference by name is never ambiguous; an `mcp` or `firecrawl` connection may use the same name. The vendor table has no unique index, the resolver treats a duplicate as ambiguous.
- **References** (`Provider\Connection\ProviderConnectionResolver`): `resolveChat()` accepts an IRI, a full or partial UUID or a name and returns an active `ollama` or `anthropic` connection; `resolveEmbedding()` accepts `ollama` only. Empty, unknown, inactive, wrong-type and ambiguous references raise `ProviderConnectionReferenceException` (422) with a `reason` (`empty`, `unknown`, `inactive`, `wrong_type`, `ambiguous`). Callers store the connection's UUID.
- **Models** are always named explicitly next to the connection; there is no default model and no allow-list. `Provider\ModelAvailabilityCheck::assertAvailable($connection, $model)` is the single live check at the entry points (one call to the provider, timeout 5 s, no retry); it throws `ModelUnavailableException` with `reason` `not_offered` (with the offered names) or `unreachable` ("could not be verified (provider unreachable: …)"). Ollama names match with or without the default tag (`llama3.2` = `llama3.2:latest`). The [model catalogue](#model-catalogue) adds what each model can do; it does not replace this live check. The listing behind it is `Provider\ModelListerInterface` (Ollama `GET {url}/tags`, Anthropic `GET {base_url}models`); its failures (`ModelListingException`, codes `UNREACHABLE`, `UNAUTHENTICATED`, `PROTOCOL`, `CONFIGURATION`) never contain a key.
- **Health**: `GET /api/admin/api_configurations/{id}/health` lists the models through the same lister: `status: ok` with `metadata.custom.modelCount`, or `status: error` with one of the codes above.
- **Providers**: `ProviderFactory::chatProvider($connection, $model, ?ModelOptions)` and `embeddingsProvider($connection, $model)` build the neuron-ai providers from a connection, with the `api_key` decrypted through `ConfigSecrets::decrypt()`. They are the only way the bundle builds providers: there is no configured endpoint, key or model.
- **Deleting** a provider connection that is still referenced is refused with 409 and the list of references (`Doctrine\ProviderConnectionDeleteGuard`, a `preRemove` entity listener, so the console and application code are covered too): published agent versions (through the catalogue entries of the connection that `configuration.model` references, or a `configuration.connection` that an older stored version still holds), conversations (through the catalogue entry `provider_model_id`, which the delete would cascade away, or `provider_connection_id`; also anonymous, evaluation and replay conversations) and collections (through the catalogue entries `embedding_model_id` and `pending_embedding_model_id`, current model or reindex target, or the connection columns, also of a pending target queued without an entry). The guard runs before the delete, so the cascade of the entries never reaches the keys of conversations and collections, which have no cascade and are NOT NULL. Message and evaluation records are no references: their catalogue entry (`provider_model_id`) is set to null by the database when the entry goes with the connection, the model name stays. Deactivate the connection (`active: false`) instead; references to it then fail as stale: a turn, agent chat, judge or replay on it answers 422 (`configuration/model` for versions), anonymous creation 503, ingest, search and reindex of a collection on it fail with a clear message.

## Authentication of ollama connections

An `ollama` connection can authenticate against an Ollama server behind a reverse proxy, or against a hosted Ollama API. `auth_type` selects the variant; the schema rejects unknown keys (`additionalProperties: false`) and requires the fields of the chosen variant:

| `auth_type` | Required fields | What is sent |
| --- | --- | --- |
| `none` (default, also when the key is missing) | – | no `Authorization` header; behaviour unchanged |
| `bearer` | `token` | `Authorization: Bearer <token>` with a static token, e.g. an API key of ollama.com's hosted API; a token with CR or LF is rejected |
| `client_credentials` | `token_url` (`https://` only), `client_id`, `client_secret`; optional `scope` | `Authorization: Bearer <access token>` with an access token fetched from `token_url` by the OAuth2 client credentials grant (e.g. an OpenID Connect provider) |

`token` and `client_secret` are `writeOnly` secrets like the Anthropic `api_key` (see [Connection secrets and encryption](#connection-secrets-and-encryption)): stored encrypted (`enc:v1:…`), returned as `********`, and on `PATCH` the mask or an omitted key keeps the stored value. These secrets live only in the connection and are set over the REST API; there is no environment variable and no seed entry for them. A create with client credentials (all values are placeholders):

```bash
curl --silent --request POST \
  --header "Authorization: Bearer ${TOKEN}" \
  --header "Content-Type: application/ld+json" \
  --header "Accept: application/ld+json" \
  --data @- \
  "https://app.example.org/api/admin/api_configurations" <<'JSON'
{
  "name": "ollama-remote",
  "active": true,
  "configJson": {
    "ollama": true,
    "type": "ollama",
    "endpoint_type": "rest",
    "url": "https://ollama.example.org/api",
    "auth_type": "client_credentials",
    "token_url": "https://sso.example.org/realms/example/protocol/openid-connect/token",
    "client_id": "ollama-client",
    "client_secret": "<client secret>",
    "scope": "openid"
  }
}
JSON
```

`scope` is optional and may be left out. To rotate the secret, `PATCH` the connection (`Content-Type: application/merge-patch+json`) with the complete `configJson` and the new `client_secret`; `configJson` is replaced as a whole, only a secret sent as `********` or left out keeps its stored value.

**Where it applies.** `Provider\Auth\OllamaHttpClientFactory::for(array $decryptedConfig, HttpClientInterface $inner, string $connectionName = '')` wraps Neuron's HTTP client of every `ollama` provider the bundle builds: chat turns and agent turns, answer gates, embeddings (ingest, reindex, retrieval), the model listing behind the live model check and the connection health check. With `auth_type` `none` it returns the inner client unchanged; an unusable auth configuration (missing field, unsupported `auth_type`) fails before any request is sent.

**Token lifecycle.** `Provider\Auth\AuthenticatingHttpClient` resolves the token on every request and every stream, not once per provider, because the messenger worker keeps embedding providers alive longer than an access token lives. For `client_credentials` the token comes from `POST token_url` with a form-encoded body (`grant_type=client_credentials`, `client_id`, `client_secret`, `scope` when set), timeout 5 s. It is cached in the pool `cache.neuron_provider_tokens` (adapter `cache.app`, so php-fpm and the messenger worker share it when `cache.app` is Redis; an array pool in tests) under `neuron_ollama_token_` plus the SHA-256 of the credentials, with a lifetime of `expires_in` minus 30 s (at least 1 s). A 401 or 403 from the Ollama server evicts the cached token and retries the request once with a fresh one; a second rejection fails. A static `bearer` token is not retried. When the cache fails, the request goes on with a freshly fetched, uncached token; protection against parallel token requests across processes is best effort.

**Errors.** Every failure raises `Provider\Auth\ProviderAuthenticationException`: the token endpoint is unreachable, refuses the credentials or answers without a usable `access_token` and positive `expires_in`, or the Ollama server rejects the token (for `client_credentials` also after one renewal; a static `bearer` token is not renewed). The message names the connection and the HTTP status and, for the token endpoint, its `error` and `error_description` cut to 200 characters; it never contains the client secret, a token or a response body, and it chains no previous exception (the transport exceptions carry the request with its secrets). A failed turn stores and streams this message. The health check reports `error.code` `UNAUTHENTICATED` for a token failure and for a 401/403 of the server, and `UNREACHABLE` when the Ollama server cannot be reached.

**Identity provider requirements.** A confidential client with only "Service accounts" enabled (no standard or direct-access flow); an audience mapper that adds the proxy's audience to the access token; the realm role the proxy requires assigned to the client's service account. When "Full scope allowed" is off for the client, that role must also be in the client's dedicated scope, otherwise it is missing from the token and the proxy answers 403.

**Security note.** An access token for such a proxy typically grants the full Ollama API, including `/api/delete` and `/api/pull`. Where possible, restrict the upstream paths at the proxy to what the bundle uses (`/api/chat`, `/api/embed`, `/api/tags`); that is outside this bundle.

**Test seam.** `OllamaHttpClientFactory` takes an optional `$tokenHttpClient` (Neuron's `HttpClientInterface` for token requests; the tests pass `Testing\FakeHttpClient`) and an optional `$now` clock closure, so token fetch, caching, expiry and the evict-and-retry path are tested without a token server or real time. `Testing\ProviderConnectionFixtures::ollamaBearer()` and `ollamaClientCredentials()` build valid authenticated connections with placeholder constants (`PLACEHOLDER_TOKEN`, `TOKEN_URL`, `CLIENT_ID`, `PLACEHOLDER_CLIENT_SECRET`).

## Model descriptions

`Provider\ModelDescriberInterface` describes the models of a provider connection with what the live listing does not report: family, parameter size, quantization, capabilities and the trained context length. It is the source of the model catalogue and stays apart from `ModelListerInterface`, which remains one cheap call for the live model check and the health probe. The service is `Provider\ProviderModelDescriber`, which dispatches by type:

- `describeModels($connection, $known = [])` returns a `Provider\Model\ModelDescriptionList` (`models`, `warnings`); `describeModel($connection, $name)` returns one `Provider\Model\ModelDescription`, always described afresh, or null when the connection does not offer the model (names match with or without `:latest`, `Provider\ModelName::equivalent()`). A failed describe of an offered model is a description with `described = false` and an `error`, never null. Connection-level failures throw `ModelListingException` with the codes of the lister.
- A `ModelDescription` carries `name`, `displayName`, `family`, `parameterSize`, `quantization`, `digest`, `capabilities`, `maxContextLength`, `maxOutputTokens`, `supportsSampling`, `providerData`, `described` and `error`. `capabilities` is null when unknown, a list without `tools` when the model is known to lack tools; the vocabulary is `Provider\Model\ModelCapability::ALL` (Ollama's values; unknown values are dropped). `maxContextLength` is the trained maximum, not Ollama's runtime `num_ctx`. `supportsSampling` says whether the model accepts `temperature`, `top_p` and `top_k`: always for Ollama, for Anthropic from the rule table `Provider\AnthropicSamplingSupport` (no for Opus 4.7 and later, Fable and Sonnet 5 and later; yes for earlier models; null for ids the table does not cover), because the Models API does not report it.
- **Ollama** (`Provider\OllamaModelDescriber`): `GET {url}/tags`, then `POST {url}/show` with `{"model": "<name>"}` per model (never `verbose`), with one client per connection that authenticates like the lister. Besides capabilities and the trained context length, `/show` yields the Modelfile `parameters` (a `key value` text, parsed by `OllamaModelDescriber::parseParameters()` into `providerData.parameters`: numbers as int or float, `true`/`false` as bool, quotes removed, `stop` and repeated keys as lists; `[]` when the Modelfile sets none), the scalar `model_info` keys (`providerData.model_info`), the Modelfile `system` prompt, the scalar `projector_info` keys of vision models and, for cloud models, `remote_model` and `remote_host`; `template`, `license`, `modelfile` and `tensors` are not kept. A `/tags` entry with `capabilities` and `details.context_length` is no reason to skip `/show` (it has no parameters); it is the fallback description of a model that `/show` did not describe (budget, circuit breaker, failure). A model whose digest equals the one in `$known` and whose capabilities and parameters are known (`parametersKnown`, absent = true) comes back with `described = false`. The rest is described new models first, then changed ones, then never-described ones, at most `provider_models.max_describe_calls` per call; models over the budget come back with `described = false` and one warning. The `/show` loop stops on the first `/show` that is rejected (401/403 after the client's one token refresh), answers 404 or 405 for a listed model (a gateway blocking the route) or fails without an HTTP status (network down, timeout); that model and the rest come back with `described = false` and one warning, while other `/show` failures (5xx, an unusable answer) mark only that model. The worst case is `max_describe_calls` × 5 s per connection.
- **Anthropic** (`Provider\AnthropicModelDescriber`): `GET {base_url}models`, paginated like the lister, and `GET {base_url}models/{id}` for one model (404 = not offered). Capabilities are synthesized: `completion` and `tools` always, `vision` and `thinking` from the API's `capabilities` object, never `embedding`; `max_input_tokens` and `max_tokens` become the context length and the output limit (0 = not reported).

## Model catalogue

The models of `ollama` and `anthropic` connections are mirrored into the REF entity `Entity\Refs\ProviderModel` (table `neuron_provider_model`), one row per connection and model name (unique `(api_configuration_id, name)`), from the [model descriptions](#model-descriptions):

| Field | Meaning |
|---|---|
| `name`, `displayName` | model name as the provider lists it (Ollama `llama3.1:8b`, Anthropic model id), Anthropic `display_name` |
| `family`, `parameterSize`, `quantization` | Ollama `details` (`llama`, `8.0B`, `Q4_K_M`); Anthropic `line` as family |
| `capabilities` | sorted list from `Provider\Model\ModelCapability::ALL` (`completion`, `tools`, `insert`, `vision`, `embedding`, `thinking`, `image`, `audio`, `decision`); **null = unknown**, `[]` = known to be none |
| `maxContextLength` | trained maximum context in tokens (Ollama `<arch>.context_length`, Anthropic `max_input_tokens`), not Ollama's runtime `num_ctx`; `EmbeddingModelRegistry`'s configured `contextLength` keeps winning for embeddings |
| `maxOutputTokens` | Anthropic `max_tokens`; null for Ollama |
| `supportsSampling` | whether the model accepts `temperature`, `top_p` and `top_k` (always for Ollama, rule table for Anthropic); null = unknown |
| `digest` | Ollama digest, drives the incremental rescan |
| `defaultContextLength` | read-only, Ollama: the context length the server uses for a request without `num_ctx`, from the Modelfile (`providerData.parameters.num_ctx`); null when the Modelfile does not set it (the server default applies, which the API does not report) or the model was not described by `/show` |
| `providerData` | extras (Ollama `families`, `format`, `size`, `modified_at`, `parameter_count`, `embedding_length`, `remote_model`, `remote_host`, `system`, `projector_info`, `parameters` (parsed Modelfile parameters; missing = never described by `/show`, so the scan describes the row again) and `model_info` (scalar keys of `/show`); Anthropic `capabilities`, `created_at`) |
| `stale` | computed: the row was described from another endpoint than the connection points to now (see below) |
| `available` | whether the connection offered the model at the last scan or sync; a model no longer offered keeps its row with `false` (migration `Version20261008160000`) |
| `syncedAt`, `lastError` | last successful describe (null when never described), error of the last scan or sync |

`apiConfiguration` references the connection; the foreign key has `ON DELETE CASCADE`, so deleting a connection deletes its rows (they are no references, `ProviderConnectionDeleteGuard` ignores them). The migration is `Version20261006180000` in the bundle's migration namespace; `capabilities` is `JSONB`.

| Route | Role | Behaviour |
|---|---|---|
| `GET /api/refs/provider_models` | `neuronai:provider_model:read` | list; filters `apiConfiguration` (IRI or UUID, exact), `name` and `family` (exact), `search` (name contains the term, case-insensitive, or UUID starts with it; `Filter\ModelSearchFilter`, the type-ahead of the model pickers), `available` (boolean) and `capability` |
| `GET /api/refs/provider_models/{id}` | `neuronai:provider_model:read` | one row |
| `GET /api/refs/provider_models/{id}/options_schema` | `neuronai:provider_model:read` | the JSON schema of the agent [model options](agents.md#model-options) the model accepts |
| `POST /api/refs/provider_models/scan` | `neuronai:provider_model:write` | queues a job, answers 201 with the `Job` |
| `POST /api/refs/provider_models/{id}/sync` | `neuronai:provider_model:write` | describes one row afresh, answers 200 with the row (409 while a scan of the connection runs) |

Rows are written only by scan and sync. Scan and sync make outbound calls with the stored credentials and reading the connections needs `apiconfig:read` anyway; agent authors (`neuronai:agent:write`) read the catalogue to pick a model with `neuronai:provider_model:read`. The scan body's `x-collection` points to `/api/admin/api_configurations`, which only admins can read.

**Capability filter.** `?capability=tools` or `?capability[]=tools&capability[]=vision` returns the models that have every listed capability (`Filter\CapabilityFilter`, the bundle's first custom API Platform filter, attached by `#[ApiFilter]`). An unknown value answers 400; models with unknown capabilities never match. Because DQL has no jsonb containment, the filter selects the matching ids with a DBAL query (`capabilities @> CAST(:caps AS jsonb)`) first.

**Scan** mirrors all active provider connections, or the one given in the body. The body follows `src/Entity/Refs/ProviderModel/scan.input.json`: an optional `apiConfiguration` (IRI of an active `ollama` or `anthropic` connection; its UUID or a name without spaces work as well; empty means the same as omitted), no other properties. The connection types are `ProviderModel::CONNECTION_TYPES`; the scanner reads them, and an `OpenApi\PickerSchemaResolver` for the operation and the field (priority 20 in the input resolver chain) builds the field's `x-collection` from them on top of the static file, so the form's connection picker offers exactly the types the scan covers. The scan processor validates the raw body through `State\InputBodyValidator` (malformed JSON 400, schema violation 422) and resolves the connection through `ProviderConnectionResolver::resolveChat()` (unknown, inactive, ambiguous or wrong-type connection 422) before a job of type `provider_model_scan` is created (`{}` or `{"apiConfiguration": "<uuid>"}`, `Provider\ProviderModelScanQueue`) and dispatched to `async`. While a `pending` or `running` scan job with the same input exists, that job is answered instead of a new one.

The job processor `JobProcessor\ProviderModelScanJobProcessor` runs `Provider\ProviderModelScanner` and stores its summary as the job's `resultData`, shaped like the tool catalogue's but with `unavailable` instead of `removed` (`created`, `updated`, `unavailable`, `unchanged`, `scanned`, `skipped`, `failed`, one entry per connection with `status` `ok`, `skipped` or `error`, `error` and `warnings`). Per connection the scanner:

- skips inactive connections without any request and reports a non-provider connection as an error;
- describes the models with the stored digests: an Ollama model whose digest is unchanged and whose capabilities are known is not described again, so only the first scan of a server costs one `/show` per model (at most `provider_models.max_describe_calls`, worst case that many × 5 s per connection, below the worker's time limit);
- creates missing rows, updates changed rows (key order and capability order do not count), and marks rows of models the connection no longer offers `available = false` with `lastError` `Model is no longer offered by the connection`, counted once as `unavailable`. Rows are never deleted, so references to a catalogue entry stay valid; a model offered again gets its old row back (same id) with `available = true` and counts as `updated`, also with an unchanged digest;
- gives a described row `syncedAt = now`, `lastError = null` and the current endpoint fingerprint; a row that was not described this time (digest unchanged, budget reached, `/show` failed or blocked by a gateway) keeps capabilities, context length, output limit, sampling support, `syncedAt` and fingerprint and gets only the listing fields refreshed, plus `lastError` when the describe failed; an unchanged digest (`ModelDescription->unchanged`) also clears a `lastError` of an earlier scan, because the stored description is current and the listing worked, while a budget or breaker skip leaves it;
- keeps the rows of a connection that cannot be described and sets their `lastError`; the other connections go on;
- adds the describer's warnings (duplicate names, budget reached, `/show not permitted by the endpoint (HTTP 403); capabilities not refreshed`, `/show aborted: endpoint unreachable`) to the summary.

The job fails (and messenger may retry it) only when the referenced connection no longer exists or every scanned connection failed.

**Concurrency.** Scan and sync of one connection hold the non-blocking lock `neuron.provider_model.<connection uuid>` from the app's `lock.factory` for the whole describe and write, and load the stored rows only after acquiring it; its TTL is `max_describe_calls` × 5 s + 60 s. A scan that finds the lock held reports the connection as `skipped` with the warning `another scan of this connection is running`, a sync answers 409 (the console twin exits non-zero). The lock is only as strong as the lock store: use a shared store (Redis) when several hosts run workers.

**Sync** describes exactly one row afresh (ignoring the digest): a described model refreshes the row; a failed describe keeps the stored values and sets `lastError`; a model the connection no longer offers gets `available = false` and `lastError` `Model is no longer offered by the connection`; a connection failure or an inactive connection sets `lastError` as well. The answer is 200 in all these cases. Sync never creates or deletes rows.

**Stale rows.** Each describe stores a SHA-256 of the connection's normalised base URL (`url`, Anthropic `base_url` or the public API; `Provider\EndpointFingerprint`). When the connection is pointed to another server, its rows turn `stale: true` until the next scan describes them again; a stale row counts as unknown wherever capabilities are evaluated. The fingerprint itself is not serialised.

**Scans triggered by connection changes.** Creating an active `ollama` or `anthropic` connection, activating one, or changing its `url` or `base_url` through the API queues a scan of that connection (`State\ProviderConnectionScanTrigger`, a decoration of API Platform's Doctrine persist processor). Renames and other changes queue nothing, and nothing outside the API write path triggers a scan: the seed command, application code and the console stay free of side effects. The trigger reuses only a `pending` scan job of the connection, never a `running` one, because a running scan may already have read the old URL and would leave the rows stale. The worker consumes jobs one after the other, so the new job runs after the running one; with parallel workers it can find the per-connection lock still held, reports the connection as `skipped`, and a manual scan is needed. A failure to queue is logged and does not fail the write.

Console twins run synchronously, without a job:

```bash
bin/console neuron:provider-models:scan                             # all active provider connections
bin/console neuron:provider-models:scan --connection=ollama-local   # one connection: UUID, partial UUID, IRI or name
bin/console neuron:provider-models:sync <model-uuid>
```

`neuron:provider-models:scan` prints the summary and its warnings and exits non-zero when a connection failed; `neuron:provider-models:sync` prints the row (capabilities, context length, `stale`, `lastError`) and exits non-zero when it had to set `lastError` or a scan holds the lock.

Reading the rows of one connection:

```php
$models = $entityManager->getRepository(ProviderModel::class)
    ->findBy(['apiConfiguration' => $connection], ['name' => 'ASC']);
```

The catalogue is a snapshot: apart from the trigger above nothing rescans automatically, and a re-pulled model shows its old capabilities until the next scan or a sync. The capability `tools` says only that the model's template renders tools; it says nothing about how well the model uses them (`llama3.1:8b` reports `tools`).

**Options schema.** `GET /api/refs/provider_models/{id}/options_schema` (`State\ProviderModelOptionsSchemaProvider`) answers `{model, connection, type, stale, schema}`, where `schema` is the JSON schema (2020-12) of the `modelOptions` an agent on this model may set, built by `Provider\ModelOptionsSchema` exactly as the [publish](agents.md#publish) checks them (see [Model options](agents.md#model-options)). A form loads it after the model is chosen, because the static candidate schema cannot depend on another field's value. A stale row gives the options of the provider without the limits of the model.

**Capability check.** `Provider\ModelCapabilityCheck::verdict(ApiConfiguration $connection, string $model, array $required)` answers from the catalogue without network I/O: `supported`, `missing` (with the missing and the known capabilities and the row's id) or `unknown` (`Provider\CapabilityVerdict`). It takes the connection's row with exactly that name, else one with an equivalent name (`x` vs. `x:latest`, `Provider\ModelName::equivalent()`). No row, `capabilities` null or a stale row is `unknown`. `Provider\ToolModelCheck::violation($connection, $model, $toolsField)` builds on it and is the one check of "may this model take MCP tools": it requires `completion` and `tools` and returns the violation text (naming `$toolsField` and the `neuron:provider-models:sync <id>` command for a re-pulled model), or null for a supported or unknown model. The agent [publish](agents.md#publish) and the stateless [chat](mcp.md#chat-tools-from-the-catalogue) run it. Agent chat, anonymous creation and rollback do not, because they run a published version; conversations (also those created without an agent, with `mcpConnections`) are not checked either, a model without tools fails there at the first turn. The check is only as good as the last scan: a changed connection URL disables it for that connection until the next scan, and Anthropic models always have `completion` and `tools`, so they always pass.

**Model references.** A field that chooses a model by its catalogue entry instead of a connection and a model name takes the entry's IRI (`/api/refs/provider_models/<uuid>`, `ProviderModel::iri()`) or its UUID (full, or a prefix of at least 8 hex digits); the connection is the entry's `apiConfiguration`. Names are no references, because a name is unique per connection only. `Provider\ProviderModelResolver::resolve(?string $reference, string $capability)` returns the `ProviderModel` or throws `Provider\ProviderModelReferenceException` (422) with a `reason`: `empty`, `unknown` (no entry, an IRI of another resource, or a name), `ambiguous` (partial UUID), `unavailable` (`available` false), `inactive` (the connection) or `missing_capability` (the catalogue knows the model lacks `$capability`, or the connection type cannot serve it: `embedding` only from `ollama`); `check(ProviderModel $model, string $capability)` runs the same checks on an entry the caller already holds. Collections add the reason `unregistered` (`Embeddings\EmbeddingModelResolver`: the entry's name matches no model of the [embedding model registry](knowledge-base.md#embedding-model-registry)). Unknown capabilities and stale entries pass, as in the capability check; the live `ModelAvailabilityCheck` stays the caller's job (`assertAvailable($model->getApiConfiguration(), $model->getName())`). `resolveField($reference, $capability, $field, $root)` throws an API Platform `ValidationException` with the violation at `$field`; `ProviderModelReferenceException::violationAt($path, $root)` serves callers that collect the violations of several fields. A form's model picker takes the keywords of `ProviderModel::modelPicker($capability)`: `format: iri-reference`, `x-label-property: name` and `x-search-property: search`, without the first of which the admin form's type-ahead (`EditorIriReference` of dmstr/jedison-extender-bundle) does not resolve and a plain text input is shown, and `ProviderModel::modelCollectionUrl($capability)` as `x-collection` (as constants for attribute metadata `CHAT_MODEL_PICKER` and `EMBEDDING_MODEL_PICKER`; for a static input schema `OpenApi\PickerSchemaResolver` adds them per operation and field): `/api/refs/provider_models?available=true&apiConfiguration.active=true&capability[]=<capability>`. Typing searches with `search=<input>`, so a field finds an entry by its name and by its UUID. A scan leaves the rows of an inactive connection alone, so they keep `available` true; the filter `apiConfiguration.active` drops them, which the resolver would reject as `inactive`. The capability filter drops entries with unknown capabilities, so a never-described model is accepted as a reference but not offered by the picker; scan the connection to offer it.

## Allow-list of tool models

The `tools` capability says only that a model accepts tool definitions; small models with `tools` (such as `llama3.1:8b`) still call tools unreliably. A provider connection can therefore release models for tool use explicitly with `configJson.tool_models`, a list of model names (unique, each 1 to 190 characters) in the schema of both `ollama` and `anthropic`:

```json
{"ollama": true, "type": "ollama", "endpoint_type": "rest", "url": "https://ollama-gpu.example.org/api", "tool_models": ["qwen3:14b", "gemma4:26b"]}
```

- An empty or missing list allows every model (the default).
- With a list, `Provider\ToolModelCheck::violation()` rejects every other model: publishing a candidate with `mcpTools` answers 422 at `candidate/model`, `POST /api/chat` with `mcpConnections` at `model`, for example `Model "llama3.1:8b" is not released for tools on connection "ollama-gpu" (tool_models: qwen3:14b, gemma4:26b); choose one of these models or remove mcpTools.` Names match like the live check (`llama3.2` matches `llama3.2:latest`, `Provider\ModelName::equivalent()`).
- The capability verdict comes first: a listed model that the catalogue knows to lack `tools` gets the capability message. The allow-list applies regardless of the catalogue, also to unscanned models and on stale rows.
- Candidates and chats without tools are not affected. Like the capability check it runs at publish and in the stateless chat only: published versions, agent chat, conversations, anonymous creation and rollback are not re-checked, so restricting the list later does not stop a version published before.

`configJson` is replaced as a whole on `PATCH`; send the complete configuration with the new `tool_models` (secrets as `********` keep their stored value). `ToolModelCheck::allowedModels($connection)` returns the list.

## Seeding provider connections

```bash
bin/console neuron:provider:connection:seed <name> --type=ollama|anthropic --config='<JSON object>'
bin/console neuron:provider:connection:seed --file=<seed file>

bin/console neuron:provider:connection:seed ollama-local --type=ollama --config='{"url": "http://localhost:11434/api"}'
bin/console neuron:provider:connection:seed --file=config/provider-connections.json
```

The seed file is a JSON list of `{"type", "name", "config"}` objects; `config` holds the type's fields without the discriminators. The command is idempotent like the `mcp` seed (created, updated in place with the `active` flag kept, or "unchanged"), compares against the decrypted stored configuration, validates every entry before writing, never contacts a provider and never prints a configuration or a key. An existing connection of the other provider type with the same name is an error. Keep keys in the seed file rather than on the command line. Authenticated `ollama` connections (`auth_type` `bearer` or `client_credentials`) are not seeded: create them and set their secrets over the REST API (see [Authentication of ollama connections](#authentication-of-ollama-connections)).

Keep a seed file with keys out of version control (for example a gitignored file next to a committed template).

Seeding never fills the [model catalogue](#model-catalogue) and never contacts a provider: run `bin/console neuron:provider-models:scan` (or `POST /api/refs/provider_models/scan`) afterwards.

## Test seam for provider connections

Under `when@test` the host application aliases `Provider\ModelListerInterface` to `Testing\FakeModelLister`: every model is available unless a test scripts `offer([...], 'name')`, `unreachable('name')` or `unauthenticated()`. It aliases `Provider\ModelDescriberInterface` to `Testing\FakeModelDescriber`, which offers **no** models by default (never a wildcard) and plays `describe('name', ['name' => 'llama3.1:8b', 'capabilities' => ['completion', 'tools']], new ModelDescription(...))`, `failModel('name', 'model', 'reason')` (`described = false` with an error), `unreachable('name')`, `unauthenticated()` and `reset()`; `getDescribedConnections()` records the calls. `Testing\FakeProviderFactory::chatProvider()` records `['provider' => <type>, 'connection' => <name>, 'model', 'temperature', 'maxTokens']` and declines a tool choice for `ollama`; `embeddingsProvider()` records in `getRequestedEmbeddings()`. `Testing\ProviderConnectionFixtures` builds valid connections (constants `FakeProviderFactory::OLLAMA_CONNECTION`, `ANTHROPIC_CONNECTION`), `Testing\ConfigSecretsFixture` a real `ConfigSecrets` with the insecure test key for kernel-free tests. Tests that reference a model need a usable catalogue entry per connection and model name; a small test helper of the host application can create or reuse one (lookup as `ModelCapabilityCheck::find()`, exact name first, then `x` vs. `x:latest`).
## Connection secrets and encryption

The keys a type schema marks with `"writeOnly": true` are secrets: `mcp` `token`, `anthropic` `api_key`, `ollama` `token` and `client_secret` and `firecrawl` `api_key`. For them:

- they are stored encrypted (`enc:v1:…`) by the bundle's Doctrine `onFlush` listener, whoever writes the connection (API, seed commands, application code); seeds write clear values;
- API responses and the validator's logs show `********`; on update an omitted secret or the mask keeps the stored value, `null` removes it;
- reading connections (`GET` on the resource and on `/health`) needs the permission `apiconfig:read`;
- code that reads a secret from the entity decrypts with `ConfigSecrets::decrypt()` and never uses `getConfigJson()` directly for it (`McpToolFactory`, `McpToolScanner`, the services of other connection types such as dmstr/firecrawl-bundle, `ProviderFactory`, the model listers); health clients get the decrypted configuration from the bundle.

The key is `dmstr_api_platform_utils.credential_encryption.key: '%env(base64:CREDENTIALS_ENCRYPTION_KEY)%'`, 32 random bytes in base64 (for example `base64_encode(sodium_crypto_secretbox_keygen())`). Without a usable key, writing or using a secret fails with `SecretEncryptionException`. Tests may use a fixed, publicly known test key (`when@test`, for example `Testing\ConfigSecretsFixture::INSECURE_TEST_KEY`) that must never protect real credentials. Changing or losing the key makes every stored secret unreadable; existing clear-text rows are encrypted with `app:api-configuration:encrypt-secrets` (`--dry-run` first).

See also: [mcp.md](mcp.md), [configuration.md](configuration.md), [console-commands.md](console-commands.md)
