<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Test seams

[Documentation index](README.md) · [Package README](../README.md)

The bundle ships fakes in `Dmstr\NeuronAiBundle\Testing` so tests of a host application run without Ollama or Anthropic (they use PHPUnit assertions, so `phpunit/phpunit` must be installed where they are used):

- `FakeProviderFactory` extends `ProviderFactory` and takes the `EmbeddingModelRegistry`. `chatProvider($connection, $model, ?ModelOptions)` takes any non-empty model (availability is the business of `FakeModelLister`; the constants `ANTHROPIC_MODEL` = `claude-haiku-4-5-20251001` and `OLLAMA_MODEL` = `llama3.2` are the models the tests use by convention, `OLLAMA_CONNECTION` and `ANTHROPIC_CONNECTION` the default names of `ProviderConnectionFixtures`), records the request (`getRequestedProviders()` returns `['provider' => <connection type>, 'connection' => <connection name>, 'model', 'temperature', 'maxTokens']` per call, the last two from the model options) and returns one shared `Testing\RecordingFakeAIProvider`, which `getChatProvider()` returns for assertions (`getRecorded()` lists `Testing\ToolChoiceRequestRecord`s, Neuron `RequestRecord`s with `messages`, `systemPrompt` and `tools` plus the `toolChoice` set at call time). The fake implements `Provider\ToolChoiceAwareProviderInterface` and accepts every tool choice; `chatProvider()` makes it decline every choice for a connection of type `ollama`, as in production, and `FakeProviderFactory::declineToolChoice()` makes it decline for `anthropic` too from the next `chatProvider()` call on, to test the fallback of the tool-call bound on a capable provider. `declineForcingChoices()` (on the fake provider and on `FakeProviderFactory`) makes it decline only the forcing choices `any` and `tool` and accept `auto` and `none`, standing in for `AnthropicWithToolChoice` on the model lines that decline forcing (`claude-fable-*`, `claude-opus-5*`, `claude-sonnet-5*`), so tests cover a forced step with terminal tools that falls back to `none`. The choice changes only the records, not the scripted answers. The script: `queueAnswer(string $text)` appends an assistant answer, `queueReasoning(string $reasoning, string $answer, string $signature = 'sig')` an answer with a reasoning block, `queueToolCall(string $name, array $inputs = [], ?string $callId = null, ?string $reasoning = null, string $signature = 'sig', ?string $text = null)` a tool call (consecutive calls form one response with parallel calls; default call ids are unique within the fake; the tool must be among those offered to the model; `$reasoning` adds a reasoning block and `$text` the text the model writes before its tool calls to that response, a later non-null value in the same response wins; a streamed run yields that text as `TextChunk`s before the tool events, which is how tests cover a failed forced close with leading text), and `queueFailure(string $message)` makes the next provider call throw a `ProviderException`. For streamed runs the fake yields the reasoning blocks of a response as `ReasoningChunk`s before its text as `TextChunk`s (5 characters per chunk, `setChunkSize()`); `queueStreamFailure(string $message, int $afterChunks, ?string $text = null)` lets the next streamed answer throw after `$afterChunks` chunks, `setChunkDelayMs(int $ms)` sleeps before every chunk and `setChunkHook(?\Closure $hook)` runs `(int $index, StreamChunk $chunk)` before each chunk is yielded (index from 0 per provider call), which is how tests act in the middle of a stream (e.g. set the cancel flag). The constructor flags `$echo` (an empty script answers with the last user message instead of throwing) and `$chunkDelayMs` serve out-of-process callers such as php-fpm in the CI stack test; their defaults change nothing.
- `RecordingStreamSink` implements `Stream\StreamEventSinkInterface` in memory: `getEvents()`, `getTypes()`, `textOf($type)`, `pings()` and an `onSend()` hook that runs after every event. `FakeProviderFactory::embeddingsProvider($connection, $model)` returns a `FakeEmbeddingsProvider` with the model's registered dimension (and records `['provider', 'connection', 'model']` in `getRequestedEmbeddings()`); all of them record on one shared `FakeEmbeddingsRecorder`, available through `getEmbeddingsRecorder()`.
- `FakeEmbeddingsProvider($model, $dimensions, $recorder)` returns deterministic vectors with exactly the requested number of dimensions (the upstream fake caps at 32) and records every `embedText()` call as `(model, text)`.
- `FakeModelLister` and `FakeModelDescriber` replace the provider's model endpoints (see [Test seam for provider connections](provider-connections.md#test-seam-for-provider-connections)): the lister offers every model unless scripted, the describer offers no model unless scripted.
- `FakeEmbeddingsRecorder` offers `getRecorded()` (list of `['model' => …, 'text' => …]`), `getRecordedTexts(?string $model = null)`, `assertEmbeddedText(string $text, ?string $model = null)`, `assertModelUsed(string $model)`, `assertNothingEmbedded()` and `reset()`.

