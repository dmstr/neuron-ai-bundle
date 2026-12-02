<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Conversation\TurnLock;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The turn lock per platform: PostgreSQL advisory locks keyed by the
 * UUID's first 8 bytes; MySQL user-level locks, which are server-wide,
 * named per database and conversation within MySQL's 64 characters.
 */
final class TurnLockPlatformTest extends TestCase
{
    use RecordsSql;

    private const string ID = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    public function testLockNameCarriesDatabaseHashAndConversation(): void
    {
        $name = TurnLock::lockName('app', Uuid::fromString(self::ID));

        self::assertSame('neuron_turn:'.substr(hash('sha256', 'app'), 0, 16).':0198a3c45e6f7a8b9c0d1e2f3a4b5c6d', $name);
        self::assertLessThanOrEqual(64, \strlen($name));
    }

    public function testLockNameStaysWithin64CharactersForLongDatabaseNames(): void
    {
        self::assertLessThanOrEqual(64, \strlen(TurnLock::lockName(str_repeat('d', 64), Uuid::fromString(self::ID))));
    }

    public function testLockNamesOfTwoDatabasesDiffer(): void
    {
        $id = Uuid::fromString(self::ID);

        self::assertNotSame(TurnLock::lockName('app', $id), TurnLock::lockName('app_test', $id));
        self::assertNotSame(TurnLock::lockName('app', $id), TurnLock::lockName('app', Uuid::fromString('0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6e')));
    }

    public function testMySqlUsesUserLevelLocksOfTheCurrentDatabase(): void
    {
        $id = Uuid::fromString(self::ID);
        $lock = new TurnLock($this->recordingConnection(self::mySql(), static fn (string $method, string $sql): mixed => match (true) {
            str_contains($sql, 'DATABASE()') => 'app',
            str_contains($sql, 'GET_LOCK') => 1,
            str_contains($sql, 'IS_USED_LOCK') => 17,
            default => 1,
        }));

        self::assertTrue($lock->acquire($id));
        self::assertTrue($lock->isHeld($id));
        $lock->release($id);

        $name = TurnLock::lockName('app', $id);
        self::assertSame(['SELECT DATABASE()', 'SELECT GET_LOCK(:name, 0)', 'SELECT IS_USED_LOCK(:name)', 'SELECT RELEASE_LOCK(:name)'], $this->recordedSql());
        foreach (\array_slice($this->statements, 1) as $statement) {
            self::assertSame(['name' => $name], $statement['params']);
        }
    }

    public function testMySqlLockHeldElsewhereIsNotAcquired(): void
    {
        $lock = new TurnLock($this->recordingConnection(self::mySql(), static fn (string $method, string $sql): mixed => match (true) {
            str_contains($sql, 'DATABASE()') => 'app',
            str_contains($sql, 'GET_LOCK') => 0,
            default => null,
        }));

        self::assertFalse($lock->acquire(Uuid::fromString(self::ID)));
        self::assertFalse($lock->isHeld(Uuid::fromString(self::ID)));
    }

    public function testMySqlNeedsASelectedDatabase(): void
    {
        $lock = new TurnLock($this->recordingConnection(self::mySql(), static fn (): mixed => null));

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('needs a database selected');

        $lock->acquire(Uuid::fromString(self::ID));
    }

    public function testPostgreSqlUsesAdvisoryLocks(): void
    {
        $id = Uuid::fromString(self::ID);
        $lock = new TurnLock($this->recordingConnection(self::postgreSql(), static fn (string $method, string $sql): mixed => str_contains($sql, 'pg_locks') ? 1 : true));

        self::assertTrue($lock->acquire($id));
        self::assertTrue($lock->isHeld($id));
        $lock->release($id);

        $sql = $this->recordedSql();
        self::assertSame('SELECT pg_try_advisory_lock(CAST(:key AS BIGINT))', $sql[0]);
        self::assertStringContainsString('FROM pg_locks', $sql[1]);
        self::assertSame('SELECT pg_advisory_unlock(CAST(:key AS BIGINT))', $sql[2]);
        foreach ($this->statements as $statement) {
            self::assertSame(['key' => TurnLock::keyFor($id)], $statement['params']);
            self::assertSame(['key' => ParameterType::INTEGER], $statement['types']);
        }
    }
}
