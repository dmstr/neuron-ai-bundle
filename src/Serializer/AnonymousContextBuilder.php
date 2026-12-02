<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Serializer;

use ApiPlatform\State\SerializerContextBuilderInterface;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousConversationResult;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Message;
use Dmstr\NeuronAiBundle\Security\AnonymousConversationUser;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Responses to a capability token ({@see AnonymousConversationUser}) are
 * normalized with the public groups only: messages with
 * {@see Message::GROUP_PUBLIC} (no provider, model, usage, tool input or
 * results, errors or raw sources), conversations with
 * {@see Conversation::GROUP_PUBLIC} (no model, collections, MCP connections,
 * agent version, owner or token usage). Any other group of these resources
 * is dropped; other resources (errors, feedback) are not changed. Which
 * messages a visitor sees at all is limited by
 * {@see \Dmstr\NeuronAiBundle\Doctrine\AnonymousMessageExtension}.
 */
final class AnonymousContextBuilder implements SerializerContextBuilderInterface
{
    /** Only these resources are reduced; errors, feedback and others stay as they are. */
    private const array RESOURCE_CLASSES = [Conversation::class, Message::class, AnonymousConversationResult::class];

    private const array PUBLIC_GROUPS = [
        Message::GROUP_READ => Message::GROUP_PUBLIC,
        Message::GROUP_PUBLIC => Message::GROUP_PUBLIC,
        Conversation::GROUP_READ => Conversation::GROUP_PUBLIC,
        Conversation::GROUP_ITEM => Conversation::GROUP_PUBLIC,
        Conversation::GROUP_PUBLIC => Conversation::GROUP_PUBLIC,
        AnonymousConversationResult::GROUP_READ => AnonymousConversationResult::GROUP_READ,
    ];

    public function __construct(
        private readonly SerializerContextBuilderInterface $decorated,
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public function createFromRequest(Request $request, bool $normalization, ?array $extractedAttributes = null): array
    {
        $context = $this->decorated->createFromRequest($request, $normalization, $extractedAttributes);

        if ($normalization
            && \in_array($context['resource_class'] ?? null, self::RESOURCE_CLASSES, true)
            && $this->tokenStorage->getToken()?->getUser() instanceof AnonymousConversationUser) {
            $groups = [];
            foreach ((array) ($context['groups'] ?? []) as $group) {
                if (\is_string($group) && isset(self::PUBLIC_GROUPS[$group])) {
                    $groups[] = self::PUBLIC_GROUPS[$group];
                }
            }
            $context['groups'] = array_values(array_unique($groups));
        }

        return $context;
    }
}
