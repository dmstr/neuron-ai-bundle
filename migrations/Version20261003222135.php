<?php

// file generated with AI assistance: Claude Code - 2026-10-03 22:21:35 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Retrieval metrics: neuron_eval_result gains retrieval_status
 * (`measured`, `negative`, `unmeasured`, `failed`; null for mode `agent`,
 * single executions and old rows), neuron_eval_run gains the run aggregates
 * recall and mrr plus the four denominators questions_measured,
 * questions_negative, questions_unmeasured and questions_retrieval_failed.
 * All columns are nullable without default; existing rows keep NULL, no
 * backfill. recall_hit and first_relevant_rank were reserved by
 * Version20261003183808 already.
 */
final class Version20261003222135 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add retrieval_status to neuron_eval_result and the retrieval aggregates to neuron_eval_run (retrieval metrics, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $schema->getTable('neuron_eval_result')
            ->addColumn('retrieval_status', Types::STRING, ['length' => 20, 'notnull' => false]);

        $run = $schema->getTable('neuron_eval_run');
        $run->addColumn('recall', Types::FLOAT, ['notnull' => false]);
        $run->addColumn('mrr', Types::FLOAT, ['notnull' => false]);
        $run->addColumn('questions_measured', Types::INTEGER, ['notnull' => false]);
        $run->addColumn('questions_negative', Types::INTEGER, ['notnull' => false]);
        $run->addColumn('questions_unmeasured', Types::INTEGER, ['notnull' => false]);
        $run->addColumn('questions_retrieval_failed', Types::INTEGER, ['notnull' => false]);
    }

    public function down(Schema $schema): void
    {
        $run = $schema->getTable('neuron_eval_run');
        $run->dropColumn('questions_retrieval_failed');
        $run->dropColumn('questions_unmeasured');
        $run->dropColumn('questions_negative');
        $run->dropColumn('questions_measured');
        $run->dropColumn('mrr');
        $run->dropColumn('recall');
        $schema->getTable('neuron_eval_result')->dropColumn('retrieval_status');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
