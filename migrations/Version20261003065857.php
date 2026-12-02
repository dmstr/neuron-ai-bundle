<?php

// file generated with AI assistance: Claude Code - 2026-10-03 06:58:57 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * User-turn limit per conversation: the maximum number of user
 * turns a conversation accepts, fixed at creation. Existing rows keep NULL
 * (unlimited); no data migration. The close reason `user_turn_limit` needs
 * no schema change (`close_reason` is VARCHAR(20)).
 */
final class Version20261003065857 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_conversation.max_user_turns (user-turn limit of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('neuron_conversation')
            ->addColumn('max_user_turns', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $schema->getTable('neuron_conversation')->dropColumn('max_user_turns');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
