<?php

// file generated with AI assistance: Claude Code - 2026-12-14 20:22:08 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Chat;

/**
 * Thrown by a {@see ToolInputRewriter} to refuse one tool call. The message
 * is the reason given to the model: {@see GuardedTool} returns it verbatim
 * as the tool error, and the tool does not run. Keep it free of secrets and
 * of values the model must not learn.
 */
final class ToolInputRefused extends \RuntimeException
{
}
