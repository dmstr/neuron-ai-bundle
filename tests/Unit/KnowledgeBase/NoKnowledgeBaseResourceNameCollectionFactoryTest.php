<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Knowledge\NoKnowledgeBaseResourceNameCollectionFactory;
use PHPUnit\Framework\TestCase;

/**
 * Without the knowledge base the Collection resource is dropped from the
 * resource names; every other resource stays, in order.
 */
final class NoKnowledgeBaseResourceNameCollectionFactoryTest extends TestCase
{
    public function testTheCollectionResourceIsDropped(): void
    {
        $decorated = $this->createStub(ResourceNameCollectionFactoryInterface::class);
        $decorated->method('create')->willReturn(new ResourceNameCollection([Agent::class, Collection::class, Conversation::class]));

        $names = iterator_to_array(new NoKnowledgeBaseResourceNameCollectionFactory($decorated)->create(), false);

        self::assertSame([Agent::class, Conversation::class], $names);
    }
}
