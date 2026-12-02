<?php

// file generated with AI assistance: Claude Code - 2026-12-02 12:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Public access per agent on `neuron_agent`: `public_access` (off for every
 * existing agent) and its optional call limit per address and hour; null
 * falls back to the anonymous conversations policy.
 */
final class Version20261202120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add public access and its call limit to neuron_agent (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_agent');
        $table->addColumn('public_access', Types::BOOLEAN, ['default' => false]);
        $table->addColumn('public_calls_per_address_and_hour', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_agent');
        $table->dropColumn('public_access');
        $table->dropColumn('public_calls_per_address_and_hour');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
