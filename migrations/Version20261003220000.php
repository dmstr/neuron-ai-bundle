<?php

// file generated with AI assistance: Claude Code - 2026-10-03 22:15:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Conversation replay: neuron_conversation_replay holds one
 * replay of a source conversation onto an agent version. Its id is the id
 * of the replay conversation (conversation_id, unique, ON DELETE CASCADE);
 * the source is referenced with ON DELETE SET NULL at database level,
 * because the anonymous purge deletes conversations with DQL and no ORM
 * cascade runs; the target version with ON DELETE RESTRICT. The new origin
 * value `replay` of neuron_conversation.origin needs no schema change.
 *
 * Every foreign-key column has an explicitly named index (the unique index
 * on conversation_id covers its foreign key), so the ORM adds no implicit
 * IDX_ index; the FK_ names are the ones Doctrine derives from table and
 * column names, so the ORM schema diff stays empty.
 */
final class Version20261003220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_conversation_replay (conversation replay, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_conversation_replay');
        $table->addColumn('id', 'uuid');
        $table->addColumn('conversation_id', 'uuid');
        $table->addColumn('source_conversation_id', 'uuid', ['notnull' => false]);
        $table->addColumn('target_version_id', 'uuid');
        $table->addColumn('owner_subject', Types::STRING, ['length' => 190]);
        $table->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'pending']);
        $table->addColumn('language', Types::STRING, ['length' => 16, 'notnull' => false]);
        $table->addColumn('overrides', Types::JSON, ['notnull' => false]);
        $table->addColumn('source_message_ids', Types::JSON);
        $table->addColumn('job_id', Types::STRING, ['length' => 36, 'notnull' => false]);
        $table->addColumn('cancel_requested_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('turns_replayed', Types::INTEGER, ['default' => 0]);
        $table->addColumn('turns_total', Types::INTEGER, ['default' => 0]);
        $table->addColumn('error_message', Types::TEXT, ['notnull' => false]);
        $table->addColumn('started_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('finished_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['conversation_id'], 'uniq_neuron_conversation_replay_conversation');
        $table->addIndex(['source_conversation_id'], 'idx_neuron_conversation_replay_source');
        $table->addIndex(['target_version_id'], 'idx_neuron_conversation_replay_target_version');
        $table->addIndex(['owner_subject'], 'idx_neuron_conversation_replay_owner_subject');
        $table->addIndex(['status'], 'idx_neuron_conversation_replay_status');
        $table->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_C95767689AC0396');
        $table->addForeignKeyConstraint('neuron_conversation', ['source_conversation_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_C9576768AFB32D9D');
        $table->addForeignKeyConstraint('neuron_agent_version', ['target_version_id'], ['id'], ['onDelete' => 'RESTRICT'], 'FK_C95767687950FF94');
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_conversation_replay');
        $table->removeForeignKey('FK_C95767689AC0396');
        $table->removeForeignKey('FK_C9576768AFB32D9D');
        $table->removeForeignKey('FK_C95767687950FF94');
        $schema->dropTable('neuron_conversation_replay');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
