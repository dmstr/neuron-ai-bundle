<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Kernel;

use Dmstr\NeuronAiBundle\DmstrNeuronAiBundle;

/**
 * The bundle as it builds the container without dmstr/neuron-pgvector-store:
 * {@see DmstrNeuronAiBundle::knowledgeBaseInstalled()} answers false, while
 * the package stays installed for the other tests (it is a `require-dev`).
 * Name, extension alias and path are those of the bundle, so configuration,
 * parameters and conventions are unchanged.
 *
 * Registered by {@see TestKernel} in {@see TestKernel::ENV_NO_KNOWLEDGE_BASE}.
 */
final class NoKnowledgeBaseNeuronAiBundle extends DmstrNeuronAiBundle
{
    public function __construct()
    {
        $this->name = 'DmstrNeuronAiBundle';
        $this->extensionAlias = 'dmstr_neuron_ai';
        $this->path = \dirname(__DIR__, 2);
    }

    protected function knowledgeBaseInstalled(): bool
    {
        return false;
    }
}
