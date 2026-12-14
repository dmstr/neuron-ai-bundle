<?php

// file generated with AI assistance: Claude Code - 2026-12-14 20:22:08 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Chat;

/**
 * A hook of {@see ToolArgumentGuard} that may rewrite the inputs of a tool
 * call after the guard has allowed it and before the tool runs, passed as
 * the guard's last constructor argument. The bundle does not know what a
 * rewrite means; the host decides (for example, what free text may
 * contain).
 *
 * {@see GuardedTool} validates every result and refuses the call (a tool
 * error, the tool does not run) unless the result keeps the key set, keeps
 * the value of every guarded argument of the tool strictly unchanged and
 * keeps the type of every changed value: a string stays a string, a list
 * stays a list of the same length whose elements keep their types
 * (recursively), nothing else changes type. A call whose input the tool
 * already rejected never reaches the rewriter.
 */
interface ToolInputRewriter
{
    /**
     * The inputs the call of $tool shall run with.
     *
     * @param array<string, mixed> $inputs the bound (cast) inputs of the call
     *
     * @return array<string, mixed>
     *
     * @throws ToolInputRefused to refuse the call; the message is the reason given to the model
     */
    public function rewrite(string $tool, array $inputs): array;
}
