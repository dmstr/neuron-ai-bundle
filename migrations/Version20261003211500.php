<?php

// file generated with AI assistance: Claude Code - 2026-10-03 21:15:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Feedback: neuron_feedback holds feedback on a conversation
 * (ON DELETE CASCADE) or one of its messages (ON DELETE SET NULL) with
 * rating, reason, comment, the derived source (`enduser`, `reviewer`) and
 * the submitter's user identifier.
 *
 * Every foreign-key column has an explicitly named index, so the ORM adds no
 * implicit IDX_ index; the FK_ names are the ones Doctrine derives from table
 * and column names, so the ORM schema diff stays empty.
 */
final class Version20261003211500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_feedback (feedback on conversations and messages, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_feedback');
        $table->addColumn('id', 'uuid');
        $table->addColumn('conversation_id', 'uuid');
        $table->addColumn('message_id', 'uuid', ['notnull' => false]);
        $table->addColumn('rating', Types::STRING, ['length' => 10, 'notnull' => false]);
        $table->addColumn('reason', Types::STRING, ['length' => 255, 'notnull' => false]);
        $table->addColumn('comment', Types::TEXT, ['notnull' => false]);
        $table->addColumn('source', Types::STRING, ['length' => 20]);
        $table->addColumn('subject', Types::STRING, ['length' => 255]);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addIndex(['conversation_id'], 'idx_neuron_feedback_conversation');
        $table->addIndex(['message_id'], 'idx_neuron_feedback_message');
        $table->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_9A82C629AC0396');
        $table->addForeignKeyConstraint('neuron_message', ['message_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_9A82C62537A1329');
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_feedback');
        $table->removeForeignKey('FK_9A82C629AC0396');
        $table->removeForeignKey('FK_9A82C62537A1329');
        $schema->dropTable('neuron_feedback');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
