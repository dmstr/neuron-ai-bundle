<?php

// file generated with AI assistance: Claude Code - 2026-10-13 18:45:18 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Collection lock: `neuron_collection.locked_at` (when the collection was
 * locked) and `locked_by` (identifier of the user who locked it). Both
 * nullable without backfill: every existing collection stays unlocked.
 *
 * down() drops the two columns, which unlocks every collection.
 */
final class Version20261013120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_collection.locked_at and locked_by (collection lock of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_collection');
        // DBAL 3 reads the mapped type from the column comment, which the
        // schema API writes for datetimetz_immutable.
        $table->addColumn('locked_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('locked_by', Types::STRING, ['length' => 190, 'notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_collection');
        $table->dropColumn('locked_by');
        $table->dropColumn('locked_at');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}

// - revised 2026-10-13 20:23:34 UTC
