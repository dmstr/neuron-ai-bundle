<?php

// file generated with AI assistance: Claude Code - 2026-10-03 18:38:08 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Evaluation model: the maintained test set
 * (neuron_eval_question, unique key), the batch runs against a published
 * agent version (neuron_eval_run, version ON DELETE RESTRICT) and one result
 * per executed question (neuron_eval_result: run ON DELETE CASCADE, question
 * ON DELETE RESTRICT, conversation ON DELETE SET NULL). The unique index on
 * (eval_run_id, eval_question_id) is the idempotence guarantee of the batch
 * job; NULL runs (single executions) are distinct for PostgreSQL and not
 * constrained.
 *
 * neuron_conversation.origin marks the conversations of an evaluation run
 * (`eval`); existing rows keep NULL (ordinary conversations), no backfill.
 *
 * Every foreign-key column has an explicitly named index, so the ORM adds no
 * implicit IDX_ index; the FK_ names are the ones Doctrine derives from table
 * and column names, so the ORM schema diff stays empty.
 */
final class Version20261003183808 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_eval_question, neuron_eval_run and neuron_eval_result, add neuron_conversation.origin (evaluation model, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $question = $schema->createTable('neuron_eval_question');
        $question->addColumn('id', 'uuid');
        // `key` is a reserved word on MySQL; DBAL quotes it there.
        $question->addColumn('key', Types::STRING, ['length' => 100]);
        $question->addColumn('question', Types::TEXT);
        $question->addColumn('request_data', Types::JSON, ['notnull' => false]);
        $question->addColumn('expected_answer', Types::TEXT);
        $question->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'active']);
        $question->addColumn('markers', Types::JSON, ['notnull' => false]);
        $question->addColumn('negative', Types::BOOLEAN, ['notnull' => false]);
        $question->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $question->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $question->setPrimaryKey(['id']);
        $question->addUniqueIndex(['key'], 'uniq_neuron_eval_question_key');

        $run = $schema->createTable('neuron_eval_run');
        $run->addColumn('id', 'uuid');
        $run->addColumn('agent_version_id', 'uuid');
        $run->addColumn('owner_subject', Types::STRING, ['length' => 190]);
        $run->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'pending']);
        $run->addColumn('mode', Types::STRING, ['length' => 20, 'notnull' => false]);
        $run->addColumn('job_id', Types::STRING, ['length' => 36, 'notnull' => false]);
        $run->addColumn('cancel_requested_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $run->addColumn('questions_total', Types::INTEGER, ['default' => 0]);
        $run->addColumn('tokens_total', Types::INTEGER, ['default' => 0]);
        $run->addColumn('interactions_total', Types::INTEGER, ['default' => 0]);
        $run->addColumn('verdict_counts', Types::JSON, ['notnull' => false]);
        $run->addColumn('started_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $run->addColumn('finished_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $run->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $run->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $run->setPrimaryKey(['id']);
        $run->addIndex(['status'], 'idx_neuron_eval_run_status');
        $run->addIndex(['owner_subject'], 'idx_neuron_eval_run_owner_subject');
        $run->addIndex(['agent_version_id'], 'idx_neuron_eval_run_agent_version');

        $result = $schema->createTable('neuron_eval_result');
        $result->addColumn('id', 'uuid');
        $result->addColumn('eval_run_id', 'uuid', ['notnull' => false]);
        $result->addColumn('eval_question_id', 'uuid');
        $result->addColumn('conversation_id', 'uuid', ['notnull' => false]);
        $result->addColumn('source', Types::STRING, ['length' => 20]);
        $result->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'pending']);
        $result->addColumn('error_message', Types::TEXT, ['notnull' => false]);
        $result->addColumn('duration_ms', Types::INTEGER, ['notnull' => false]);
        $result->addColumn('tokens_input', Types::INTEGER, ['notnull' => false]);
        $result->addColumn('tokens_output', Types::INTEGER, ['notnull' => false]);
        $result->addColumn('interactions', Types::INTEGER, ['notnull' => false]);
        $result->addColumn('human_rating', Types::JSON, ['notnull' => false]);
        $result->addColumn('recall_hit', Types::BOOLEAN, ['notnull' => false]);
        $result->addColumn('first_relevant_rank', Types::INTEGER, ['notnull' => false]);
        $result->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $result->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $result->setPrimaryKey(['id']);
        $result->addUniqueIndex(['eval_run_id', 'eval_question_id'], 'uniq_neuron_eval_result_run_question');
        $result->addIndex(['eval_run_id'], 'idx_neuron_eval_result_run');
        $result->addIndex(['eval_question_id'], 'idx_neuron_eval_result_question');
        $result->addIndex(['conversation_id'], 'idx_neuron_eval_result_conversation');

        $run->addForeignKeyConstraint('neuron_agent_version', ['agent_version_id'], ['id'], ['onDelete' => 'RESTRICT'], 'FK_A23D8083AFAF60A');
        $result->addForeignKeyConstraint('neuron_eval_run', ['eval_run_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_145D95309DB39863');
        $result->addForeignKeyConstraint('neuron_eval_question', ['eval_question_id'], ['id'], ['onDelete' => 'RESTRICT'], 'FK_145D953035D19A4E');
        $result->addForeignKeyConstraint('neuron_conversation', ['conversation_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_145D95309AC0396');

        $conversation = $schema->getTable('neuron_conversation');
        $conversation->addColumn('origin', Types::STRING, ['length' => 20, 'notnull' => false]);
        $conversation->addIndex(['origin'], 'idx_neuron_conversation_origin');
    }

    public function down(Schema $schema): void
    {
        $conversation = $schema->getTable('neuron_conversation');
        $conversation->dropIndex('idx_neuron_conversation_origin');
        $conversation->dropColumn('origin');

        $result = $schema->getTable('neuron_eval_result');
        $result->removeForeignKey('FK_145D95309DB39863');
        $result->removeForeignKey('FK_145D953035D19A4E');
        $result->removeForeignKey('FK_145D95309AC0396');
        $schema->getTable('neuron_eval_run')->removeForeignKey('FK_A23D8083AFAF60A');
        $schema->dropTable('neuron_eval_result');
        $schema->dropTable('neuron_eval_run');
        $schema->dropTable('neuron_eval_question');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
