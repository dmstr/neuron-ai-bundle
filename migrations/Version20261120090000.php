<?php

// file generated with AI assistance: Claude Code - 2026-11-20 09:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Review state of feedback: `status` (`open`, `fixed`, `wontfix`; existing
 * rows become `open`) and a free `review_note`, so answers rated down can be
 * worked through like judge suggestions.
 *
 * The schema follows the ORM schema tool's output for the entity mapping, so
 * the ORM diff stays clean.
 */
final class Version20261120090000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add status and review_note to neuron_feedback (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_feedback');
        $table->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'open']);
        $table->addColumn('review_note', Types::TEXT, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_feedback');
        $table->dropColumn('status');
        $table->dropColumn('review_note');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
