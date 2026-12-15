<?php

// file generated with AI assistance: Claude Code - 2026-11-27 22:48:58 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Chat;

use NeuronAI\Tools\ToolInterface;
use NeuronAI\Tools\ToolPropertyInterface;

/**
 * A per-run guard on one argument of every tool call, for a tool server
 * whose credentials see more tenants than the caller: the caller names,
 * per tool, the one argument that identifies the tenant or project a call
 * concerns, and the values the run may use. Passed as
 * {@see AgentRunOptions::$toolGuard}, it makes {@see AgentRunner} replace
 * every tool of the run by a {@see GuardedTool}; a call that does not
 * concern an allowed value is refused in code, before the tool runs (for an
 * MCP tool: before handshake and `tools/call`), and returned to the model
 * as a tool error. The run goes on; refused calls count against the
 * tool-call bound like any other call.
 *
 *     $guard = new ToolArgumentGuard(['list_issues' => 'project', 'get_issue' => 'project'], ['acme/app', '42']);
 *     $runner->run($agent, $messages, new AgentRunOptions(toolGuard: $guard));
 *
 * The decision ({@see refusal()}) is fail-closed:
 *  - a tool without an entry in the map is refused, also a tool that has
 *    no such argument at all or two of them (there is no exception list);
 *  - an argument the tool's schema does not declare is refused: the
 *    framework would drop its value before the call;
 *  - a missing argument (absent or null) is refused;
 *  - only an `int` or a `string` is a value; `bool`, `float`, arrays,
 *    objects are refused;
 *  - the value, as a string, must equal an allowed value exactly: no trim,
 *    no case folding, no URL decoding. Which spellings are valid is
 *    entirely the allowed set (an allowed `42` matches int 42 and string
 *    "42"; `group%2Fproject` or another letter case only when listed). An
 *    empty set refuses every call.
 * The check runs on the values as cast by the tool's declared property
 * types (a `string` property turns int 42 into "42", an `integer` property
 * "42" into 42), i.e. on what the tool itself would receive.
 *
 * Additional arguments ({@see $additionalArguments}, optional): a tool
 * that names a second tenant or project (a target next to a source) lists
 * these argument names next to its mapped argument. The mapped argument is
 * checked first, as above; then each additional argument, fail-closed: an
 * additional argument the tool's schema does not declare refuses the call;
 * absent or null is fine; any other value gets exactly the check of the
 * mapped argument (int or string, allowed as a string).
 *
 *     new ToolArgumentGuard(['move_issue' => 'project_id'], ['42'], ['move_issue' => ['target_project_id']]);
 *
 * Input rewrite ({@see $rewriter}, optional): a {@see ToolInputRewriter}
 * that {@see GuardedTool} asks after the guard allowed a call and before
 * the tool runs; {@see rewriteRefusal()} decides whether its result may be
 * used. The guard is asked again on the re-bound inputs.
 *
 * Allowed argument names ({@see $allowedArguments}, optional): per mapped
 * tool, the complete list of argument names a call may carry. A call of
 * such a tool is refused when any key of its inputs, as the model sent it
 * and whether the tool's schema declares it or not, is not on the list;
 * by name only, so a key whose value is null, false, `[]` or 0 counts as
 * sent. The names are checked right after the tool's entry in the map,
 * before its project arguments, so a call refused here never reaches the
 * rewriter; after a rewrite the guard (and with it this check) runs again.
 * The refusal names the argument only when the name consists of
 * `[A-Za-z0-9_.-]` and is at most 64 characters long, never its value. A
 * tool without a list carries any names, as without this option.
 *
 *     new ToolArgumentGuard(['create_note' => 'project_id'], ['42'], [], null, ['create_note' => ['project_id', 'title']]);
 *
 * This guard is unrelated to restricted MCP connections
 * ({@see \Dmstr\NeuronAiBundle\Mcp\McpConnectionRestriction}, permission
 * `neuronai:mcp_connection:use_restricted`) and to retrieval scopes
 * ({@see \Dmstr\NeuronAiBundle\Agent\RetrievalScope},
 * {@see \Dmstr\NeuronAiBundle\Mcp\Server\CollectionScopeResolver}): it
 * neither decides which connections or collections a version may use nor
 * changes them, it only checks the arguments of the calls of one run.
 */
