<?php

// file generated with AI assistance: Claude Code - 2026-11-27 22:48:58 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Chat;

use NeuronAI\Exceptions\ToolException;
use NeuronAI\Tools\Tool;
use NeuronAI\Tools\ToolInterface;
use NeuronAI\Tools\ToolOutput;
use NeuronAI\Tools\ToolPropertyInterface;

/**
 * Wrapper around one tool of a run under a {@see ToolArgumentGuard}
 * (decoration, not inheritance, like
 * {@see \Dmstr\NeuronAiBundle\Artifact\ArtifactTool}: any
 * {@see ToolInterface} can be guarded, an MCP tool or not, and every method
 * the agent loop and the provider mappers use is delegated: name,
 * description, properties, input schema, inputs, call id, run key,
 * approval).
 *
 * {@see execute()} asks the guard about the inputs the wrapped tool has
 * bound, i.e. the values already cast by its declared property types,
 * before the wrapped tool runs. A refused call never reaches the wrapped
 * tool, so an MCP tool neither connects nor sends; its result is
 * `ToolOutput::error()` with the guard's reason, never a thrown exception,
 * and the run goes on.
 *
 * With a {@see ToolArgumentGuard::$rewriter}, an allowed call is then
 * handed to the rewriter:
 *  - a call whose input the wrapped tool rejected while binding (neuron-ai
 *    `Tool::$invalidInput`, which every `setInputs()` resets) never
 *    reaches the rewriter: its result is the tool's own input error and
 *    the tool does not run, so a rewrite can never turn an invalid call
 *    into a valid one;
 *  - a {@see ToolInputRefused} from the rewriter becomes the tool error
 *    with its message; any other exception a tool error with a generic
 *    reason, without its message;
 *  - the result must pass {@see ToolArgumentGuard::rewriteRefusal()};
 *  - only a changed result is re-bound on the wrapped tool
 *    (`setInputs()`, on the per-call clone), and only on a neuron-ai
 *    `Tool`, whose input state can be read (any other tool is refused when
 *    its input would change); then the input state and the guard are
 *    checked again before the wrapped tool runs.
 * In each refused case the wrapped tool does not run.
 */
final class GuardedTool implements ToolInterface
{
    private string|ToolOutput|null $result = null;

    public function __construct(
        private ToolInterface $inner,
        private readonly ToolArgumentGuard $guard,
    ) {
    }

    /**
     * The agent loop binds every call onto a clone of the registered tool;
     * the wrapped tool holds the inputs, so it is cloned with it.
     */
    public function __clone()
    {
        $this->inner = clone $this->inner;
    }

    public function execute(): void
    {
        if ($this->refused()) {
            return;
        }

        if (null !== $this->guard->rewriter && !$this->rewritten($this->guard->rewriter)) {
            return;
        }

        $this->inner->execute();
        $this->result = $this->inner->getResult();
    }

    /**
     * Applies $rewriter to the bound inputs of the wrapped tool; returns
     * false with a tool error stored as the result when the call must not
     * run.
     */
    private function rewritten(ToolInputRewriter $rewriter): bool
    {
        $name = $this->inner->getName();

        // An input the tool rejected while binding stays rejected: the
        // rewriter never sees it, so no rewrite can make the call valid.
        if ($this->invalidInput()) {
            return false;
        }

        $inputs = $this->inner->getInputs();
        try {
            $rewritten = $rewriter->rewrite($name, $inputs);
        } catch (ToolInputRefused $e) {
            $this->result = ToolOutput::error($e->getMessage());

            return false;
        } catch (\Throwable) {
            $this->result = ToolOutput::error(\sprintf('Tool "%s" is refused: its input could not be checked.', $name));

            return false;
        }

        $refusal = $this->guard->rewriteRefusal($name, $inputs, $rewritten);
        if (null !== $refusal) {
            $this->result = ToolOutput::error($refusal);

            return false;
        }

        if ($rewritten === $inputs) {
            return true;
        }

        if (null === self::invalidInputProperty($this->inner)) {
            $this->result = ToolOutput::error(\sprintf('Tool "%s" is refused: its input cannot be rewritten.', $name));

            return false;
        }

        $this->inner->setInputs($rewritten);

        return !$this->invalidInput() && !$this->refused();
    }

