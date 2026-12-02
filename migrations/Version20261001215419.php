<?php

// file generated with AI assistance: Claude Code - 2026-10-01 21:54:19 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Anonymous conversations: the anonymous flag, the SHA-256 hash
 * of the capability token (unique), the keyed hash of the creating client
 * address, the turn and token counters, and when and why a conversation was
 * closed. The status keeps VARCHAR(20) (`closed` is a new value). Existing
 * rows become non-anonymous conversations with zero counters; no data
 * migration.
 */
final class Version20261001215419 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Anonymous conversations: token and address hashes, turn and token counters, close time and reason (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $table = $schema->getTable('neuron_conversation');
        $table->addColumn('anonymous', Types::BOOLEAN, ['default' => false]);
        $table->addColumn('token_hash', Types::STRING, ['length' => 64, 'notnull' => false]);
        $table->addColumn('address_hash', Types::STRING, ['length' => 64, 'notnull' => false]);
        $table->addColumn('turn_count', Types::INTEGER, ['default' => 0]);
        $table->addColumn('tokens_used', Types::INTEGER, ['default' => 0]);
        $table->addColumn('closed_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $table->addColumn('close_reason', Types::STRING, ['length' => 20, 'notnull' => false]);
        $table->addUniqueIndex(['token_hash'], 'uniq_neuron_conversation_token_hash');
        $table->addIndex(['anonymous', 'closed_at'], 'idx_neuron_conversation_anonymous_closed_at');
    }

    public function down(Schema $schema): void
    {
        $table = $schema->getTable('neuron_conversation');
        $table->dropIndex('idx_neuron_conversation_anonymous_closed_at');
        $table->dropIndex('uniq_neuron_conversation_token_hash');
        $table->dropColumn('anonymous');
        $table->dropColumn('token_hash');
        $table->dropColumn('address_hash');
        $table->dropColumn('turn_count');
        $table->dropColumn('tokens_used');
        $table->dropColumn('closed_at');
        $table->dropColumn('close_reason');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
