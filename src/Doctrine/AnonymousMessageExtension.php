<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Dmstr\NeuronAiBundle\Conversation\MessageKind;
use Dmstr\NeuronAiBundle\Entity\Message;
use Dmstr\NeuronAiBundle\Security\AnonymousConversationUser;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * A visitor with a capability token ({@see AnonymousConversationUser}) reads
 * only the messages of {@see self::PUBLIC_KINDS}: questions, answers,
 * refusals and limit notes. Reasoning and tool calls stay hidden, in lists
 * and as single items (404). The fields of what is shown are limited by
 * {@see \Dmstr\NeuronAiBundle\Serializer\AnonymousContextBuilder}.
 */
final class AnonymousMessageExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public const array PUBLIC_KINDS = [
        MessageKind::TEXT,
        MessageKind::SCHEMA,
        MessageKind::LIMIT,
        MessageKind::RULE_ANSWER,
        MessageKind::RULE_REFUSAL,
        MessageKind::INJECTION_REFUSAL,
        MessageKind::UNANSWERABLE_REFUSAL,
    ];

    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->apply($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass): void
    {
        if (Message::class !== $resourceClass || !$this->tokenStorage->getToken()?->getUser() instanceof AnonymousConversationUser) {
            return;
        }

        $parameter = $queryNameGenerator->generateParameterName('publicKinds');
        $queryBuilder
            ->andWhere(\sprintf('%s.kind IN (:%s)', $queryBuilder->getRootAliases()[0], $parameter))
            ->setParameter($parameter, self::PUBLIC_KINDS);
    }
}