Wiring in the host application's `config/services.yaml`:

```yaml
when@test:
    services:
        Dmstr\NeuronAiBundle\Testing\FakeProviderFactory:
            autowire: true
            public: true
        Dmstr\NeuronAiBundle\ProviderFactory:
            alias: Dmstr\NeuronAiBundle\Testing\FakeProviderFactory
        Dmstr\NeuronAiBundle\Testing\FakeModelLister:
            public: true
        Dmstr\NeuronAiBundle\Provider\ModelListerInterface:
            alias: Dmstr\NeuronAiBundle\Testing\FakeModelLister
        Dmstr\NeuronAiBundle\Testing\FakeModelDescriber:
            public: true
        Dmstr\NeuronAiBundle\Provider\ModelDescriberInterface:
            alias: Dmstr\NeuronAiBundle\Testing\FakeModelDescriber
```

The `EmbeddingsProviderLocator` still wraps the fakes with the model's task prefixes, so the recorded texts carry the prefixes:

```php
$factory = $container->get(ProviderFactory::class); // FakeProviderFactory
$container->get(EmbeddingsProviderLocator::class)->for('nomic-embed-text')->embedText('hallo');

$recorder = $factory->getEmbeddingsRecorder();
$recorder->assertEmbeddedText('search_query: hallo', 'nomic-embed-text');
$recorder->assertModelUsed('nomic-embed-text');
$recorder->reset();

$factory->queueToolCall('search', ['query' => 'Wartung'])->queueAnswer('Antwort');
// ... code under test runs a turn: the model calls `search`, then answers
$factory->getChatProvider()->assertCallCount(2);
```

Kernel-free tests construct the fake directly, e.g. `new FakeEmbeddingsProvider('nomic-embed-text', 768, $recorder)`, or wrap it with `PrefixedEmbeddingsProvider::forModel($fake, $registry->get('nomic-embed-text'))` to include the prefixes.

