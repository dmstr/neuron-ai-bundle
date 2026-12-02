<?php

// file generated with AI assistance: Claude Code - 2026-09-30 05:42:49 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

final class Version20260930054249 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_collection (knowledge collections of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->createTable('neuron_collection');
        $table->addColumn('id', 'uuid');
        $table->addColumn('name', Types::STRING, ['length' => 190]);
        $table->addColumn('description', Types::TEXT, ['notnull' => false]);
        $table->addColumn('embedding_model', Types::STRING, ['length' => 190]);
        $table->addColumn('embedding_dimension', Types::INTEGER);
        $table->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $table->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $table->setPrimaryKey(['id']);
        $table->addUniqueIndex(['name'], 'uniq_neuron_collection_name');
    }

    public function down(Schema $schema): void
    {
        $schema->dropTable('neuron_collection');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
