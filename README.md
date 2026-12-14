<!-- file generated with AI assistance: Claude Code - 2026-11-25 21:28:51 UTC -->

# dmstr/neuron-ai-bundle

Symfony bundle integrating the [Neuron AI](https://github.com/neuron-core/neuron-ai) framework into an API Platform application. It provides:

- chat and embedding providers built from provider connections (`ollama`, `anthropic`) of dmstr/api-configuration-bundle, managed at runtime, with a model catalogue per connection;
- an optional knowledge base, loaded only with [dmstr/neuron-pgvector-store](https://github.com/dmstr/neuron-pgvector-store) installed (PostgreSQL with pgvector): an embedding model registry with per-model task prefixes and model-agnostic pgvector store wiring, with a reindex path per collection and hybrid (keyword plus vector) search, and knowledge collections as an API Platform resource, with lock, delete with content and reindex;
- MCP servers as the `mcp` connection type, a catalogue of their tools, and, with the knowledge base, the knowledge base served as RAG tools over MCP (with dmstr/mcp-endpoint-bundle);
- persisted conversations with streaming, resume and cancel, including anonymous conversations with a capability token, limits and a scheduled purge;
- versioned agents with publish, rollback and preview versions, pre-answer rules, output templates and answer gates, an agent chat, an OpenAI-compatible chat API and an agent runner for turns without a request, with an optional per-run tool argument guard;
- an evaluation of agent versions (batch runs, retrieval metrics, an AI judge, human ratings, run comparison, conversation replay) and feedback;
- a stateless chat service on the same turn runner, artifact tools for agents, and kernel-free document extraction and heading-aware chunking;
- test seams (`Dmstr\NeuronAiBundle\Testing`), so no test of a host application contacts a model server or an MCP server.

The bundle owns only its `neuron_*` tables. The documents and chunks of a collection and the vector store table of the knowledge base belong to the host application, which connects them to the bundle through a few ports (see [Host application ports](docs/installation.md#host-application-ports)).

## Documentation

The sections of this README moved to `docs/`:

- [Installation](docs/installation.md): requirements, steps, host application ports
- [Databases and the knowledge base](docs/databases.md): features per database and store, MySQL 8
- [Configuration](docs/configuration.md): configuration tree and container parameters
- [Knowledge base](docs/knowledge-base.md): embedding models, store table, collections, embeddings per model
- [MCP connections and RAG tools](docs/mcp.md)
- [Provider connections](docs/provider-connections.md): model catalogue, connection secrets
- [Artifact tools](docs/artifacts.md)
- [Conversations](docs/conversations.md): records, turns, streaming
- [Permissions](docs/permissions.md)
- [Anonymous and public access](docs/anonymous-and-public-access.md)
- [Agents and versions](docs/agents.md)
- [Agent rules, templates and gates](docs/agent-rules-and-gates.md)
- [OpenAI-compatible chat API](docs/openai-compatible-api.md)
- [Evaluation and feedback](docs/evaluation.md)
- [Document extraction and chunking](docs/document-extraction.md)
- [Test seams](docs/test-seams.md)
- [Console commands](docs/console-commands.md)
- [Migrations](docs/migrations.md)
- [Development](docs/development.md)

## License

MIT, see `./LICENSE`.
