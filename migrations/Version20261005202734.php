<?php

// file generated with AI assistance: Claude Code - 2026-10-05 20:27:34 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Embedding connections of collections:
 *  - `neuron_collection.embedding_connection_id`: the `ollama` connection
 *    the collection's vectors are computed through;
 *  - `neuron_collection.pending_embedding_connection_id`: the target
 *    connection of a running reindex, next to `pending_embedding_model`.
 *
 * Both reference `dmstr_api_configuration` without cascade (the delete
 * guard refuses to delete a referenced connection with 409; the keys are
 * the backstop). Both are nullable because the migration runs on filled
 * dev schemas; a collection without `embedding_connection_id` is stale
 * (ingest, retrieval and reindex runs refuse it). No data migration.
 */
final class Version20261005202734 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_collection.embedding_connection_id and pending_embedding_connection_id (FKs, provider connections, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $collection = $schema->getTable('neuron_collection');
        $collection->addColumn('embedding_connection_id', 'uuid', ['notnull' => false]);
        $collection->addColumn('pending_embedding_connection_id', 'uuid', ['notnull' => false]);
        $collection->addIndex(['embedding_connection_id'], 'IDX_9A8D89A012CB3F5F');
        $collection->addIndex(['pending_embedding_connection_id'], 'IDX_9A8D89A0F5C46869');
        $collection->addForeignKeyConstraint('dmstr_api_configuration', ['embedding_connection_id'], ['id'], [], 'FK_9A8D89A012CB3F5F');
        $collection->addForeignKeyConstraint('dmstr_api_configuration', ['pending_embedding_connection_id'], ['id'], [], 'FK_9A8D89A0F5C46869');
    }

    public function down(Schema $schema): void
    {
        $collection = $schema->getTable('neuron_collection');
        $collection->removeForeignKey('FK_9A8D89A0F5C46869');
        $collection->removeForeignKey('FK_9A8D89A012CB3F5F');
        $collection->dropIndex('IDX_9A8D89A0F5C46869');
        $collection->dropIndex('IDX_9A8D89A012CB3F5F');
        $collection->dropColumn('pending_embedding_connection_id');
        $collection->dropColumn('embedding_connection_id');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
