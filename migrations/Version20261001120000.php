<?php

// file generated with AI assistance: Claude Code - 2026-10-01 13:17:06 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Reindex state of a collection: the target model of a running reindex
 * (pending_embedding_model) and the job queue job of the last reindex
 * (reindex_job_id, deliberately without a foreign key so that job cleanup
 * never touches collections).
 */
final class Version20261001120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add pending_embedding_model and reindex_job_id to neuron_collection (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_collection');
        $table->addColumn('pending_embedding_model', Types::STRING, ['length' => 190, 'notnull' => false]);
        $table->addColumn('reindex_job_id', Types::STRING, ['length' => 36, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_collection');
        $table->dropColumn('reindex_job_id');
        $table->dropColumn('pending_embedding_model');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
