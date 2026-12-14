<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Permissions

[Documentation index](README.md) · [Package README](../README.md)

Every operation checks a permission with `is_granted()`, never a role. The strings are the constants of `Dmstr\NeuronAiBundle\Security\Permissions` (`Permissions::REGISTERED` lists the 28 registered ones); which roles hold them is decided by the application, so the bundle ships no default.

| Permission | Constant on `Dmstr\NeuronAiBundle\Security\Permissions` | Operations |
|---|---|---|
| `neuronai:conversation:list` | `CONVERSATION_LIST` | `GET /api/conversations`, `GET /api/messages` (own conversations, see [Owner attributes](#owner-attributes)) |
| `neuronai:conversation:create` | `CONVERSATION_CREATE` | `POST /api/conversations` |
| `neuronai:conversation:read_any` | `READ_ANY` | `GET /api/conversations/{id}`, `GET /api/messages/{id}` and `GET /api/conversations/{id}/replay_run` of every owner; every owner's conversations in the lists; the `conversation:admin` fields on `GET /api/conversations` and `GET /api/conversations/{id}` |
| `neuronai:conversation:delete_any` | `DELETE_ANY` | `DELETE /api/conversations/{id}` of every owner |
| `neuronai:conversation:read_payload` | `READ_PAYLOAD` | `providerPayload` on `GET /api/messages/{id}` |
| `neuronai:conversation:read_eval` | `READ_EVAL` | `GET /api/conversations/{id}`, `GET /api/messages/{id}` and `GET /api/conversations/{id}/replay_run` of every evaluation and replay conversation, and these conversations in the lists |
| `neuronai:artifact:write` | `ARTIFACT_WRITE` | the tools `write_file` and `edit_file` in the turns of an own agent conversation (see [Artifact tools](artifacts.md)) |
| `neuronai:collection:read` | `COLLECTION_READ` | `GET /api/admin/collections`, `GET /api/admin/collections/{id}` |
| `neuronai:collection:write` | `COLLECTION_WRITE` | `POST /api/admin/collections`, `PUT`, `PATCH`, `DELETE /api/admin/collections/{id}`, `POST /api/admin/collections/{id}/reindex`, `POST /api/admin/collections/{id}/reindex/cancel` |
| `neuronai:collection:lock` | `COLLECTION_LOCK` | `POST /api/admin/collections/{id}/lock` |
| `neuronai:collection:unlock` | `COLLECTION_UNLOCK` | `POST /api/admin/collections/{id}/unlock` |
| `neuronai:agent:read` | `AGENT_READ` | `GET /api/agents`, `GET /api/agents/{id}`, `GET /api/agent_versions`, `GET /api/agent_versions/{id}` |
| `neuronai:agent:write` | `AGENT_WRITE` | `POST /api/agents`, `PATCH /api/agents/{id}`, `POST /api/agents/{id}/publish`, `POST /api/agents/{id}/rollback` |
| `neuronai:agent:chat` | `AGENT_CHAT` | `POST /api/agents/{id}/chat`, `GET /api/v1/models`, `POST /api/v1/chat/completions` |
| `neuronai:agent:chat_candidate` | `AGENT_CHAT_CANDIDATE` | `POST /api/agents/{id}/chat` with `target` `candidate`, on top of `neuronai:agent:chat` |
| `neuronai:mcp_connection:use_restricted` | `MCP_CONNECTION_USE_RESTRICTED` | a [restricted](mcp.md#configuration-schema) MCP connection in the `mcpConnections` of `POST /api/conversations` without an agent and of `Chat\ChatService::chat()` |
| `neuronai:eval:read` | `EVAL_READ` | `GET` on `/api/eval_questions`, `/api/eval_runs`, `/api/eval_results`, `/api/evaluations`, `/api/suggestions` and their items |
| `neuronai:eval:write` | `EVAL_WRITE` | `POST /api/eval_questions`, `PATCH`, `DELETE /api/eval_questions/{id}`, `POST /api/eval_questions/{id}/execute`, `POST /api/eval_runs/start`, `POST /api/eval_runs/{id}/cancel`, `POST /api/eval_results/{id}/evaluate`, `PATCH /api/suggestions/{id}`, `POST /api/conversations/{id}/replay`, `POST /api/conversations/{id}/replay_run/cancel` |
| `neuronai:eval:rate` | `EVAL_RATE` | `POST /api/eval_results/{id}/rate` |
| `neuronai:eval:compare` | `EVAL_COMPARE` | `GET /api/eval_runs/{id}/compare/{baselineId}` |
| `neuronai:feedback:read` | `FEEDBACK_READ` | `GET /api/feedback`, `GET /api/feedback/{id}` |
| `neuronai:feedback:submit_reviewer` | `FEEDBACK_SUBMIT_REVIEWER` | `POST /api/feedback` as `reviewer` (otherwise as `enduser`) |
| `neuronai:feedback:review` | `FEEDBACK_REVIEW` | `PATCH /api/feedback/{id}` (review status and note) |
| `neuronai:mcp_tool:read` | `MCP_TOOL_READ` | `GET /api/refs/mcp_tools`, `GET /api/refs/mcp_tools/{id}` |
| `neuronai:mcp_tool:write` | `MCP_TOOL_WRITE` | `POST /api/refs/mcp_tools/scan`, `POST /api/refs/mcp_tools/{id}/sync` |
| `neuronai:provider_model:read` | `PROVIDER_MODEL_READ` | `GET /api/refs/provider_models`, `GET /api/refs/provider_models/{id}`, `GET /api/refs/provider_models/{id}/options_schema` |
| `neuronai:provider_model:write` | `PROVIDER_MODEL_WRITE` | `POST /api/refs/provider_models/scan`, `POST /api/refs/provider_models/{id}/sync` |
| `neuronai:knowledge:read` | `KNOWLEDGE_READ` | the MCP tools `rag_list_collections`, `rag_search` and `rag_get_context` (see [RAG tools over MCP](mcp.md#rag-tools-over-mcp)) |

The paths assume the `/api` prefix under which the application imports the bundle's routes and API resources.

## Owner attributes

The bundle names no role. Every right it checks is a permission of the form `neuronai:<resource>:<action>` (`Security\Permissions`), registered under the container tag `za7_core.permission` (`config/services/security.php`); the application decides which roles hold them through its own voter (see [The voter contract](#the-voter-contract)), and a permission no voter grants is denied. The voter `Security\ConversationVoter` decides only the three owner attributes `neuronai:conversation:read_own`, `neuronai:conversation:delete_own` and `neuronai:conversation:turn_own`: granted when the conversation's `ownerSubject` equals the user identifier of the token, denied otherwise, also without a user, for a `null` subject and for an empty identifier. They are neither registered nor mapped. The linking "owner or holder of the mapped permission" is the expression constants of `Security\ConversationSecurity` (`READ`, `READ_PARENT`, `DELETE`, `TURN`), which API Platform evaluates as the `security` of the operations and the imperative call sites evaluate with `isGranted(new Expression(...), $conversation)`; there is no `turn_any`, so nobody runs a turn in a foreign conversation. The mapped permissions are `neuronai:conversation:read_any`, `neuronai:conversation:delete_any`, `neuronai:conversation:read_payload` and `neuronai:conversation:read_eval` (read access to every evaluation conversation, `origin` `eval`, and every replay conversation, `origin` `replay`; see [Evaluation conversations](evaluation.md#evaluation-conversations)). The principal of a capability token (`Security\AnonymousConversationUser`, identifier `anon:<id>`, no role) owns exactly its anonymous conversation, so the owner rules grant it read, delete and turn there and nothing anywhere else; as it carries no role, none of the mapped permissions can reach it.

`providerPayload` holds the provider's serialization of a record (reasoning signatures, tool call ids, metadata), which the replay needs. It is serialized only on `GET /messages/{id}` and only for holders of `neuronai:conversation:read_payload`; never in lists and never in the turn response.

## Evaluation permissions

| Permission | May |
|---|---|
| `neuronai:eval:read` | read questions, runs, results, evaluations and suggestions (`GET` on all five), but not the run comparison |
| `neuronai:eval:write` | create, edit, delete questions; start and cancel runs; execute a single question; request a judge evaluation; edit suggestions; trigger and cancel [conversation replays](evaluation.md#conversation-replay) |
| `neuronai:eval:rate`, `neuronai:eval:compare`, `neuronai:conversation:read_eval`, `neuronai:feedback:read`, `neuronai:feedback:submit_reviewer` | rate results (`rate`); compare runs (`compare`); read every evaluation and replay conversation and the replay records (`read_eval`); read feedback and give `reviewer` feedback (see [Feedback](evaluation.md#feedback)) |

The permissions are independent: holding `neuronai:eval:write` alone gets 403 on the rate operation. The run comparison is the one read operation that needs more than `neuronai:eval:read`: a caller who may only read can read both runs and every result, but `GET /eval_runs/{id}/compare/{baselineId}` answers 403, as it does for a capability-token holder; the permission check comes before the runs are looked up, so the 403 also stands for unknown runs. Which roles hold which permission is decided by the application's voter.

## The voter contract

The bundle declares its permission strings via the container tag `za7_core.permission` (attribute `permission`) on the carrier service `Security\Permissions`, one tag per string of `Permissions::REGISTERED` (`config/services/security.php`). A platform bundle can collect this tag and map the permissions to roles in its configuration. The tag is a plain string, so the bundle depends on no such package: without a collector the tag has no effect. For example, a voter configured under `za7_core.permissions` takes:

```yaml
za7_core:
    permissions:
        'neuronai:conversation:list': [ROLE_ADMIN]
        'neuronai:conversation:create': [ROLE_ADMIN]
        'neuronai:conversation:read_any': [ROLE_ADMIN]
        'neuronai:agent:read': [ROLE_ADMIN]
        'neuronai:agent:write': [ROLE_ADMIN]
        'neuronai:agent:chat': [ROLE_ADMIN]
        # … one entry per permission the role should hold
```

A host without such a platform bundle keeps the same map as a plain container parameter, `za7_core.permissions`, and has its own voter read it (the test kernel of this bundle does so, see [A minimal voter](#a-minimal-voter)); the registered strings can be collected from the tag into a second parameter, `za7_core.permissions.registered`, to check the map's keys against:

```yaml
# config/services.yaml
parameters:
    za7_core.permissions:
        'neuronai:conversation:read_any': [ROLE_ADMIN]
        'neuronai:agent:read': [ROLE_ADMIN, ROLE_EDITOR]
```

Without any voter that supports the permissions, all access is denied: 403 for authenticated requests, administrators included, and 401 or a login redirect for anonymous ones. This is deliberate: a missing voter fails closed.

## A minimal voter

Without such a platform bundle, the smallest voter grants every registered permission to one role. It supports the registered strings only, not the whole `neuronai:` prefix: the owner attributes `neuronai:conversation:*_own` belong to `Security\ConversationVoter`, and a voter that granted them by role would let that role act in every user's conversations.

```php
<?php

declare(strict_types=1);

namespace App\Security;

use Dmstr\NeuronAiBundle\Security\Permissions;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** @extends Voter<string, mixed> */
final class NeuronAiVoter extends Voter
{
    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, Permissions::REGISTERED, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        return \in_array('ROLE_ADMIN', $token->getRoleNames(), true);
    }
}
```

With autoconfiguration the voter is registered automatically. `getRoleNames()` does not resolve the role hierarchy; inject `RoleHierarchyInterface` if a parent role should grant the permissions too. The principal of a capability token carries no role, so this voter never grants it anything. To grant by the parameter `za7_core.permissions` instead of one fixed role, inject the map and compare it with the token's reachable roles:

```php
<?php

declare(strict_types=1);

namespace App\Security;

use Dmstr\NeuronAiBundle\Security\Permissions;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;

/** @extends Voter<string, mixed> */
final class PermissionMapVoter extends Voter
{
    /** @param array<string, list<string>> $map permission => roles that grant it */
    public function __construct(
        private readonly RoleHierarchyInterface $roleHierarchy,
        #[Autowire(param: 'za7_core.permissions')]
        private readonly array $map,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return \in_array($attribute, Permissions::REGISTERED, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $granting = $this->map[$attribute] ?? [];

        return null !== $token->getUser() && [] !== $granting
            && [] !== array_intersect($granting, $this->roleHierarchy->getReachableRoleNames($token->getRoleNames()));
    }
}
```

The test kernel of this bundle uses a voter of this shape, `tests/Kernel/TestPermissionVoter.php`; it takes the registered strings from `za7_core.permissions.registered`, which `TestKernel::process()` fills from the tag `za7_core.permission`.

See also: [conversations.md](conversations.md), [anonymous-and-public-access.md](anonymous-and-public-access.md), [evaluation.md](evaluation.md)
