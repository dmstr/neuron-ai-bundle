<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Doctrine;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Symfony\Component\Uid\Uuid;

/**
 * The small platform decisions and conversions shared by the hand-written
 * SQL of the bundle's core, which runs on PostgreSQL and MySQL 8.
 *
 * - {@see isMySql()} is the one way to branch: true for MySQL, false for
 *   PostgreSQL, an exception for every other platform (MariaDB included:
 *   it lacks `BIN_TO_UUID()` and the row alias of
 *   `INSERT ... ON DUPLICATE KEY UPDATE`).
 * - UUIDs: the Symfony `uuid` type is the native `UUID` on PostgreSQL and
 *   `BINARY(16)` on MySQL. A scalar UUID parameter of raw SQL is bound with
 *   the type `UuidType::NAME`, which converts the RFC 4122 string per
 *   platform; DBAL has no typed array parameters, so a list of UUIDs goes
 *   through {@see uuidList()}. UUIDs read from raw SQL come back as text or
 *   as 16 bytes and are converted with {@see uuid()}.
 * - Timestamps: `datetimetz` has no zone on MySQL, so timestamps written
 *   or compared by raw SQL or DQL are bound in UTC ({@see utc()},
 *   {@see utcNow()}); on PostgreSQL the bound value carries its offset, so
 *   UTC changes nothing there.
 *
 * @internal
 */
final class SqlPlatform
{
    /**
     * The array parameter type of {@see uuidList()}.
     */
    public const int UUID_LIST = ArrayParameterType::STRING;

    /**
     * @throws \LogicException for a platform other than PostgreSQL and MySQL
     */
    public static function isMySql(Connection $connection): bool
    {
        $platform = $connection->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            return false;
        }
        if ($platform instanceof AbstractMySQLPlatform && !$platform instanceof MariaDBPlatform) {
            return true;
        }

        throw new \LogicException(\sprintf('dmstr/neuron-ai-bundle supports PostgreSQL and MySQL 8 only; the database platform of the connection is %s.', $platform::class));
    }

    /**
     * The values of an array parameter (`ArrayParameterType::STRING`) over
     * UUID columns: RFC 4122 strings on PostgreSQL, 16 bytes on MySQL.
     *
     * @param iterable<mixed> $ids UUIDs, or their text or binary form as read from the database
     *
     * @return list<string>
     */
    public static function uuidList(Connection $connection, iterable $ids): array
    {
        $binary = self::isMySql($connection);
        $values = [];
        foreach ($ids as $id) {
            $uuid = $id instanceof Uuid ? $id : self::uuid($id);
            $values[] = $binary ? $uuid->toBinary() : $uuid->toRfc4122();
        }

        return $values;
    }

    /**
     * A UUID as read from a UUID column by raw SQL: the RFC 4122 text of
     * PostgreSQL or the 16 bytes of MySQL.
     *
     * @throws \InvalidArgumentException when $value is no UUID
     */
    public static function uuid(mixed $value): Uuid
    {
        if ($value instanceof Uuid) {
            return $value;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Expected a UUID from the database, got %s.', get_debug_type($value)));
        }

        return Uuid::fromString($value);
    }

    /**
     * $at in UTC, for a timestamp bound to raw SQL or DQL.
     */
    public static function utc(\DateTimeInterface $at): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromInterface($at)->setTimezone(new \DateTimeZone('UTC'));
    }

    /**
     * The current time in UTC, for a timestamp written by raw SQL instead
     * of a clock of the database.
     */
    public static function utcNow(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }
}
