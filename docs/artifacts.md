<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Artifact tools

[Documentation index](README.md) · [Package README](../README.md)

Agents can keep files across conversations with five scoped file tools of neuron-ai's `FileSystemToolkit`: `read_file`, `grep_file_content`, `glob_path`, `write_file` and `edit_file` (namespace `Artifact\`). `bash`, `delete_file` and `parse_file` are never offered. `ArtifactToolkitFactory::forAccess(ArtifactAccess)` builds the toolkit of one turn; `ArtifactScope::ensure($ownerSubject, $conversationId)` creates the folders first.

- **Scope**: `<artifacts.root>/<ownerSubject>` is the user root, the scope of all tools; `<conversationId>/` below it is the working folder of a conversation, where new files go. Files of earlier conversations of the same user can be read and edited, files of other users never. The owner subject must match `^[A-Za-z0-9._-]{1,128}$`, otherwise there are no tools. `..`, absolute paths outside the scope, symlinks pointing outside and dangling symlinks are refused by the toolkit; the wrapper (`ArtifactTool`) also refuses NUL bytes, paths over 1024 bytes and names over 255 bytes.
- **No server path**: the tool guidelines and every tool result, success or error, use paths relative to the user root.
- **Limits** (port `ArtifactLimitsInterface`, bundle default `DefaultArtifactLimits`; an app alias replaces it): 512 KiB per file, 50 files per working folder, 50 MiB per user, 50 000 characters per `read_file` (larger files: `grep_file_content`). Checks, write and bookkeeping run under the lock `artifact:<ownerSubject>` from `lock.factory`, so parallel conversations of one user cannot pass the quota together; use a store shared by all php containers.
- **Bookkeeping**: table `neuron_artifact` (entity `Entity\Artifact`, migration `Version20261016090000`), one row per file, unique per owner and lower-cased path, so names differing only in case are refused (`name differs only in case from <path>`). Rows and files outlive their conversation (`SET NULL`).
- **Writing** needs the permission `neuronai:artifact:write` (mapped to roles by the application); without it only the read tools are offered. The decision is taken when the tools are built, not when they run.
- **Turn gate**: a turn of an agent conversation gets the tools when its pinned version has `artifactTools` and `ArtifactAccessResolver` admits the turn: not anonymous, no `origin` (`eval`, `replay`), not under the system actor, and the token user is the conversation's owner; anything else drops the tools with a warning instead of failing the turn. The resolver creates the working folder under the turn lock; `VersionTurnMapper::map(..., artifacts: $access)` appends the tools after the MCP tools (an MCP tool of the same name is a 422) and the guidelines to the instructions. The stateless agent chat, the judge, pinning and the conversation start never pass an access.
- **Configuration**: `artifacts.root` (default `%kernel.project_dir%/var/artifacts`, for example `%env(ARTIFACT_STORAGE_DIR)%` on a persistent volume). The root must exist and be writable by php-fpm; it is never created, so a missing volume means no artifact tools.

Known limits: the toolkit checks paths before its file I/O without `O_NOFOLLOW` (a symlink swapped in between is not caught; there is no tool that creates symlinks), writes of one user are serialised by the lock, but `write_file` overwrites unconditionally, so when two conversations change the same file the last write wins.

See also: [agents.md](agents.md), [configuration.md](configuration.md), [permissions.md](permissions.md)
