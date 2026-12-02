<?php

// file generated with AI assistance: Claude Code - 2026-10-01 15:21:48 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Persisted conversations and their message records. Messages are deleted
 * with their conversation (ON DELETE CASCADE); the sequence of a message is
 * unique per conversation. No reference to application tables: bundle
 * migrations run before every application migration (namespace-first
 * ordering).
 */
final class Version20261001152148 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_conversation and neuron_message (conversations of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $conversation = $schema->createTable('neuron_conversation');
        $conversation->addColumn('id', 'uuid');
        $conversation->addColumn('owner_subject', Types::STRING, ['length' => 190]);
        $conversation->addColumn('title', Types::STRING, ['length' => 190, 'notnull' => false]);
        $conversation->addColumn('status', Types::STRING, ['length' => 20]);
        $conversation->addColumn('provider', Types::STRING, ['length' => 20]);
        $conversation->addColumn('model', Types::STRING, ['length' => 190]);
        $conversation->addColumn('collections', Types::JSON);
        $conversation->addColumn('mcp_connections', Types::JSON);
        $conversation->addColumn('retrieval_depth', Types::INTEGER);
        $conversation->addColumn('agent_version', 'uuid', ['notnull' => false]);
        $conversation->addColumn('language', Types::STRING, ['length' => 16, 'notnull' => false]);
        $conversation->addColumn('next_sequence', Types::INTEGER);
        $conversation->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $conversation->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $conversation->setPrimaryKey(['id']);
        $conversation->addIndex(['owner_subject'], 'idx_neuron_conversation_owner_subject');
        $conversation->addIndex(['status'], 'idx_neuron_conversation_status');

        $message = $schema->createTable('neuron_message');
        $message->addColumn('id', 'uuid');
        $message->addColumn('conversation_id', 'uuid');
        $message->addColumn('sequence', Types::INTEGER);
        $message->addColumn('step', Types::INTEGER);
        $message->addColumn('role', Types::STRING, ['length' => 16]);
        $message->addColumn('kind', Types::STRING, ['length' => 20]);
        $message->addColumn('status', Types::STRING, ['length' => 16]);
        $message->addColumn('content', Types::TEXT, ['notnull' => false]);
        $message->addColumn('provider', Types::STRING, ['length' => 20, 'notnull' => false]);
        $message->addColumn('model', Types::STRING, ['length' => 190, 'notnull' => false]);
        $message->addColumn('usage', Types::JSON, ['notnull' => false]);
        $message->addColumn('sources', Types::JSON, ['notnull' => false]);
        $message->addColumn('tool_name', Types::STRING, ['length' => 190, 'notnull' => false]);
        $message->addColumn('tool_call_id', Types::STRING, ['length' => 190, 'notnull' => false]);
        $message->addColumn('tool_input', Types::JSON, ['notnull' => false]);
        $message->addColumn('tool_result', Types::TEXT, ['notnull' => false]);
        $message->addColumn('tool_error', Types::BOOLEAN, ['default' => false]);
        $message->addColumn('duration_ms', Types::INTEGER, ['notnull' => false]);
        $message->addColumn('error', Types::TEXT, ['notnull' => false]);
        $message->addColumn('response_schema', Types::JSON, ['notnull' => false]);
        $message->addColumn('structured', Types::JSON, ['notnull' => false]);
        $message->addColumn('provider_payload', Types::JSON, ['notnull' => false]);
        $message->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $message->setPrimaryKey(['id']);
        $message->addIndex(['conversation_id'], 'idx_neuron_message_conversation');
        $message->addIndex(['status'], 'idx_neuron_message_status');
        $message->addUniqueIndex(['conversation_id', 'sequence'], 'uniq_neuron_message_conversation_sequence');
        $message->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_8C1CDC559AC0396');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('neuron_message');
        $schema->dropTable('neuron_conversation');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