A kernel-free test of an agent turn, with or without a [tool argument guard](agents.md#tool-argument-guard), runs `Chat\AgentRunner::runConfigured()` (or `executeConfigured()`) on a `TurnConfiguration` built by hand, so neither a database nor a published version is needed. The `ChatService` is the real one on `new TurnRunner($factory, new StructuredAnswerValidator())` with a `FakeProviderFactory` as `$factory` and `new McpToolFactory($entityManager, $fakeTransport)` on a `FakeMcpTransportFactory` (see [Fake transport for tests](mcp.md#fake-transport-for-tests)); the entity manager, IRI converter and UUID resolver can be PHPUnit stubs, and `ProviderSelection` takes a `FakeModelLister`. The configuration's MCP tools come from `McpServerConnector::forTransport($fakeTransport->create(['url' => …]))->createCatalogueTool($name, $description, $inputSchema)`, one connector per connection. `runConfigured()` never calls the mapper, so the runner's `VersionTurnMapper` argument may be an instance without constructor. The model is scripted with `queueToolCall()` and `queueAnswer()`; `$fakeTransport->getMethods()` shows whether a call reached the server (`[]` for a refused one) and `getChatProvider()->getRecorded()` the tool results the model saw. The bundle's own `tests/Unit/Chat/AgentRunnerTest.php`, `AgentRunnerToolGuardTest.php` and `AgentRunnerSystemBlockTest.php` are built this way.

## Fixture mode

A batch run interleaves many question turns, judge calls and tool calls, so a script in call order is brittle. Fixture mode is an additional, order-independent way to answer them; it is a mode of the shared fakes, not a replacement, and unmatched calls behave as without fixtures.

- **Chat.** `RecordingFakeAIProvider::useFixtures(array $byKey)` (also on `FakeProviderFactory`, which passes it to the shared fake) takes key phrase => fixture. A `chat()` or `stream()` call is answered by the fixture whose key is contained in the content of the last user message (tool results excluded; case-sensitive substring; the longest matching key wins). A fixture is the answer text or an object with exactly one of `answer` and `failure` (the call throws a `ProviderException`), optionally `toolCalls` (a non-empty list of `{name, inputs?, callId?}`: the first call for the key answers with these parallel tool calls, the next one with `answer` or `failure`, the call after that starts with the tool calls again) and `reasoning` (a reasoning block on the answer). A call without a matching fixture falls through to the queue (`queueAnswer()`, `queueToolCall()`, …) and then to the echo fallback (constructor flag `$echo`, for example enabled through an environment variable of an end-to-end suite) or the empty-queue exception. Fixtures are not consumed; `getFixtureHits()` lists the keys that answered, in call order, and `clearFixtures()` empties the set without touching the queue. `structured()` never consults fixtures, because the turn runner never calls it.
- **Answer gates.** A gate call is a `chat()` call like the answer and is matched the same way. Its user message ends with the gate's marker, a space and the text under test (for the guard `InjectionGuard::MARKER.' '.$question`), so a fixture keyed with the marker and the question, e.g. `{"Message to check for prompt injection: What is the maintenance interval": "{\"injection\": false, \"reason\": \"A maintenance question.\"}"}`, is longer than the question's own key and answers the guard call. Without such a fixture the guard call matches the question's fixture: its answer text is an unparsable verdict, so the guard fails open, and a fixture with `toolCalls` loses its tool-call phase to the guard call. In script mode gate calls take their place in the shared queue (the guard before the answer), and calls counted with `getRequestedProviders()` grow by one per guarded turn. The follow-up call's user message ends with `FollowUpGenerator::MARKER.' '.$question`, so a fixture keyed `Question to suggest follow-up questions for: <question>` answers it with `{\"followUps\": [\"…\"]}`; in script mode its reply follows the answer in the queue, and an eligible turn adds one more requested provider. The echo fallback answers a gate call with an unparsable verdict (for the follow-up gate `followUps` `[]`), so tests must not rely on echo with gates on. Gates are off by default, so existing fixtures and scripts are unaffected.
- **MCP.** `FakeMcpTransportFactory::useFixtures(array $byTool, ?string $url = null)` answers `tools/call` by tool name and arguments: keys are `"<toolName>"` (any arguments) or `"<toolName>#<hash>"` with `<hash>` = `FakeMcpTransportFactory::argumentsHash($arguments)` (sha1 of the canonical JSON, keys sorted recursively); a fixture is a text or `{content: string|list, isError?: bool}`. Lookup order: exact `name#hash`, then bare `name` (each URL-specific before global), then the one-shot queue, then the unscripted behaviour (a JSON-RPC error). Fixtures are not consumed; `clearFixtures()` and `reset()` forget them.
- **Files.** `Testing\FixtureSet::load($path)` (chat) and `FixtureSet::loadMcp($path)` (MCP) read one JSON object of key => fixture and check only that structure; the fakes validate the fixtures when they are set. A typical fixture set is `questions.json` (an import file), `answers.json` (keyed by question text), `judge.json` (keyed by markers such as `[judge:pass]`, which a test puts into the expected answer, so they reach the judge's user message) and `mcp-tools.json`.

```php
$factory = static::getContainer()->get(ProviderFactory::class); // FakeProviderFactory
$factory->useFixtures(FixtureSet::load(__DIR__.'/../Fixtures/evaluation/answers.json')
    + FixtureSet::load(__DIR__.'/../Fixtures/evaluation/judge.json'));
static::getContainer()->get(FakeMcpTransportFactory::class)
    ->useFixtures(FixtureSet::loadMcp(__DIR__.'/../Fixtures/evaluation/mcp-tools.json'));
// ... start a run, run its job, evaluate a result
self::assertContains('[judge:pass]', $factory->getChatProvider()->getFixtureHits());
```

See also: [development.md](development.md), [provider-connections.md](provider-connections.md), [mcp.md](mcp.md)
