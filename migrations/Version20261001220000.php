<?php

// file generated with AI assistance: Claude Code - 2026-10-01 22:14:12 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Stream events of the streaming conversation turn (resumption via
 * `Last-Event-ID`) and the cancel flag of a conversation. Events are
 * deleted with their conversation (ON DELETE CASCADE); `message_id` names
 * the in-flight assistant record without a foreign key. The id is a
 * BIGSERIAL because DBAL 3 maps an IDENTITY-generated bigint to it on
 * PostgreSQL; an identity column would show up in the ORM schema diff.
 */
final class Version20261001220000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_stream_event and add neuron_conversation.cancel_requested_at (streaming turn of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_stream_event');
        // BIGSERIAL on PostgreSQL, BIGINT AUTO_INCREMENT on MySQL.
        $table->addColumn('id', Types::BIGINT, ['autoincrement' => true]);
        $table->addColumn('conversation_id', 'uuid');
        $table->addColumn('message_id', 'uuid');
        $table->addColumn('type', Types::STRING, ['length' => 20]);
        $table->addColumn('payload', Types::JSON);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['conversation_id', 'id'], 'idx_neuron_stream_event_conversation');
        // The ORM schema tool adds this foreign-key index next to the
        // composite one; created here so the schema diff stays empty.
        $table->addIndex(['conversation_id'], 'IDX_9E0DCFC79AC0396');
        $table->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_9E0DCFC79AC0396');

        $schema->getTable('neuron_conversation')
            ->addColumn('cancel_requested_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_conversation')->dropColumn('cancel_requested_at');
        $schema->dropTable('neuron_stream_event');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
