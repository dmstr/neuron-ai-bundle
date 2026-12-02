<?php

// file generated with AI assistance: Claude Code - 2026-10-02 21:49:46 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Agents and their immutable versions. The agent points to its
 * current version and every version to its agent; neither foreign key
 * cascades, versions are never deleted. The reserved column
 * neuron_conversation.agent_version gets its foreign key to the version and
 * the index the ORM schema tool generates for it (the column was never
 * written, so no data check is needed). The foreign-key and index names
 * prefixed FK_/IDX_ are the ones Doctrine derives from table and column
 * names, so the ORM schema diff stays empty. No backfill.
 *
 * neuron_agent.current_version_number mirrors the number of the current
 * version; it is the audited field (Gedmo loggable), because the identifier
 * of the association cannot be stored in the audit log. down() drops it
 * with the table.
 */
final class Version20261002214946 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_agent and neuron_agent_version, add the foreign key of neuron_conversation.agent_version (agents of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $agent = $schema->createTable('neuron_agent');
        $agent->addColumn('id', 'uuid');
        $agent->addColumn('current_version_id', 'uuid', ['notnull' => false]);
        $agent->addColumn('name', Types::STRING, ['length' => 190]);
        $agent->addColumn('slug', Types::STRING, ['length' => 190]);
        $agent->addColumn('enabled', Types::BOOLEAN, ['default' => true]);
        $agent->addColumn('current_version_number', Types::INTEGER, ['notnull' => false]);
        $agent->addColumn('draft', Types::JSON);
        $agent->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $agent->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $agent->setPrimaryKey(['id']);
        $agent->addUniqueIndex(['slug'], 'uniq_neuron_agent_slug');
        $agent->addIndex(['current_version_id'], 'idx_neuron_agent_current_version');

        $version = $schema->createTable('neuron_agent_version');
        $version->addColumn('id', 'uuid');
        $version->addColumn('agent_id', 'uuid');
        $version->addColumn('version_number', Types::INTEGER);
        $version->addColumn('configuration', Types::JSON);
        $version->addColumn('published_at', Types::DATETIMETZ_IMMUTABLE);
        $version->addColumn('published_by', Types::STRING, ['length' => 190]);
        $version->setPrimaryKey(['id']);
        $version->addUniqueIndex(['agent_id', 'version_number'], 'uniq_neuron_agent_version_agent_number');
        $version->addIndex(['agent_id'], 'idx_neuron_agent_version_agent');

        $agent->addForeignKeyConstraint('neuron_agent_version', ['current_version_id'], ['id'], [], 'FK_9A33B2819407EE77');
        $version->addForeignKeyConstraint('neuron_agent', ['agent_id'], ['id'], [], 'FK_FA77A3C13414710B');

        $conversation = $schema->getTable('neuron_conversation');
        $conversation->addIndex(['agent_version'], 'IDX_604506E26D4FB169');
        $conversation->addForeignKeyConstraint('neuron_agent_version', ['agent_version'], ['id'], [], 'FK_604506E26D4FB169');
    }

    public function down(Schema $schema): void
    {
        $conversation = $schema->getTable('neuron_conversation');
        $conversation->removeForeignKey('FK_604506E26D4FB169');
        $conversation->dropIndex('IDX_604506E26D4FB169');
        $schema->getTable('neuron_agent')->removeForeignKey('FK_9A33B2819407EE77');
        $schema->getTable('neuron_agent_version')->removeForeignKey('FK_FA77A3C13414710B');
        $schema->dropTable('neuron_agent_version');
        $schema->dropTable('neuron_agent');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
