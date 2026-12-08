<?php

// file generated with AI assistance: Claude Code - 2026-12-08 12:15:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation\Anonymous;

use Dmstr\NeuronAiBundle\Anonymous\ShareToken;
use PHPUnit\Framework\TestCase;

/**
 * Signed share links of public conversations. Kernel-free.
 */
final class ShareTokenTest extends TestCase
{
    private const string CONVERSATION = '0f8fad5b-d9cb-469f-a165-70867728950e';

    public function testCreatedShareVerifiesToItsConversation(): void
    {
        $token = new ShareToken('key-a');

        self::assertSame(self::CONVERSATION, $token->verify($token->create(self::CONVERSATION)));
        self::assertNull((new ShareToken('key-b'))->verify($token->create(self::CONVERSATION)));
        self::assertNull($token->verify('sh_not-a-share'));
    }

    /**
     * A host that disables anonymous and public conversations sets no key.
     * The services that depend on the token must still be built, so the
     * anonymous creation reaches the 403 of the disabled creation instead of
     * a 500 from the container, like ClientAddressHasher.
     */
    public function testAnEmptyKeyDoesNotFailAtConstruction(): void
    {
        $this->expectNotToPerformAssertions();

        new ShareToken('');
    }

    public function testEmptyKeyIsRejectedWhenCreating(): void
    {
        $token = new ShareToken('');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('dmstr_neuron_ai.anonymous.address_hash_key');

        $token->create(self::CONVERSATION);
    }

    public function testBlankKeyIsRejectedWhenVerifying(): void
    {
        $share = (new ShareToken('key-a'))->create(self::CONVERSATION);

        $this->expectException(\InvalidArgumentException::class);

        (new ShareToken('   '))->verify($share);
    }
}
