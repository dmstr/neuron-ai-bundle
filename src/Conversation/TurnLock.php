<?php

// file generated with AI assistance: Claude Code - 2026-10-01 15:35:36 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Conversation;

use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Symfony\Component\Uid\Uuid;

/**
 * Per-conversation turn lock: a session-level lock on the default
 * connection, a PostgreSQL advisory lock keyed by {@see keyFor()} or a MySQL
 * user-level lock named by {@see lockName()}.
 *
 * Session-level locks need the same database session for lock and unlock,
 * so this does not work behind a transaction-pooling connection pooler.
 * Both kinds are held per connection and die with it, so the running flag
 * of a conversation is derived from the lock, see {@see isHeld()}: on
 * PostgreSQL from `pg_locks` with the same key (classid = high 32 bits,
 * objid = low 32 bits, objsubid = 1), on MySQL from `IS_USED_LOCK()`.
 *
 * PostgreSQL advisory locks belong to one database; MySQL user-level locks
 * are server-wide, so their name carries a prefix derived from the database
 * name and two databases on one server never block each other.
 */
final class TurnLock
{
    /**
     * PostgreSQL stores a 64-bit advisory key as `classid` (high 32 bits)
     * and `objid` (low 32 bits) with `objsubid = 1`; the bigint shift wraps,
     * so the signed key compares correctly.
     */
    private const string HELD_SQL = <<<'SQL'
        SELECT count(*) FROM pg_locks
        WHERE locktype = 'advisory'
          AND database = (SELECT oid FROM pg_database WHERE datname = current_database())
          AND objsubid = 1
          AND ((classid::bigint << 32) | objid::bigint) = :key
        SQL;

    /** Start of every MySQL lock name of a turn. */
    private const string NAME_PREFIX = 'neuron_turn:';

    /** Hex digits of the database hash in a MySQL lock name. */
    private const int DATABASE_HASH_LENGTH = 16;

    /** The name of the connection's database, read once ({@see name()}). */
    private ?string $database = null;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * The signed 64-bit advisory lock key: the first 8 bytes of the UUID,
     * big-endian.
     */
    public static function keyFor(Uuid $id): int
    {
        // 'J' reads an unsigned 64-bit big-endian value; PHP has no unsigned
        // integers, so values >= 2^63 come back as the negative two's
        // complement, which is the signed bigint PostgreSQL expects.
        $value = unpack('J', substr($id->toBinary(), 0, 8));
        if (false === $value) {
            throw new \LogicException('Could not unpack the UUID.');
        }

        return (int) $value[1];
    }

    /**
     * The MySQL lock name of the conversation $id in the database
     * $database: `neuron_turn:<16 hex digits of the SHA-256 of the
     * database name>:<32 hex digits of the UUID>`, 61 characters, within
     * MySQL's limit of 64.
     */
    public static function lockName(string $database, Uuid $id): string
    {
        return self::NAME_PREFIX.substr(hash('sha256', $database), 0, self::DATABASE_HASH_LENGTH).':'.bin2hex($id->toBinary());
    }

    /**
     * @return bool false when another session holds the lock
     */
    public function acquire(Uuid $id): bool
    {
        if (SqlPlatform::isMySql($this->connection)) {
            // 1: acquired, 0: held by another session (timeout 0), NULL: error.
            return 1 === (int) $this->connection->fetchOne('SELECT GET_LOCK(:name, 0)', ['name' => $this->name($id)]);
        }

        return (bool) $this->connection->fetchOne('SELECT pg_try_advisory_lock(CAST(:key AS BIGINT))', ['key' => self::keyFor($id)], ['key' => ParameterType::INTEGER]);
    }

    public function release(Uuid $id): void
    {
        if (SqlPlatform::isMySql($this->connection)) {
            $this->connection->fetchOne('SELECT RELEASE_LOCK(:name)', ['name' => $this->name($id)]);

            return;
        }

        $this->connection->fetchOne('SELECT pg_advisory_unlock(CAST(:key AS BIGINT))', ['key' => self::keyFor($id)], ['key' => ParameterType::INTEGER]);
    }

    /**
     * Whether any session (this one included) holds the lock, i.e. whether
     * a turn of the conversation runs. The lock dies with its worker, so
     * this is never stale.
     */
    public function isHeld(Uuid $id): bool
    {
        if (SqlPlatform::isMySql($this->connection)) {
            // The id of the holding connection, NULL while nobody holds it.
            $holder = $this->connection->fetchOne('SELECT IS_USED_LOCK(:name)', ['name' => $this->name($id)]);

            return null !== $holder && false !== $holder;
        }

        return (int) $this->connection->fetchOne(self::HELD_SQL, ['key' => self::keyFor($id)], ['key' => ParameterType::INTEGER]) > 0;
    }

    /**
     * The MySQL lock name of $id in the connection's current database.
     */
    private function name(Uuid $id): string
    {
        if (null === $this->database) {
            $database = $this->connection->fetchOne('SELECT DATABASE()');
            if (!\is_string($database) || '' === $database) {
                throw new \LogicException('The turn lock needs a database selected on the connection.');
            }
            $this->database = $database;
        }

        return self::lockName($this->database, $id);
    }
}
