<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# OpenAI-compatible chat API

[Documentation index](README.md) · [Package README](../README.md)

`GET /api/v1/models` and `POST /api/v1/chat/completions` (`Controller\OpenAiChatController`, plain Symfony routes, not in the OpenAPI document) make the published agents reachable for any OpenAI client: base URL `https://<host>/api/v1`, the agent slug as model, the usual bearer token. The answers follow the OpenAI chat completions format with a few extensions (below), so an OpenAI client needs only base URL, model and token.

| Route | Permission | What it does |
|---|---|---|
| `GET /api/v1/models` | `neuronai:agent:chat` | One entry per enabled agent with a published version: `id` (slug), `object` `model`, `created` (publish time of the current version), `owned_by` (the bundle option `dmstr_neuron_ai.openai_compatible.owned_by`, default `dmstr`), `name` |
| `POST /api/v1/chat/completions` | `neuronai:agent:chat` | One stateless turn on the current version of the agent named by `model` (slug or id), the same turn as `POST /api/agents/{id}/chat` (`Chat\AgentChat`) |

```bash
curl https://<host>/api/v1/chat/completions \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"model": "handbook", "messages": [{"role": "user", "content": "When must the spindle be serviced?"}]}'
```

**Request.** `messages` with the roles `user` and `assistant` (content as a string or a list of `text` parts) are the history and the question; `system` and `developer` messages are skipped, the version brings its own instructions. Sampling and length parameters (`temperature`, `max_tokens`, …) are ignored, the version fixes them. `tools`, `functions`, `tool_choice`, `function_call`, `n` > 1, `logprobs`, audio and `tool` messages answer 400. A `response_format` must match the version: `text` for a version without `responseSchema`, `json_object` or a `json_schema` with exactly the version's schema for one with it.

**Response.** `choices[0].message.content` is the answer with the version's `frame` applied; a schema answer is the JSON as a string, and one that did not validate has `content` null and a `refusal`. `usage` is in OpenAI form (`prompt_tokens`, `completion_tokens`, `total_tokens`, `prompt_tokens_details.cached_tokens`). On top of the OpenAI format:

- `sources`: only the sources the answer cites as `[n]` or `[n, m]`, one entry per page in the order of the first citation, the markers of the content renumbered to that order (`Chat\CitedSources`; in a schema answer only its string values, so numbers in JSON arrays stay as they are); each with `url`, `title`, `locators` (`link` with text fragment, `quote`, `page`), `synthetic` (no web address, e.g. an upload) and `last_verified_at`, `last_changed_at` (the `checkedAt` and `changedAt` of [Agent chat](agents.md#agent-chat));
- `follow_up_questions`: the version's `followUps`, or the `followUps` list of a schema answer;
- `agent_version`: IRI of the version that answered.

`finish_reason` is always `stop`: an answer forced at the tool-call bound (`forced`) is complete, a schema refusal stops normally, and a turn cut at the token bound fails with `server_error` instead of answering.

**Streaming.** `stream: true` sends the finished answer as `chat.completion.chunk` events: the content, a closing chunk with `finish_reason`, `usage`, `sources` and `follow_up_questions`, then `data: [DONE]`. The turn itself is not streamed token by token, so the first byte comes when the answer is complete.

**Errors** are OpenAI error objects `{"error": {"message", "type", "param", "code"}}`: 400 for an invalid or unsupported request (`code` `unsupported_parameter` or `response_format_mismatch`), 404 `model_not_found` for an unknown, disabled or unpublished agent (none of them is listed in `/v1/models`), 403 without the permission, 422 from the turn (stale reference), 500 `server_error` with a generic message when the turn fails (e.g. `maxTokens` reached before an answer; the cause is logged). A missing or invalid token is answered by the firewall before the controller, in its own format (401).

See also: [agents.md](agents.md), [configuration.md](configuration.md), [permissions.md](permissions.md)
