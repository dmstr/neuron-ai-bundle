<?php

// file generated with AI assistance: Claude Code - 2026-12-02 16:30:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Conversation\Anonymous;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\State\SerializerContextBuilderInterface;
use Dmstr\NeuronAiBundle\Doctrine\AnonymousMessageExtension;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Message;
use Dmstr\NeuronAiBundle\Security\AnonymousConversationUser;
use Dmstr\NeuronAiBundle\Serializer\AnonymousContextBuilder;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Mapping\Factory\ClassMetadataFactory;
use Symfony\Component\Serializer\Mapping\Loader\AttributeLoader;
use Symfony\Component\Uid\Uuid;

/**
 * A capability-token visitor sees only the public fields and message kinds
 * ({@see AnonymousContextBuilder}, {@see AnonymousMessageExtension});
 * everyone else is unchanged.
 */
final class AnonymousExposureTest extends TestCase
{
    public function testVisitorGetsPublicGroupsOnly(): void
    {
        $anon = $this->anon();

        self::assertSame([Message::GROUP_PUBLIC], $this->contextGroups($anon, [Message::GROUP_READ, Message::GROUP_PAYLOAD]));
        self::assertSame([Conversation::GROUP_PUBLIC], $this->contextGroups($anon, [Conversation::GROUP_READ, Conversation::GROUP_ITEM, Conversation::GROUP_ADMIN]));
        self::assertSame([], $this->contextGroups($anon, ['conversation:replay']));
    }

    public function testOtherUsersAndDenormalizationAreUnchanged(): void
    {
        $user = new InMemoryUser('alice', null);
        $groups = [Conversation::GROUP_READ, Conversation::GROUP_ITEM];

        self::assertSame($groups, $this->contextGroups($user, $groups));
        self::assertSame($groups, $this->contextGroups($this->anon(), $groups, false));
    }

    public function testOtherResourcesKeepTheirGroupsForVisitors(): void
    {
        // Error responses, feedback and limit codes must stay intact.
        $groups = ['feedback:read'];

        self::assertSame($groups, $this->contextGroups($this->anon(), $groups, resourceClass: \stdClass::class));
    }

    public function testPublicGroupsHideInternals(): void
    {
        $metadata = new ClassMetadataFactory(new AttributeLoader());
        $fields = static function (string $class, string $group) use ($metadata): array {
            $names = [];
            foreach ($metadata->getMetadataFor($class)->getAttributesMetadata() as $attribute) {
                if (\in_array($group, $attribute->getGroups(), true)) {
                    $names[] = $attribute->getSerializedName() ?? $attribute->getName();
                }
            }

            return $names;
        };

        $conversation = $fields(Conversation::class, Conversation::GROUP_PUBLIC);
        foreach (['provider', 'model', 'modelReference', 'collections', 'mcpConnections', 'agentVersion', 'ownerSubject', 'tokensUsed', 'connection', 'retrievalDepth', 'variables'] as $hidden) {
            self::assertNotContains($hidden, $conversation);
        }
        self::assertContains('id', $conversation);
        self::assertContains('status', $conversation);

        $message = $fields(Message::class, Message::GROUP_PUBLIC);
        foreach (['provider', 'model', 'usage', 'toolName', 'toolInput', 'toolResult', 'error', 'responseSchema'] as $hidden) {
            self::assertNotContains($hidden, $message);
        }
        self::assertContains('content', $message);
        self::assertContains('sources', $message);
    }

    public function testVisitorReadsOnlyPublicKinds(): void
    {
        $dql = $this->dql($this->anon(), Message::class);

        self::assertStringContainsString('o.kind IN (:publicKinds_p1)', $dql);
        self::assertStringNotContainsString('kind', $this->dql(new InMemoryUser('alice', null), Message::class));
        self::assertStringNotContainsString('kind', $this->dql($this->anon(), Conversation::class));
    }

    private function anon(): AnonymousConversationUser
    {
        return new AnonymousConversationUser('anon:x', Uuid::v7());
    }

    /**
     * @param list<string> $groups
     *
     * @return list<string>
     */
    private function contextGroups(UserInterface $user, array $groups, bool $normalization = true, string $resourceClass = Conversation::class): array
    {
        $inner = $this->createStub(SerializerContextBuilderInterface::class);
        $inner->method('createFromRequest')->willReturn(['groups' => $groups, 'resource_class' => $resourceClass]);

        return new AnonymousContextBuilder($inner, $this->tokens($user))
            ->createFromRequest(new Request(), $normalization)['groups'];
    }

    private function dql(UserInterface $user, string $resourceClass): string
    {
        $queryBuilder = new QueryBuilder($this->createStub(EntityManagerInterface::class))->select('o')->from($resourceClass, 'o');
        new AnonymousMessageExtension($this->tokens($user))
            ->applyToCollection($queryBuilder, new QueryNameGenerator(), $resourceClass);

        return $queryBuilder->getDQL();
    }

    private function tokens(UserInterface $user): TokenStorage
    {
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'api', $user->getRoles()));

        return $tokens;
    }
}
