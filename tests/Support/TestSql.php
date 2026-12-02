<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:38:27 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Support;

use Dmstr\NeuronAiBundle\Conversation\TurnLock;
use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The platform differences the database tests meet when they read or write
 * rows by raw SQL, for PostgreSQL and MySQL 8 (tests of the group
 * `database`). Prefer the DBAL API (`insert()`, `update()`, `delete()`,
 * typed parameters) over hand-written SQL; this class covers the rest.
 *
 * - UUID columns are the native `UUID` on PostgreSQL and `BINARY(16)` on
 *   MySQL: bind a UUID (object or RFC 4122 text) with the type
 *   {@see self::UUID}, convert a UUID read back with {@see uuid()}, and
 *   compare a UUID column with a text column (`dmstr_log_entries.object_id`)
 *   through {@see uuidAsText()}.
 * - Timestamps (`datetimetz`) carry their offset on PostgreSQL and no zone
 *   on MySQL (written in UTC): bind {@see now()} or another instant with
 *   the type {@see self::TIMESTAMP}, read with {@see timestamp()}.
 * - JSON columns come back as text; MySQL reorders object keys, so compare
 *   decoded values ({@see json()}), never the text.
 * - Booleans come back as `true`/`false` (PostgreSQL) or `1`/`0` (MySQL):
 *   {@see bool()}.
 * - A single column of a row by its UUID, with a missing row as an error
 *   rather than false: {@see valueById()}.
 * - Schema: {@see table()} and {@see tableNames()} through the DBAL schema
 *   manager.
 * - The turn lock of a conversation held from a separate database session
 *   ({@see separateSession()}, {@see tryTurnLock()},
 *   {@see releaseTurnLock()}): the advisory lock with
 *   {@see TurnLock::keyFor()} on PostgreSQL, the user-level lock named
 *   {@see TurnLock::lockName()} on MySQL, written here independently of
 *   {@see TurnLock} so the tests check that both agree on the lock.
 */
final class TestSql
{
    /** Parameter type of a UUID bound to raw SQL. */
    public const string UUID = UuidType::NAME;

    /** Parameter type of a timestamp bound to raw SQL. */
    public const string TIMESTAMP = Types::DATETIMETZ_IMMUTABLE;

    public static function isMySql(Connection $connection): bool
    {
        return SqlPlatform::isMySql($connection);
    }

    /**
     * The RFC 4122 text of a UUID read from a UUID column by raw SQL (text
     * on PostgreSQL, 16 bytes on MySQL).
     */
    public static function uuid(mixed $value): string
    {
        return SqlPlatform::uuid($value)->toRfc4122();
    }

    /**
     * {@see uuid()} for a nullable column; null and false (no row) give null.
     */
    public static function uuidOrNull(mixed $value): ?string
    {
        return null === $value || false === $value ? null : self::uuid($value);
    }

    /**
     * The column $column of the row of $table whose UUID primary key `id`
     * is $id, read by raw SQL with the id bound through {@see self::UUID};
     * SQL NULL gives null on both platforms. A missing row throws instead
     * of passing for NULL: `fetchOne()` answers it with false, and an id
     * bound as text finds no row on MySQL's `BINARY(16)`.
     *
     * @throws \LogicException when $table has no row with the id $id
     */
    public static function valueById(Connection $connection, string $table, string $column, Uuid|string $id): mixed
    {
        $uuid = $id instanceof Uuid ? $id : Uuid::fromString($id);
        $row = $connection->fetchNumeric(
            'SELECT '.$connection->quoteIdentifier($column).' FROM '.$connection->quoteIdentifier($table).' WHERE id = :id',
            ['id' => $uuid],
            ['id' => self::UUID],
        );
        if (false === $row) {
            throw new \LogicException(\sprintf('The table %s has no row with the id %s.', $table, $uuid->toRfc4122()));
        }

        return $row[0];
    }

    /**
     * {@see uuid()} for every value, e.g. of `fetchFirstColumn()`.
     *
     * @param iterable<mixed> $values
     *
     * @return list<string>
     */
    public static function uuids(iterable $values): array
    {
        $uuids = [];
        foreach ($values as $value) {
            $uuids[] = self::uuid($value);
        }

        return $uuids;
    }

    /**
     * An SQL expression of the UUID column expression $expression as its
     * lower-case RFC 4122 text, for comparisons with text columns:
     * `CAST(... AS TEXT)` on PostgreSQL, `BIN_TO_UUID(...)` on MySQL.
     */
    public static function uuidAsText(Connection $connection, string $expression): string
    {
        return self::isMySql($connection) ? 'BIN_TO_UUID('.$expression.')' : 'CAST('.$expression.' AS TEXT)';
    }

