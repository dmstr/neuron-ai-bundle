<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Anonymous and public access

[Documentation index](README.md) · [Package README](../README.md)

## Anonymous access

Visitors without an account can start a conversation through a public endpoint and continue it with a capability token. The operator decides what such a conversation may use and how much; anonymous conversations are closed after a retention period and deleted after a deletion delay.

### Creation and token

`POST /conversations/anonymous` (operation `conversation_anonymous`) takes no credentials and the body `{}` only; any configuration in the body (`provider`, `collections`, `title`, …) answers 422 (validated against `Entity/Conversation/anonymous.input.json`). The conversation is created with the released values of the access policy and `anonymous` true, owned by `anon:<id>`. The response (201) is `{"conversation": {…}, "token": "anon_…"}`.

The token is `anon_` plus 32 random bytes in base64url and is shown only in this response; only its SHA-256 hash is stored (`tokenHash`, never serialized). The client sends it as `Authorization: Bearer anon_…`, never in a URL. The bearer prefix `anon_` is reserved for capability tokens (JWTs start with `eyJ`).

With the token the holder may read the conversation (`GET /conversations/{id}`), its records (`GET /conversations/{id}/messages`, `GET /messages/{id}`), run turns (`POST /conversations/{id}/messages`, streamed with `POST /conversations/{id}/stream`, resumed with `GET /conversations/{id}/stream`, cancelled with `POST /conversations/{id}/cancel`) and delete it (`DELETE /conversations/{id}`). Every list (`GET /conversations`, `GET /messages`), the stateless chat and search, the admin and refs resources answer 403; another conversation answers 403 on the item operations and 404 on the message sub-resource, as for users. An unknown, malformed or deleted token answers 401 without echoing the value.

### Access policy

The release values and limits are runtime values of the application: it implements `Anonymous\AnonymousAccessPolicyInterface` (`current(): AnonymousAccessPolicy`, called once per request or purge run, never memoized, so a changed value applies to the next request without a deployment) and aliases the interface to its implementation. Without the alias the creation answers 503 and the purge only logs a warning. `AnonymousAccessPolicy` holds:

