<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:37:39 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use Dmstr\NeuronAiBundle\Doctrine\OwnedConversationExtension;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Message;
use Dmstr\NeuronAiBundle\Security\Permissions;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The owner restriction of {@see OwnedConversationExtension} together with
 * the `ownerSubject` search filter of the request: a filter that names only
 * other owners, compared byte by byte, empties the list (`1 = 0`) instead
 * of leaving two equalities on `owner_subject` to the database, which MySQL
 * 8 folds into one by comparing the two values in the collation of the
 * connection (`…alice` equals `…Alice` there). No database is involved;
 * the DQL is checked.
 */
final class OwnedConversationExtensionTest extends TestCase
{
    private const string USER = 'user-alice';

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function foreignOwnerFilters(): iterable
    {
        yield 'case' => ['user-Alice'];
        yield 'accent' => ['user-alíce'];
        yield 'trailing space' => ['user-alice '];
        yield 'another owner' => ['user-bob'];
        yield 'list of other owners' => [['user-Alice', 'user-bob']];
        yield 'empty string' => [''];
    }

    #[DataProvider('foreignOwnerFilters')]
    public function testAFilterOnAnotherOwnerMatchesNothing(mixed $ownerFilter): void
    {
        $dql = $this->dql(Conversation::class, ['ownerSubject' => $ownerFilter]);

        self::assertStringContainsString('1 = 0', $dql);
        self::assertStringContainsString('o.ownerSubject = :ownerSubject_p1', $dql);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function ownOrIgnoredOwnerFilters(): iterable
    {
        yield 'own subject' => [self::USER];
        yield 'list with the own subject' => [['user-Alice', self::USER]];
        yield 'no filter' => [null];
        yield 'named keys, ignored by the stock filter' => [['owner' => 'user-bob']];
        yield 'nested list, ignored by the stock filter' => [[['user-bob']]];
    }

    #[DataProvider('ownOrIgnoredOwnerFilters')]
    public function testAFilterOnTheOwnSubjectKeepsTheOwnerRestriction(mixed $ownerFilter): void
    {
        $dql = $this->dql(Conversation::class, null === $ownerFilter ? [] : ['ownerSubject' => $ownerFilter]);

        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringContainsString('o.ownerSubject = :ownerSubject_p1', $dql);
    }

    public function testReadAnyLeavesTheFilterToTheSearchFilter(): void
    {
        $dql = $this->dql(Conversation::class, ['ownerSubject' => 'user-Alice'], [Permissions::READ_ANY]);

        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringNotContainsString('ownerSubject', $dql);
    }

    public function testReadEvalOnAnEvaluationOriginIsNotRestrictedToTheOwner(): void
    {
        $dql = $this->dql(Conversation::class, ['ownerSubject' => 'user-Alice', 'origin' => Conversation::ORIGIN_EVAL], [Permissions::READ_EVAL]);

        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringNotContainsString('ownerSubject', $dql);
    }

    public function testMessageListsHaveNoOwnerFilter(): void
    {
        $dql = $this->dql(Message::class, ['ownerSubject' => 'user-Alice']);

        self::assertStringNotContainsString('1 = 0', $dql);
        self::assertStringContainsString('.ownerSubject = :ownerSubject_p1', $dql);
    }

    /**
     * @param array<string, mixed> $filters
     * @param list<string>         $granted
     */
    private function dql(string $resourceClass, array $filters, array $granted = []): string
    {
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser(self::USER, null), 'api'));
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturnCallback(static fn (mixed $attribute): bool => \in_array($attribute, $granted, true));

        $queryBuilder = new QueryBuilder($this->createStub(EntityManagerInterface::class))->select('o')->from($resourceClass, 'o');
        new OwnedConversationExtension($tokenStorage, $authorizationChecker)
            ->applyToCollection($queryBuilder, new QueryNameGenerator(), $resourceClass, null, ['filters' => $filters]);

        return $queryBuilder->getDQL();
    }
}