    /**
     * The current time in UTC, to bind with {@see self::TIMESTAMP} instead
     * of the database clock (`now()`); MySQL stores `datetimetz` without a
     * zone, so every timestamp written by raw SQL is in UTC.
     */
    public static function now(): \DateTimeImmutable
    {
        return SqlPlatform::utcNow();
    }

    /**
     * A timestamp read by raw SQL: PostgreSQL's text carries its offset,
     * MySQL's has none and is UTC. Null and false (no row) give null.
     */
    public static function timestamp(mixed $value): ?\DateTimeImmutable
    {
        if (null === $value || false === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Expected a timestamp from the database, got %s.', get_debug_type($value)));
        }

        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }

    /**
     * A JSON column read by raw SQL, decoded to arrays; null stays null.
     */
    public static function json(mixed $value): mixed
    {
        if (null === $value) {
            return null;
        }
        if (!\is_string($value)) {
            throw new \InvalidArgumentException(\sprintf('Expected JSON text from the database, got %s.', get_debug_type($value)));
        }

        return json_decode($value, true, 512, \JSON_THROW_ON_ERROR);
    }

    /**
     * A boolean column read by raw SQL: `true`/`false` from PostgreSQL,
     * `1`/`0` (or their text) from MySQL.
     */
    public static function bool(mixed $value): bool
    {
        return match ($value) {
            true, 1, '1', 't' => true,
            false, 0, '0', 'f' => false,
            default => throw new \InvalidArgumentException(\sprintf('Expected a boolean from the database, got %s.', var_export($value, true))),
        };
    }

    /**
     * The table $name as the database has it (columns, indexes, foreign
     * keys), through the DBAL schema manager.
     */
    public static function table(Connection $connection, string $name): Table
    {
        return $connection->createSchemaManager()->introspectTable($name);
    }

    /**
     * The names of the tables of the connection's database (PostgreSQL: of
     * the search path).
     *
     * @return list<string>
     */
    public static function tableNames(Connection $connection): array
    {
        return array_values($connection->createSchemaManager()->listTableNames());
    }

    /**
     * A new connection with the parameters of $connection: a database
     * session of its own, e.g. to hold a turn lock as another worker would.
     * The caller closes it.
     */
    public static function separateSession(Connection $connection): Connection
    {
        return DriverManager::getConnection($connection->getParams());
    }

    /**
     * Takes the turn lock of the conversation $conversation in the session
     * $session without waiting; false when another session holds it.
     */
    public static function tryTurnLock(Connection $session, Uuid $conversation): bool
    {
        if (self::isMySql($session)) {
            return 1 === (int) $session->fetchOne('SELECT GET_LOCK(:name, 0)', ['name' => self::lockName($session, $conversation)]);
        }

        return self::bool($session->fetchOne(
            'SELECT pg_try_advisory_lock(CAST(:key AS BIGINT))',
            ['key' => TurnLock::keyFor($conversation)],
            ['key' => ParameterType::INTEGER],
        ));
    }

    /**
     * Releases the turn lock {@see tryTurnLock()} took in $session; false
     * when $session did not hold it.
     */
    public static function releaseTurnLock(Connection $session, Uuid $conversation): bool
    {
        if (self::isMySql($session)) {
            return 1 === (int) $session->fetchOne('SELECT RELEASE_LOCK(:name)', ['name' => self::lockName($session, $conversation)]);
        }

        return self::bool($session->fetchOne(
            'SELECT pg_advisory_unlock(CAST(:key AS BIGINT))',
            ['key' => TurnLock::keyFor($conversation)],
            ['key' => ParameterType::INTEGER],
        ));
    }

    /**
     * The MySQL lock name of the conversation in the database of $session.
     */
    private static function lockName(Connection $session, Uuid $conversation): string
    {
        $database = $session->getDatabase();
        if (!\is_string($database) || '' === $database) {
            throw new \LogicException('The session has no database selected.');
        }

        return TurnLock::lockName($database, $conversation);
    }

    /**
     * $row (as read by raw SQL) with the UUID columns $columns as RFC 4122
     * text ({@see uuidOrNull()}); other columns stay as read.
     *
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function uuidColumns(array $row, string ...$columns): array
    {
        foreach ($columns as $column) {
            if (\array_key_exists($column, $row)) {
                $row[$column] = self::uuidOrNull($row[$column]);
            }
        }

        return $row;
    }

    /**
     * $value with the keys of every object (associative array) sorted,
     * recursively; lists keep their order. MySQL stores JSON objects with
     * their keys reordered, so a value that went through a JSON column is
     * compared with `assertSame(TestSql::sortKeys($expected),
     * TestSql::sortKeys($actual))` where the key order is no contract.
     */
    public static function sortKeys(mixed $value): mixed
    {
        if (!\is_array($value)) {
            return $value;
        }
        $value = array_map(self::sortKeys(...), $value);
        if (!array_is_list($value)) {
            ksort($value, \SORT_STRING);
        }

        return $value;
    }

