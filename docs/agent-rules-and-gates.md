<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Agent rules, templates and gates

[Documentation index](README.md) · [Package README](../README.md)

## Pre-answer rules and templates

The candidate keys `rules` and `templates` give an agent fixed answers and refusals that need no model. Every turn on a version, on all four agent paths, evaluates its rules against the user input after the version is mapped and before history, retrieval and any provider call; a rule that decides the turn answers it with the text of a template. Such a turn makes no provider request and embeds nothing. A version with `rules: []` runs without this gate.

```json
{
  "languages": ["de", "en"],
  "defaultLanguage": "de",
  "rules": [
    {"name": "order-status", "match": {"type": "pattern", "pattern": "^bestell(nummer|status)", "flags": "i"}, "outcome": "continue"},
    {"name": "opening-hours", "match": {"type": "keywords", "keywords": ["öffnungszeiten", "opening hours"]}, "outcome": "answer", "template": "hours"},
    {"name": "card-number", "match": {"type": "pattern", "pattern": "\\b(?:\\d[ -]?){13,19}\\b"}, "outcome": "refuse", "template": "refusal"}
  ],
  "templates": {
    "hours": {"de": "Wir sind Montag bis Freitag von 9 bis 17 Uhr erreichbar.", "en": "We are available Monday to Friday, 9 am to 5 pm."},
    "refusal": {"de": "{{agentName}} kann diese Anfrage nicht bearbeiten.", "en": "{{agentName}} cannot handle this request."}
  }
}
```

### Rules

A rule is `{name, match, outcome, template}`:

- `name`: string of at most 64 characters or null; reported with the decision.
- `match.type` `keywords`: `keywords` (at least one, each 1 to 200 characters) and `wholeWord` (default true). Keywords are literal and case-insensitive with Unicode simple case folding: `ÄPFEL` matches `äpfel`, but `STRASSE` does not match `straße`. Any keyword matches. With `wholeWord` true a keyword matches only where no letter or digit precedes or follows it (`preis` does not match `Preisliste`), with false anywhere in the input (`preis` matches `Preisliste`).
- `match.type` `pattern`: `pattern` (a PCRE without delimiters, 1 to 1000 characters) and `flags` (any of `i`, `m`, `s`, `x`, default `""`; another flag is a schema error). It is compiled as `/<pattern>/<flags>u`: every `/` not preceded by a backslash is escaped, and UTF-8 mode is always on. The pattern is matched against the whole input.
- `match.type` `language`: `languages` (at least one, unique) are the allowed languages; the rule matches when the effective language of the turn is **not** among them. The language of a conversation is fixed at creation, so such a rule decides every turn of the conversation alike; in the agent chat it follows the request's `language`.
- `outcome`: `continue`, `answer` or `refuse`.
- `template`: the name of a template; required for `answer` and `refuse`, null or absent for `continue`.

**Evaluation.** The rules are evaluated in list order against the user input only: the turn's `content`, in the agent chat the `content` of the last `user` message; never the history, the instructions or retrieved context. The first matching rule decides. `continue` ends the evaluation and the turn runs as usual (a later rule that would match is not consulted); `answer` and `refuse` end the turn with the rendered template. Without a match the turn runs as usual.

**Runtime failures.** A rule whose regular expression fails at runtime (PCRE backtrack limit, JIT stack limit, invalid UTF-8) counts as no match, and evaluation continues with the next rule. The failure is logged at warning level with the context `agent` (slug), `version` (number), `ruleIndex`, `ruleName` and `pregError`. The bound is the PHP runtime's configuration, by default `pcre.backtrack_limit` 1000000 and `pcre.jit` 1; the bundle calls no `ini_set()` and never truncates the input. Under JIT a runaway pattern reports the JIT stack limit rather than the backtrack limit; both mean no match. The `maxLength` of 1000 on the pattern is a guard, not a proof against catastrophic backtracking.

### Templates

