<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Permissions

[Documentation index](README.md) · [Package README](../README.md)

Every operation checks a permission with `is_granted()`, never a role. The strings are the constants of `Dmstr\NeuronAiBundle\Security\Permissions` (`Permissions::REGISTERED` lists the 28 registered ones); which roles hold them is decided by the application, so the bundle ships no default.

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

With autoconfiguration the voter is registered automatically. `getRoleNames()` does not resolve the role hierarchy; inject `RoleHierarchyInterface` if a parent role should grant the permissions too. The principal of a capability token carries no role, so this voter never grants it anything. The test kernel of this bundle uses a voter of the same shape with a permission map, `tests/Kernel/TestPermissionVoter.php`.

See also: [conversations.md](conversations.md), [anonymous-and-public-access.md](anonymous-and-public-access.md), [evaluation.md](evaluation.md)
