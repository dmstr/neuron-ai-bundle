<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use PHPUnit\Framework\TestCase;

/**
 * The one rejection of named collections without the knowledge base: 422
 * with a message that names the missing package; without collections, or
 * with the knowledge base installed, nothing is rejected.
 */
final class KnowledgeBaseAvailabilityTest extends TestCase
{
    public function testInstalledKnowledgeBaseAcceptsCollections(): void
    {
        $availability = new KnowledgeBaseAvailability(true);

        $availability->assertCollectionsAllowed(['docs']);

        self::assertTrue($availability->isAvailable());
    }

    public function testDefaultIsInstalled(): void
    {
        self::assertTrue(new KnowledgeBaseAvailability()->isAvailable());
    }

    public function testWithoutKnowledgeBaseNoCollectionsPass(): void
    {
        $availability = new KnowledgeBaseAvailability(false);

        $availability->assertCollectionsAllowed([]);
        $availability->assertCollectionsAllowed(new \ArrayIterator([]));

        self::assertFalse($availability->isAvailable());
    }

    public function testWithoutKnowledgeBaseNamedCollectionsAnswer422(): void
    {
        $availability = new KnowledgeBaseAvailability(false);

        try {
            $availability->assertCollectionsAllowed(['docs']);
            self::fail('Expected a 422.');
        } catch (KnowledgeBaseUnavailableException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $e->getMessage());
            self::assertStringContainsString('"dmstr/neuron-pgvector-store"', $e->getMessage());
        }
    }

    public function testGeneratorsAreChecked(): void
    {
        $this->expectException(KnowledgeBaseUnavailableException::class);

        new KnowledgeBaseAvailability(false)->assertCollectionsAllowed((static function (): \Generator {
            yield '0199a1b2-0000-7000-8000-000000000001';
        })());
    }
}
