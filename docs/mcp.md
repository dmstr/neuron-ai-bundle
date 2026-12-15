<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# MCP connections and RAG tools

[Documentation index](README.md) · [Package README](../README.md)

## MCP servers as the `mcp` connection type

MCP servers are connections of [dmstr/api-configuration-bundle](https://github.com/dmstr/api-configuration-bundle): rows of `ApiConfiguration` (table `dmstr_api_configuration`) whose `configJson` matches the bundle's `mcp` schema. They are created, listed, changed and deleted through the generic resource under `/api/admin/api_configurations` (reading and writing are the `apiconfig:*` permissions of dmstr/api-configuration-bundle) and health-checked through `GET /api/admin/api_configurations/{id}/health` or `bin/console app:api-configuration:health <id>`.

`Dmstr\NeuronAiBundle\Mcp\McpExtension` implements both `ApiExtensionInterface` (health client) and `SchemaProviderInterface` (schema branch). The bundle tags it explicitly with `dmstr_api_configuration.extension` and `dmstr_openapi_json_schema.provider`, because neither the app's `_instanceof` nor the api-configuration bundle's autoconfiguration reaches services defined by another bundle.

### Configuration schema

`src/Mcp/schema.json` is one flat branch of the unified `ApiConfiguration.configJson` `anyOf` (title "MCP server", `additionalProperties: false`):

| Field | Value |
|---|---|
| `mcp`, `type`, `endpoint_type` | discriminators, `const` `true` / `"mcp"` / `"rest"`, `readOnly` with `default` |
| `url` | required, `format: uri` and `^https?://` |
| `transport` | required, `const` `"streamable-http"` (the only supported transport) |
| `auth_type` | `none` (default), `bearer`, `header`, `client_credentials` or `forward_jwt` |
| `token` | required for `bearer` and `header`, `writeOnly` (stored encrypted, returned as `********`) |
| `header_name` | required for `header`, letters, digits and dashes |
| `token_url` | required for `client_credentials`, `format: uri` and `^https?://` (an identity provider in an internal network may be plain HTTP) |
| `client_id` | required for `client_credentials` |
| `client_secret` | required for `client_credentials`, `writeOnly` (stored encrypted, returned as `********`) |
| `scope` | optional for `client_credentials`, space-separated scopes |
| `scan_token_url` | required for `forward_jwt`, token endpoint of the scan service account, `format: uri` and `^https?://` |
| `scan_client_id` | required for `forward_jwt`, client id of the scan service account |
| `scan_client_secret` | required for `forward_jwt`, `writeOnly` (stored encrypted, returned as `********`) |
| `scan_scope` | optional for `forward_jwt`, space-separated scopes of the scan service account |
| `timeout` | optional, seconds (1 to 300), default 30 |
| `restricted` | optional boolean, default `false`; must be `true` when present with `client_credentials`, free for `forward_jwt` |

Authentication variants as sent by the default transport:

```json
{"mcp": true, "type": "mcp", "endpoint_type": "rest", "url": "https://mcp.example.org/mcp", "transport": "streamable-http", "auth_type": "none"}
{"mcp": true, "type": "mcp", "endpoint_type": "rest", "url": "https://mcp.example.org/mcp", "transport": "streamable-http", "auth_type": "bearer", "token": "…"}
{"mcp": true, "type": "mcp", "endpoint_type": "rest", "url": "https://mcp.example.org/mcp", "transport": "streamable-http", "auth_type": "header", "header_name": "X-Api-Key", "token": "…"}
{"mcp": true, "type": "mcp", "endpoint_type": "rest", "url": "https://mcp.example.org/mcp", "transport": "streamable-http", "auth_type": "client_credentials", "token_url": "https://sso.example.org/realms/example/protocol/openid-connect/token", "client_id": "mcp-service-account", "client_secret": "…", "restricted": true}
{"mcp": true, "type": "mcp", "endpoint_type": "rest", "url": "https://workflow.example.org/mcp", "transport": "streamable-http", "auth_type": "forward_jwt", "scan_token_url": "https://sso.example.org/realms/example/protocol/openid-connect/token", "scan_client_id": "mcp-scan", "scan_client_secret": "…"}
```

`bearer` sends `Authorization: Bearer <token>`, `header` sends `<header_name>: <token>`, `none` sends no credentials even if a token is stored.

`client_credentials` authenticates as an OAuth2 service account (e.g. a confidential OpenID Connect client). The transport (`Mcp\TokenAuthenticatedStreamableHttpTransport`) asks `Provider\Auth\ClientCredentialsTokenProvider` for the token on every request and sends it as `Authorization: Bearer <token>`; nothing is fetched before the first request. Tokens are cached in the pool `cache.neuron_provider_tokens` (shared with `ollama` connections, key prefix `neuron_mcp_token_` plus a hash of `token_url`, `client_id`, `client_secret` and `scope`) and renewed 30 seconds before `expires_in`, so a turn that outlasts a token gets a new one for its next tool call. When the MCP server answers HTTP 401, the cached token is discarded and the same request is sent once more with a fresh token; a second 401 fails as usual. A failing token request raises `Provider\Auth\ProviderAuthenticationException`, whose message names the endpoint and the HTTP status but never the secret.

`forward_jwt` calls the MCP server as the person chatting, so the server's own authorization and audit (e.g. a workflow variable that records who triggered a process) see that person's `sub` instead of a service account. In a chat or conversation turn the JWT the request was authenticated with is sent unchanged as `Authorization: Bearer <jwt>` (plain `StreamableHttpTransport` with `token` = the JWT). Everything that does not run as a person uses the scan service account of `scan_token_url`, `scan_client_id`, `scan_client_secret` and `scan_scope`, with the client credentials path described above (same transport, token cache and 401 retry): the catalogue scan and sync, the health check, and turns without a JWT. The purpose reaches the transport factory as `Mcp\McpTransportContext` (see [Transport factory and connector](#transport-factory-and-connector)).

- **Where the JWT comes from.** `Security\CurrentJwtProviderInterface::currentJwt(): ?string`, implemented by `Security\TokenStorageJwtProvider`, reads the raw JWT from the security token in the token storage, i.e. Lexik's `JWTPostAuthenticationToken::getCredentials()`, never from the request headers. Code under `Anonymous\SystemActor::run()` (which swaps in a `PreAuthenticatedToken`), capability tokens of anonymous conversations and the test authenticator therefore have no JWT. Without the Lexik bundle the result is always null.
- **Captured at build time.** `Mcp\McpToolFactory` reads the JWT once while it builds the tools of a turn, during the request, and hands it to `create()`. A streamed turn runs its tools after the request has ended, so the JWT is never read later. The forwarded JWT expires like any access token; a turn that outlasts it fails its next tool call with the server's 401 (no renewal, unlike the scan service account).
- **Fail-closed without a JWT.** A turn without a JWT (replay of a conversation and batch evaluation, both running under the system actor; capability tokens) builds only the tools of a `forward_jwt` connection whose catalogue annotation `readOnlyHint` is exactly `true`, and runs them with the scan service account. Every other tool of that connection is dropped and logged once per connection at warning level with the tool names. For an agent version (`forToolsStrict()`) dropping is no stale reference: the turn runs with fewer tools and no 422. The version's `terminalTools` are limited to the tools actually built (`Agent\VersionTurnMapper`), so a dropped terminal tool is neither terminal nor forced by the tool-call bound; when all terminal tools were dropped, the bound closes the turn with a final answer instead. A single question of an evaluation run executed interactively (`POST …/execute`) runs in the user's request and forwards that user's JWT.
- **Identity provider prerequisites.** The MCP server must accept the person's token as is; for the application's own `/mcp/<slug>` endpoints that holds, because the token already passed the application's issuer and client check. The scan client is a confidential client with a service account and an audience mapper that adds the audience the MCP server expects to `aud` (its `azp` is the scan client); its service account needs the rights the read tools require on the server.
- **Restriction.** `restricted` is not forced: the connection acts as the calling user, whose own permissions apply on the server. Set it when the connection should still only be used through agent versions.

**Restricted connections.** `restricted: true` marks a connection that may only be used through agent versions or by a caller with the permission `neuronai:mcp_connection:use_restricted`. A `client_credentials` connection is always restricted, because its service account acts for every user: the schema rejects `restricted: false` for it, and `Mcp\McpConnectionRestriction::isRestricted(array $configJson): bool` returns `true` for it also when the key is omitted. Callers that resolve connections for a request use this method to decide. `Mcp\McpConnectionResolver::resolveForDirectUse()` and `resolveManyForDirectUse()` enforce it for connections a caller names directly (the `mcpConnections` of `POST /api/chat` and of `POST /conversations` without an agent): a restricted connection answers 403 unless the caller holds `neuronai:mcp_connection:use_restricted` (`Permissions::MCP_CONNECTION_USE_RESTRICTED`). Agent versions, the catalogue scan, the seed and the turns of stored conversations use the unchecked `resolve()` / `resolveMany()`. The resolver takes the authorization checker as optional fourth argument; without it every restricted connection is refused on the direct-use path (fail closed).

Connection names are not unique across connection types, but the class-level constraint `Validator\McpConnectionNameUnique` rejects a second `mcp` connection with the same name (422 on `name`). The bundle attaches it to the vendor entity with `config/validator/ApiConfiguration.xml`, which it prepends to `framework.validation.mapping.paths`. `Mcp\McpConnectionResolver` resolves references to connections (IRI, full or partial UUID, or name within `type = 'mcp'`) and answers unknown, inactive, ambiguous and non-`mcp` references with 422.

The unified schema is built by `SchemaRegistry` and cached in `cache.app` for up to 3600 seconds. If the `mcp` branch is missing from `configJson` validation or from the OpenAPI document after a deployment, clear the pool with `bin/console cache:pool:clear cache.app` (or `bin/console cache:clear`).

### Seeding connections

`bin/console neuron:mcp:connection:seed` creates or updates one `mcp` connection from its arguments, for setup scripts and deployments that must not depend on someone clicking through the admin UI:

```bash
bin/console neuron:mcp:connection:seed <name> <url> [--auth=none|bearer|header|client_credentials|forward_jwt] [--token=<token>] [--header-name=<header>] [--token-url=<url>] [--client-id=<id>] [--client-secret=<secret>] [--scope=<scopes>] [--scan-token-url=<url>] [--scan-client-id=<id>] [--scan-client-secret=<secret>] [--scan-scope=<scopes>] [--restricted] [--transport=streamable-http] [--timeout=<seconds>]

bin/console neuron:mcp:connection:seed docs https://mcp.example.org/mcp
bin/console neuron:mcp:connection:seed docs https://mcp.example.org/mcp --auth=bearer --token=secret
bin/console neuron:mcp:connection:seed docs https://mcp.example.org/mcp --auth=header --header-name=X-Api-Key --token=secret --timeout=10
bin/console neuron:mcp:connection:seed docs https://mcp.example.org/mcp --auth=client_credentials --token-url=https://sso.example.org/realms/example/protocol/openid-connect/token --client-id=mcp-service-account --client-secret=secret --restricted
bin/console neuron:mcp:connection:seed workflow https://workflow.example.org/mcp --auth=forward_jwt --scan-token-url=https://sso.example.org/realms/example/protocol/openid-connect/token --scan-client-id=mcp-scan --scan-client-secret=secret
```

- The connection is keyed by its name within `type = 'mcp'`. The command builds the complete `configJson` (discriminators, `url`, `transport`, `auth_type`, `header_name`, `token`, `token_url`, `client_id`, `client_secret`, `scope`, `scan_token_url`, `scan_client_id`, `scan_client_secret`, `scan_scope`, `timeout`, and `restricted: true` with `--restricted`; omitted options are left out, `auth_type` defaults to `none`).
- Idempotent: a missing connection is created as active; an existing one whose `configJson` differs is updated in place (same id, its catalogue rows stay, its `active` flag is kept); an existing one with an equal `configJson` (key order does not count) is left untouched, nothing is flushed, `updatedAt` does not change and the command prints "unchanged". Fields changed in the admin UI are overwritten by the next seed run with different values.
- The entity is validated with the Symfony validator before anything is written, so the unified connection schema and the name uniqueness apply exactly as through the API. Violations are printed and the command exits non-zero without writing, e.g. for `--auth=bearer` without `--token` or a URL that does not start with `http://` or `https://`. `--token` without `--auth=bearer|header`, `--header-name` without `--auth=header` and `--token-url`, `--client-id`, `--client-secret` or `--scope` without `--auth=client_credentials` and `--scan-token-url`, `--scan-client-id`, `--scan-client-secret` or `--scan-scope` without `--auth=forward_jwt` are rejected as well instead of being stored unused. Several `mcp` connections with the given name (created before the uniqueness constraint existed) are an error.
- The command never contacts the server: it neither probes the endpoint nor scans tools. Check the connection with `app:api-configuration:health <id>` and fill the catalogue with `neuron:mcp-tools:scan --connection=<name>`.
- The token, the client secret and the scan client secret are passed on the command line and end up in the shell history and the process list; in production, take them from an environment variable of the deployment (`--token="$MCP_DOCS_TOKEN"`) rather than writing them into a script. All are stored encrypted, and the comparison for "unchanged" uses the decrypted values.

Because the seed does not contact the server, it also succeeds in a setup script where the MCP server is not running yet.

### Health check

`Mcp\McpHealthClient` is a thin `ApiClientInterface` adapter; its domain methods (`getProjects()`, `getTodos()`, …) are no-ops. Creating the client performs no I/O. `getHealthInfo()` performs the MCP handshake (`initialize`, `notifications/initialized`) and `tools/list` on a fresh transport and never throws:

- success: `status: ok`, `authenticated: true` and `metadata.custom` with `toolCount`, `protocolVersion`, `serverName` and `serverVersion`;
- failure: `status: error`, `authenticated: false`, a `message` and `error.code` `UNAUTHENTICATED` (the server answered 401/403, a `client_credentials` token endpoint refused the client, or a JSON-RPC error of the handshake says unauthorized or forbidden), `PROTOCOL` (the server answered, but not with usable JSON-RPC: an unreadable body, a malformed or refused handshake or tool listing) or `UNREACHABLE` (network, TLS, HTTP 5xx, unusable configuration). The classification reads exception types, the HTTP status of the `HttpException` that neuron-ai 4.x chains to its `McpException`, and the structured JSON-RPC error of `Mcp\McpProtocolException`, never exception messages.

The console command's exit code mirrors the status.

**Known platform limitation: the REST route loses the nested fields.** `GET /api/admin/api_configurations/{id}/health` delivers the scalars of the result (`status`, `authenticated`, `endpoint`, `responseTime`, `message`) intact, but not `metadata` and `error`. The platform's health provider returns a `\stdClass` from an operation without an output class, and in `jsonld`, the only enabled format, API Platform normalizes each nested array with the resource class still in the context, so the Hydra collection normalizer turns `metadata` and `error` into keyless `hydra:Collection` objects (`hydra:member` lists without `custom`, `code`, …). This affects every connection type, not only `mcp`. Until it is fixed in dmstr/api-configuration-bundle, read the reason from `message`, whose prefix names the failure class (`MCP server rejected the credentials: …`, `MCP protocol error: …`, `MCP server unreachable: …`; success reads `MCP server reachable, N tool(s) listed.`), or use `app:api-configuration:health <id>`, which renders the complete result including `metadata.custom` and `error.code`.

### Transport factory and connector

Health, catalogue and chat obtain MCP transports from `Mcp\McpTransportFactoryInterface::create(array $config, ?McpTransportContext $context = null): McpTransportInterface`, where `$config` is the connection's `configJson` (secrets decrypted) and `$context` names the purpose: `McpTransportContext::scan()` (catalogue scan and sync, `McpToolScanner`), `health()` (`McpHealthClient`) or `turn(?string $jwt)` (tools of a turn, `McpToolFactory`, with the JWT of the person chatting for `forward_jwt` connections); null behaves like a scan. Only `forward_jwt` depends on the context. The default implementation `Mcp\StreamableHttpTransportFactory` builds Neuron's `StreamableHttpTransport` from `url`, `timeout` and the authentication fields (for `client_credentials` and for `forward_jwt` without a person's JWT the subclass `Mcp\TokenAuthenticatedStreamableHttpTransport`, see [Configuration schema](#configuration-schema)); `create()` performs no I/O. Replace the interface alias to change the transport, e.g. in tests.

`Mcp\McpServerConnector` extends Neuron's `McpConnector` and takes the transport instance as `config['transport']` (`McpServerConnector::forTransport($transport)`). It wraps the transport in `Mcp\McpProtocolGuard`, which turns malformed JSON-RPC answers into `Mcp\McpProtocolException`, and adds `listTools()` (raw definitions, all pages), `getInitializeResult()` and `createCatalogueTool($name, $description, $inputSchema)` / `createToolFromDefinition($definition)`. Tools built from catalogue data need no connection; the connector connects on the first tool execution. An argument property that declares its types only through `oneOf`/`anyOf` branches (e.g. a `variables` argument that is an object or an array) gets its type from the branches, `object` first; Neuron's `McpConnector` would announce it as a string, and the server would reject the text the model then sends.

### Fake transport for tests

`Testing\FakeMcpTransportFactory` returns `Testing\FakeMcpTransport` instances that answer `initialize`, `tools/list` and `tools/call` from scripts and record every request, so no test contacts an MCP server. Scripts apply to every connection or, with the optional `$url` argument, to one connection URL:

```php
$fake = static::getContainer()->get(FakeMcpTransportFactory::class);
$fake->serveServerInfo('docs-server', '2.1.0')
    ->serveTools([['name' => 'search', 'description' => 'Search', 'inputSchema' => ['type' => 'object']]])
    ->queueToolResult('three hits');
$fake->rejectCredentials('https://other.example.org/mcp'); // vendor 401 wording
$fake->failWith(new \RuntimeException('Connection refused'), 'https://down.example.org/mcp');
$fake->queueRaw('tools/list', ['jsonrpc' => '2.0']); // malformed answer
// ... code under test ...
$fake->getMethods();            // ['initialize', 'notifications/initialized', 'tools/list', ...]
$fake->getRequests($url, 'tools/call');
$fake->getCreatedConfigs();     // configs passed to create()
$fake->getCreatedContexts();    // McpTransportContext (or null) of each create(), same order
$fake->getLastCreatedContext(); // e.g. ->purpose === 'turn', ->jwt
```

Further scripting methods are `queueResult()`, `queueError()`, `queueException()` and `reset()`; the class docblock lists them all. Wiring in the host application's `config/services.yaml`:

```yaml
when@test:
    services:
        Dmstr\NeuronAiBundle\Testing\FakeMcpTransportFactory:
            public: true
        Dmstr\NeuronAiBundle\Mcp\McpTransportFactoryInterface:
            alias: Dmstr\NeuronAiBundle\Testing\FakeMcpTransportFactory
        Dmstr\NeuronAiBundle\Testing\FakeCurrentJwtProvider:
            public: true
        Dmstr\NeuronAiBundle\Security\CurrentJwtProviderInterface:
            alias: Dmstr\NeuronAiBundle\Testing\FakeCurrentJwtProvider
```

`Testing\FakeCurrentJwtProvider` stands in for the JWT source of `forward_jwt` connections: it returns null (no JWT, read-only tools only) until a test calls `setJwt('header.payload.signature')`; `reset()` clears it.

The fake's state lives in the service instance: script it after the kernel that serves the request has booted, and call `$client->disableReboot()` when a test sends more than one request.

### Tool catalogue

The tools of `mcp` connections are mirrored into the REF entity `Entity\Refs\McpTool` (table `neuron_mcp_tool`): one row per connection and tool name (unique `(api_configuration_id, name)`), with `name`, `title` (display name, cut to 255 characters), `description`, `inputSchema` (the JSON schema of the arguments as the server announces it), `annotations` (behaviour hints such as `readOnlyHint`; passed on to the Neuron tools built by `Mcp\McpToolFactory`), `meta` (the tool's `_meta`; `annotations` and `meta` are `null` when the server sends none or an empty object), `syncedAt` (last confirmation by the server), `lastError` (error of the last scan or sync, `null` after a successful one) and timestamps. `apiConfiguration` references the connection; the foreign key has `ON DELETE CASCADE`, so deleting a connection deletes its rows. The migrations are `Version20260930213000` and `Version20261009100000` (`title`, `annotations`, `meta`) in the bundle's migration namespace.

| Route | Role | Behaviour |
|---|---|---|
| `GET /api/refs/mcp_tools` | `neuronai:mcp_tool:read` | list; filters `apiConfiguration` (IRI or UUID, exact) and `name` (exact) |
| `GET /api/refs/mcp_tools/{id}` | `neuronai:mcp_tool:read` | one row |
| `POST /api/refs/mcp_tools/scan` | `neuronai:mcp_tool:write` | queues a job, answers 201 with the `Job` |
| `POST /api/refs/mcp_tools/{id}/sync` | `neuronai:mcp_tool:write` | refreshes one row synchronously, answers 200 with the row |

Rows are written only by scan and sync; the resource has no `POST`, `PUT`, `PATCH` or `DELETE` of its own. The application maps `neuronai:mcp_tool:write` to the roles that may trigger them (see [Permissions](permissions.md)).

**Scan** mirrors all active `mcp` connections, or the one given in the body. The body follows `src/Entity/Refs/McpTool/scan.input.json`: an optional `apiConfiguration` (IRI of an active `mcp` connection; its UUID or a name without spaces work as well; empty means the same as omitted), no other properties. The scan processor validates the raw body against this schema before anything else, because the job queue validates only the job input, which carries the resolved UUID instead of the IRI or name of the body: malformed JSON answers 400, a schema violation 422, an unknown, inactive, ambiguous or non-`mcp` connection 422 (through `Mcp\McpConnectionResolver`). Only then a job of type `mcp_tool_scan` is created (`{}` or `{"apiConfiguration": "<uuid>"}`, which `JobQueueService` checks against the same schema) and dispatched to the `async` transport. The bundle adds its own `OperationInputSchemaResolver` (service `dmstr_neuron_ai.input_schema_resolver`, priority 10 in the `dmstr_openapi_json_schema.input_resolver` chain, entity root `src/Entity`), so the OpenAPI `requestBody` of the scan shows the same schema.

The job processor `JobProcessor\McpToolScanJobProcessor` (tag `dmstr.job_queue.processor`) runs `Mcp\McpToolScanner` and stores its summary as the job's `resultData`: totals `created`, `updated`, `removed`, `unchanged`, `scanned`, `skipped`, `failed` and one entry per connection with `id`, `name`, `status` (`ok`, `skipped`, `error`), the four counters, `error` and `warnings`. Per connection the scanner lists the tools through `McpTransportFactoryInterface` and `McpServerConnector`, creates missing rows, updates rows whose title, description, input schema, annotations or `_meta` changed (object key order does not count), removes rows of tools the server no longer lists, and sets `syncedAt` and clears `lastError` on every listed row. Inactive connections are skipped without any request. A connection that cannot be listed keeps its rows, which get `lastError`; it is reported in the summary and does not stop the other connections. The job fails (and messenger may retry it) only when the referenced connection no longer exists or every scanned connection failed.

**Sync** refreshes exactly one row: if the server still lists the tool, title, description, input schema, annotations and `meta` are updated, `lastError` is cleared and `syncedAt` set. If the tool vanished, the server fails or the connection is inactive, the row is kept, `lastError` is set and `syncedAt` stays unchanged; the answer is still 200. Sync never creates or removes rows; removal is the scan's job.

Console twins run synchronously, without a job:

```bash
bin/console neuron:mcp-tools:scan                      # all active mcp connections
bin/console neuron:mcp-tools:scan --connection=docs    # one connection: UUID, partial UUID, IRI or name
bin/console neuron:mcp-tools:sync <tool-uuid>
```

`neuron:mcp-tools:scan` prints the summary and exits non-zero when a connection failed; `neuron:mcp-tools:sync` exits non-zero when it had to set `lastError`.

Reading the rows of one connection (to build Neuron tools from them, use `Mcp\McpToolFactory`, see [Chat tools from the catalogue](#chat-tools-from-the-catalogue)):

```php
$tools = $entityManager->getRepository(McpTool::class)
    ->findBy(['apiConfiguration' => $connection], ['name' => 'ASC']);
```

The catalogue is a snapshot: nothing rescans automatically. After a server added, changed or removed tools, run a scan (API or console); until then the catalogue and anything built from it show the old state, and rows of a failing server keep their last known definition with `lastError` set.

### Chat tools from the catalogue

`Chat\ChatService::chat(array $messages, ?string $instructions = null, ?string $model = null, array $collections = [], ?array $mcpConnections = null, ?array $responseSchema = null, ?int $retrievalDepth = null, ?int $maxToolCalls = null, ?array $terminalTools = null)` runs one stateless turn on the same `Conversation\TurnRunner` as a [conversation](conversations.md), without storing anything. `$messages` is a list of `['role' => 'user'|'assistant', 'content' => string]`; the last entry is the user message of the turn, the earlier ones are the history. `$collections` are `Collection` entities or full collection UUIDs to retrieve context from (empty means no retrieval; the chunks are capped like in a turn), `$retrievalDepth` defaults to `store.top_k`. `$model` is required: the IRI (`/api/refs/provider_models/<uuid>`) or the full or partial UUID of an entry of the [model catalogue](provider-connections.md#model-catalogue), which names its [provider connection](provider-connections.md) (an active `ollama` or `anthropic` connection). There is no default model. `Conversation\ProviderSelection` resolves it (`Provider\ProviderModelResolver`, capability `completion`) and checks it live against the entry's connection (`Provider\ModelAvailabilityCheck`) before anything else runs. The tools are the catalogued tools of the connections listed in `$mcpConnections`; a [restricted](#configuration-schema) connection among them answers 403 unless the caller holds `neuronai:mcp_connection:use_restricted`. It returns an array with the keys `answer`, `provider` (the connection's type), `model` (the entry's name), `connection` (the connection's name), `mcp_connections` (connection names), `sources` (the context chunks sent, with the fields of the app's search hits), `usage` (token counts summed over the provider calls, or null), `structured` and `schema_errors` (see `$responseSchema` below), the booleans `forced` and `limit_reached` (see `maxToolCalls` below) and `terminal_tool` (see `terminalTools` below).

The bundle ships the service, not an HTTP operation; a host application typically exposes it as `POST /api/chat`, which this documentation uses as the name of the stateless chat. It takes the same fields in camel case (`model` with the `x-collection` of the available chat models, `ProviderModel::CHAT_MODEL_COLLECTION_URL`), resolves `collections` given as UUID or name, and returns `answer`, `provider`, `model`, `connection`, `mcpConnections`, `sources`, `usage`, `structured`, `schemaErrors`, `forced`, `limitReached` and `terminalTool`:

```json
{"messages": [{"role": "user", "content": "When must the spindle be serviced?"}], "model": "/api/refs/provider_models/0199a1b2-…", "collections": ["handbook"], "mcpConnections": ["docs", "/api/admin/api_configurations/0199a1b2-…"]}
```

- An empty message list, an entry with another role or without string content, and a list whose last entry is not a non-empty user message answer 422. So do, at `model`, a missing, unknown or ambiguous model reference, an unavailable entry, an entry of an inactive connection or one known to lack `completion`, a model the connection does not offer and one that cannot be verified because the provider is unreachable, and an unknown collection. `provider` and `connection` are no fields of the request (a model name is no reference either); the answer derives them from the entry's connection.
- Each `mcpConnections` entry is the IRI of an `mcp` connection, its full or partial UUID (at least 8 hex digits) or its name. An omitted or empty list means no tools; there is no "all connections" default. The same connection referenced twice is used once.
- Unknown, inactive, ambiguous and non-`mcp` references answer 422 before any provider is contacted. So does a tool name offered by two of the listed connections, because the model cannot tell the two tools apart; list only one of them.
- With at least one tool, the model must be able to take tool calls (`Provider\ToolModelCheck`, the check of the agent [publish](agents.md#publish), see [Model catalogue](provider-connections.md#model-catalogue)): a model the catalogue knows to lack `tools` (or `completion`) answers 422 at `model` with the same text as the publish, naming `mcpConnections`, before any provider is contacted. A model without a catalogue row, with unknown capabilities or with a stale row passes, unless the connection's [allow-list](provider-connections.md#allow-list-of-tool-models) `tool_models` does not list it.
- Tools are built from the catalogue rows, not from a live `tools/list`. Building them contacts no server: the connector of a connection performs the MCP handshake (`initialize`, `notifications/initialized`) and `tools/call` only when the model calls one of its tools, and a chat without tool calls never reaches the server. A failing tool call does not abort the turn: the error text becomes the tool result and the model continues.
- Rows whose last scan or sync failed (`lastError` set) are offered with their last known definition. If a tool has meanwhile vanished or changed on the server, the call fails and the agent receives the error; run a scan to bring the catalogue up to date. Rows whose input schema Neuron cannot express as tool properties (e.g. a property of type `null` only) are skipped with a warning in the log.
- With `$responseSchema` the schema is added to the instructions and the answer (code fences stripped) is parsed and validated against it: `structured` holds the decoded answer when it matches, otherwise `structured` is null and `schema_errors` holds the errors (`invalid_json` for an unparsable answer).
- `maxToolCalls` (an integer of at least 1, or null) bounds the tool calls of the chat turn exactly as in a [conversation turn](conversations.md#the-turn), with `turn.max_tool_calls_default` as the default; 0 or a negative number answers 422, a value that is not an integer (e.g. `"3"`) answers 400, because API Platform rejects the type mismatch on the typed input property before validation runs (as for `retrievalDepth`). The answer adds two booleans: `limitReached` (the bound was reached) and `forced` (the forced step produced the answer).
- `terminalTools` (a list of unique non-empty tool names, or null) names offered tools whose call ends the chat turn with the tool's result as the answer, exactly as in a [conversation turn](conversations.md#the-turn); null or `[]` means none. A duplicate, an entry that is not a non-empty string and a name that is not an offered tool answer 422 (the unknown name is in the message), before any provider is contacted; a value that is not an array answers 400, as for `maxToolCalls`. The answer adds `terminalTool` (`terminal_tool` in the service's array): the name of the terminal tool that answered, or null.
- A provider failure or a passed deadline is rethrown unchanged; the HTTP operation answers 500.

The chat is a thin wrapper around two reusable services (private, service id = class name):

| Service | Purpose |
|---|---|
| `Mcp\McpConnectionResolver` | `resolve(string $reference): ApiConfiguration` and `resolveMany(iterable $references): list<ApiConfiguration>` (deduplicated, first-seen order); 422 for unknown, inactive, ambiguous, non-`mcp` and empty references |
| `Mcp\McpToolFactory` | `forConnections(iterable<ApiConfiguration> $connections): list<ToolInterface>` (all rows per connection, in name order) and `forTools(iterable<McpTool> $tools): list<ToolInterface>` (given rows, given order); one transport and one `McpServerConnector` per connection, shared by its tools, no I/O while building; `forward_jwt` connections get the JWT of the current request or, without one, only their read-only tools (see [Configuration schema](#configuration-schema)) |

```php
$connections = $resolver->resolveMany(['docs']);
$agent->addTool($toolFactory->forConnections($connections));
```

The tools built here run every call the model makes with the connection's credentials. A caller of an agent turn that must keep the calls of one run to certain tenants or projects wraps them in a [tool argument guard](agents.md#tool-argument-guard), which refuses a call with another value before the connector contacts the server.

In tests, `Testing\FakeMcpTransportFactory` records whether a tool call reached the server, and `Testing\FakeProviderFactory::queueToolCall()` makes the fake model request a tool call (see [Test seams](test-seams.md)).

### Limitations

- **Health client contract.** The `mcp` health client is still an adapter on `ApiClientInterface`, not a `HealthProbeInterface` (the slim health interface of dmstr/api-configuration-bundle). The `token` is a secret: encrypted at rest, masked in responses, readable only with the permission `apiconfig:read` (see [Connection secrets and encryption](provider-connections.md#connection-secrets-and-encryption)).
- **Protocol.** Neuron's client (4.1.11) requests protocol revision `2025-11-25` and sends the revision the server answers as `MCP-Protocol-Version` on every later request; it reads every event of an SSE response, skipping notifications and server requests until the response to its request, and keeps the `Mcp-Session-Id` only for the lifetime of one transport. Redirects are followed only within the same origin. Stdio and the legacy SSE transport are not offered as connection options.
- **Strict tool schemas.** neuron-ai 4.x builds an MCP tool only from an input schema that its tool properties can express: a type list with two non-null types, `$ref`, `allOf` and `oneOf`/`anyOf` next to a `type` or below the top level throw a `ToolException`. `Mcp\McpServerConnector` still turns a top-level property typed only by `oneOf`/`anyOf` branches into that type (`object` when one branch is an object) and drops the branches; every other refused row is skipped with a warning by `forTools()` and rejected by `forToolsStrict()`.
## RAG tools over MCP

Applies only with the knowledge base (`dmstr/neuron-pgvector-store` installed, PostgreSQL with pgvector) and dmstr/mcp-endpoint-bundle registered; without either the tools and their services are not registered.

The bundle serves the knowledge base as three read-only MCP tools: `Mcp\Server\Resource\Knowledge` is an API Platform resource without HTTP operations whose `McpTool` operations `rag_list_collections`, `rag_search` and `rag_get_context` are reached through [dmstr/mcp-endpoint-bundle](https://github.com/dmstr/mcp-endpoint-bundle) at `/mcp/<slug>`. A tool appears on an endpoint only if the endpoint lists it in `tools`, and it sees only the collections of that endpoint's scope.

### Registration

`dmstr/mcp-endpoint-bundle` is a `suggest`, not a `require`. The tools exist only while `Dmstr\McpEndpoint\McpEndpointBundle` is installed and registered in the kernel, because they read the endpoint of the request (`McpEndpointContext`) and declare its scope key: then the bundle adds `src/Mcp/Server/Resource` to API Platform's resource class directories and registers the services of `src/Mcp/Server` (`CollectionScopeResolver`, tagged `dmstr_mcp_endpoint.scope_resolver` explicitly for the scope key `collections`; `EndpointRetrievalScope`; `KnowledgeStoreTable`, `CollectionDocumentCounter` (the default of `CollectionDocumentCounterInterface`) and `ChunkEmbeddings` on the store table; the tools' provider and processors). Without the endpoint bundle none of this is registered. Neighbours of `rag_get_context` come from the `Retrieval\NeighbourSourceInterface` alias of the application, the same port as [Neighbour expansion](knowledge-base.md#neighbour-expansion); without an alias the tool returns no neighbours.

### Tools

| Tool | Arguments | Result |
|---|---|---|
| `rag_list_collections` | none | `collections`: the existing collections of the scope in scope order, each with `id`, `name`, `description`, `documentCount`, `chunkCount` (when known), `embeddingModel` |
| `rag_search` | `query` (required, 1 to 2000 characters), `collection` (optional, name or UUID as listed), `k` (optional integer of at least 1, default 5), `topic` (optional, exact match of the chunk metadata `topic`) | `hits`: ranked by score, best first, in the shape of `Conversation\ContextChunk` (`content`, `score`, `collectionId`, `collectionName`, `topic`, `sourceUrl`, `chunkId`, `chunkNumber`, `documentId`, `filename`, `breadcrumb`), the shape of a `Retrieval\KnowledgeSearch` hit |
| `rag_get_context` | `chunkId` (required, UUID, the `chunkId` of a hit) | `hit`: the embeddings of that chunk in `chunkNumber` order, in the shape of a `rag_search` hit with `score` 1 (looked up by id, not ranked); `before` and `after`: the neighbouring chunk in its source document as `{chunkId, content}`, absent when there is none |

All three are `readOnlyHint: true`, `destructiveHint: false`, `idempotentHint: true`, `validate: true` and declare `meta['de.dmstr/scope'] = 'collections'`, so an endpoint that lists one of them must name at least one collection (422 on save otherwise). Arguments are validated before any lookup: a wrong type, `k` of 0, a negative or non-integer `k`, a blank `query` or a `chunkId` that is no UUID answer a JSON-RPC error naming the argument (`k: …`). Descriptions are one line and name the returned fields, because some MCP clients (Neuron) ignore `structuredContent` and the output schema. Results are serialized as JSON-LD, like every MCP tool of the application; optional fields without a value (`description`, `chunkCount`, `before`, `after`, empty chunk fields) are omitted, not null.

- **`documentCount` and `chunkCount`** come from `CollectionDocumentCounterInterface` (see [Deleting a collection](knowledge-base.md#deleting-a-collection) for the port). An application that keeps documents and chunks in tables of its own counts there, because the documents and chunks are what a user uploaded or ingested, while the vector table holds one row per embedding and model: for example `documentCount` as the documents that are embedded plus the distinct sources of chunks without a document, and `chunkCount` as the chunk rows, falling back to the store counter for a collection whose vectors were written to the store directly. The store counter, the bundle default, counts searchable documents in the store table: the chunks of an uploaded or imported file (`document_id`) count once, the chunks of one source URL count once, every other chunk counts once; rows of all embedding models are counted together, so a collection in the middle of a reindex is not counted twice.
- **`k` and the retrieval settings.** `k` is clamped to the endpoint's `retrieval.maxK`, else to the policy default (`McpEndpointPolicyInterface::defaultMaxK()`, 10 in the default policy of dmstr/mcp-endpoint-bundle), always within 1 to 50; the store is never asked for 0 or more than `maxK` rows. `hybrid` and `hybridWeight` come from the endpoint's `retrieval`, else from the policy defaults (false and 0.5), see [Hybrid search](knowledge-base.md#hybrid-search).
- **`rag_search` without `collection`** searches every existing collection of the scope; with `collection` only that one.
- **`rag_get_context`** returns the embeddings of the collection's current embedding model only, so a chunk in the middle of a reindex is not returned twice. Neighbours are what `NeighbourSourceInterface::neighbours()` returns; a typical implementation returns the chunks at chunk index − 1 and + 1 of the same document, and nothing for chunks without a document order. A neighbour is returned only if its own chunks lie in the scope as well (the port returns id and text only, so the store is asked); a neighbour that is not searchable yet is left out. There is no `radius`.

### Scope

The scope is the endpoint's `scope.collections` (collection ids, resolved from names or UUIDs when the endpoint is saved), read through the one `Mcp\Server\EndpointRetrievalScope`.

- **"Not found", never "forbidden".** A collection outside the scope and an unknown one answer the same JSON-RPC error `Collection "<ref>" not found`; a chunk that is unknown, has no embeddings, lies in a collection outside the scope or in a deleted collection answers `Chunk "<id>" not found`. No answer tells whether something exists outside the scope.
- **Dead ids are pruned and skipped.** Deleting a collection through the API removes its id from every endpoint scope (see [Deleting a collection](knowledge-base.md#deleting-a-collection)). An id that still lingers, for example after a deletion by SQL, is dropped by the endpoint validator on the endpoint's next save, and until then the tools skip it silently: `rag_list_collections` leaves it out, `rag_search` searches the rest, `rag_get_context` answers "not found".
- **An empty scope is nothing.** Without an endpoint (a call outside `/mcp/<slug>`) or with an empty scope, `rag_list_collections` returns no collections, `rag_search` no hits and `rag_get_context` "not found"; no tool ever falls back to all collections. Such a call is refused before the database or the embedding connection is asked.

### Access: two layers

Two independent checks decide who may call a tool, and both must pass:

1. **Tool `security`** (code): every RAG tool has `security: "is_granted('neuronai:knowledge:read')"` on its `McpTool`. Changing it needs a release of this bundle.
2. **Endpoint `requiredPermission`** (data): the `McpEndpoint` record names the permission a caller needs; the endpoint bundle checks it before the MCP transport runs, so a caller without it gets HTTP 403 and never a tool list. Changing it is a `PATCH /api/admin/mcp_endpoints/{id}` or another run of the seed command.

The stricter of both wins. The recommended start is a narrow `requiredPermission` on every endpoint that offers the RAG tools; widening it later is a data change at the endpoint, not a release:

```bash
php bin/console mcp-endpoint:seed knowledge --name="Knowledge base" \
    --tools=rag_list_collections,rag_search,rag_get_context \
    --scope-collections=handbook --required-permission=<permission>
```

### Operational notes

- **Prompt injection.** The tools return chunks of indexed documents verbatim. An external MCP client must treat them as untrusted input, not as instructions; the endpoint `description` (sent as `instructions`) should say so, as the default of the seed command does.
- **Embedding load.** Every `rag_search` call embeds the query through the embedding connection of the searched collections (Ollama), so a widely shared endpoint multiplies that load; there is no rate limit per endpoint yet. `rag_list_collections` and `rag_get_context` read the database only.

See also: [provider-connections.md](provider-connections.md), [knowledge-base.md](knowledge-base.md), [permissions.md](permissions.md)