    /**
     * The columns of the table $table as `[type, nullable, default, length]`
     * by lower-case name, the same on PostgreSQL and MySQL, through the
     * DBAL schema manager:
     *
     * - type: the DBAL type name without `_immutable`; `uuid` for the native
     *   UUID of PostgreSQL (`guid`) and the `BINARY(16)` of MySQL (`binary`
     *   when the type comment is missing); `datetimetz` for MySQL's
     *   `DATETIME`, which has no zone (the bundle maps only `datetimetz`
     *   there); `jsonb` for a JSONB column of PostgreSQL;
     * - nullable: `YES` or `NO`, as information_schema reports it;
     * - default: as DBAL reads it (PostgreSQL's `'open'::character varying`
     *   is `open`, `NULL::...` is null), a boolean default as bool;
     * - length: of string columns only, else null.
     *
     * @return array<string, array{0: string, 1: string, 2: mixed, 3: ?int}>
     */
    public static function columns(Connection $connection, string $table): array
    {
        $mySql = self::isMySql($connection);
        $columns = [];
        foreach (self::table($connection, $table)->getColumns() as $column) {
            $type = preg_replace('/_immutable$/', '', \Doctrine\DBAL\Types\Type::lookupName($column->getType())) ?? '';
            $type = match (true) {
                'guid' === $type => 'uuid',
                $mySql && 'binary' === $type && $column->getFixed() && 16 === $column->getLength() => 'uuid',
                $mySql && 'datetime' === $type => 'datetimetz',
                'json' === $type && true === ($column->getPlatformOptions()['jsonb'] ?? false) => 'jsonb',
                default => $type,
            };
            $default = $column->getDefault();
            if ('boolean' === $type && null !== $default) {
                $default = self::bool($default);
            }
            $columns[strtolower($column->getName())] = [
                $type,
                $column->getNotnull() ? 'NO' : 'YES',
                $default,
                \in_array($type, ['string', 'ascii_string'], true) ? $column->getLength() : null,
            ];
        }

        return $columns;
    }

    /**
     * The indexes of the table $table by lower-case name (the primary key
     * is `primary`), through the DBAL schema manager. A partial index of
     * PostgreSQL has its predicate as the option `where`; MySQL has none.
     *
     * @return array<string, \Doctrine\DBAL\Schema\Index>
     */
    public static function indexes(Connection $connection, string $table): array
    {
        $indexes = [];
        foreach (self::table($connection, $table)->getIndexes() as $name => $index) {
            $indexes[strtolower((string) $name)] = $index;
        }

        return $indexes;
    }

    /**
     * The referenced table and the ON DELETE rule (`CASCADE`, `SET NULL`,
     * `RESTRICT` or `NO ACTION`) of the foreign key of $table on the single
     * column $column; an empty list when there is none. MySQL treats
     * RESTRICT and NO ACTION alike and DBAL reads both as no rule, so both
     * are `NO ACTION` there: compare with {@see restrict()}.
     *
     * @return list<string>
     */
    public static function foreignKey(Connection $connection, string $table, string $column): array
    {
        foreach (self::table($connection, $table)->getForeignKeys() as $foreignKey) {
            if ([strtolower($column)] !== array_map(strtolower(...), $foreignKey->getLocalColumns())) {
                continue;
            }
            $rule = strtoupper((string) (($foreignKey->hasOption('onDelete') ? $foreignKey->getOption('onDelete') : null) ?? 'NO ACTION'));
            if (self::isMySql($connection) && 'RESTRICT' === $rule) {
                $rule = 'NO ACTION';
            }
            $referenced = $foreignKey->getForeignTableName();
            $dot = strrpos($referenced, '.');

            return [strtolower(false === $dot ? $referenced : substr($referenced, $dot + 1)), $rule];
        }

        return [];
    }

    /**
     * The ON DELETE rule RESTRICT as {@see foreignKey()} reports it on the
     * platform of $connection: `RESTRICT` on PostgreSQL, `NO ACTION` on
     * MySQL.
     */
    public static function restrict(Connection $connection): string
    {
        return self::isMySql($connection) ? 'NO ACTION' : 'RESTRICT';
    }

    /**
     * MySQL only: the generation expression and the `EXTRA` of the column
     * $column of $table (e.g. `STORED GENERATED`) from information_schema,
     * which DBAL 3 does not introspect; null when the column is missing.
     *
     * @return array{0: string, 1: string}|null
     */
    public static function mySqlGeneratedColumn(Connection $connection, string $table, string $column): ?array
    {
        if (!self::isMySql($connection)) {
            throw new \LogicException('Generated columns are read on MySQL only.');
        }
        $row = $connection->fetchNumeric(
            'SELECT GENERATION_EXPRESSION, EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column],
        );

        return false === $row ? null : [(string) $row[0], (string) $row[1]];
    }
}

// - revised 2026-12-01 (valueById: probe of one column by UUID)
