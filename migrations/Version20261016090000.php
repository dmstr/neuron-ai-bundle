<?php

// file generated with AI assistance: Claude Code - 2026-10-16 08:40:52 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Artifact ledger: one row per file an agent wrote with the
 * artifact tools, keyed by owner and lower-cased path (unique, so names
 * differing only in case are caught before a case-insensitive share merges
 * them). The conversation reference is SET NULL when the conversation is
 * deleted: the file outlives it, `created_by`/`updated_by` keep the ids.
 *
 * The schema follows the ORM schema tool's output for the entity mapping
 * (FK name, types, DC2Type comments), so the ORM diff stays clean.
 */
final class Version20261016090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_artifact (artifact ledger of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        $this->abortIf(!$platform instanceof PostgreSQLPlatform && !$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');

        $table = $schema->createTable('neuron_artifact');
        $table->addColumn('id', 'uuid');
        $table->addColumn('conversation_id', 'uuid', ['notnull' => false]);
        $table->addColumn('owner_subject', Types::STRING, ['length' => 255]);
        $table->addColumn('path', Types::STRING, ['length' => 1024]);
        $table->addColumn('path_lower', Types::STRING, ['length' => 1024]);
        $table->addColumn('size_bytes', Types::INTEGER);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('created_by', Types::STRING, ['length' => 36]);
        $table->addColumn('updated_by', Types::STRING, ['length' => 36]);
        $table->setPrimaryKey(['id']);
        if ($platform instanceof PostgreSQLPlatform) {
            // PostgreSQL only: in utf8mb4 the key (255 + 1024 characters)
            // exceeds the 3072 bytes of an InnoDB index.
            $table->addUniqueIndex(['owner_subject', 'path_lower'], 'uniq_neuron_artifact_owner_path_lower');
        }
        // TODO: MySQL equivalent of uniq_neuron_artifact_owner_path_lower (added by a later migration with the MySQL mapping work)
        $table->addIndex(['conversation_id'], 'idx_neuron_artifact_conversation');
        $table->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_936408169AC0396');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('neuron_artifact');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
