<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Permissions

[Documentation index](README.md) · [Package README](../README.md)

The bundle names no role. Every right it checks is a permission of the form `neuronai:<resource>:<action>` (`Security\Permissions`), registered under the container tag `za7_core.permission` (`config/services/security.php`); the application maps them to roles in `za7_core.permissions` (see below), and a permission without a map entry is granted to nobody. The voter `Security\ConversationVoter` decides only the three owner attributes `neuronai:conversation:read_own`, `neuronai:conversation:delete_own` and `neuronai:conversation:turn_own`: granted when the conversation's `ownerSubject` equals the user identifier of the token, denied otherwise, also without a user, for a `null` subject and for an empty identifier. They are neither registered nor mapped. The linking "owner or holder of the mapped permission" is the expression constants of `Security\ConversationSecurity` (`READ`, `READ_PARENT`, `DELETE`, `TURN`), which API Platform evaluates as the `security` of the operations and the imperative call sites evaluate with `isGranted(new Expression(...), $conversation)`; there is no `turn_any`, so nobody runs a turn in a foreign conversation. The mapped permissions are `neuronai:conversation:read_any`, `neuronai:conversation:delete_any`, `neuronai:conversation:read_payload` and `neuronai:conversation:read_eval` (read access to every evaluation conversation, `origin` `eval`, and every replay conversation, `origin` `replay`; see [Evaluation conversations](evaluation.md#evaluation-conversations)). The principal of a capability token (`Security\AnonymousConversationUser`, identifier `anon:<id>`, no role) owns exactly its anonymous conversation, so the owner rules grant it read, delete and turn there and nothing anywhere else; as it carries no role, none of the mapped permissions can reach it.

All permissions of the bundle (the application maps each of them to roles under `za7_core.permissions`):

| Permission | Checks |
|---|---|
| `neuronai:conversation:list`, `neuronai:conversation:create` | list and create conversations, list messages |
| `neuronai:conversation:read_any`, `neuronai:conversation:delete_any` | read or delete the conversations of every owner |
| `neuronai:conversation:read_payload` | the `providerPayload` of a message |
| `neuronai:conversation:read_eval` | read evaluation and replay conversations of every owner |
| `neuronai:artifact:write` | the artifact write tools of an agent conversation |
| `neuronai:collection:read`, `write`, `lock`, `unlock` | collections: reads; create, change, delete and reindex; lock; unlock |
| `neuronai:agent:read`, `write`, `chat`, `chat_candidate` | agents and versions: reads; create, change, publish and roll back; chat on the published version; chat on the candidate |
| `neuronai:mcp_connection:use_restricted` | name a restricted MCP connection directly |
| `neuronai:eval:read`, `write`, `rate`, `compare` | evaluation: reads; maintain questions, start runs and replays; rate results; compare runs |
| `neuronai:feedback:read`, `neuronai:feedback:submit_reviewer`, `neuronai:feedback:review` | read feedback; submit feedback as `reviewer`; set the review status and note |
| `neuronai:mcp_tool:read`, `write`; `neuronai:provider_model:read`, `write`; `neuronai:knowledge:read` | the catalogues and the knowledge tools |

The map is plain application configuration, one list of roles per permission:

```yaml
# config/services.yaml
parameters:
    za7_core.permissions:
        'neuronai:conversation:read_any': [<role>]
        'neuronai:agent:read': [<role>, <role>]
```

The bundle ships no voter for the mapped permissions: the host application's permission voter reads the map (and may check its keys against the registered permissions, `za7_core.permissions.registered`). Without such a voter the tags are inert and every mapped permission is denied.

`providerPayload` holds the provider's serialization of a record (reasoning signatures, tool call ids, metadata), which the replay needs. It is serialized only on `GET /messages/{id}` and only for holders of `neuronai:conversation:read_payload`; never in lists and never in the turn response.
## Evaluation permissions

| Permission | May |
|---|---|
| `neuronai:eval:read` | read questions, runs, results, evaluations and suggestions (`GET` on all five), but not the run comparison |
| `neuronai:eval:write` | create, edit, delete questions; start and cancel runs; execute a single question; request a judge evaluation; edit suggestions; trigger and cancel [conversation replays](evaluation.md#conversation-replay) |
| `neuronai:eval:rate`, `neuronai:eval:compare`, `neuronai:conversation:read_eval`, `neuronai:feedback:read`, `neuronai:feedback:submit_reviewer` | rate results (`rate`); compare runs (`compare`); read every evaluation and replay conversation and the replay records (`read_eval`); read feedback and give `reviewer` feedback (see [Feedback](evaluation.md#feedback)) |

The permissions are independent: holding `neuronai:eval:write` alone gets 403 on the rate operation. The run comparison is the one read operation that needs more than `neuronai:eval:read`: a caller who may only read can read both runs and every result, but `GET /eval_runs/{id}/compare/{baselineId}` answers 403, as it does for a capability-token holder; the permission check comes before the runs are looked up, so the 403 also stands for unknown runs. Which roles hold which permission is the application's `za7_core.permissions`.
