<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Console commands

[Documentation index](README.md) · [Package README](../README.md)

| Command | Purpose |
| --- | --- |
| `neuron:provider:connection:seed` | create or update an `ollama` or `anthropic` connection, see [Seeding provider connections](provider-connections.md#seeding-provider-connections) |
| `neuron:provider-models:scan`, `neuron:provider-models:sync` | fill and refresh the [model catalogue](provider-connections.md#model-catalogue) |
| `neuron:mcp:connection:seed` | create or update an `mcp` connection, see [Seeding connections](mcp.md#seeding-connections) |
| `neuron:mcp-tools:scan`, `neuron:mcp-tools:sync` | fill and refresh the [tool catalogue](mcp.md#tool-catalogue) |
| `neuron:embedding:index:sync` | create the missing per-model vector indexes, see [Store table](knowledge-base.md#store-table); registered only with the knowledge base |
| `neuron:anonymous:purge` | close and delete anonymous conversations, see [Retention and purge](anonymous-and-public-access.md#retention-and-purge) |
| `neuron:agent:previews:purge` | delete agent previews past their retention, see [Preview versions](agents.md#preview-versions) |
| `neuron:eval:questions:import` | import evaluation questions, see [Importing questions](evaluation.md#importing-questions) |

See also: [provider-connections.md](provider-connections.md), [mcp.md](mcp.md), [knowledge-base.md](knowledge-base.md), [anonymous-and-public-access.md](anonymous-and-public-access.md)
