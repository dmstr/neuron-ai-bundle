<?php

// file generated with AI assistance: Claude Code - 2026-10-06 18:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Provider model catalogue: one row per model an `ollama` or
 * `anthropic` connection offers, with capabilities (JSONB, filtered with
 * `@>`), trained context length, output limit, sampling support and the
 * endpoint fingerprint of the describe. Rows are deleted together with
 * their connection (ON DELETE CASCADE onto the platform table
 * dmstr_api_configuration); they are no references, so the provider
 * connection delete guard does not count them.
 *
 * The schema is the ORM schema tool's output for the entity mapping (same
 * FK name, json/jsonb types and index names), so the ORM diff stays clean.
 */
final class Version20261006180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_provider_model (model catalogue of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_provider_model');
        $table->addColumn('id', 'uuid');
        $table->addColumn('api_configuration_id', 'uuid');
        $table->addColumn('name', Types::STRING, ['length' => 190]);
        $table->addColumn('display_name', Types::STRING, ['length' => 190, 'notnull' => false]);
        $table->addColumn('family', Types::STRING, ['length' => 100, 'notnull' => false]);
        $table->addColumn('parameter_size', Types::STRING, ['length' => 32, 'notnull' => false]);
        $table->addColumn('quantization', Types::STRING, ['length' => 32, 'notnull' => false]);
        // JSONB on PostgreSQL (filtered with @>), JSON on MySQL.
        $table->addColumn('capabilities', Types::JSON, ['notnull' => false, 'platformOptions' => ['jsonb' => true]]);
        $table->addColumn('max_context_length', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('max_output_tokens', Types::INTEGER, ['notnull' => false]);
        $table->addColumn('supports_sampling', Types::BOOLEAN, ['notnull' => false]);
        $table->addColumn('digest', Types::STRING, ['length' => 80, 'notnull' => false]);
        $table->addColumn('endpoint_fingerprint', Types::STRING, ['length' => 64]);
        $table->addColumn('provider_data', Types::JSON, ['notnull' => false]);
        $table->addColumn('synced_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('last_error', Types::TEXT, ['notnull' => false]);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['api_configuration_id', 'name'], 'uniq_neuron_provider_model_api_configuration_name');
        $table->addIndex(['api_configuration_id'], 'idx_neuron_provider_model_api_configuration');
        $table->addForeignKeyConstraint('dmstr_api_configuration', ['api_configuration_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_5659D465316D888C');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('neuron_provider_model');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
