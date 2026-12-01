<?php

// file generated with AI assistance: Claude Code - 2026-10-09 06:42:28 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * The MCP tool catalogue keeps three more fields of a `tools/list`
 * definition: `neuron_mcp_tool.title` (display name), `annotations`
 * (behaviour hints such as `readOnlyHint`) and `meta` (the tool's `_meta`).
 * All nullable without backfill: the next scan or sync fills them from the
 * server.
 *
 * down() drops the three columns.
 */
final class Version20261009100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_mcp_tool.title, annotations and meta (MCP tool catalogue of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_mcp_tool');
        $table->addColumn('title', Types::STRING, ['length' => 255, 'notnull' => false]);
        $table->addColumn('annotations', Types::JSON, ['notnull' => false]);
        $table->addColumn('meta', Types::JSON, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_mcp_tool');
        $table->dropColumn('meta');
        $table->dropColumn('annotations');
        $table->dropColumn('title');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
