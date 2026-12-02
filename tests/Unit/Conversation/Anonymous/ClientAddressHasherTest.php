<?php

// file generated with AI assistance: Claude Code - 2026-10-01 21:54:19 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation\Anonymous;

use Dmstr\NeuronAiBundle\Anonymous\ClientAddressHasher;
use PHPUnit\Framework\TestCase;

/**
 * Keyed hash of client addresses. Kernel-free.
 */
final class ClientAddressHasherTest extends TestCase
{
    public function testHashIsADeterministicHmac(): void
    {
        $hasher = new ClientAddressHasher('key-a');

        self::assertSame($hasher->hash('198.51.100.7'), $hasher->hash('198.51.100.7'));
        self::assertSame(hash_hmac('sha256', '198.51.100.7', 'key-a'), $hasher->hash('198.51.100.7'));
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hasher->hash('198.51.100.7'));
        self::assertNotSame($hasher->hash('198.51.100.7'), $hasher->hash('198.51.100.8'));
    }

    public function testHashDependsOnTheKey(): void
    {
        self::assertNotSame((new ClientAddressHasher('key-a'))->hash('198.51.100.7'), (new ClientAddressHasher('key-b'))->hash('198.51.100.7'));
    }

    public function testAddressIsNormalized(): void
    {
        $hasher = new ClientAddressHasher('key-a');

        self::assertSame($hasher->hash('2001:db8::1'), $hasher->hash('2001:DB8::1'));
        self::assertSame($hasher->hash('198.51.100.7'), $hasher->hash(" 198.51.100.7\n"));
    }

    public function testEmptyKeyIsRejectedWhenHashing(): void
    {
        $hasher = new ClientAddressHasher('');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('dmstr_neuron_ai.anonymous.address_hash_key');

        $hasher->hash('198.51.100.7');
    }

    public function testBlankKeyIsRejectedWhenHashing(): void
    {
        $hasher = new ClientAddressHasher('   ');

        $this->expectException(\InvalidArgumentException::class);

        $hasher->hash('198.51.100.7');
    }

    /**
     * A host that disables anonymous creation (creation limit 0) sets no
     * key. The services that depend on the hasher must still be built, so
     * the creation request reaches the 403 of the disabled creation
     * (AnonymousConversationCreator checks the limit before it hashes).
     */
    public function testAnEmptyKeyDoesNotFailAtConstruction(): void
    {
        $this->expectNotToPerformAssertions();

        new ClientAddressHasher('');
    }
}

// - revised 2026-12-02 (empty key fails on hashing, not at construction)
