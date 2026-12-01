<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\Schema;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Symfony\Bundle\Test\ApiTestCase;
use Dmstr\NeuronAiBundle\Doctrine\OwnedConversationExtension;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Tests\Integration\Conversation\AccessTest;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Owner subjects compare exactly on every supported platform: two owners
 * whose subjects differ only in case, in an accent or by a trailing space
 * do not see each other's conversations. On PostgreSQL text compares byte
 * by byte; on MySQL the owner columns have the collation
 * `utf8mb4_0900_bin` (`Version20261201212304`), without which the default
 * collation would treat each pair as one owner.
 *
 * Checked on the owner restriction the conversation lists use
 * ({@see OwnedConversationExtension}), on the owner search filter
 * (`ownerSubject = :owner`) and, for the case pair, on `GET
 * /api/conversations`. Fixtures carry the owner prefix {@see self::PREFIX}
 * and are removed before and after each test.
 */
#[Group('database')]
final class OwnerSubjectCollationTest extends ApiTestCase
{
    protected static ?bool $alwaysBootKernel = true;

    private const string PREFIX = AccessTest::PREFIX.'collation-';

    /** @var list<string> ids of the conversations created, for their audit entries */
    private array $conversationIds = [];

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function ownerPairs(): iterable
    {
        yield 'case' => [self::PREFIX.'Alice', self::PREFIX.'alice'];
        yield 'accent' => [self::PREFIX.'müller', self::PREFIX.'muller'];
        yield 'trailing space' => [self::PREFIX.'bob ', self::PREFIX.'bob'];
    }

    #[DataProvider('ownerPairs')]
    public function testOwnerRestrictionOfTheListsKeepsTheOwnersApart(string $first, string $second): void
    {
        $firstConversation = $this->conversation($first);
        $secondConversation = $this->conversation($second);

        self::assertSame([(string) $firstConversation->getId()], $this->ownedConversationIds($first));
        self::assertSame([(string) $secondConversation->getId()], $this->ownedConversationIds($second));
    }

    #[DataProvider('ownerPairs')]
    public function testOwnerFilterMatchesTheExactSubjectOnly(string $first, string $second): void
    {
        $firstConversation = $this->conversation($first);
        $secondConversation = $this->conversation($second);

        self::assertSame([(string) $firstConversation->getId()], $this->idsOf($this->entityManager()->getRepository(Conversation::class)->findBy(['ownerSubject' => $first])));
        self::assertSame([(string) $secondConversation->getId()], $this->idsOf($this->entityManager()->getRepository(Conversation::class)->findBy(['ownerSubject' => $second])));
    }

    public function testConversationListOfAnOwnerDifferingInCaseIsSeparate(): void
    {
        [$upper, $lower] = [self::PREFIX.'Alice', self::PREFIX.'alice'];
        $upperConversation = $this->conversation($upper);
        $lowerConversation = $this->conversation($lower);

        self::assertSame([(string) $upperConversation->getId()], AccessTest::memberIds(AccessTest::request('GET', '/api/conversations', $upper)));
        self::assertSame([(string) $lowerConversation->getId()], AccessTest::memberIds(AccessTest::request('GET', '/api/conversations', $lower)));
        self::assertSame([], AccessTest::memberIds(AccessTest::request('GET', '/api/conversations?ownerSubject='.urlencode($upper), $lower)));
    }

    private function conversation(string $owner): Conversation
    {
        $conversation = AccessTest::conversation($owner);
        $this->conversationIds[] = (string) $conversation->getId();

        return $conversation;
    }

    /**
     * Ids of the conversations the list restriction leaves to $owner, a
     * plain user without `neuronai:conversation:read_any`.
     *
     * @return list<string>
     */
    private function ownedConversationIds(string $owner): array
    {
        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser($owner, null), 'api'));
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn(false);

        $queryBuilder = $this->entityManager()->getRepository(Conversation::class)->createQueryBuilder('o');
        new OwnedConversationExtension($tokenStorage, $authorizationChecker)
            ->applyToCollection($queryBuilder, new QueryNameGenerator(), Conversation::class);

        /** @var list<Conversation> $conversations */
        $conversations = $queryBuilder->getQuery()->getResult();

        return $this->idsOf($conversations);
    }

    /**
     * @param array<Conversation> $conversations
     *
     * @return list<string>
     */
    private function idsOf(array $conversations): array
    {
        return array_values(array_map(static fn (Conversation $conversation): string => (string) $conversation->getId(), $conversations));
    }

    private function cleanUp(): void
    {
        $connection = $this->connection();
        $connection->executeStatement('DELETE FROM neuron_conversation WHERE owner_subject LIKE :prefix', ['prefix' => self::PREFIX.'%']);
        if ([] !== $this->conversationIds) {
            $connection->executeStatement(
                'DELETE FROM dmstr_log_entries WHERE object_class = :class AND object_id IN (:ids)',
                ['class' => Conversation::class, 'ids' => $this->conversationIds],
                ['ids' => ArrayParameterType::STRING],
            );
        }
        $this->entityManager()->clear();
    }

    private function entityManager(): EntityManagerInterface
    {
        $entityManager = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