`templates` maps a template name to texts per language tag. A name matches `^[A-Za-z_][A-Za-z0-9_]*$`. The names `frame`, `limitReason`, `turnLimitReason`, `forcedCloseFallback`, `injectionRefusal` and `unanswerableRefusal` are reserved slots, used by the runtime itself and never by a rule (a rule that references one is a publish error): a frame around the final answer, the texts of the `limit` records and events, the answer of a failed or empty forced close (see [Output templates](#output-templates)) and the refusal texts of the answer gates (see [Answer gates](#answer-gates)). A version without them behaves as without templates. A rule's template is looked up in the effective language, else in `defaultLanguage`, whose text publish guarantees.

### Placeholders in templates

Templates use the placeholder syntax of the instructions, `{{name}}`. Allowed names are `date`, `language`, `agentName` and the keys of `startSchema.properties` (not `patternProperties` or `additionalProperties`), plus the context of the template: in every template that is not a reserved slot `rule` (the rule name, empty without one) and `outcome` (`answer` or `refuse`), which take precedence over a variable of the same name; in the slots `frame` → `answer`, `limitReason` → `toolCalls`, `maxToolCalls`, `turnLimitReason` → `turn`, `maxUserTurns`, and `forcedCloseFallback`, `injectionRefusal` and `unanswerableRefusal` → none. Any other name is a publish error. A slot value wins over a caller variable of the same name, as `rule` and `outcome` do.

The two places that take placeholders treat a missing value differently, on purpose: a template is shown to the user, and a declared but optional variable must not turn a fixed answer or a refusal into an error.

| | Instructions | Templates |
|---|---|---|
| Names checked | at the turn only (an unknown name has no value) | at publish, per template and language |
| Declared variable without a value | 422 at `variables/<name>` `required by the instructions.`, before any provider call (see [Placeholders and variables](conversations.md#placeholders-and-variables)) | renders as empty text; never an error |

### Publish checks of rules and templates

The candidate schema rejects structure errors on `POST`, `PATCH` and publish (an unknown `match.type` or `outcome`, a flag outside `imsx`, a missing type field, a field of another type, a template name outside the pattern; an empty language map under a template name is reported as a type error). Publish then collects every rule and template violation in one 422:

| `propertyPath` | Violation |
|---|---|
| `candidate/rules/<i>/match/pattern` | the pattern does not compile; the message carries the PCRE error |
| `candidate/rules/<i>/match/languages/<j>` | the language is not one of the agent's `languages` |
| `candidate/rules/<i>/template` | `answer` or `refuse` without a template, a template on `continue`, an unknown template or a reserved slot |
| `candidate/templates/<name>` | no text for `defaultLanguage` |
| `candidate/templates/<name>/<lang>` | a language outside `languages`, or a placeholder not available in this template (the message names it and lists the available ones) |
| `candidate/templates/frame/<lang>` | the text does not contain `{{answer}}` exactly once (`The template "frame" must contain the placeholder "{{answer}}" exactly once (found N).`) |
| `candidate/templates/injectionRefusal`, `candidate/templates/unanswerableRefusal` | the gate (`injectionGuard`, `answerabilityCheck`) is on and the slot has no non-empty text for `defaultLanguage` (see [Answer gates](#answer-gates)) |

### Behaviour per path

| Path | A turn a rule decided |
|---|---|
| `POST /conversations/{id}/messages` | 201 with the rule record; stored: the user record and the rule record (kind `rule_answer` or `rule_refusal`, see [Records](conversations.md#records)) |
| `POST /conversations/{id}/stream` | `sources` (empty), `rule`, `done`; the same two records (see [Rules in the stream](conversations.md#rules-in-the-stream)) |
| anonymous conversation with a released agent | as the two routes above; the anonymous limits apply as usual |
| `POST /agents/{id}/chat` | 200 with the rendered text as `answer` and the `rule` object; nothing stored (see [Agent chat](agents.md#agent-chat)) |

**Counting and history.** A ruled turn counts as a turn and uses no tokens: `turnCount` +1, `tokensUsed` +0, and it closes the conversation at `maxUserTurns` or the anonymous turn limit like any turn (see [User-turn limit](conversations.md#user-turn-limit)). In the history of later turns a refusal is never replayed: the model sees neither the refused input nor the refusal. A fixed answer is replayed as a normal user/assistant pair with the rendered text.

The kinds and close reasons `rule_answer` and `rule_refusal` fit the existing `VARCHAR(20)` columns; the feature needs no migration.
## Output templates

The four reserved slots of `templates` act on every agent path: the synchronous and streamed turns of an agent conversation, anonymous conversations with a released agent and `agent_chat`. Like any template they are looked up in the effective language, else in `defaultLanguage`, and rendered with the placeholders of [Placeholders in templates](#placeholders-in-templates): a missing caller variable renders as empty text, and a slot value wins over a caller variable of the same name. A version without them sends its instructions byte for byte unchanged. Paths without an agent (`/chat`, conversations created without an agent) keep the English texts and have neither frame nor fallback.

```json
{
  "templates": {
    "frame": {"de": "{{answer}}\n\nIhr Team von {{agentName}}", "en": "{{answer}}\n\nYour {{agentName}} team"},
    "limitReason": {"de": "Werkzeuglimit {{maxToolCalls}} nach {{toolCalls}} Aufrufen erreicht.", "en": "Tool limit of {{maxToolCalls}} reached after {{toolCalls}} calls."},
    "turnLimitReason": {"de": "Letzte Runde ({{turn}} von {{maxUserTurns}})."},
    "forcedCloseFallback": {"de": "Dazu kann ich gerade keine Antwort geben.", "en": "I cannot answer this right now."}
  }
}
```

### Frame

`frame` wraps the final answer. Its text must contain `{{answer}}` exactly once (whitespace inside the braces is tolerated), checked at publish for every language (see [Publish checks of rules and templates](#publish-checks-of-rules-and-templates)). The other placeholders are rendered and the text is split at `{{answer}}` into `prefix` and `suffix`; either may be empty, and a value that itself contains `{{answer}}` never moves the split. The answer itself is never framed: the stored `content`, the message replayed to the model in later turns and the `answer` of `agent_chat` stay unframed, and the frame is delivered next to it:

- the final record gets `frame` `{prefix, suffix}` (see [Records](conversations.md#records)) when it is kind `text`, status `complete` and its close reason is not `terminal_tool`: a normal answer, a forced answer (`forced_bound`, `user_turn_limit`) and a [fallback answer](#forced-close-fallback) are framed, schema, terminal-tool, rule, `error` and `aborted` records are not;
- the streamed turn sends one `frame` event `{messageId, prefix, suffix}` after the run's last event and before `done` (see [Frame in the stream](conversations.md#frame-in-the-stream));
- `agent_chat` returns `frame` next to the unframed `answer`, null for schema, terminal-tool and rule answers.

Clients show `prefix + content + suffix`. A client that ignores `frame` shows the unframed answer.

### Limit texts

`limitReason` replaces the reason of a reached tool-call bound ("Tool-call limit of N reached after M calls; the model was asked to answer.") and takes `toolCalls` (the executed calls when the bound was reached, parallel calls counted) and `maxToolCalls` (the bound). `turnLimitReason` replaces the reason of the last allowed user turn ("User-turn limit of N reached: this is the last turn of the conversation; the model was asked to answer.") and takes `turn` (the 1-based number of this turn) and `maxUserTurns`. The rendered text is the `content` of the `limit` record and the `reason` of the `limit` or `turn_limit` event; without the template the English text stays byte for byte. The closing instruction that a forced close in the modes `tool_choice` and `fallback` appends to the system prompt (`ForcedClose::INSTRUCTION`, `ForcedClose::TURN_LIMIT_INSTRUCTION`, see [The turn](conversations.md#the-turn)) is addressed to the model and stays English.

### Forced-close fallback

`forcedCloseFallback` (no slot placeholders) answers a forced close that produced no answer, at the tool-call bound and on the last allowed user turn alike: the forced step called a non-terminal tool or its forced terminal call failed (`ForcedCloseFailedException`), or the forced answer was empty. Instead of failing or ending with an empty answer, the turn succeeds with the rendered fallback:

- **Records:** the earlier steps and the `limit` record as before, the text the forced step wrote before its tool call (if any), then the final record: kind `text` (also on a version with `responseSchema`, with `structured` null), status `complete`, the fallback in `content`, `closeReason` `user_turn_limit` or `forced_bound` by the usual precedence, `providerPayload` `{step, part: "fallback", mode}` without `message`; no `error` record. An empty forced answer is replaced by this record, not kept next to it.
- **History:** the turn is not replayed to the model in later turns (there is no message to replay, and a discarded tool call has no result), as for a failed turn.
- **Stream:** `…, limit` or `turn_limit`, the `token` events the forced step sent before its tool call, one `token` with the whole fallback (none when it renders empty), `frame` when the version has a `frame` template, `done` with `status` `complete` and the close reason in `closeReason`.
- **`agent_chat`:** 200 with the fallback as `answer`, `forced` true, `structured` and `schemaErrors` null, and `frame` as for any text answer.

Other failures (deadline, cancellation, provider error) keep their path. Without the template a failed forced close still ends with the `error` record, and an empty forced answer stays empty.

The column `neuron_message.frame` comes with the migration `Version20261003203019`; existing records keep null.
## Answer gates

Three optional gates around the answer of an agent turn, each switched per agent version and off by default: the **prompt-injection guard** (`injectionGuard`) before retrieval, the **answerability check** (`answerabilityCheck` with `answerabilityVotes`) between retrieval and answer, and **follow-up suggestions** (`followUps`) after a complete text answer. Each gate is a separate provider call on the version's provider and model. The gates live in `Conversation\Gate\`: `TurnGates` is the single entry point with one hook per gate, and `GateRun` drives the hooks for one turn on every agent path, so a gate cannot be wired into one path only.

### Configuration

| Candidate key | Type, default | Effect |
|---|---|---|
| `injectionGuard` | boolean, false | the prompt-injection guard runs on every turn (see [Prompt-injection guard](#prompt-injection-guard)) |
| `answerabilityCheck` | boolean, false | the version's model decides whether the retrieved context answers the question (see [Answerability](#answerability)); inactive for a version without collections |
| `answerabilityVotes` | 1, 3, 5 or 7, 1 | votes of the answerability check, a strict majority of unanswerable votes refuses; another value is a schema error (422 at `candidate/answerabilityVotes`) |
| `followUps` | boolean, false | suggested follow-up questions after a complete text answer, stored on the answer record as `followUps`, streamed as `follow_ups` and returned by the agent chat (see [Follow-up suggestions](#follow-up-suggestions)) |

The keys are fixed by the version: in the body of `POST /conversations` with `agent` and of `POST /agents/{id}/chat` each answers 422 like every other version-fixed key (see [Creation with an agent](conversations.md#creation-with-an-agent) and [Agent chat](agents.md#agent-chat)). A version stored without the keys runs without gates: same records, events, usage and provider calls as a version with all gates off.

### Order within a turn

1. Pre-answer rules (see [Pre-answer rules and templates](#pre-answer-rules-and-templates)); a rule that answers or refuses ends the turn, and no gate runs.
2. Prompt-injection guard.
3. Retrieval.
4. Answerability check.
5. The answer (the model run with tools).
6. Follow-up suggestions, only after a complete text answer: not after a rule, a refusal, a schema or terminal-tool answer, a forced-close fallback, a failed turn or an empty answer.

A refusing gate ends the turn at its step; the later steps do not run.

### Refusal slots and publish checks

The reserved template slots `injectionRefusal` and `unanswerableRefusal` hold the refusal texts of the two refusing gates. They supply no placeholders of their own; `date`, `language`, `agentName` and the properties of `startSchema` are available as in every template (see [Placeholders in templates](#placeholders-in-templates)). A refusal uses the slot's text in the effective language, else in `defaultLanguage`, else the bundle's English default (`Conversation\Gate\GateClose::DEFAULT_TEXTS`: "I cannot process this request." and "I cannot answer this question from the available sources."), which only a version stored without the slot can reach.

```json
{
  "injectionGuard": true,
  "templates": {
    "injectionRefusal": {"de": "Diese Anfrage kann {{agentName}} nicht bearbeiten.", "en": "{{agentName}} cannot process this request."}
  }
}
```

Publish answers 422 at `candidate/templates/injectionRefusal` when `injectionGuard` is on and the slot has no non-empty text for `defaultLanguage`, and at `candidate/templates/unanswerableRefusal` likewise for `answerabilityCheck`. A slot that exists without a `defaultLanguage` entry is reported once, by the template check at the same path. A rule that references either slot is rejected at `candidate/rules/<i>/template` like any reserved slot. Both names are reserved: a candidate whose rule references a template called `injectionRefusal` or `unanswerableRefusal` does not pass publish.

### Prompt-injection guard

With `injectionGuard` on, `Conversation\Gate\InjectionGuard` asks the version's model whether the current user message is a prompt-injection attempt: whether it tries to override, ignore or reveal the instructions, change the assistant's role or rules, smuggle in instructions or extract internal data. Ordinary questions, including critical, rude, off-topic or security-related ones, are meant to pass. Its only input is the user message of the turn (in the agent chat the `content` of the last `user` message): no history, no instructions, no retrieved context, no tool results.

The call (`Conversation\Gate\GateCall`) uses `ProviderFactory::chatProvider()` with the version's provider connection and model, the fixed English system prompt `InjectionGuard::SYSTEM_PROMPT`, no tools (a tool choice is cleared), no history and the provider's default sampling (the version's `temperature` and `maxTokens` do not apply). It calls `chat()`, never `structured()`, with one user message: the marker `InjectionGuard::MARKER` (`Message to check for prompt injection:`), a space and the user message. The reply must contain one JSON object `{"injection": true|false, "reason": "…"}`; code fences and text around the object are tolerated, and `injection` must be a boolean.

- **Refusal** (`injection` true): no retrieval (nothing is embedded) and no answer call. The turn stores the user record and one `injection_refusal` record (see [Records](conversations.md#records)); the synchronous turn answers 201 with it, the streamed turn sends `sources` (empty), `gate` and `done` (see [Gates in the stream](conversations.md#gates-in-the-stream)), and the agent chat answers 200 with `gate` (see [Agent chat](agents.md#agent-chat)).
- **Pass** (`injection` false): the turn continues; the outcome and the guard's tokens go onto the turn's final record.

### Answerability

With `answerabilityCheck` on and at least one collection in the version, `Conversation\Gate\AnswerabilityCheck` asks the version's model, after retrieval and before the answer, whether the retrieved context suffices to answer the current question. Its input is the current user message (in the agent chat the `content` of the last `user` message), the previous user question (the last earlier user record of the conversation, refused turns excluded because they are never replayed; in the agent chat the `user` message before the last one), so that a follow-up such as "and the second one?" is read in context, and the chunks that would be sent to the answer (after the context cap and the expansion), numbered and with their source. No instructions, no assistant answers and no tool results go in. A version without collections makes no call; a version with collections whose retrieval finds nothing still runs the check, with the context `(none)`.

The calls use `GateCall` like the guard: the version's provider connection and model, the fixed English system prompt `AnswerabilityCheck::SYSTEM_PROMPT`, no tools, no history and the provider's default sampling, not the version's `temperature`. The user message is the preamble (`Previous user question: …` when there is one, then `Retrieved context:` with the chunks), then the marker `AnswerabilityCheck::MARKER` (`Question to check for answerability:`), a space and the current question, last; a fake-provider fixture keyed by the marker, a space and the question answers every vote of that question. The reply must contain one JSON object `{"answerable": true|false, "reason": "…"}`, with the same tolerance as the guard; `answerable` must be a boolean.

- **Votes.** `answerabilityVotes` calls run one after the other, always all of them (no early stop); the deadline and, in the streamed turn, the cancel flag are checked before each one.
- **Majority.** The check refuses only when more than half of the configured votes say unanswerable (2 of 3, 3 of 5, 4 of 7). A failed vote (provider error, unparsable verdict, skipped because the turn asked to stop) counts as answerable, so failures can only tip the check towards the answer; when every vote failed, the check failed open (see [Fail-open](#fail-open)).
- **Refusal:** no answer call. The turn stores the user record and one `unanswerable_refusal` record with the text of the slot `unanswerableRefusal` and `sources` `[]` (a refusal shows no sources: the retrieved chunks did not answer the question; see [Records](conversations.md#records)); the synchronous turn answers 201 with it, the streamed turn sends `sources` (`[]`), `gate` with `gate` `answerability` and `done` (see [Gates in the stream](conversations.md#gates-in-the-stream)), and the agent chat answers 200 with `gate` `{gate: "answerability", kind: "unanswerable_refusal", template: "unanswerableRefusal"}` and `sources` `[]` (see [Agent chat](agents.md#agent-chat)).
- **Pass:** the turn continues with the same context; the outcome and the check's tokens go onto the turn's final record.

The payload `providerPayload.gates.answerability` is `{verdict, reason, votes, failure?, usage}`: `votes` lists every vote as `{verdict, reason, failure?}` in call order (a failed vote as `pass` with its `failure` and reason null), `reason` is that of the first decided vote on the winning side, `failure` is present only when every vote failed, and `usage` sums the tokens of all votes. A refused turn counts like the guard's refusal (see [Accounting](#accounting)).

### Follow-up suggestions

With `followUps` on, `Conversation\Gate\FollowUpGenerator` (the hook `TurnGates::afterAnswer()`, driven by `GateRun::finish()`) asks the version's model for at most three questions the user is likely to ask next. It runs after the answer and before the turn's records are built, and only on a complete text answer (`GateRun::isCompleteTextAnswer()`): not on a failed turn, a turn a rule decided or a gate refused, a terminal-tool answer, an answer with a response schema, a forced-close fallback or an empty answer. A forced answer of the tool-call bound or of the last allowed user turn is a text answer and gets suggestions.

The call is a `GateCall` like the guard's: the version's provider connection and model, the fixed English system prompt `FollowUpGenerator::SYSTEM_PROMPT`, no tools, no history and the provider's default sampling, one `chat()` call. Its user message is a preamble (the context chunks sent with the turn, only when there are any, the answer and the line `Language of the follow-up questions: <tag>` with the turn's effective language), a blank line, then the marker `FollowUpGenerator::MARKER` (`Question to suggest follow-up questions for:`), a space and the user message the answer replied to. The prompt asks for questions from the user's point of view in that language, answerable from the context when there is one. The reply must contain one JSON object `{"followUps": ["…", …]}`; code fences and text around the object are tolerated as for the guard.

The list is normalised by `FollowUpGenerator::normalise()`: entries that are not strings are dropped, each entry is trimmed and cut to 200 characters (`MAX_LENGTH`), empty entries and exact duplicates are dropped, and at most 3 (`MAX_FOLLOW_UPS`) are kept in the model's order.

The gate never refuses and never fails the turn. A provider error, a reply without a `followUps` list, or a stop before the call (a passed turn deadline or, in the streamed turn, a cancel request) gives `[]` with a failure note under `providerPayload.gates.followUps.failure` (`provider_error: <message>`, `unparsable_verdict`, `stopped` or `stopped: <message>`), and the answer stays `complete`. A list without a usable entry gives `[]` without a note.

- **Record.** The final record's `followUps` (see [Records](conversations.md#records)): null when the gate did not run (off, or an ineligible turn), `[]` when it ran and failed or produced nothing, else the list. The synchronous turn returns it with the final record.
- **Stream.** `follow_ups` `{messageId, followUps}` after `frame` (if any) and directly before `done`, only for a `complete` final record with a non-empty list (see [Gates in the stream](conversations.md#gates-in-the-stream)).
- **Agent chat.** `followUps` in the response, with the same null, `[]` and list semantics (see [Agent chat](agents.md#agent-chat)).
- **History.** The suggestions are never replayed into the history of later turns; a client that sends one as the next question sends an ordinary user message.
- **Tokens.** The call's tokens are listed as `usage.gates.followUps` and count like every gate's (see [Accounting](#accounting)), also when the call failed but the provider reported tokens.

### Records, reason and usage

The refusal record is the turn's only assistant record: kind and `closeReason` `injection_refusal` or `unanswerable_refusal`, status `complete`, the refusal text in `content`, `sources` `[]` for both gates, no `frame`. It is never replayed into the history of later turns, so the model sees neither the refused input nor the refusal, and it is never framed. Both kinds fit the `VARCHAR(20)` columns `kind`, `close_reason` and the stream event `type` (`unanswerable_refusal` has exactly 20 characters); no migration.

The gate's reason is internal. It is stored only on the final record of every turn on which a gate ran (refused, passed or failed open), under `providerPayload.gates.<gate>` (`injection`, `answerability`, `followUps`) as `{verdict, reason, votes?, failure?, usage}`: `verdict` `pass` or `refuse`, `reason` the model's sentence or null, `votes` the single votes of a voting gate (the answerability check), `failure` the note of a gate that failed open, `usage` `{input_tokens, output_tokens}`. `providerPayload` is serialized only on `GET /messages/{id}` for holders of `neuronai:conversation:read_payload` (see [Permissions](permissions.md)): never in `message:read` lists, the turn response, the stream, the agent chat response or for a capability token.

The final record's `usage` includes the gate tokens in `input_tokens` and `output_tokens` and lists them per gate under `usage.gates.<gate>` as `{input_tokens, output_tokens}`, so the record usages of a turn sum to the turn total. `done.usage` and the agent chat's `usage` have the same shape.

### Accounting

Gate tokens are part of the turn total (`TurnResult::totalUsage()`) and count wherever the turn's tokens count: `Conversation.tokensUsed`, the anonymous token budget, `done.usage`, the agent chat's `usage`, the `tokensInput` and `tokensOutput` of an evaluation result (read from the final record, the per-gate share is not added twice) and the run's `tokensTotal`. A refused turn counts like a ruled one plus its gate tokens: `turnCount` +1, closing at `maxUserTurns` with `user_turn_limit` (without a `limit` record, see [User-turn limit](conversations.md#user-turn-limit)) and at the anonymous turn and token limits with `turn_limit` and `token_limit`. A refused evaluation question is a `completed` result.

Each gate costs provider calls: the guard one per turn, sent before retrieval, so it also delays the first `token` of a streamed turn; the answerability check `answerabilityVotes` calls per turn, sent one after the other after retrieval, so they add up before the first `token`; the follow-up gate one per complete text answer, sent after the answer, so it delays `frame`, `follow_ups` and `done` of a streamed turn and the response of a synchronous turn or agent chat, but not the `token` deltas. A turn with all three gates on makes up to 1 + 7 + 1 extra calls (guard, seven answerability votes, follow-ups).

### Fail-open

A gate that cannot decide lets the turn continue as if it had passed: a provider error, a reply without a usable verdict, or a gate call skipped because the turn asked to stop. The failure is logged at warning level (`Answer gate "<gate>" failed open: <failure>`, with provider, connection, model and the first 500 characters of an unusable reply) and noted in the payload as `failure`: `provider_error: <message>`, `unparsable_verdict` or `stopped`. Tokens the provider reported for a failed call still count. The guard therefore protects nothing while its provider is unreachable or answers in another shape.

### Deadline and cancel

The gate calls of a turn share the turn deadline `turn.deadline_seconds`, counted from the start of the turn's gate run, not from the first gate call. Before every gate call the deadline is checked and, in the streamed turn, the cancel flag: a cancel request ends the turn as `aborted` (`done` with `status: "aborted"`), a passed deadline as an `error` turn, as in the run; in the agent chat a passed deadline fails the call like a deadline of the run. The follow-up gate is the exception: it runs after a complete answer, so a cancel request or a passed deadline before its call gives `followUps` `[]` with the failure `stopped` (see [Follow-up suggestions](#follow-up-suggestions)) and the answer stays. A gate call in flight is not interrupted; its HTTP timeout is that of every provider call. The answer run keeps its own deadline observer, started when the run starts, so a turn with gates can last up to the time of its gate calls plus the deadline.

### Paths

| Path | Gates |
|---|---|
| `POST /conversations/{id}/messages` of an agent conversation | run; a refusal answers 201 with the refusal record |
| `POST /conversations/{id}/stream` of an agent conversation | run inside the streamed turn; a refusal sends `sources`, `gate`, `done` |
| anonymous conversation with a released agent | as the two routes above; the anonymous limits count the gate tokens |
| `POST /agents/{id}/chat` | run; a refusal answers 200 with `gate`; nothing stored |
| `Chat\AgentRunner` without a request | run unless the options set `gates: false`; a refusal returns the result with `gate`, as the agent chat |
| evaluation batch run, single execution, conversation replay | run (they use the synchronous or streamed turn, see [Evaluation](evaluation.md#evaluation)) |
| conversations without an agent, `/chat`, the judge, retrieval-only runs and the retrieval measurement of a run | no gates |

### Answer gate limitations

- **No claim about effectiveness.** The guard is the version's own model classifying one message with a fixed prompt. Its detection and false-positive rates are not measured on any model, and a determined attacker may phrase an injection that passes; it is a filter, not a security boundary. A false positive refuses an ordinary question; the refusal text is the only feedback the user gets.
- **The user message only.** Injections spread over several turns, hidden in retrieved documents or in tool results (indirect injection) are not checked.
- **Fail-open.** A provider error or an unparsable verdict disables the guard for that turn (see [Fail-open](#fail-open)).
- **English prompt.** The system prompt of the guard is English and not configurable per version; the model's reason is free text in whatever language it chooses and may quote the user message, so `providerPayload` can hold personal data from the input.
- **Answerability sees one question back.** The check reads the current and the previous user question and the retrieved chunks only. An answer that relies on earlier history, on the previous assistant answer or on tool results (MCP) is refused falsely when the chunks do not carry it; a version whose answers come mainly from tools should keep the check off.
- **Empty retrieval usually refuses.** A version with collections whose retrieval finds nothing still runs the check, with the context `(none)`, and the model then mostly votes unanswerable, even for small talk or questions the instructions would cover.
- **Answerability cost.** Up to seven extra sequential calls per turn on the version's model, before the answer; the votes use the provider's default sampling, so a single vote (`answerabilityVotes` 1) can flip between identical turns.
- **Unchecked suggestions.** The follow-up questions are the model's proposal; whether the context can answer them is not verified, and the system prompt is English and not configurable per version.
- **No gate counts.** Evaluation runs do not aggregate refusals per gate; read them from the `closeReason` of the result conversations' final records.

See also: [agents.md](agents.md), [conversations.md](conversations.md), [evaluation.md](evaluation.md)
