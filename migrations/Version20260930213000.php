<?php

// file generated with AI assistance: Claude Code - 2026-09-30 21:41:04 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * MCP tool catalogue: one row per tool an `mcp` connection announces. Rows
 * are deleted together with their connection (ON DELETE CASCADE onto the
 * platform table dmstr_api_configuration, which the api-configuration
 * bundle's earlier migrations create).
 */
final class Version20260930213000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_mcp_tool (MCP tool catalogue of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_mcp_tool');
        $table->addColumn('id', 'uuid');
        $table->addColumn('api_configuration_id', 'uuid');
        $table->addColumn('name', Types::STRING, ['length' => 190]);
        $table->addColumn('description', Types::TEXT, ['notnull' => false]);
        $table->addColumn('input_schema', Types::JSON, ['notnull' => false]);
        $table->addColumn('synced_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('last_error', Types::TEXT, ['notnull' => false]);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['api_configuration_id', 'name'], 'uniq_neuron_mcp_tool_api_configuration_name');
        $table->addIndex(['api_configuration_id'], 'idx_neuron_mcp_tool_api_configuration');
        $table->addForeignKeyConstraint('dmstr_api_configuration', ['api_configuration_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_FFC5E057316D888C');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('neuron_mcp_tool');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