final readonly class ToolArgumentGuard
{
    /** @var array<string, string> tool name => argument name */
    public array $arguments;

    /** @var list<string> the allowed values, as strings */
    public array $allowed;

    /** @var array<string, list<string>> tool name => further argument names checked like the mapped one */
    public array $additionalArguments;

    public ?ToolInputRewriter $rewriter;

    /** @var array<string, list<string>> tool name => complete list of the argument names a call may carry */
    public array $allowedArguments;

    /**
     * @param array<string, string> $arguments tool name => name of the argument that identifies the tenant or project
     * @param list<int|string>      $allowed   the values the run may use; compared exactly, as strings
     * @param array<string, list<string>> $additionalArguments tool name => further argument names that identify a tenant or project; absent or null passes, any other value must be allowed
     * @param ToolInputRewriter|null $rewriter may rewrite the inputs of an allowed call before the tool runs; null = no rewrite
     * @param array<string, list<string>> $allowedArguments tool name => complete list of the argument names a call may carry, including its mapped and additional arguments; a tool without a list carries any names
     *
     * @throws \InvalidArgumentException for an empty tool or argument name, an allowed value that is neither int nor string, or an invalid entry of $additionalArguments or $allowedArguments
     */
    public function __construct(array $arguments, array $allowed, array $additionalArguments = [], ?ToolInputRewriter $rewriter = null, array $allowedArguments = [])
    {
        foreach ($arguments as $tool => $argument) {
            if (!\is_string($tool) || '' === $tool || !\is_string($argument) || '' === $argument) {
                throw new \InvalidArgumentException('The tool argument guard maps non-empty tool names to non-empty argument names.');
            }
        }

        $values = [];
        foreach ($allowed as $value) {
            if (!\is_int($value) && !\is_string($value)) {
                throw new \InvalidArgumentException(\sprintf('An allowed value of the tool argument guard must be an int or a string, %s given.', get_debug_type($value)));
            }
            $values[] = (string) $value;
        }

        foreach ($additionalArguments as $tool => $names) {
            if (!\is_string($tool) || '' === $tool || !\array_key_exists($tool, $arguments)) {
                throw new \InvalidArgumentException('The additional arguments of the tool argument guard name only tools that have a mapped argument.');
            }
            if (!\is_array($names) || !array_is_list($names)) {
                throw new \InvalidArgumentException(\sprintf('The additional arguments of tool "%s" must be a list of argument names.', $tool));
            }
            foreach ($names as $name) {
                if (!\is_string($name) || '' === $name) {
                    throw new \InvalidArgumentException(\sprintf('The additional arguments of tool "%s" must be non-empty argument names.', $tool));
                }
                if ($name === $arguments[$tool]) {
                    throw new \InvalidArgumentException(\sprintf('The additional argument "%s" of tool "%s" is its mapped argument.', $name, $tool));
                }
            }
        }

        foreach ($allowedArguments as $tool => $names) {
            if (!\is_string($tool) || '' === $tool || !\array_key_exists($tool, $arguments)) {
                throw new \InvalidArgumentException('The allowed arguments of the tool argument guard name only tools that have a mapped argument.');
            }
            if (!\is_array($names) || !array_is_list($names)) {
                throw new \InvalidArgumentException(\sprintf('The allowed arguments of tool "%s" must be a list of argument names.', $tool));
            }
            foreach ($names as $name) {
                if (!\is_string($name) || '' === $name) {
                    throw new \InvalidArgumentException(\sprintf('The allowed arguments of tool "%s" must be non-empty argument names.', $tool));
                }
            }
            foreach ([$arguments[$tool], ...($additionalArguments[$tool] ?? [])] as $guarded) {
                if (!\in_array($guarded, $names, true)) {
                    throw new \InvalidArgumentException(\sprintf('The allowed arguments of tool "%s" must contain its guarded argument "%s".', $tool, $guarded));
                }
            }
        }

        $this->arguments = $arguments;
        $this->allowed = array_values(array_unique($values));
        $this->additionalArguments = $additionalArguments;
        $this->rewriter = $rewriter;
        $this->allowedArguments = $allowedArguments;
    }

    /**
     * Why the call of $tool with $inputs is refused, or null when it may
     * run.
     *
     * @param array<array-key, mixed> $inputs   the bound (cast) inputs of the call, undeclared keys included
     * @param list<string>            $declared the property names the tool's schema declares
     */
    public function refusal(string $tool, array $inputs, array $declared): ?string
    {
        $argument = $this->arguments[$tool] ?? null;
        if (null === $argument) {
            return \sprintf('Tool "%s" is refused: it is not available in this run.', $tool);
        }

        $refusal = $this->nameRefusal($tool, $inputs);
        if (null !== $refusal) {
            return $refusal;
        }

        $refusal = $this->argumentRefusal($tool, $argument, $inputs, $declared);
        if (null !== $refusal) {
            return $refusal;
        }

        foreach ($this->additionalArguments[$tool] ?? [] as $additional) {
            if (!\in_array($additional, $declared, true)) {
                return \sprintf('Tool "%s" is refused: it does not declare the argument "%s".', $tool, $additional);
            }
            if (null === ($inputs[$additional] ?? null)) {
                continue;
            }
            $refusal = $this->argumentRefusal($tool, $additional, $inputs, $declared);
            if (null !== $refusal) {
                return $refusal;
            }
        }

        return null;
    }

    /**
     * Why the argument names of $inputs refuse the call of $tool, or null
     * when they pass: with a list in {@see $allowedArguments}, every key
     * must be on it, by name only (a numeric key, which PHP keeps as an
     * int, as its string). The name is echoed only when it is short and
     * plain, never the value.
     *
     * @param array<array-key, mixed> $inputs
     */
    private function nameRefusal(string $tool, array $inputs): ?string
    {
        $names = $this->allowedArguments[$tool] ?? null;
        if (null === $names) {
            return null;
        }

        foreach (array_keys($inputs) as $key) {
            $name = (string) $key;
            if (\in_array($name, $names, true)) {
                continue;
            }

            return 1 === preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $name)
                ? \sprintf('Tool "%s" is refused: the argument "%s" is not accepted in this run.', $tool, $name)
                : \sprintf('Tool "%s" is refused: one of its arguments is not accepted in this run.', $tool);
        }

        return null;
    }

    /**
     * The guarded arguments of $tool: the mapped one first, then the
     * additional ones; empty for a tool not in the map.
     *
     * @return list<string>
     */
    public function guardedArguments(string $tool): array
    {
        $argument = $this->arguments[$tool] ?? null;

        return null === $argument ? [] : [$argument, ...($this->additionalArguments[$tool] ?? [])];
    }

    /**
     * Why the inputs $after, returned by the {@see $rewriter} for a call of
     * $tool with the bound inputs $before, refuse the call, or null when
     * the tool may run with them: the key set must be identical, the value
     * of every guarded argument strictly unchanged, and every other value
     * must keep its type (a string stays a string, a list a list of the
     * same length whose elements keep their types, recursively, a map
     * keeps its keys and the types of its values; nothing else changes
     * type, an object stays the same object).
     *
     * @param array<string, mixed> $before
     * @param array<array-key, mixed> $after
     */
    public function rewriteRefusal(string $tool, array $before, array $after): ?string
    {
        $keys = array_map(strval(...), array_keys($before));
        $rewrittenKeys = array_map(strval(...), array_keys($after));
        sort($keys, \SORT_STRING);
        sort($rewrittenKeys, \SORT_STRING);
        if ($keys !== $rewrittenKeys) {
            return \sprintf('Tool "%s" is refused: the rewritten input adds or removes arguments.', $tool);
        }

        $guarded = $this->guardedArguments($tool);
        foreach ($before as $name => $value) {
            $rewritten = $after[$name];
            if (\in_array((string) $name, $guarded, true)) {
                if ($rewritten !== $value) {
                    return \sprintf('Tool "%s" is refused: the rewritten input changes the argument "%s".', $tool, $name);
                }
                continue;
            }
            if (!self::keepsType($value, $rewritten)) {
                return \sprintf('Tool "%s" is refused: the rewritten input changes the type of the argument "%s".', $tool, $name);
            }
        }

        return null;
    }

    /**
     * Whether $after has the type of $before, recursively for arrays.
     */
    private static function keepsType(mixed $before, mixed $after): bool
    {
        if (\is_array($before)) {
            if (!\is_array($after) || array_is_list($before) !== array_is_list($after) || array_keys($before) !== array_keys($after)) {
                return false;
            }
            foreach ($before as $key => $value) {
                if (!self::keepsType($value, $after[$key])) {
                    return false;
                }
            }

            return true;
        }

        if (\is_object($before)) {
            return $after === $before;
        }

        return get_debug_type($before) === get_debug_type($after);
    }

    /**
     * Why the value of $argument refuses the call of $tool, or null when it
     * passes: the argument must be declared, present (not null), an int or
     * a string, and allowed as a string.
     *
     * @param array<string, mixed> $inputs   the bound (cast) inputs of the call
     * @param list<string>         $declared the property names the tool's schema declares
     */
    private function argumentRefusal(string $tool, string $argument, array $inputs, array $declared): ?string
    {
        if (!\in_array($argument, $declared, true)) {
            return \sprintf('Tool "%s" is refused: it does not declare the argument "%s".', $tool, $argument);
        }

        $value = $inputs[$argument] ?? null;
        if (null === $value) {
            return \sprintf('Tool "%s" is refused: the argument "%s" is missing.', $tool, $argument);
        }

        if (!\is_int($value) && !\is_string($value)) {
            return \sprintf('Tool "%s" is refused: the argument "%s" must be a string or an integer.', $tool, $argument);
        }

        if (!\in_array((string) $value, $this->allowed, true)) {
            return \sprintf('Tool "%s" is refused: the value of the argument "%s" is not allowed in this run.', $tool, $argument);
        }

        return null;
    }

    /**
     * {@see refusal()} for a tool with its inputs bound.
     */
    public function refusalFor(ToolInterface $tool): ?string
    {
        return $this->refusal(
            $tool->getName(),
            $tool->getInputs(),
            array_map(static fn (ToolPropertyInterface $property): string => $property->getName(), $tool->getProperties()),
        );
    }

    /**
     * Every tool of $tools, guarded, in the same order.
     *
     * @param list<ToolInterface> $tools
     *
     * @return list<GuardedTool>
     */
    public function guard(array $tools): array
    {
        return array_values(array_map(fn (ToolInterface $tool): GuardedTool => new GuardedTool($tool, $this), $tools));
    }
}