    /**
     * Whether the wrapped tool rejected its bound inputs; if so, stores its
     * own input error as the result. Unknown for a tool that is not a
     * neuron-ai `Tool` (false).
     */
    private function invalidInput(): bool
    {
        $property = self::invalidInputProperty($this->inner);
        $reason = $property?->getValue($this->inner);
        if (null === $reason) {
            return false;
        }

        $this->result = ToolOutput::error(\is_string($reason) && '' !== $reason ? $reason : \sprintf('Tool "%s" is refused: its input is invalid.', $this->inner->getName()));

        return true;
    }

    /**
     * The neuron-ai property that holds why the bound inputs of $tool were
     * rejected (`Tool::$invalidInput`, protected, no getter), or null when
     * $tool is no `Tool` or the property does not exist.
     */
    private static function invalidInputProperty(ToolInterface $tool): ?\ReflectionProperty
    {
        if (!$tool instanceof Tool || !property_exists(Tool::class, 'invalidInput')) {
            return null;
        }

        return new \ReflectionProperty(Tool::class, 'invalidInput');
    }

    /**
     * Asks the guard about the inputs the wrapped tool has bound; on a
     * refusal stores `ToolOutput::error()` with the guard's reason as the
     * result and returns true.
     */
    private function refused(): bool
    {
        $refusal = $this->guard->refusalFor($this->inner);
        if (null === $refusal) {
            return false;
        }

        $this->result = ToolOutput::error($refusal);

        return true;
    }

    public function getName(): string
    {
        return $this->inner->getName();
    }

    public function setName(string $name): ToolInterface
    {
        $this->inner->setName($name);

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->inner->getDescription();
    }

    public function setDescription(?string $description): ToolInterface
    {
        $this->inner->setDescription($description);

        return $this;
    }

    public function addProperty(ToolPropertyInterface $property): ToolInterface
    {
        $this->inner->addProperty($property);

        return $this;
    }

    public function getProperties(): array
    {
        return $this->inner->getProperties();
    }

    public function getRequiredProperties(): array
    {
        return $this->inner->getRequiredProperties();
    }

    public function getInputSchema(): array
    {
        return $this->inner->getInputSchema();
    }

    public function getParameters(): array
    {
        return $this->inner->getParameters();
    }

    public function getInputs(): array
    {
        return $this->inner->getInputs();
    }

    public function getInput(string $key): mixed
    {
        return $this->inner->getInput($key);
    }

    public function setInputs(array $inputs): ToolInterface
    {
        $this->inner->setInputs($inputs);

        return $this;
    }

    public function getCallId(): ?string
    {
        return $this->inner->getCallId();
    }

    public function setCallId(string $callId): ToolInterface
    {
        $this->inner->setCallId($callId);

        return $this;
    }

    public function hasResult(): bool
    {
        return null !== $this->result;
    }

    public function getResult(): string|ToolOutput
    {
        if (null === $this->result) {
            throw new ToolException(sprintf('Tool %s has no result: it was never executed.', $this->getName()));
        }

        return $this->result;
    }

    public function setResult(mixed $result): ToolInterface
    {
        if (!$result instanceof ToolOutput) {
            $result = \is_array($result) ? json_encode($result, \JSON_INVALID_UTF8_SUBSTITUTE | \JSON_THROW_ON_ERROR) : (string) $result;
        }

        $this->result = $result;

        return $this;
    }

    public function getMaxRuns(): ?int
    {
        return $this->inner->getMaxRuns();
    }

    public function setMaxRuns(int $tries): ToolInterface
    {
        $this->inner->setMaxRuns($tries);

        return $this;
    }

    public function visible(bool $visible): ToolInterface
    {
        $this->inner->visible($visible);

        return $this;
    }

    public function isVisible(): bool
    {
        return $this->inner->isVisible();
    }

    public function getRunKey(): string
    {
        return $this->inner->getRunKey();
    }

    public function requiresApproval(): bool|string
    {
        return $this->inner->requiresApproval();
    }

    /**
     * The wrapped tool's serialization with the wrapper's result.
     *
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        $data = $this->inner->jsonSerialize();
        $data['result'] = $this->result instanceof ToolOutput ? $this->result->jsonSerialize() : $this->result;

        return $data;
    }
}