| Value | Meaning |
|---|---|
| `collections` | references (UUID, IRI or name) every anonymous conversation is created with |
| `mcpConnections` | must be empty: anonymous conversations never get MCP tools, a non-empty list (also with `agent`) makes the creation answer 422 `misconfigured (mcp_connections)` and logs at error level |
| `model` | reference (IRI `/api/refs/provider_models/<uuid>`, full or partial UUID) of the chat model of anonymous conversations without an agent, an entry of the [model catalogue](provider-connections.md#model-catalogue) that names its provider connection; null by default and required without an agent, there is no default; resolved by `Conversation\ProviderSelection` and checked live at every creation |
| `agent` | reference (IRI `/api/agents/<uuid>`, full UUID or slug) of an agent, or null; when set, anonymous conversations are agent conversations of its current published version, and `collections` and `model` are ignored; a version with `mcpTools` makes the creation answer 422 `misconfigured (agent)` |
| `retentionDays` (>= 1) | days after `createdAt` until the conversation is closed |
| `creationsPerAddressAndHour` (>= 0) | creations per client address within a sliding hour; 0 disables anonymous creation |
| `maxTurnsPerConversation`, `maxTokensPerConversation` (>= 1) | limits that close the conversation |
| `deletionDelayDays` (>= 0) | days after `closedAt` until the conversation and its messages are deleted |

A release without an agent that lacks `model`, and a released reference that does not resolve (a deleted collection; a model reference that is unknown, unavailable or of an inactive connection, a model the connection does not offer or a provider that cannot be reached for the check: `misconfigured (model)`), is an operator error: the creation answers 503 and logs at error level. A host application typically implements the policy from runtime settings of its own.

**Releasing an agent.** With `agent` the creation resolves the agent like [Creation with an agent](conversations.md#creation-with-an-agent), maps its current published version with the default language and no variables, pins the version and copies its values into the columns (provider connection and its type, model, collections, retrieval depth, the connections of its tools, the default language, empty `variables`, `maxUserTurns` from the version and the settings default). Every turn then runs on the pinned version as described in [Turns of an agent conversation](conversations.md#turns-of-an-agent-conversation): the version's instructions, collections and tools, terminal tools included, reach the public endpoint. The body stays `{}`, so a visitor can neither choose the language nor give start parameters; a version whose instructions need a variable can therefore not be released (the mapping fails). Points to keep in mind:

- **No MCP tools.** A released agent must not have `mcpTools`: its version makes the creation answer 422 (`misconfigured (agent)`, logged at error level) before anything is stored, and the turn of an anonymous conversation attaches no MCP tools as a second line (`Conversation\TurnPersistence::offersMcpTools()`, logged at warning level), also for conversations created earlier. A settings schema of the host should not offer MCP connections for anonymous conversations at all.
- **Exposure.** Everybody with the link causes prompt cost (the [answer gates](agent-rules-and-gates.md#answer-gates) of the version add their provider calls to every turn) and reaches the version's collections; the turn, token, retention and creation limits of the policy are the only protection. Settings validation is a JSON schema without database access, so it does not check what the agent exposes.
- **Misconfiguration answers 503.** An unknown reference (a typo), a disabled agent, an agent without a published version and a version that refers to something deleted (`misconfigured (agent)`, logged at error level) make anonymous creation answer 503 until the setting or the agent is fixed. Conversations created earlier keep their pinned version; a stale reference shows there as 422 at the next turn.
- **Turns.** `responseSchema` and `terminalTools` in an anonymous turn answer 422 like in every agent conversation; this check runs before the anonymous limits, so the detail is the agent text, not `Anonymous conversations do not accept a responseSchema.`

### Limits

The turn of an anonymous conversation is checked before any provider call; a refused turn answers 422 with a stable `code`:

| `code` | When |
|---|---|
| `conversation_closed` | the conversation is closed (or archived) without one of the reasons below |
| `turn_limit` | `turnCount` reached `maxTurnsPerConversation` |
| `token_limit` | `tokensUsed` reached `maxTokensPerConversation` |
| `retention_expired` | `createdAt + retentionDays` has passed |

Reaching a limit closes the conversation (`closeReason` `turn_limit`, `token_limit` or `retention`); it stays readable and deletable. `turnCount` and `tokensUsed` (input plus output tokens of every provider response of the turn, the calls of the version's [answer gates](agent-rules-and-gates.md#answer-gates) included; a turn a gate refused counts as a turn with its gate tokens) are counted in the same transaction as the turn's records; a streamed turn is counted when its final record is stored, also when it was cancelled or failed. The budget is checked before a turn, so the turn that crosses it completes: the budget is soft by one turn. A `responseSchema` in an anonymous turn answers 422, because it would become system-prompt text on a public endpoint. Anonymous conversations have no `maxUserTurns` over the API, only from a released agent; should the entity carry one, the smaller of the two turn limits closes the conversation, with `user_turn_limit` on a tie (see [User-turn limit](conversations.md#user-turn-limit)).

### Creation rate limit

Creations are counted per client address in a sliding window of one hour (`creationsPerAddressAndHour`). Above the limit the creation answers 429 with `Retry-After`; a limit of 0 answers 403. The limiter key is the keyed address hash, not the address. The counters live in the cache pool `anonymous.rate_limiter_cache_pool` (default `cache.rate_limiter`, which the app defines), which must be shared by all php containers (Redis); with a `lock.factory` service (symfony/lock on a shared store) the count is atomic under concurrent requests.

### Address hash

The client address is hashed with HMAC-SHA256 under `anonymous.address_hash_key` (independent of `APP_SECRET`; an empty key makes the creation fail when the address is hashed, instead of hashing with a guessable key; a host that disables anonymous creation with a creation limit of 0 needs no key, and its creation requests answer 403). The hash keys the rate limiter and is stored as `addressHash`; it is serialized only in the group `conversation:admin`, which `GET /conversations` and `GET /conversations/{id}` add for holders of `neuronai:conversation:read_any`, and it is deleted with the conversation. The address itself is never stored.

### Retention and purge

`Anonymous\AnonymousConversationPurger` runs under the system actor `system:neuron:purge`. One run reads the policy and the time once, then:

1. closes every anonymous conversation that is not closed and was created at least `retentionDays` ago (`closeReason` `retention`, `closedAt` = the run's time), an audited `update`;
2. deletes every closed anonymous conversation whose `closedAt` lies at least `deletionDelayDays` back, through the entity manager (an audited `remove`; the messages go with the database cascade). A closed conversation without `closedAt` is never deleted.

Each conversation is handled under its turn lock: one whose advisory lock another session holds (a running turn) is skipped, counted and taken by a later run; after the lock is taken the row is re-read with its conditions. Candidates are read in pages of 100 ids and every conversation is flushed on its own. A second run directly after the first finds nothing to do. The turn path closes an expired conversation itself, so the retention does not depend on the purge cadence.

The purge runs on the schedule `neuron` (`Anonymous\NeuronScheduleProvider`, tag `scheduler.schedule_provider` with `name: neuron`): a `PurgeAnonymousConversationsMessage` every `anonymous.purge_interval` (default 15 minutes), stateful on `cache.app` (a restarted worker continues from the last run, only the last missed run is processed) and, with a `lock.factory`, locked with `neuron-schedule`, so of several workers only one generates the messages. The framework creates the transport `scheduler_neuron` for it; **a worker of the application must consume it**, e.g. `messenger:consume scheduler_neuron maintenance async`. The handler `PurgeAnonymousConversationsHandler` is tagged `messenger.message_handler`. Cache pool and lock store must be shared by all workers (Redis, PostgreSQL), a per-container `flock` store coordinates nothing.

`bin/console neuron:anonymous:purge` runs the purge once and prints the report (`closed N, deleted N, skipped N`); `--async` dispatches the message on the bus instead, to whatever transport the app routes it to.

### Audit actors

Audit entries (`dmstr_log_entries.username`) never contain a token. The public creation is logged under `anon:<id>` (through `Anonymous\SystemActor`), actions of the token holder carry its principal `anon:<id>`, and closes and deletions of the purge carry `system:neuron:purge`. Closes in the turn path carry the actor of the turn.

### Application wiring

- Firewall: the api firewall lists `Dmstr\NeuronAiBundle\Security\CapabilityTokenAuthenticator` under `custom_authenticators` next to `jwt: ~`, with `entry_point: jwt` (two authenticators need an explicit entry point).
- Access control: `{ path: ^/api/conversations/anonymous$, methods: [POST], roles: PUBLIC_ACCESS }` before the conversation row (for [public agents](#public-agents) also their two public routes), and `^/api/(conversations|messages)` requires `IS_AUTHENTICATED_FULLY` like every other path; the operations check their own permissions, which the token principal does not hold.
- JWT extractor: with LexikJWTAuthenticationBundle the bundle decorates `lexik_jwt_authentication.extractor.chain_extractor` (`Security\JwtTokenExtractorDecorator`), so Lexik treats `anon_` values as "no token" instead of answering them with its own 401. Lexik is optional; without it the decoration is dropped.
- Policy alias, `anonymous.address_hash_key` from an env var, a shared cache pool for the counters, `cache.app` and `lock.factory` on shared stores, and a worker consuming `scheduler_neuron`.

### Operator notes

- **Trusted proxies.** The client address is the request's `getClientIp()`, so the reverse proxy must be trusted (`SYMFONY_TRUSTED_PROXIES` and `SYMFONY_TRUSTED_HEADERS`, both required); otherwise all visitors share the proxy's bucket. Behind two proxies (e.g. Traefik in front of Caddy) the inner one must trust the outer one as well, or it overwrites `X-Forwarded-For` (Caddy: the `trusted_proxies` server option).
- **Logs.** Proxy access logs must redact the `Authorization` header (Caddy does unless `log_credentials` is on).
- **Permissions.** The token principal carries no role, so no mapped permission reaches it; keep it that way (never give it a role).
- **Shared storage.** Rate limiter counters, the schedule state and the locks need storage shared by all php and worker containers (Redis); a missing Redis makes creation fail rather than pass unlimited.

### Limitations

- The token budget is soft by one turn (checked before a turn, counted after it).
- Only input and output tokens are budgeted: cached input tokens (reported by Anthropic outside `input_tokens`) and reasoning tokens a provider reports separately are not.
- Format-suffixed path variants of the public route (`/conversations/anonymous.jsonld`) are not public: the access-control row matches the plain path only, so they answer 401.

## Public agents

Since 0.4.0 an agent can be switched to public: visitors chat with it by its slug, without credentials and without the operator releasing it in the access policy. A public conversation is an anonymous conversation (`anonymous` true, owner `anon:<id>`, capability token) with `origin` `public`, pinned to the agent's current published version; everything in [Anonymous access](#anonymous-access) applies unless this section says otherwise.

### Agent fields

| Field | Default | Meaning |
|---|---|---|
| `publicAccess` | `false` | the agent answers on the public routes; off for every agent that existed before the migration `Version20261202120000` |
| `publicCallsPerAddressAndHour` | null | calls per client address and hour to this agent (starts, turns and share reads together); null takes `publicCallsPerAddressAndHour` of the access policy, and when that is null too nothing is counted |
| `publicMcpTools` | `false` | turns of public conversations offer the version's MCP tools; tools of restricted connections (`restricted: true` or `auth_type: client_credentials`) are never offered |

The collections of the version are searched in public conversations, so switch `publicAccess` on only for an agent whose collections are public content.

### Starting a conversation

`POST /api/public/agents/{slug}/conversations` (operation `conversation_public_agent`) takes no credentials. The body is optional: `{"language": "<tag>"}` picks one of the agent's `languages` (422 otherwise), without it the agent's default language applies; every other property is ignored. The response (201) is `{"conversation": {…}, "token": "anon_…", "share": "sh_…"}`; turns, stream, resume, cancel, read and delete use the token on the anonymous routes above.

| Status | When |
|---|---|
| 404 | the slug does not match `^[a-z0-9][a-z0-9-]*$`, or the agent is unknown, disabled, unpublished or not public; nothing is stored |
| 400 | the body is not a JSON object, `language` is not a non-empty string, or the client address of the request is unknown |
| 429 | the call limit of the address for this agent is used up (`Retry-After`) |
| 503 | the application has no alias for `Anonymous\AnonymousAccessPolicyInterface` |

The access policy still supplies the retention, the turn and token limits and the deletion delay; `publicCallsPerAddressAndHour` replaces its creation limit. The creation limit `creationsPerAddressAndHour` (and its value 0, which disables anonymous creation) is not checked for public agents.

### Turns and the call limit

Each turn of a public conversation counts as one call of the address that started the conversation, in the same sliding hour as the starts. A turn on an agent that has since been disabled or switched to private answers 403 (`This agent is no longer public.`). The stream of every anonymous conversation, public or not, carries only the events and keys a visitor needs (allowlist since 0.4.0), and capability-token callers see the public fields of conversations and messages only.

### Share report

The start response carries a share id `sh_<conversation id>.<mac>`, the mac being HMAC-SHA256 over `share:<id>` under `dmstr_neuron_ai.anonymous.address_hash_key` (base64url, 43 characters). Nothing is stored: changing the key invalidates every share id, and an empty key makes start and report fail.

`GET /api/public/shares/{share}` (route `dmstr_neuron_ai_public_share`, no credentials) returns the latest complete answer of the conversation, `{"language": "…", "answer": {"content": "…", "structured": …}}`, with `Cache-Control: no-store`. `?kind=<value>` takes the latest answer whose `structured.kind` equals the value. Questions, sources, tools and usage are never shown. 404 for an invalid share, a conversation that is gone or not public, an agent that is no longer enabled and public, and when no answer matches. When a call limit applies, each read counts as a call of the requesting address on it.

### Application wiring for public agents

- The migration `Version20261202120000` (0.4.0).
- Access control rows before the catch-all, for example `{ path: ^/api/public/agents/[^/]+/conversations$, methods: [POST], roles: PUBLIC_ACCESS }` and `{ path: ^/api/public/shares/[^/]+$, methods: [GET], roles: PUBLIC_ACCESS }`.
- The import of the bundle's routes (`config/routes.php`), which contains the share route, see [Installation](installation.md#steps).
- `anonymous.address_hash_key` set, the access policy aliased, and the shared cache pool of the rate limiter as for anonymous conversations.

See also: [conversations.md](conversations.md), [agents.md](agents.md), [permissions.md](permissions.md), [configuration.md](configuration.md)
