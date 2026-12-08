<?php

// file generated with AI assistance: Claude Code - 2026-12-02 15:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Anonymous;

/**
 * Read-only share id of a public conversation: `sh_<conversation id>.<mac>`,
 * the mac being HMAC-SHA256 over `share:<id>` (base64url, no padding).
 * Stateless: nothing is stored, and the id only allows reading the report
 * ({@see \Dmstr\NeuronAiBundle\Controller\PublicShareController}), never
 * continuing the conversation. The `share:` prefix keeps the mac apart from
 * other uses of the same key.
 */
final class ShareToken
{
    public const string PREFIX = 'sh_';

    private const string PATTERN = '/^sh_([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})\.([A-Za-z0-9_-]{43})$/';

    /**
     * An empty key fails when a share is created or verified, not here: the
     * service is built for every request of the anonymous and public routes,
     * and a host with anonymous access switched off must answer those with
     * 403, not with a 500 from the container.
     */
    public function __construct(
        #[\SensitiveParameter]
        private readonly string $key,
    ) {
    }

    public function create(string $conversationId): string
    {
        $id = strtolower($conversationId);

        return self::PREFIX.$id.'.'.$this->mac($id);
    }

    /**
     * The conversation id of a valid share, null for anything else.
     */
    public function verify(string $share): ?string
    {
        if (1 !== preg_match(self::PATTERN, $share, $match)) {
            return null;
        }

        return hash_equals($this->mac($match[1]), $match[2]) ? $match[1] : null;
    }

    /**
     * @throws \InvalidArgumentException when the key is empty
     */
    private function mac(string $id): string
    {
        if ('' === trim($this->key)) {
            throw new \InvalidArgumentException('The share key of public conversations is empty (dmstr_neuron_ai.anonymous.address_hash_key).');
        }

        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'share:'.$id, $this->key, true)), '+/', '-_'), '=');
    }
}
