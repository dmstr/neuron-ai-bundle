<?php

// file generated with AI assistance: Claude Code - 2026-11-27 22:41:45 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Chat;

use Dmstr\NeuronAiBundle\Agent\VersionTurnMapper;

/**
 * The per-run options of {@see AgentRunner}: the caller values the version
 * is mapped with and the switches of the run. The defaults are those of
 * `POST /agents/{id}/chat` without `variables`, `language` and
 * `maxToolCalls`: default language, no variables, the resolved tool-call
 * bound, pre-answer rules and answer gates on.
 *
 * `variables`, `language` and `maxToolCalls` are passed to
 * {@see VersionTurnMapper::map()}; an entry that starts from an already
 * mapped configuration ignores them. `toolGuard` applies to every entry:
 * with a guard, every tool of the run is checked by it
 * ({@see ToolArgumentGuard}); null, the default, runs the tools unchanged.
 *
 * `systemBlock` gives this one run an additional system block next to the
 * version's instructions, for a caller that passes structured context of
 * the run (an event, a record, the state of a process) without changing
 * the version and without adding a message. It reaches the answer call
 * only, verbatim, as a text block of its own in the system prompt: after
 * the instructions block (neuron-ai's default instructions when the run
 * has no instructions, context or schema instruction) and before the
 * blocks added during the run (toolkit guidelines, forced close). It is
 * never part of the instructions block, of a message or of the reported
 * instructions, and the pre-answer steps (rules, injection guard,
 * answerability check, follow-up questions) never see it. Null or a
 * string that is empty after trim() means no block; such a run is the run
 * without the option. Only PHP callers set it: no REST field maps to it.
 */
final readonly class AgentRunOptions
{
    /**
     * @param array<string, mixed> $variables    placeholder values of the instructions, validated against the version's `startSchema`
     * @param string|null          $language     null: the version's default language
     * @param int|null             $maxToolCalls request bound; may only lower the resolved limit
     * @param bool                 $rules        whether the version's pre-answer rules run on the last user message
     * @param bool                 $gates        whether the version's answer gates run ({@see ChatService::chatConfigured()})
     * @param ToolArgumentGuard|null $toolGuard  checks the mapped (and any additional) arguments of every tool call of the run, optionally with an input rewriter; null = no guard
     * @param string|null          $systemBlock  an additional system block of this run, sent verbatim; null or blank = none
     */
    public function __construct(
        public array $variables = [],
        public ?string $language = null,
        public ?int $maxToolCalls = null,
        public bool $rules = true,
        public bool $gates = true,
        public ?ToolArgumentGuard $toolGuard = null,
        public ?string $systemBlock = null,
    ) {
    }
}

// - revised 2026-11-27 (tool argument guard)
