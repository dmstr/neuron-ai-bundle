<?php

// file generated with AI assistance: Claude Code - 2026-10-16 08:40:52 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Artifact;

use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Types\Types;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The artifact ledger on the table `neuron_artifact`
 * ({@see \Dmstr\NeuronAiBundle\Entity\Artifact}).
 *
 * Plain DBAL instead of the EntityManager: the ledger is written while a
 * turn runs, and a flush there would also flush whatever the turn has
 * pending in the unit of work. The upsert is one statement on the unique
 * key over owner and lower-cased path: `INSERT ... ON CONFLICT
 * (owner_subject, path_lower)` on PostgreSQL, `INSERT ... ON DUPLICATE KEY
 * UPDATE` on MySQL, where the key is `(owner_subject, <hash of
 * path_lower>)` with a column the database generates. The conversation
 * reference is looked up in the same statement, so a conversation deleted
 * in the meantime leaves it null instead of failing the foreign key.
 *
 * On MySQL the lower-cased path is compared byte by byte (`CAST(... AS
 * BINARY)`), as the hashed unique key and PostgreSQL do: the default
 * collation of MySQL would match `café` and `cafe` as one path.
 */
final class DoctrineArtifactLedger implements ArtifactLedgerInterface
{
    private const string UPSERT_SQL = <<<'SQL'
        INSERT INTO neuron_artifact (id, owner_subject, path, path_lower, size_bytes, conversation_id, created_at, updated_at, created_by, updated_by)
        VALUES (:id, :owner, :path, :pathLower, :size, (SELECT c.id FROM neuron_conversation c WHERE c.id = :conversation), :now, :now, :conversation, :conversation)
        ON CONFLICT (owner_subject, path_lower) DO UPDATE
        SET path = EXCLUDED.path, size_bytes = EXCLUDED.size_bytes, updated_at = EXCLUDED.updated_at, updated_by = EXCLUDED.updated_by
        SQL;

    /**
     * The MySQL form of {@see UPSERT_SQL}: the row alias `incoming` (MySQL
     * 8.0.19+) instead of `EXCLUDED`, and the conversation looked up by
     * its binary id (`:conversationId`) while `created_by`/`updated_by`
     * keep its text.
     */
    private const string UPSERT_SQL_MYSQL = <<<'SQL'
        INSERT INTO neuron_artifact (id, owner_subject, path, path_lower, size_bytes, conversation_id, created_at, updated_at, created_by, updated_by)
        VALUES (:id, :owner, :path, :pathLower, :size, (SELECT c.id FROM neuron_conversation c WHERE c.id = :conversationId), :now, :now, :conversation, :conversation) AS incoming
        ON DUPLICATE KEY UPDATE
        path = incoming.path, size_bytes = incoming.size_bytes, updated_at = incoming.updated_at, updated_by = incoming.updated_by
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function find(string $ownerSubject, string $pathLower): ?ArtifactLedgerEntry
    {
        $row = $this->connection->fetchAssociative(
            'SELECT path, size_bytes FROM neuron_artifact WHERE owner_subject = :owner AND '.$this->pathCondition('='),
            ['owner' => $ownerSubject, 'path' => $pathLower],
        );

        return false === $row ? null : new ArtifactLedgerEntry((string) $row['path'], (int) $row['size_bytes']);
    }

    public function countInFolder(string $ownerSubject, string $folder): int
    {
        // LIKE metacharacters of the folder name are escaped (backslash is
        // the default escape character of PostgreSQL and MySQL).
        $prefix = addcslashes(ArtifactPath::lower(rtrim($folder, '/')), '\\%_').'/%';

        return (int) $this->connection->fetchOne(
            'SELECT count(*) FROM neuron_artifact WHERE owner_subject = :owner AND '.$this->pathCondition('LIKE'),
            ['owner' => $ownerSubject, 'path' => $prefix],
        );
    }

    public function totalSize(string $ownerSubject): int
    {
        return (int) $this->connection->fetchOne(
            'SELECT COALESCE(SUM(size_bytes), 0) FROM neuron_artifact WHERE owner_subject = :owner',
            ['owner' => $ownerSubject],
        );
    }

    public function record(string $ownerSubject, string $path, int $sizeBytes, string $conversationId): void
    {
        $parameters = [
            'id' => Uuid::v4()->toRfc4122(),
            'owner' => $ownerSubject,
            'path' => $path,
            'pathLower' => ArtifactPath::lower($path),
            'size' => $sizeBytes,
            'conversation' => $conversationId,
            'now' => SqlPlatform::utcNow(),
        ];
        $types = ['id' => UuidType::NAME, 'size' => Types::INTEGER, 'now' => Types::DATETIMETZ_IMMUTABLE];

        if (SqlPlatform::isMySql($this->connection)) {
            $this->connection->executeStatement(
                self::UPSERT_SQL_MYSQL,
                $parameters + ['conversationId' => $conversationId],
                $types + ['conversationId' => UuidType::NAME],
            );

            return;
        }

        $this->connection->executeStatement(self::UPSERT_SQL, $parameters, $types);
    }

    /**
     * The condition on `path_lower` against the parameter `:path` with
     * $operator (`=` or `LIKE`): byte by byte on MySQL (see the class
     * comment), plain on PostgreSQL.
     */
    private function pathCondition(string $operator): string
    {
        return SqlPlatform::isMySql($this->connection)
            ? 'CAST(path_lower AS BINARY) '.$operator.' CAST(:path AS BINARY)'
            : 'path_lower '.$operator.' :path';
    }
}
