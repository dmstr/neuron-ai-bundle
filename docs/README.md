<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Documentation

[Package README](../README.md)

| File | Content |
|---|---|
| [architecture.md](architecture.md) | Components, the order within a turn, ownership of data |
| [installation.md](installation.md) | Requirements, installation steps, host application ports |
| [databases.md](databases.md) | Features per database and store, MySQL 8 |
| [configuration.md](configuration.md) | Configuration tree, defaults, container parameters, env vars, prepended configuration, Messenger and scheduler |
| [permissions.md](permissions.md) | Permission strings, owner attributes, the voter contract, a minimal voter |
| [provider-connections.md](provider-connections.md) | `ollama` and `anthropic` connections, model catalogue, connection secrets |
| [mcp.md](mcp.md) | The `mcp` connection type, tool catalogue, RAG tools over MCP |
| [knowledge-base.md](knowledge-base.md) | Embedding model registry, store table, knowledge collections, reindex, hybrid search, context shaping |
| [conversations.md](conversations.md) | Records, API, the turn, streaming, forced tool choice, structured outputs |
| [anonymous-and-public-access.md](anonymous-and-public-access.md) | Anonymous conversations with a capability token, public agents and share reports |
| [agents.md](agents.md) | Agents and versions, publish, previews, agent chat, agent runner, tool argument guard |
| [agent-rules-and-gates.md](agent-rules-and-gates.md) | Pre-answer rules, output templates, answer gates |
| [openai-compatible-api.md](openai-compatible-api.md) | `GET /api/v1/models`, `POST /api/v1/chat/completions` |
| [evaluation.md](evaluation.md) | Evaluation of agent versions, feedback |
| [artifacts.md](artifacts.md) | Artifact tools of agents |
| [document-extraction.md](document-extraction.md) | Type detection, extractors, chunker |
| [test-seams.md](test-seams.md) | Fakes for the tests of a host application |
| [console-commands.md](console-commands.md) | All `neuron:*` commands |
| [migrations.md](migrations.md) | Migrations, tables of the bundle and of the host |
| [upgrading.md](upgrading.md) | Upgrade steps for breaking releases |
| [development.md](development.md) | Running the tests of this bundle, CI |

Where to start: [installation.md](installation.md), then [permissions.md](permissions.md), because without a voter every request is denied; [architecture.md](architecture.md) gives the overview.
