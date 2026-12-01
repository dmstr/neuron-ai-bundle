<?php

// file generated with AI assistance: Claude Code - 2026-10-08 16:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Adds `available` to the provider model catalogue. The scan no longer
 * deletes a model the connection stops offering but marks it unavailable,
 * so catalogue rows can be referenced by foreign keys. Existing rows were
 * all offered at their last scan and start as available.
 */
final class Version20261008160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add available flag to neuron_provider_model (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('neuron_provider_model')->addColumn('available', Types::BOOLEAN, ['default' => true]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_provider_model')->dropColumn('available');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
