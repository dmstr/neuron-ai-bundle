<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The platform decisions and conversions of the core's hand-written SQL:
 * PostgreSQL and MySQL are told apart, every other platform is refused,
 * UUID lists and UUIDs read back are converted per platform, timestamps
 * are bound in UTC.
 */
final class SqlPlatformTest extends TestCase
{
    use RecordsSql;

    private const string ID = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    public function testPostgreSqlIsNotMySql(): void
    {
        self::assertFalse(SqlPlatform::isMySql($this->recordingConnection(self::postgreSql())));
    }

    public function testMySqlIsMySql(): void
    {
        self::assertTrue(SqlPlatform::isMySql($this->recordingConnection(self::mySql())));
    }

    public function testMariaDbIsRefused(): void
    {
        $platform = DriverManager::getConnection(['driver' => 'pdo_mysql', 'serverVersion' => '10.11.6-MariaDB'])->getDatabasePlatform();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('supports PostgreSQL and MySQL 8 only');

        SqlPlatform::isMySql($this->recordingConnection($platform));
    }

    public function testSqliteIsRefused(): void
    {
        $platform = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true])->getDriver()->getDatabasePlatform();

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('supports PostgreSQL and MySQL 8 only');

        SqlPlatform::isMySql($this->recordingConnection($platform));
    }

    public function testUuidListIsTextOnPostgreSql(): void
    {
        $uuid = Uuid::fromString(self::ID);

        self::assertSame(
            [self::ID, self::ID, self::ID],
            SqlPlatform::uuidList($this->recordingConnection(self::postgreSql()), [$uuid, self::ID, $uuid->toBinary()]),
        );
        self::assertSame(ArrayParameterType::STRING, SqlPlatform::UUID_LIST);
    }

    public function testUuidListIsBinaryOnMySql(): void
    {
        $uuid = Uuid::fromString(self::ID);

        self::assertSame(
            [$uuid->toBinary(), $uuid->toBinary()],
            SqlPlatform::uuidList($this->recordingConnection(self::mySql()), [self::ID, $uuid->toBinary()]),
        );
    }

    public function testUuidReadsTextAndBinary(): void
    {
        $uuid = Uuid::fromString(self::ID);

        self::assertSame(self::ID, SqlPlatform::uuid(self::ID)->toRfc4122());
        self::assertSame(self::ID, SqlPlatform::uuid($uuid->toBinary())->toRfc4122());
        self::assertSame($uuid, SqlPlatform::uuid($uuid));
    }

    public function testUuidRefusesNonStrings(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SqlPlatform::uuid(42);
    }

    public function testUtcKeepsTheInstant(): void
    {
        $local = new \DateTimeImmutable('2026-12-01 23:30:00', new \DateTimeZone('Europe/Berlin'));

        $utc = SqlPlatform::utc($local);

        self::assertSame('UTC', $utc->getTimezone()->getName());
        self::assertSame('2026-12-01 22:30:00', $utc->format('Y-m-d H:i:s'));
        self::assertSame($local->getTimestamp(), $utc->getTimestamp());
        self::assertSame('UTC', SqlPlatform::utcNow()->getTimezone()->getName());
    }
}
