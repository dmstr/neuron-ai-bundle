<?php

// file generated with AI assistance: Claude Code - 2026-10-03 13:27:55 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Start parameters of agent conversations: the `variables`
 * object given at creation with an agent, substituted into the version's
 * instructions at every turn. Existing rows keep NULL (no agent variables);
 * no data migration. The column is not audited (personal data).
 */
final class Version20261003132755 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_conversation.variables (start parameters of agent conversations of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('neuron_conversation')
            ->addColumn('variables', Types::JSON, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_conversation')->dropColumn('variables');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
