<?php

// file generated with AI assistance: Claude Code - 2026-10-03 20:30:19 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Output templates: `neuron_message.frame` holds the rendered
 * `frame` template of the agent version, split at its `{{answer}}` into
 * `{"prefix": ..., "suffix": ...}`, on the final record of a framed turn
 * only. Existing rows keep NULL (unframed); no data migration.
 */
final class Version20261003203019 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_message.frame (output frame of the final answer, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('neuron_message')
            ->addColumn('frame', Types::JSON, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_message')->dropColumn('frame');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
