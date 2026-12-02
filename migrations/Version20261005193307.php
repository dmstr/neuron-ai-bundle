<?php

// file generated with AI assistance: Claude Code - 2026-10-05 19:33:07 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Provider connections of conversations and messages:
 *  - `neuron_conversation.provider_connection_id`: the `ollama` or
 *    `anthropic` connection the turns run on, with a foreign key to
 *    `dmstr_api_configuration` without cascade (the delete guard refuses
 *    to delete a referenced connection with 409; the key is the backstop);
 *  - `neuron_message.connection_id`: the connection an assistant record ran
 *    on, a plain UUID without foreign key.
 *
 * Both columns are nullable because the migration runs on filled dev
 * schemas; `provider` stays as the derived type (`neuron_conversation.provider`
 * NOT NULL). Conversations without `provider_connection_id` are stale on
 * their next turn (422). No data migration.
 */
final class Version20261005193307 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_conversation.provider_connection_id (FK) and neuron_message.connection_id (provider connections, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $conversation = $schema->getTable('neuron_conversation');
        $conversation->addColumn('provider_connection_id', 'uuid', ['notnull' => false]);
        $conversation->addIndex(['provider_connection_id'], 'IDX_604506E2B853863C');
        $conversation->addForeignKeyConstraint('dmstr_api_configuration', ['provider_connection_id'], ['id'], [], 'FK_604506E2B853863C');

        $schema->getTable('neuron_message')->addColumn('connection_id', 'uuid', ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_message')->dropColumn('connection_id');

        $conversation = $schema->getTable('neuron_conversation');
        $conversation->removeForeignKey('FK_604506E2B853863C');
        $conversation->dropIndex('IDX_604506E2B853863C');
        $conversation->dropColumn('provider_connection_id');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
