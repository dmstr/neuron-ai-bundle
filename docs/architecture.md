<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Architecture

[Documentation index](README.md) · [Package README](../README.md)

The bundle is one turn runtime with several entry points. Every entry point ends in `Conversation\TurnRunner`, which builds a Neuron AI agent for the run (`Conversation\TurnAgent`, or `Conversation\TerminalToolAgent` with terminal tools), gives it the provider of the chosen catalogue model, the context of the knowledge base and the tools of MCP connections, and runs it under the turn's limits. All class names are relative to `Dmstr\NeuronAiBundle\`.

## Components

```mermaid
flowchart LR
    subgraph entry[Entry points]
        api["API Platform operations<br/>conversations, agents, evaluation"]
        ctl["Plain controllers<br/>stream, eval execute,<br/>public share, OpenAI API"]
        php["PHP services<br/>Chat\ChatService, Chat\AgentRunner"]
        jobs[Job processors and<br/>Messenger handlers]
    end
    subgraph runtime[Turn runtime]
        svc[ConversationTurnService<br/>StreamingTurnService]
        rules[Rules and answer gates]
        runner[TurnRunner]
    end
    subgraph sources[Resources of a turn]
        prov["ProviderFactory<br/>provider connections<br/>and model catalogue"]
        ctx["ContextSourceInterface<br/>knowledge base or none"]
        mcp["Mcp\McpToolFactory<br/>tool catalogue"]
    end
    db[("neuron_* tables")]
    host[("host tables:<br/>documents, chunks,<br/>vector store")]
    api --> svc
    ctl --> svc
    php --> runner
    jobs --> runner
    svc --> rules --> runner
    runner --> prov
    runner --> ctx
    runner --> mcp
    svc --> db
    ctx -. ports .-> host
```

- **Connections.** Provider (`ollama`, `anthropic`) and `mcp` connections are rows of dmstr/api-configuration-bundle. The bundle adds the catalogues `Entity\Refs\ProviderModel` and `Entity\Refs\McpTool`; every chat names a catalogue entry, never a raw model name. See [provider-connections.md](provider-connections.md) and [mcp.md](mcp.md).
- **Conversations and turns.** `Conversation\ConversationTurnService` and `Conversation\StreamingTurnService` hold the turn lock, check the limits, store the records and stream events, and call the runner. The stateless `Chat\ChatService` and `Chat\AgentRunner` call the same runner without storing anything. See [conversations.md](conversations.md) and [agents.md](agents.md).
- **Agents.** An agent is a slug with versions; a published version is an `Agent\AgentConfiguration` that the turn maps to an `Agent\TurnConfiguration` (instructions, model, collections, tools, limits, rules, gates, templates). See [agents.md](agents.md) and [agent-rules-and-gates.md](agent-rules-and-gates.md).
- **Knowledge base.** Optional, decided when the container is built (`DmstrNeuronAiBundle::knowledgeBaseInstalled()`). With dmstr/neuron-pgvector-store the context source is `Conversation\ContextRetriever`, otherwise `Conversation\NoKnowledgeBaseContextSource`. See [knowledge-base.md](knowledge-base.md) and [databases.md](databases.md).
- **Background work.** Reindex, evaluation runs, judge evaluations, replays and catalogue scans are job processors of dmstr/symfony-job-queue-bundle; the purges of anonymous conversations and previews run on the schedule `neuron`. See [configuration.md](configuration.md#messenger-and-scheduler).

## Order within a turn

```mermaid
flowchart TD
    start([turn request]) --> limits{limits and lock}
    limits -- refused --> r422["422 / 409"]
    limits --> rules{pre-answer rules}
    rules -- answer or refusal --> store
    rules --> guard{prompt-injection guard}
    guard -- refusal --> store
    guard --> retrieval[retrieval]
    retrieval --> answerable{answerability check}
    answerable -- refusal --> store
    answerable --> run[model run with tools]
    run --> followups[follow-up suggestions]
    followups --> store[(records and stream events)]
```

The gates run only for agent versions that configure them; the details, and which paths run which step, are in [agent-rules-and-gates.md](agent-rules-and-gates.md#order-within-a-turn).

## Ownership of data

The bundle owns only the `neuron_*` tables, created by its [migrations](migrations.md). Documents, chunks and the vector store table belong to the host application, which the bundle reaches through the [host application ports](installation.md#host-application-ports). Access is decided by permission attributes and owner attributes, never by roles, see [permissions.md](permissions.md).

See also: [installation.md](installation.md), [conversations.md](conversations.md), [knowledge-base.md](knowledge-base.md)
