<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Agents and versions

[Documentation index](README.md) · [Package README](../README.md)

An agent is a stable record with an editable candidate. Publishing validates the candidate completely and freezes it as the next, immutable version of the agent; rollback points the agent back to an older version. A version carries every field the turn runtime needs, and every field has an effect (see [Where the version fields act](#where-the-version-fields-act)). The current version answers the stateless [agent chat](#agent-chat); a conversation created with an agent pins the current version and runs every turn on it (see [Creation with an agent](conversations.md#creation-with-an-agent)), and the anonymous access policy can release an agent the same way (see [Access policy](anonymous-and-public-access.md#access-policy)). To try or evaluate a candidate before publishing it, the candidate is frozen as a preview version that never becomes current (see [Preview versions](#preview-versions)).

## Agent records

`Entity\Agent` (table `neuron_agent`, audited with Gedmo loggable on create and on changes of `currentVersionNumber` and `enabled`, so publish and rollback are `update` entries; candidate edits are not logged, otherwise every candidate state would land in the log): `id` (UUID), `name` (at most 190 characters, not blank), `slug` (at most 190 characters, pattern `^[a-z0-9][a-z0-9-]*$` like a collection name, unique `uniq_neuron_agent_slug`), `enabled` (default true), `currentVersion` (the published version in use, null before the first publish, read-only), `currentVersionNumber` (read-only number of that version, set together with it; audited instead of the association, whose UUID identifier cannot be stored in the log), `candidate` (JSON, see [Candidate schema](#candidate-schema)), `createdAt`, `updatedAt`. A new agent starts with the schema defaults, overridden by `Agent::NEW_AGENT_DEFAULTS` (`hybrid` true, `hybridWeight` 0.3, `modelOptions` `{"maxTokens": 2048}`): without `candidate` it gets all of them, a `POST` with a candidate gets those top-level keys it does not send (`State\AgentWriteProcessor`), and the admin form shows them as the field defaults. The schema defaults below stay unchanged, because a stored version without a key takes it from there. There is no delete; an agent is switched off with `enabled: false`.

`Entity\AgentVersion` (table `neuron_agent_version`): `id`, `agent` (foreign key `agent_id`, no cascade), `versionNumber` (1, 2, … per agent for published versions, 0 for every preview; the partial unique index `uniq_neuron_agent_version_agent_number` on `(agent_id, version_number)` covers the published versions only), `configuration` (JSON of the same shape as the candidate, with resolved references), `publishedAt` (for a preview its creation time), `publishedBy` (the user identifier of the token, for a JWT its subject; for a preview the user who created it), `kind` (`published` or `preview`, `Agent\AgentVersionKind`) and `candidateHash` (null for a published version, the sha256 hex of a preview's configuration, unique per agent among the previews through the partial index `uniq_neuron_agent_version_agent_hash`). A version is written once by publish or by the preview factory and never changed: the class has a constructor and getters only, the constructor refuses a number or hash that does not fit the kind, the API has no write operation, and the foreign key has no cascade. Only the purge deletes previews (see [Preview versions](#preview-versions)).

`Conversation::$agentVersion` is a relation to `AgentVersion` (column `agent_version`, nullable, foreign key to `neuron_agent_version`), serialized as IRI and read-only; it is set at creation from the write-only `agent` to the agent's current published version and not changed by later publishes or rollbacks (see [Creation with an agent](conversations.md#creation-with-an-agent)).

## Agent API

| Route | Role | Behaviour |
|---|---|---|
| `GET /api/agents` | `neuronai:agent:read` | list; filters `slug` and `currentVersion` (exact) and `enabled` (boolean) |
| `POST /api/agents` | `neuronai:agent:write` | create with `name`, `slug`, optional `enabled` and `candidate`; 201; 422 for a duplicate slug, a slug outside the pattern or a candidate that violates the schema |
| `GET /api/agents/{id}` | `neuronai:agent:read` | one agent with `currentVersion` as IRI |
| `PATCH /api/agents/{id}` | `neuronai:agent:write` | change `name`, `slug`, `enabled`, `candidate`; the merge patch replaces `candidate` as a whole, so clients send the complete candidate |
| `POST /api/agents/{id}/publish` | `neuronai:agent:write` | operation `agent_publish`, no body; validates the candidate, answers 201 with the new `AgentVersion` |
| `POST /api/agents/{id}/rollback` | `neuronai:agent:write` | operation `agent_rollback`, body `{"version": "…"}`; answers 200 with the agent |
| `POST /api/agents/{id}/chat` | `neuronai:agent:chat`; `neuronai:agent:chat_candidate` with `target: candidate` | operation `agent_chat`, body `{"target": "published", "messages": […], "variables": {…}, "language": "…", "maxToolCalls": n}`; one stateless turn on the current version, or with `"target": "candidate"` on a preview of the candidate, answers 200 with the chat result plus `agentVersion`, `agentVersionKind`, `language`, `rule`, `frame` and `gate` (see [Agent chat](#agent-chat)) |
| `GET /api/v1/models`, `POST /api/v1/chat/completions` | `neuronai:agent:chat` | OpenAI-compatible twin of `agent_chat` on the published version, plain JSON (see [OpenAI-compatible chat API](openai-compatible-api.md)) |
| `POST /api/conversations` with `agent` | `neuronai:conversation:create` | creates an agent conversation: pins the current version, the body may add only `title`, `maxUserTurns` (lower only), `language` and `variables`, and every turn runs on the pinned version (see [Creation with an agent](conversations.md#creation-with-an-agent)) |
| `GET /api/agent_versions` | `neuronai:agent:read` | list of the published versions; filters `agent` and `kind` (exact, `?kind=preview` lists the previews instead), order `versionNumber` (ascending by default) |
| `GET /api/agent_versions/{id}` | `neuronai:agent:read` | one version, published or preview, with its `kind` |

`PUT` and `DELETE` on `/api/agents/{id}` answer 405; `/api/agent_versions` has no `POST`, `PUT`, `PATCH` or `DELETE` (404 or 405, the row stays unchanged). Anonymous requests answer 401 on all of these routes; the capability token of an anonymous conversation holds none of these permissions and is refused with 403. The permissions are described in [Permissions](permissions.md). Unknown agents and versions answer 404; a partial UUID in the path answers 404 as well (the same platform limitation as for conversations).

## Candidate schema

`src/Entity/Agent/candidate.json` (JSON Schema 2020-12, `additionalProperties: false`) is checked on `POST` and `PATCH` by the constraint `Validator\ValidAgentCandidate`: structure and value ranges only, violations at `candidate/<field>` with 422. References are checked at publish, so a candidate may point to collections, connections or tools that do not exist yet. A string in `maxToolCalls` answers 422 here (schema validation), unlike the 400 of `/api/chat`.

The same schema describes the field in the OpenAPI document: `Entity\Agent` and `Entity\AgentVersion` implement `JsonSchemaProviderInterface` of `dmstr/openapi-json-schema-bundle`, and `#[JsonSchema]` on `candidate` and `configuration` makes its `JsonFieldSchemaDecorator` replace the untyped map API Platform derives from a PHP `array` with the properties of `candidate.json`, each with type, range, default, title and description. Generated forms (the admin UI) therefore show every key with its own input instead of a text field per key. The schema description states that a saved candidate takes effect only when it is published. The decorator copies `type`, `description`, `properties`, `required` and `additionalProperties` of the schema and drops `$schema` and the top-level `title`; OpenAPI 3.1 uses the 2020-12 dialect anyway, and `candidate.json` uses no keyword that draft-07 lacks (type lists, `if`/`then`, `const`, `propertyNames`), so the draft-07 schemas of `configJson` and this one render the same way. Limitation: the response schema of `POST /agents/{id}/publish` (component `Agent.AgentVersion.jsonld-agent_version.read`) still shows `configuration` as an untyped map, because the decorator looks for the attribute on the operation's resource class (`Agent`), not on the output class; `GET /agent_versions/{id}` shows the full schema.

| Field | Type, default | Meaning |
|---|---|---|
| `instructions` | object language tag → text, `{}` | system instructions per language |
| `model` | string or null, null | chat model: IRI (`/api/refs/provider_models/<uuid>`) or full or partial UUID of an entry of the [model catalogue](provider-connections.md#model-catalogue), which names the provider connection; required to publish; `x-collection` is the picker `ProviderModel::modelCollectionUrl('completion')` (added by `Agent::candidateSchema()`) |
| `collections` | list of strings, `[]` | knowledge collections (UUID, IRI or name); the items carry the picker keywords `format: iri-reference`, `x-collection: /api/admin/collections`, `x-label-property: name` and `x-search-property: search` (added by `Agent::candidateSchema()`) |
| `retrievalDepth` | integer ≥ 1 or null, 10 | retrieved chunks (the pool before the context cap); null is `store.top_k` |
| `hybrid` | boolean, false (new agents: true) | keyword plus vector search, fused by weighted RRF (see [Hybrid search](knowledge-base.md#hybrid-search)); false is vector search only |
| `hybridWeight` | number 0..1, 0.5 (new agents: 0.3) | keyword share of the fusion; the vector lists weigh `1 − hybridWeight`; ignored without `hybrid` |
| `contextMaxChunks` | integer ≥ 1, 10 | retrieved chunks sent to the model at most, in ranking order (see [Context shaping](knowledge-base.md#context-shaping)) |
| `contextMaxChars` | integer ≥ 1, 15000 | characters of the retrieved chunks sent at most, applied before the neighbour expansion; a first chunk longer than this is shortened to it |
| `contextExpansionMaxChars` | integer ≥ 0, 6000 | separate character budget of the neighbour passages of hits from uploaded or crawled documents; 0 is no expansion |
| `contextInstructions` | object language tag → text, `{}` | instruction text in front of the retrieved context, used literally; replaces `turn.context_instruction` |
| `mcpTools` | list of `{connection, name, terminal}`, `[]` | catalogued tools: `connection` (IRI, full or partial UUID or name of an `mcp` connection), `name` (tool name in its catalogue), `terminal` (boolean, default false) |
| `responseSchema` | object or null, null | JSON schema of a structured answer |
| `startSchema` | object or null, null | JSON schema (`type: object`) of the start input of a conversation |
| `modelOptions` | object, `{}` (new agents: `{"maxTokens": 2048}`) | options of every provider call of a turn, per provider and model (see [Model options](#model-options)) |
| `maxToolCalls` | integer ≥ 1 or null, null | tool-call bound of a turn |
| `maxUserTurns` | integer ≥ 1 or null, null | user turns a conversation accepts |
| `languages` | list of strings, at least one, `["de"]` | languages the agent answers in |
| `defaultLanguage` | string, `"de"` | language used when a conversation names none |
| `rules` | list of `{name, match, outcome, template}`, `[]` | pre-answer rules, evaluated in order on the user input before retrieval and any model call (see [Pre-answer rules and templates](agent-rules-and-gates.md#pre-answer-rules-and-templates)) |
| `templates` | object template name → (language tag → text), `{}` | texts of the rules' answers and refusals, and the reserved slots `frame`, `limitReason`, `turnLimitReason`, `forcedCloseFallback`, `injectionRefusal` and `unanswerableRefusal` (see [Templates](agent-rules-and-gates.md#templates), [Output templates](agent-rules-and-gates.md#output-templates) and [Answer gates](agent-rules-and-gates.md#answer-gates)) |
| `injectionGuard` | boolean, false | prompt-injection guard on the user message, after the pre-answer rules and before retrieval (see [Answer gates](agent-rules-and-gates.md#answer-gates)); publishing requires an `injectionRefusal` text for `defaultLanguage` |
| `answerabilityCheck` | boolean, false | answerability check between retrieval and answer; publishing requires an `unanswerableRefusal` text for `defaultLanguage` |
| `answerabilityVotes` | 1, 3, 5 or 7, 1 | votes of the answerability check; refuses only on a strict majority of unanswerable votes, a failed vote counts as answerable; ignored without `answerabilityCheck` |
| `followUps` | boolean, false | follow-up suggestions after a complete text answer (see [Follow-up suggestions](agent-rules-and-gates.md#follow-up-suggestions)) |

`Agent\AgentConfiguration` is the value object shared by candidate and version (`fromArray()` fills missing keys with the defaults, `toArray()` always returns all 25 keys and every `mcpTools` entry with `terminal`). A stored configuration that lacks keys of a later schema is read without a data migration: `fromArray()` fills missing `rules` and `templates` with `[]` and `{}`, a missing `hybrid` means vector-only search, and the four gate keys default to off (`answerabilityVotes` 1). The four context keys are different, because their defaults change the context: a version stored without one of them keeps the legacy value per key (see [Stored versions](knowledge-base.md#stored-versions) under Context shaping).

### Model options

`modelOptions` replaces the top-level `temperature` and `maxTokens` of before. Every option is optional; a missing one is the provider's default. `Provider\ModelOptions` carries them to `ProviderFactory::chatProvider()`, which maps them to the provider request; wired and proven against request bodies, not verified against live providers.

| Option | Type | Ollama | Anthropic |
|---|---|---|---|
| `temperature` | number 0..2 (Anthropic 0..1) | `options.temperature` | `temperature`, only for a model that takes sampling |
| `topP` | number 0..1 | `options.top_p` | `top_p`, only for a model that takes sampling |
| `topK` | integer ≥ 1 | `options.top_k` | `top_k`, only for a model that takes sampling |
| `maxTokens` | integer ≥ 1 | `options.num_predict` | `max_tokens`; without it the connection's `max_tokens`, else 8192 |
| `repeatPenalty` | number ≥ 0 | `options.repeat_penalty` | – |
| `seed` | integer | `options.seed` | – |
| `numCtx` | integer ≥ 1 | `options.num_ctx`; without it the model's Modelfile `num_ctx`, else the server default | – |
| `think` | boolean | `think` | – |
| `effort` | `low`, `medium`, `high`, `xhigh`, `max` | – | `output_config.effort` |
| `thinkingDisplay` | `omitted`, `summarized` | – | `thinking: {type: adaptive, display}` |

The static candidate schema lists every option with its type and range. Which options one model takes is decided by `Provider\ModelOptionsSchema::of($type, $model, ?ProviderModel $row)`, which narrows the definitions of `candidate.json`:

- the options of the provider type (the columns above);
- sampling (`temperature`, `topP`, `topK`) on Anthropic only for a model that takes it: the catalogue row's `supportsSampling`, else the rule table `Provider\AnthropicSamplingSupport` (current Claude models from Opus 4.7, Fable and Sonnet 5 on reject it; an unknown model counts as accepting); there `temperature` goes up to 1, and `temperature` and `topP` must not be set together (the schema carries `not: {required: [temperature, topP]}`, the publish reports the pair at `candidate/modelOptions/topP`), because Claude 4 models reject the pair;
- with a current catalogue row: `numCtx` up to `maxContextLength`, Anthropic `maxTokens` up to `maxOutputTokens`, `effort` with the levels the Models API reports in `providerData.capabilities.effort` (all five without a report, none when it reports effort as unsupported; without a catalogue row `effort` is offered for every Claude model, although older ones such as Haiku 4.5 reject it, so scan an Anthropic connection before relying on the check), `think` and `thinkingDisplay` only with the capability `thinking` (`thinkingDisplay` also needs adaptive thinking when the Models API reports thinking types).

The [publish](#publish) checks the options against this schema, the same schema `GET /api/refs/provider_models/{id}/options_schema` serves. At runtime `ProviderFactory` drops what the provider does not know and never sends sampling to a Claude model the rule table marks as rejecting it, nor `temperature` and `top_p` together (`temperature` wins), so a version stored before the check still runs. A stored configuration with top-level `temperature` and `maxTokens` (an older schema) is still read: `AgentConfiguration::fromArray()` maps them into the model options of the turn (an option set in `modelOptions` wins).

**Retrieval depth default.** The schema default of `retrievalDepth` is 10, so a new agent, and a `PATCH` of the candidate that omits the key, publishes depth 10. An explicit null means `store.top_k` (default 4), and that fallback is read at runtime by `Agent\RetrievalScope` on every turn, agent chat and measurement, so changing `store.top_k` changes every version that stores null. Conversations without an agent store a concrete depth at creation and are not affected. The context sent is capped per version: a new version sends up to `contextMaxChunks` (10) hits, so with depth 10 the model normally receives the whole pool; a version stored without the context keys keeps the bundle cap of `turn.context_max_chunks` and `turn.context_max_chars` (see [Context shaping](knowledge-base.md#context-shaping)).

## Publish

`POST /api/agents/{id}/publish` runs `Agent\AgentPublisher`: it locks the agent (`PESSIMISTIC_WRITE`) in a transaction, validates the candidate with `Agent\AgentConfigurationValidator`, stores the result as version `max(versionNumber) + 1` over the published versions (previews do not count), sets `currentVersion` and answers 201 with the version. `publishedBy` is the user identifier of the token. The partial unique index on `(agent_id, version_number)` is the backstop against two concurrent publishes; a violation answers 409.

The validator resolves and freezes the candidate; every violation answers 422 with `violations[].propertyPath` `candidate/<field>` (in lists `candidate/mcpTools/<index>/<key>`):

- `model` is required and must resolve to an entry of the model catalogue (`Provider\ProviderModelResolver::resolve()` with the capability `completion`, see [Model references](provider-connections.md#model-catalogue)): missing, unknown (also a model name), ambiguous, unavailable, of an inactive connection or of a connection that is not `ollama` or `anthropic`, or known to lack `completion` answers 422 at `candidate/model`; the version stores the entry's full UUID. The entry's connection and name are then checked live (`Provider\ModelAvailabilityCheck`): a model the connection does not offer, or one that cannot be verified because the provider is unreachable, answers 422 at `candidate/model` with a text that never contains a key. There is no default model; a candidate with the removed key `connection` already fails the structure check (422 at `candidate/connection`).
- `collections` must exist and are stored as full UUIDs.
- every `mcpTools[].connection` must be an active `mcp` connection (`Mcp\McpConnectionResolver`) and is stored as full UUID; `name` must be a catalogue row (`Refs\McpTool`) of that connection, and a tool name may occur only once over all entries (the rule of `Mcp\McpToolFactory`, because the model cannot tell two tools of the same name apart).
- with `mcpTools`, the model must be able to take tool calls (`Provider\ToolModelCheck`, see [Model catalogue](provider-connections.md#model-catalogue)) and, when the connection has an [allow-list](provider-connections.md#allow-list-of-tool-models) `tool_models`, be on it: a model the catalogue knows to lack `tools` (or `completion`) answers 422 at `candidate/model`, for example `Model "qwen2.5-coder:1.5b" of connection "ollama-local" does not support tool calls (capabilities: completion, insert); choose a model with the tools capability or remove mcpTools. If the model was re-pulled, refresh it with neuron:provider-models:sync <id>.` The check runs only after the model resolved and passed the live check. A model without a catalogue row, with unknown capabilities or with a stale row passes, because the catalogue is a snapshot that only scans fill; a model that reports `tools` passes regardless of how well it uses them.
- `responseSchema` and `startSchema` must be valid JSON schemas (draft 2020-12 when they declare no `$schema`), `startSchema` with `type: object`.
- `defaultLanguage` must be in `languages`; `instructions` must have an entry for `defaultLanguage` and no key outside `languages`.
- the value ranges of the candidate schema (`modelOptions.temperature` 0..2, the integer fields at least 1).
- `modelOptions` must fit the model (`Provider\ModelOptionsSchema`, see [Model options](#model-options)), checked after the model resolved and passed the live check: an option the provider or the model does not take, or a value outside the model's limits, answers 422 at `candidate/modelOptions/<key>`, for example `Model "claude-opus-5-5" of connection "anthropic" does not take the option "temperature" (it takes: maxTokens, effort, thinkingDisplay).` The catalogue row is the resolved entry; with a stale one (or one without a description) only the provider type and the sampling rule table apply.
- `rules` and `templates` as described in [Publish checks of rules and templates](agent-rules-and-gates.md#publish-checks-of-rules-and-templates); all their violations are reported together in the same 422.
- answer gates: with `injectionGuard` on the slot `injectionRefusal`, with `answerabilityCheck` on the slot `unanswerableRefusal` needs a non-empty text for `defaultLanguage` (see [Refusal slots and publish checks](agent-rules-and-gates.md#refusal-slots-and-publish-checks)).

References are checked strictly at publish only. A collection, connection or tool deleted afterwards leaves the version as it is; the agent chat and the turns of an agent conversation report such a stale reference with 422 and its path, the anonymous creation with 503.

## Rollback

`POST /api/agents/{id}/rollback` with `{"version": "<IRI, full or partial UUID>"}` (validated against `src/Entity/Agent/rollback.input.json`, which is also the OpenAPI request body; malformed JSON 400, a schema violation 422) runs `Agent\AgentRollback`: it sets `currentVersion` to the given version and changes no version. A version number is not accepted. The version of another agent and a [preview](#preview-versions) answer 422 with `propertyPath` `version` (a preview was never published, so there is nothing to roll back to), an unknown version 404. Publishing after a rollback creates the next number after the highest existing one, not after the current one. A rollback runs none of the publish checks: it can make a version current again whose model the [tools capability check](#publish) or the [allow-list](provider-connections.md#allow-list-of-tool-models) would reject today.

## Preview versions

A preview is the agent's candidate frozen as a version (`kind` `preview`) without publishing it, so an agent administrator can chat with a change or evaluate it before it reaches users. `Agent\AgentPreviewFactory::previewFor()` creates it: the candidate goes through the same check as a publish (`AgentConfigurationValidator::validateForPublish()`, every violation 422 at `candidate/<field>`, nothing is stored then) and is stored in the same resolved shape, so a preview of an unchanged candidate holds exactly what a publish would freeze. A disabled agent answers 422. The agent's current version is not touched, and an agent without any published version can have previews.

Previews are identified per agent by `candidateHash`, the sha256 of the resolved configuration with the keys of every object sorted (lists keep their order). While the candidate is unchanged, every request reuses the same preview; a changed candidate gets a new one, and the old preview stays until the purge removes it. Concurrency follows the publish: an existing preview is returned without a transaction, otherwise the agent row is locked (`PESSIMISTIC_WRITE`), the lookup is repeated under the lock and the preview is created only when still missing, so publishes and preview creations of one agent are serialized. The partial unique index `uniq_neuron_agent_version_agent_hash` is the backstop; a violation answers 409, and a retry of the request reuses the preview.

Previews are created by three requests, never on their own:

- `POST /api/agents/{id}/chat` with `"target": "candidate"` (`neuronai:agent:chat_candidate`, see [Agent chat](#agent-chat));
- `POST /api/eval_runs/start` and `POST /api/eval_questions/{id}/execute` with `"agent": "<IRI, UUID or slug>", "candidate": true` (`neuronai:eval:write`, see [Batch runs](evaluation.md#batch-runs) and [Single execution](evaluation.md#single-execution)).

Guards, because a preview is a test object and not a release:

- A preview never becomes the current version: `Agent::setCurrentVersion()` throws for one, so neither publish nor rollback can point an agent to it, and conversations created with `agent` and the anonymous release keep using the current published version.
- Rollback (`POST /api/agents/{id}/rollback`) and conversation replay (`targetVersion`) refuse a preview with 422; a replay compares against a version that can actually serve chats.
- `GET /api/agent_versions` lists published versions only, because clients that list versions (the admin UI, rollback pickers) expect publishes and would otherwise see a number 0 for every tested candidate (`Doctrine\PublishedVersionExtension`). `?kind=preview` lists the previews, `?kind=published` the published versions explicitly. `GET /api/agent_versions/{id}` reads a preview like any version, with its `kind`.
- The [provider connection delete guard](provider-connections.md) counts previews like published versions, because they hold a resolved model reference, and names them as `agent preview of "<slug>"` instead of a version number.
- An evaluation run or single execution may run on a preview of an enabled agent, although the preview is not the current version; the current-version rule applies to published versions only. In a [run comparison](evaluation.md#run-comparison) such a run is named by `versionLabel` (`preview <first 8 hex digits of the hash>`) and `versionKind`.

**Purge.** Previews are throwaway: `Agent\Preview\AgentPreviewPurger` deletes every preview whose creation (`publishedAt`) lies more than the retention back, together with what references it: its evaluation runs (with their results, AI evaluations, suggestions and human ratings, by database cascade) and its conversations (the evaluation conversations of those runs and of single executions, with messages, stream events and feedback), then the version itself. What is worth keeping is tested again on the published version. A preview is skipped, counted per reason and taken by a later run, when it is the target of a conversation replay (only possible for rows written outside the API, the foreign key is `RESTRICT`), when one of its evaluation runs is `pending` or `running`, or when a turn of one of its conversations holds the turn lock. Each preview is deleted in its own transaction that locks the version row and checks the skip rules again, so a run or conversation created on the preview at the same moment is either seen or fails on its foreign key; a failure rolls back that preview only and ends the run. A second run directly after the first finds nothing to do.

- **Retention.** The bundle reads it through the port `Agent\Preview\AgentPreviewRetentionInterface` (`retentionDays(): int`) once per run, so a changed value applies to the next run without a deployment. 0 keeps previews forever. Without an alias to an implementation every run only logs a warning and deletes nothing. A host application typically reads it from a runtime setting (for example `retention_days`, integer, minimum 0).
- **Schedule.** The purge runs on the schedule `neuron` next to the purge of anonymous conversations (see [Retention and purge](anonymous-and-public-access.md#retention-and-purge)): a `PurgeAgentPreviewsMessage` every `agent_previews.purge_interval` (default `1 day`), handled by `PurgeAgentPreviewsHandler`. The worker that consumes `scheduler_neuron` runs it in place. The message routing of the application applies only to a message dispatched on the bus explicitly (`--async` below); route it like the anonymous purge.
- **Command.** `bin/console neuron:agent:previews:purge` runs the purge once and prints the report (`candidates N, deleted N (eval runs N, conversations N), skipped N` with the reasons); `--dry-run` applies the same selection and skip rules and reports what would be deleted without changing anything, and `--async` dispatches the message on the bus instead (not combinable with `--dry-run`).
- **Audit.** Creating a preview writes no audit entry, because versions are not audited (the agent row does not change). The purge runs under the system actor `system:neuron:purge`, shared with the anonymous purge, which is the actor of every conversation it deletes; evaluation runs and the version itself are deleted without an audit entry, as runs and versions are not audited.

Limitations: a start of an evaluation run on `candidate: true` creates (or reuses) the preview before the other checks of the start, so a start refused afterwards, for example because no question is active, leaves the preview behind; the next start of the unchanged candidate reuses it, otherwise the purge removes it. Previews are not shown in the agent's own record; list them with `GET /api/agent_versions?agent=<agent IRI>&kind=preview`.

## Agent chat

`POST /api/agents/{id}/chat` (`agent_chat`, `neuronai:agent:chat`, routed to the `stream` pool like `/chat`) runs one stateless turn on the agent's current version; nothing is stored. The body is validated against `src/Entity/Agent/chat.input.json` (also the OpenAPI request body): `messages` (required, `{role, content}` with role `user` or `assistant`, the last one a non-empty user message), `variables` (values of the `{{name}}` placeholders, checked against the version's `startSchema`), `language` (one of the version's `languages`, default `defaultLanguage`) and `maxToolCalls` (may only lower the resolved bound). Everything else comes from the version through `Agent\VersionTurnMapper`: instructions of the effective language with `{{date}}`, `{{language}}`, `{{agentName}}` and the variables filled in, provider, model, collections, retrieval depth and hybrid search, the tool subset of `mcpTools` with its terminal flags, response schema, sampling (`temperature`, `maxTokens`; wired, not verified against live providers) and the tool-call bound. `Chat\AgentChat` keeps only what needs the request (the `candidate` permission and the preview created by the token's user) and runs the turn on `Chat\AgentRunner` (see [Running an agent without a request](#running-an-agent-without-a-request)), which maps the version, evaluates the pre-answer rules and calls `Chat\ChatService::chatConfigured()`.

**Chat with the candidate.** The optional `target` selects the configuration: `published` (the default) is the current version, `candidate` a [preview](#preview-versions) of the agent's current candidate, so a change can be tried before it is published. `target: candidate` needs `neuronai:agent:chat_candidate` on top of the operation's `neuronai:agent:chat` (403 `Chatting with the candidate of an agent (target "candidate") requires the permission neuronai:agent:chat_candidate.`), because it tests an unpublished configuration, stores a version row and runs the live model check of a publish, which is agent-admin work like the agent writes. The candidate is validated like a publish (422 at `candidate/<field>`, nothing stored), an unchanged candidate reuses its preview, and a concurrent creation answers 409. The agent needs no published version for it; a disabled agent answers 422 for both targets. Everything else works as on the published version: the same body and refused keys, the preview's rules, gates and templates apply, and nothing is stored apart from the preview itself. The response names the preview in `agentVersion` and has `agentVersionKind` `preview` (`published` otherwise).

Errors, all before a provider is contacted: a body key that the version fixes (`instructions`, `connection`, `model`, `collections`, `mcpConnections`, `retrievalDepth`, `hybrid`, `hybridWeight`, `contextMaxChunks`, `contextMaxChars`, `contextExpansionMaxChars`, `contextInstructions`, `responseSchema`, `terminalTools`, `maxUserTurns`, `rules`, `templates`, `injectionGuard`, `answerabilityCheck`, `answerabilityVotes`, `followUps`) answers 422 `"<key>" is fixed by the agent version and cannot be set on this action.`; malformed JSON 400, a schema violation 422; `Agent "<slug>" is disabled.` and `Agent "<slug>" has no published version.` 422; an unsupported language 422 at `language`, an invalid, undeclared, reserved or missing variable 422 at `variables/<name>`; a reference of the version that no longer resolves 422 with the detail `Agent version <n> of "<slug>" (<iri>): <path>: <reason>` (`configuration/collections/<i>`, `configuration/mcpTools/<i>/connection`, `configuration/mcpTools/<i>/name`, `configuration/model`). The response (`Chat\AgentChatResult`) has the fields of the `/chat` result (`answer`, `provider`, `model`, `mcpConnections`, `sources`, `usage`, `structured`, `schemaErrors`, `forced`, `limitReached`, `terminalTool`) plus `agentVersion` (IRI of the version that answered), `agentVersionKind` (`published`, or `preview` for `target: candidate`), `language` (the effective tag), `rule` (see below), `gate` (see below), `followUps` (see below) and `frame` (`{prefix, suffix}` of the version's `frame` template for a text answer, including a forced and a fallback answer; null without the template and for schema, terminal-tool and rule answers; `answer` stays unframed, see [Frame](agent-rules-and-gates.md#frame)). The version's limit texts and forced-close fallback apply as in a turn (see [Output templates](agent-rules-and-gates.md#output-templates)): a failed or empty forced close with a `forcedCloseFallback` template answers 200 with the fallback as `answer` and `forced` true. There is no `ask` action.

Before retrieval and the provider call, the version's [pre-answer rules](agent-rules-and-gates.md#pre-answer-rules-and-templates) are evaluated on the `content` of the last `user` message in the effective language. When a rule answers or refuses, the call still answers 200, without retrieval or provider call: `answer` is the rendered template text, `provider`, `model` and `mcpConnections` are the version's, `sources` is `[]`, `usage`, `structured`, `schemaErrors` and `terminalTool` are null, `forced` and `limitReached` false, `frame` null, and `rule` is `{index, name, match, outcome, template}` of the deciding rule. When no rule decided, `rule` is null (or absent; clients treat both alike). Nothing is stored either way.

When no rule decided, the version's [answer gates](agent-rules-and-gates.md#answer-gates) run; `agent_chat` and the `Chat\AgentRunner` with its default options are the only callers of `ChatService::chatConfigured()` that enable them (the judge does not). When the prompt-injection guard refuses, the call answers 200 without retrieval or answer call: `answer` is the version's `injectionRefusal` text (effective language, else the default language), `gate` is `{gate, kind, template}` (`{"gate": "injection", "kind": "injection_refusal", "template": "injectionRefusal"}`), `sources` is `[]`, `frame`, `rule`, `structured`, `schemaErrors` and `terminalTool` are null, `forced` and `limitReached` false, and `provider`, `model` and `mcpConnections` are the version's. Otherwise `gate` is null. The gate's reason is never returned. Whenever a gate ran (refused, passed or failed open), `usage` includes its tokens in `input_tokens` and `output_tokens` and lists them under `usage.gates.<gate>` as `{input_tokens, output_tokens}`. With `followUps` on, a complete text answer carries the suggestions as `followUps` (see [Follow-up suggestions](agent-rules-and-gates.md#follow-up-suggestions)), `[]` when the follow-up call failed or produced nothing; `followUps` is null when the version has it off and when the gate did not run (a rule, a gate refusal, a schema, terminal-tool, fallback or empty answer).

**Source freshness.** Each entry of `sources` in the agent chat result carries `checkedAt` (an import last found the source) and `changedAt` (its content last changed), both ISO 8601, so a client can show "checked 3 days ago, changed on …". The dates come from the application's `Retrieval\SourceFreshnessInterface` alias (`freshness(list<documentId>)`), asked when the answer is returned rather than stored with the chunk, because an unchanged source is not re-embedded and a stored date would go stale. Without an alias, for a chunk without a document or for an unknown document, both are null. A typical implementation reads the check and change times of the host's document rows.

## Running an agent without a request

`Chat\AgentRunner` (private, service id = class name; inject it by type) runs one stateless turn on an agent version without HTTP request, security token or user, for a queue worker, a console command or another service. It is the turn of `agent_chat` and returns the same `Chat\AgentChatResult`: the disabled and published checks, the mapping by `Agent\VersionTurnMapper`, the pre-answer rules on the last user message, the turn on `ChatService::chatConfigured()` with the version's answer gates, and the source freshness. `Chat\AgentChat` (and with it the [OpenAI-compatible chat API](openai-compatible-api.md)) and the [judge](evaluation.md#the-judge) run on it, so the HTTP action and headless callers cannot drift apart. Nothing is stored.

The entries, each one step further down:

- `run(Agent $agent, array $messages, AgentRunOptions $options = new AgentRunOptions()): AgentChatResult` runs the current published version; a disabled agent answers 422 `Agent "<slug>" is disabled.`, an agent without a current version 422 `Agent "<slug>" has no published version.`, as in the agent chat.
- `runVersion(AgentVersion $version, array $messages, AgentRunOptions $options = …)` runs any version, published or preview, without checking the agent's `enabled` flag; `assertEnabled(Agent)` and `publishedVersion(Agent)` are public for callers that pick the version themselves.
- `runConfigured(TurnConfiguration $configuration, array $messages, AgentRunOptions $options = …)` runs an already mapped configuration and ignores `variables`, `language` and `maxToolCalls` of the options. It needs no database beyond what the configuration references, which is how kernel-free tests build a run (see [Test seams](test-seams.md)).
- `execute(AgentVersion …)` and `executeConfigured(TurnConfiguration …)` run the same turn but return the raw `Chat\AgentRunResult`: `configuration` (the configuration the turn used; under a [tool argument guard](#tool-argument-guard) the guarded copy) and either `rule` (the `RuleOutcome` of a deciding pre-answer rule, no provider called, `chat` null) or `chat` (the array of `chatConfigured()` with the snake-case keys of `ChatService::chat()`, `rule` null). They touch neither the IRI converter nor the freshness port, for callers that evaluate the answer themselves; the judge uses `execute()`.

`$messages` is a list of `['role' => 'user'|'assistant', 'content' => string]` whose last entry is a user message, as in the agent chat body. `Chat\AgentRunOptions` is a readonly value object; its defaults are those of `agent_chat` without `variables`, `language` and `maxToolCalls`:

| Option | Default | Meaning |
|---|---|---|
| `variables` | `[]` | values of the `{{name}}` placeholders, validated against the version's `startSchema` |
| `language` | null | the effective language; null is the version's `defaultLanguage` |
| `maxToolCalls` | null | request bound; may only lower the resolved tool-call bound |
| `rules` | true | evaluate the version's pre-answer rules on the last user message |
| `gates` | true | run the version's answer gates |
| `toolGuard` | null | a `Chat\ToolArgumentGuard` that checks the mapped argument, and optionally further arguments, of every tool call of the run and may hand the inputs to a rewriter (see [Tool argument guard](#tool-argument-guard)); null runs the tools unchanged |
| `systemBlock` | null | an additional system block of this run, sent verbatim (see [Per-run system block](#per-run-system-block)); null or a string that is empty after `trim()` sends none |

```php
use Dmstr\NeuronAiBundle\Chat\AgentRunOptions;

// $runner: the injected Chat\AgentRunner, e.g. in a message handler
$result = $runner->run($agent, [['role' => 'user', 'content' => 'Summarise the open issues.']], new AgentRunOptions(
    variables: ['team' => 'backend'],
    language: 'en',
    maxToolCalls: 5,
));
$answer = $result->answer;
```

Errors are the exceptions of the agent chat, also for headless callers, which map them themselves: `UnprocessableEntityHttpException` for a disabled or unpublished agent and for invalid variables or an unsupported language (at `runConfigured()` for an invalid message list or a collection deleted since the mapping), `Agent\StaleReferenceException` for a reference of the version that no longer resolves, and a provider failure unchanged. They stay HTTP exceptions because `agent_chat` passes them through as its responses; the messages are those listed under [Agent chat](#agent-chat).

What stays in `Chat\AgentChat` is what needs the request: the permission of `target: candidate` and the creation of the preview by the token's user. A headless caller that wants to try a candidate passes a preview version it obtained itself to `runVersion()`. MCP tools of a `forward_jwt` connection read the JWT from the security token while the tools are built; a run without one (a worker, a command) gets only the tools whose catalogue annotation `readOnlyHint` is `true`, run with the scan service account (see [Configuration schema](mcp.md#configuration-schema)).

## Per-run system block

`AgentRunOptions::$systemBlock` gives one run an additional system block next to the version's instructions, for a caller that passes structured context of the run (an event, a record, the state of a process) without changing the version and without putting it into a message. The text reaches the answer call verbatim, not trimmed, as a `TextContent` block of its own in the system prompt, never joined into the instructions block. The system prompt of such a run is, in this order: the blocks of the same run without the option, unchanged (the one instructions block of caller instructions, context and schema instruction, or neuron-ai's default instructions when all of them are empty), then the system block, then what the run adds later (toolkit guidelines, the closing instruction of a forced close). Null or a blank string is the run without the option.

```php
use Dmstr\NeuronAiBundle\Chat\AgentRunOptions;

$context = "<run-context>\n".json_encode($event, \JSON_THROW_ON_ERROR)."\n</run-context>";
$result = $runner->runVersion($version, $messages, new AgentRunOptions(toolGuard: $guard, systemBlock: $context));
```

The block reaches only the answer call: a pre-answer rule that answers or refuses calls no provider, and the answer gates (prompt-injection guard, answerability check, follow-up questions) send their own system prompt with the user content only. `TurnResult::$instructions` stays the instructions text without the block, and the result of the run has no field for it. The option exists for PHP callers of the runner only: `agent_chat` and the conversation turn and stream reject a `systemBlock` body property with 422 (their input schemas allow no unknown property), the [OpenAI-compatible chat API](openai-compatible-api.md) ignores it as any other unknown key, and the judge never sets it. Since the block is part of the system prompt, it counts as input tokens on every inference of the run.

## Tool argument guard

`Chat\ToolArgumentGuard` is an optional per-run check on the mapped argument, and optionally further arguments, of every tool call, for a tool server whose credentials see more tenants than the caller: a connection with a service account can reach every project the account can, while one run should only touch the projects it was started for. The caller names, per tool, the argument that identifies the tenant or project of a call (optionally further ones, such as a target project), and the values the run may use. With the guard as `AgentRunOptions::$toolGuard`, the runner replaces every tool of the run by a `Chat\GuardedTool` (on a copy of the configuration, `TurnConfiguration::withTools()`), which asks the guard before the wrapped tool runs. `agent_chat`, the OpenAI-compatible API and the judge run without a guard; it is meant for callers of the runner that know the allowed values.

```php
use Dmstr\NeuronAiBundle\Chat\AgentRunOptions;
use Dmstr\NeuronAiBundle\Chat\ToolArgumentGuard;

$guard = new ToolArgumentGuard(
    ['list_issues' => 'project', 'get_issue' => 'project_id'], // tool name => argument name
    ['acme/app', 42],                                           // allowed values
);
$result = $runner->run($agent, $messages, new AgentRunOptions(toolGuard: $guard));
```

The decision is fail-closed:

- A tool without an entry in the map is refused, also a tool that has no such argument at all or two of them; there is no exception list, so every tool the run should be able to call needs an entry.
- An argument the tool's schema does not declare is refused, because the framework drops an undeclared value before the call and the check would not see what the tool sends.
- A missing argument (absent or null) is refused.
- Only an `int` or a `string` is a value; booleans, floats, arrays and objects are refused.
- The value, as a string, must equal an allowed value exactly: no trimming, no case folding, no URL decoding. Which spellings are valid is entirely the allowed set (an allowed `42` matches int 42 and string `"42"`; `acme%2Fapp` or `Acme/App` only when listed). An empty set refuses every call.
- The constructor throws `\InvalidArgumentException` for an empty tool or argument name and for an allowed value that is neither int nor string.
- Optionally, further project arguments per tool, an input rewrite hook and a list of allowed argument names per tool (below) extend the check; all three are off by default.

A refused call never reaches the wrapped tool: an MCP tool neither connects (no handshake) nor sends `tools/call`. Its result is a tool error (`ToolOutput::error()`) with the reason, for example `Tool "list_issues" is refused: the value of the argument "project" is not allowed in this run.`, never a thrown exception; the reason does not echo the allowed values. The run goes on, so the model can answer without the data, and refused calls count against the tool-call bound like any other call; a refused call of a terminal tool does not end the turn. Every tool of the run is wrapped, MCP or not. A tool name the model invents that is not offered at all never becomes a tool of the run: the provider layer of neuron-ai rejects the response, and the turn fails with a `ProviderException` before any tool runs.

**Cast values.** The check runs on the inputs as the tool has bound them, that is after the cast by its declared property types: a `string` property turns int 42 into `"42"`, an `integer` property turns `"42"` into 42. With `42` allowed, a float `42.0` on a `string` property passes (it becomes `"42"`), and so does `"42"` on an `integer` property, because that is what the tool would send; a float `42.5` stays refused. The guard compares what the tool sends, not what the model wrote.

**Additional arguments.** A tool that names a second tenant or project next to the mapped one (a `target_project_id` next to `project_id`, a source and a target) lists those argument names in the optional third constructor argument, tool name => list of argument names. The mapped argument is checked first, exactly as above; then every additional argument of the called tool, fail-closed:

- An additional argument the tool's schema does not declare refuses the call, whether the model sent it or not, because the map then does not match the tool.
- An absent or null additional argument is fine: the call concerns only the mapped tenant.
- Any other value gets exactly the check of the mapped argument, on the cast value: only an `int` or a `string`, and as a string it must equal an allowed value. With `1026` allowed, int 1026 and `"1026"` pass on an `integer` and on a `string` property; a foreign ID, a path like `group/project`, an empty string, an array or `true` are refused. The cast decides as for the mapped argument: an `integer` property turns `"1026 "` and `1026.0` into 1026, a `string` property turns `1026.0` into `"1026"`, and those pass; `"1026 "` on a `string` property is refused.
- The constructor throws `\InvalidArgumentException` for an empty or non-string name, a value that is not a list, an entry for a tool that has no mapped argument, and an additional argument equal to the tool's mapped argument.

```php
$guard = new ToolArgumentGuard(
    ['move_issue' => 'project_id'],
    ['1026'],
    ['move_issue' => ['target_project_id']], // tool name => further project arguments
);
```

**Input rewrite.** The optional fourth constructor argument is a `Chat\ToolInputRewriter`, a hook with one method, `rewrite(string $tool, array $inputs): array`: it gets the tool name and the bound (cast) inputs of a call the guard allowed and returns the inputs the tool shall run with. What a rewrite means is up to the host; the bundle only enforces its invariants. `Chat\GuardedTool` applies it in this order:

1. The guard decides first. A refused call stays refused and never reaches the rewriter.
2. A call whose input the wrapped tool rejected while binding (a missing required argument, a value its property type cannot take) never reaches the rewriter either: its result is the tool's own input error, so a rewrite can never turn an invalid call into a valid one.
3. The rewriter refuses a call by throwing `Chat\ToolInputRefused`; its message is the tool error the model gets. Any other exception refuses the call too, with the generic reason `Tool "<name>" is refused: its input could not be checked.`, never the exception's message.
4. The result is validated, and a violation refuses the call: the key set must be identical (no key added, none removed); the value of every guarded argument (the mapped one and every additional one of that tool) must be strictly unchanged, also its type (`1026` does not become `"1026"`); every other value keeps its type: a string stays a string, a list stays a list of the same length whose elements keep their types (recursively), a map keeps its keys, nothing else changes type.
5. Only a result that differs from the bound inputs is bound again on the wrapped tool, on the clone of this one call; then the tool's input state and the guard are checked again before the tool runs. A wrapped tool that is not a neuron-ai `Tool` (whose input state cannot be read) is refused when its input would change, with `Tool "<name>" is refused: its input cannot be rewritten.`

```php
use Dmstr\NeuronAiBundle\Chat\ToolInputRefused;
use Dmstr\NeuronAiBundle\Chat\ToolInputRewriter;

final class TitleRewriter implements ToolInputRewriter
{
    public function rewrite(string $tool, array $inputs): array
    {
        if (!\is_string($inputs['title'] ?? null)) {
            return $inputs;
        }
        if (str_starts_with($inputs['title'], '/')) {
            throw new ToolInputRefused('The title must not start with a slash.');
        }

        return array_replace($inputs, ['title' => strip_tags($inputs['title'])]);
    }
}

$guard = new ToolArgumentGuard($arguments, $allowed, $additionalArguments, new TitleRewriter());
```

The refusal reasons of the rewrite step are `Tool "<name>" is refused: the rewritten input adds or removes arguments.`, `Tool "<name>" is refused: the rewritten input changes the argument "<argument>".` and `Tool "<name>" is refused: the rewritten input changes the type of the argument "<argument>".`, next to the two generic ones above. Like every refusal of the guard, they are silent for the host: nothing is thrown or logged, the run goes on, and the refusal is visible only to the model, as the tool error of that call. Without additional arguments and without a rewriter the guard behaves as in 0.6.0.

**Allowed argument names.** The optional fifth constructor argument (exposed as `$allowedArguments`) is a map tool name => the complete list of argument names a call of that tool may carry, for a caller that offers a tool (typically one that writes) only with certain arguments. The bundle knows nothing about what the names mean; it only compares them:

- A call of a tool with a list is refused when any key of its inputs is not on the list: every key as the model sent it (what `getInputs()` of the bound tool yields), also a key the tool's schema does not declare. The check is by name only, so a key whose value is `null`, `false`, `[]` or `0` counts as sent and is refused when unlisted, although the framework or the MCP client would drop some of these values before the call. A numeric JSON key (`{"0": 1}`, an int key in PHP) is compared as its string and refused unless `"0"` is listed. Names are compared exactly, no case folding.
- The names are checked right after the tool's entry in the map and before its project arguments, so a call refused by name never reaches the rewriter, and a call with an unlisted name is refused even when its input is also invalid for the tool. The rewriter cannot add a name either: its result must keep the key set, and a re-bound result is checked by the guard again, names included.
- The refusal names the argument only when the name consists of the characters `A-Z`, `a-z`, `0-9`, `_`, `.` and `-` and is at most 64 characters long: `Tool "<name>" is refused: the argument "<argument>" is not accepted in this run.` Any other name (a newline, a control character, `@`, `/`, a quote, a longer or an empty name) gets `Tool "<name>" is refused: one of its arguments is not accepted in this run.`, because the name is written by the model and goes back to it verbatim. The value is never part of the message.
- The project argument and the additional project arguments are checked exactly as before: a null or absent mapped argument is refused as missing, a null or absent additional argument passes. On the list, a null additional argument is a listed name and passes.
- The constructor throws `\InvalidArgumentException` for a list of a tool that has no mapped argument, a list without the tool's mapped argument or one of its additional arguments, an empty or non-string name, and a value that is not a list of names.
- A tool without a list carries any names, exactly as without this argument.

```php
$guard = new ToolArgumentGuard(
    ['create_note' => 'project_id', 'move_issue' => 'project_id', 'get_issue' => 'project_id'],
    ['1026'],
    ['move_issue' => ['target_project_id']],
    null,
    [
        'create_note' => ['project_id', 'title', 'labels'],             // tool name => every name a call may carry
        'move_issue' => ['project_id', 'target_project_id', 'iid'],
    ],                                                                     // get_issue: no list, any names
);
```

**Not an access layer for connections or collections.** The guard is unrelated to [restricted connections](mcp.md#configuration-schema) (`Mcp\McpConnectionRestriction`, permission `neuronai:mcp_connection:use_restricted`) and to retrieval scopes (`Agent\RetrievalScope`, the [scope](mcp.md#scope) of the RAG tools with `Mcp\Server\CollectionScopeResolver`): it neither decides which connections or collections a version may use nor changes them, it only checks the guarded arguments of the calls of one run (with a rewriter, it may also have the inputs of a call rewritten). The other arguments of a call and the tool's result remain the server's business.

## Limit defaults

`Agent\LimitResolver::resolve(?int $version, ?int $settingsDefault, ?int $bundleDefault, ?int $request): ?int` is a pure function for the limits of an agent conversation (`maxToolCalls`, `maxUserTurns`): the base is the first non-null of version, application default and bundle default; a request may lower the base but never raise it (`min(base, request)`); without a base the request applies, and with all four null the limit is null (unbounded). The application default comes from `Agent\AgentLimitDefaultsInterface` (`maxToolCalls(): ?int`, `maxUserTurns(): ?int`), which the host application implements (for example from runtime settings) and aliases; the bundle treats a missing alias as "no application default". The bundle default for `maxToolCalls` is `turn.max_tool_calls_default`; there is none for `maxUserTurns`. The resolver applies to conversations created with an agent: `maxUserTurns` once at creation (the result is stored on the conversation), `maxToolCalls` at each turn. Conversations without an agent do not use it: their request values apply as given, and the settings defaults are ignored.

## Where the version fields act

Every field of a version has a runtime effect. `Agent\VersionTurnMapper` maps a version for the [agent chat](#agent-chat) and for every turn of an agent conversation (see [Turns of an agent conversation](conversations.md#turns-of-an-agent-conversation)):

- `instructions`, `languages`, `defaultLanguage` — the system prompt of the effective language, with the placeholders filled (see [Placeholders and variables](conversations.md#placeholders-and-variables)); the language of a conversation is validated at creation.
- `startSchema` — validates the caller's `variables` (at the creation of a conversation and at every agent chat).
- `model`, `collections`, `retrievalDepth`, `responseSchema` — the turn's provider call (the version's catalogue entry and its provider connection, both resolved from the database on every turn, without a live model check and without the entry's `available` flag; the call uses the entry's name), retrieval and structured answer.
- `hybrid`, `hybridWeight` — whether the turn's retrieval fuses keyword and vector search, and with which weight (see [Hybrid search](knowledge-base.md#hybrid-search)); the evaluation measurement of the version uses the same setting.
- `contextMaxChunks`, `contextMaxChars`, `contextExpansionMaxChars`, `contextInstructions` — the cap and the neighbour expansion of the context sent and the instruction text in front of it, on the synchronous and the streamed turn and `agent_chat` alike (see [Context shaping](knowledge-base.md#context-shaping)); the evaluation measurement ignores them, its pool is uncapped and unexpanded.
- `mcpTools` with `terminal` — the tool subset offered to the turn and its terminal tools.
- `modelOptions` — applied to every provider call of a turn on the version (see [Model options](#model-options)); wired, not verified against live providers. A missing option leaves the provider's default (Anthropic `max_tokens`: the connection's `max_tokens`, default 8192; Ollama `num_ctx`: the model's Modelfile value, else the server default). The answer gates and the judge call the provider with its defaults.
- `maxToolCalls` and the application default `max_tool_calls` — the bound of each turn; the request may only lower it.
- `maxUserTurns` and the application default `max_user_turns` — resolved once at the creation of a conversation; the agent chat has no user-turn limit.
- `rules`, `templates` — the pre-answer gate of every turn and of the agent chat, with the template texts of its answers and refusals (see [Pre-answer rules and templates](agent-rules-and-gates.md#pre-answer-rules-and-templates)); the reserved slots of `templates` frame the final answer, replace the limit texts and answer a failed or empty forced close (see [Output templates](agent-rules-and-gates.md#output-templates)), and `injectionRefusal` and `unanswerableRefusal` are the refusal texts of the answer gates.
- `injectionGuard` — the prompt-injection guard of every turn and of the agent chat, before retrieval (see [Answer gates](agent-rules-and-gates.md#answer-gates)).
- `answerabilityCheck`, `answerabilityVotes` — the answerability check of every turn and of the agent chat of a version with collections, after retrieval and before the answer (see [Answerability](agent-rules-and-gates.md#answerability)).
- `followUps` — the follow-up suggestions after a complete text answer of every turn and of the agent chat (see [Follow-up suggestions](agent-rules-and-gates.md#follow-up-suggestions)). The judge never runs any of the three gates, and neither does the retrieval measurement of an evaluation run.

`enabled` (a field of the agent, not of the version) gates the creation of agent conversations and the agent chat with 422, and the anonymous creation with a released agent with 503; running conversations are not affected.

## Agent application wiring

- Firewall: `agents|agent_versions` in the pattern of the protected api firewall, with `access_control` requiring `IS_AUTHENTICATED_FULLY`; without it the routes are not behind a login.
- Access control: `{ path: ^/api, roles: IS_AUTHENTICATED_FULLY }`; the operations check their `neuronai:agent:*` permissions themselves.
- Permission map: the `neuronai:agent:*` and `neuronai:mcp_connection:use_restricted` entries of `za7_core.permissions`.
- Optional: an alias of `Dmstr\NeuronAiBundle\Agent\AgentLimitDefaultsInterface` to the app's limit defaults.
- Optional: an alias of `Dmstr\NeuronAiBundle\Agent\Preview\AgentPreviewRetentionInterface` to the host's preview retention; without it previews are never purged. The scheduled purge also needs a worker consuming `scheduler_neuron`, as for anonymous conversations; for `neuron:agent:previews:purge --async` the host routes `Agent\Preview\PurgeAgentPreviewsMessage` to a transport that worker consumes (see [Preview versions](#preview-versions)).
- Optional: an alias of `Dmstr\NeuronAiBundle\Retrieval\NeighbourSourceInterface` to the app's neighbour lookup; without it the neighbour expansion is a no-op (see [Neighbour expansion](knowledge-base.md#neighbour-expansion)).

## Agent limitations

- **A pinned version is final.** An agent conversation never moves to a newer version; to use a newly published version a client starts a new conversation. Its `variables` and `language` cannot be changed after the creation either.
- **Model options are not verified live.** `modelOptions` reach the provider request (proven against request bodies), not verified against live Anthropic or Ollama runs. Thinking on Anthropic (`thinkingDisplay`) combined with a forced tool choice (the tool-call bound, terminal tools) is untested; Anthropic rejects forced tool use with thinking on some models.
- **Sampling rule table.** Whether a Claude model takes sampling comes from `Provider\AnthropicSamplingSupport`, because the Models API does not report it; a new model line needs an entry there.
- **`{{date}}` follows the clock.** The date is evaluated per turn in UTC, not fixed at the creation of the conversation.
- **Candidate replaced as a whole.** `PATCH` replaces the JSON column `candidate`; the stored candidate holds only the keys a client sent, and missing keys count as their defaults at publish.
- **No delete.** Neither agents nor published versions can be deleted; deleting an agent needs a decision about conversations that point to its versions. Previews are deleted only by the [purge](#preview-versions), not through the API.
- **The frame is not streamed.** The `token` deltas carry the unframed answer; a client that renders only them never shows the frame (see [Frame in the stream](conversations.md#frame-in-the-stream)).
- **A fallback answer is not replayed.** A turn answered by the forced-close fallback is left out of the history of later turns, so the model does not see that it gave no answer of its own.
- **The forcing instructions stay English.** The closing instructions the modes `tool_choice` and `fallback` append to the system prompt (`ForcedClose::INSTRUCTION`, `ForcedClose::TURN_LIMIT_INSTRUCTION`) are not templated.
- **Rules see the user input only.** A rule cannot look at the history or at the retrieved context, and keywords use simple case folding (`ß` and `SS` stay different). A regular expression is bounded by the runtime's PCRE limits, not by a timeout.
- **Stale references.** A version keeps the references it was published with; nothing re-checks them until a turn uses them. Then the turn (or the agent chat) answers 422 with the path of the reference, and the conversation stays unusable until the referenced object exists again: its version cannot be replaced.

See also: [agent-rules-and-gates.md](agent-rules-and-gates.md), [openai-compatible-api.md](openai-compatible-api.md), [conversations.md](conversations.md), [evaluation.md](evaluation.md)
