<?php

// file generated with AI assistance: Claude Code - 2026-10-03 20:23:53 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Evaluation judge: the judge's evaluations of a result
 * (neuron_evaluation: result ON DELETE CASCADE, judge version ON DELETE SET
 * NULL) and their improvement suggestions (neuron_suggestion: evaluation ON
 * DELETE CASCADE, indexed status and assignee).
 *
 * neuron_eval_result gains the reference to its latest evaluation
 * (evaluation_id, ON DELETE SET NULL) and who rated it when
 * (human_rated_by, human_rated_at); existing rows keep NULL, no backfill.
 * The two tables reference each other; deleting a result cascades to its
 * evaluations, whose deletion sets the result's evaluation_id to NULL.
 *
 * Every foreign-key column has an explicitly named index, so the ORM adds no
 * implicit IDX_ index; the FK_ names are the ones Doctrine derives from table
 * and column names, so the ORM schema diff stays empty.
 */
final class Version20261003202353 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Create neuron_evaluation and neuron_suggestion, add evaluation_id, human_rated_by and human_rated_at to neuron_eval_result (evaluation judge, of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof PostgreSQLPlatform) {
            // SQL on PostgreSQL: DBAL 3 creates the foreign-key columns of a
            // new table right after its primary key (Table::getColumns()),
            // which would move judge_agent_version_id in neuron_evaluation.
            $this->addSql("CREATE TABLE neuron_evaluation (id UUID NOT NULL, eval_result_id UUID NOT NULL, status VARCHAR(20) DEFAULT 'pending' NOT NULL, verdict VARCHAR(20) DEFAULT NULL, reasoning TEXT DEFAULT NULL, judge_agent_version_id UUID DEFAULT NULL, model VARCHAR(255) DEFAULT NULL, tokens_input INT DEFAULT NULL, tokens_output INT DEFAULT NULL, duration_ms INT DEFAULT NULL, error_message TEXT DEFAULT NULL, job_id VARCHAR(36) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, finished_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, PRIMARY KEY(id))");
            $this->addSql('CREATE INDEX idx_neuron_evaluation_eval_result ON neuron_evaluation (eval_result_id)');
            $this->addSql('CREATE INDEX idx_neuron_evaluation_status ON neuron_evaluation (status)');
            $this->addSql('CREATE INDEX idx_neuron_evaluation_judge_agent_version ON neuron_evaluation (judge_agent_version_id)');
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.eval_result_id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.judge_agent_version_id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.created_at IS '(DC2Type:datetimetz_immutable)'");
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.updated_at IS '(DC2Type:datetimetz_immutable)'");
            $this->addSql("COMMENT ON COLUMN neuron_evaluation.finished_at IS '(DC2Type:datetimetz_immutable)'");

            $this->addSql("CREATE TABLE neuron_suggestion (id UUID NOT NULL, evaluation_id UUID NOT NULL, type VARCHAR(20) NOT NULL, category VARCHAR(100) NOT NULL, description TEXT NOT NULL, action TEXT NOT NULL, priority VARCHAR(20) NOT NULL, status VARCHAR(20) DEFAULT 'open' NOT NULL, assignee VARCHAR(255) DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY(id))");
            $this->addSql('CREATE INDEX idx_neuron_suggestion_evaluation ON neuron_suggestion (evaluation_id)');
            $this->addSql('CREATE INDEX idx_neuron_suggestion_status ON neuron_suggestion (status)');
            $this->addSql('CREATE INDEX idx_neuron_suggestion_assignee ON neuron_suggestion (assignee)');
            $this->addSql("COMMENT ON COLUMN neuron_suggestion.id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_suggestion.evaluation_id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_suggestion.created_at IS '(DC2Type:datetimetz_immutable)'");
            $this->addSql("COMMENT ON COLUMN neuron_suggestion.updated_at IS '(DC2Type:datetimetz_immutable)'");

            $this->addSql('ALTER TABLE neuron_eval_result ADD evaluation_id UUID DEFAULT NULL');
            $this->addSql('ALTER TABLE neuron_eval_result ADD human_rated_by VARCHAR(255) DEFAULT NULL');
            $this->addSql('ALTER TABLE neuron_eval_result ADD human_rated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
            $this->addSql('CREATE INDEX idx_neuron_eval_result_evaluation ON neuron_eval_result (evaluation_id)');
            $this->addSql("COMMENT ON COLUMN neuron_eval_result.evaluation_id IS '(DC2Type:uuid)'");
            $this->addSql("COMMENT ON COLUMN neuron_eval_result.human_rated_at IS '(DC2Type:datetimetz_immutable)'");

            $this->addSql('ALTER TABLE neuron_evaluation ADD CONSTRAINT FK_75E349E7835C606A FOREIGN KEY (eval_result_id) REFERENCES neuron_eval_result (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
            $this->addSql('ALTER TABLE neuron_evaluation ADD CONSTRAINT FK_75E349E7C1BBC303 FOREIGN KEY (judge_agent_version_id) REFERENCES neuron_agent_version (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');
            $this->addSql('ALTER TABLE neuron_suggestion ADD CONSTRAINT FK_BB401F89456C5646 FOREIGN KEY (evaluation_id) REFERENCES neuron_evaluation (id) ON DELETE CASCADE NOT DEFERRABLE INITIALLY IMMEDIATE');
            $this->addSql('ALTER TABLE neuron_eval_result ADD CONSTRAINT FK_145D9530456C5646 FOREIGN KEY (evaluation_id) REFERENCES neuron_evaluation (id) ON DELETE SET NULL NOT DEFERRABLE INITIALLY IMMEDIATE');

            return;
        }

        $this->abortIf(!$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');

        // Schema API on MySQL, where the column order of neuron_evaluation
        // is not bound to an existing schema.
        $evaluation = $schema->createTable('neuron_evaluation');
        $evaluation->addColumn('id', 'uuid');
        $evaluation->addColumn('eval_result_id', 'uuid');
        $evaluation->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'pending']);
        $evaluation->addColumn('verdict', Types::STRING, ['length' => 20, 'notnull' => false]);
        $evaluation->addColumn('reasoning', Types::TEXT, ['notnull' => false]);
        $evaluation->addColumn('judge_agent_version_id', 'uuid', ['notnull' => false]);
        $evaluation->addColumn('model', Types::STRING, ['length' => 255, 'notnull' => false]);
        $evaluation->addColumn('tokens_input', Types::INTEGER, ['notnull' => false]);
        $evaluation->addColumn('tokens_output', Types::INTEGER, ['notnull' => false]);
        $evaluation->addColumn('duration_ms', Types::INTEGER, ['notnull' => false]);
        $evaluation->addColumn('error_message', Types::TEXT, ['notnull' => false]);
        $evaluation->addColumn('job_id', Types::STRING, ['length' => 36, 'notnull' => false]);
        $evaluation->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $evaluation->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $evaluation->addColumn('finished_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $evaluation->setPrimaryKey(['id']);
        $evaluation->addIndex(['eval_result_id'], 'idx_neuron_evaluation_eval_result');
        $evaluation->addIndex(['status'], 'idx_neuron_evaluation_status');
        $evaluation->addIndex(['judge_agent_version_id'], 'idx_neuron_evaluation_judge_agent_version');

        $suggestion = $schema->createTable('neuron_suggestion');
        $suggestion->addColumn('id', 'uuid');
        $suggestion->addColumn('evaluation_id', 'uuid');
        $suggestion->addColumn('type', Types::STRING, ['length' => 20]);
        $suggestion->addColumn('category', Types::STRING, ['length' => 100]);
        $suggestion->addColumn('description', Types::TEXT);
        $suggestion->addColumn('action', Types::TEXT);
        $suggestion->addColumn('priority', Types::STRING, ['length' => 20]);
        $suggestion->addColumn('status', Types::STRING, ['length' => 20, 'default' => 'open']);
        $suggestion->addColumn('assignee', Types::STRING, ['length' => 255, 'notnull' => false]);
        $suggestion->addColumn('created_at', Types::DATETIMETZ_IMMUTABLE);
        $suggestion->addColumn('updated_at', Types::DATETIMETZ_IMMUTABLE);
        $suggestion->setPrimaryKey(['id']);
        $suggestion->addIndex(['evaluation_id'], 'idx_neuron_suggestion_evaluation');
        $suggestion->addIndex(['status'], 'idx_neuron_suggestion_status');
        $suggestion->addIndex(['assignee'], 'idx_neuron_suggestion_assignee');

        $result = $schema->getTable('neuron_eval_result');
        $result->addColumn('evaluation_id', 'uuid', ['notnull' => false]);
        $result->addColumn('human_rated_by', Types::STRING, ['length' => 255, 'notnull' => false]);
        $result->addColumn('human_rated_at', Types::DATETIMETZ_IMMUTABLE, ['notnull' => false]);
        $result->addIndex(['evaluation_id'], 'idx_neuron_eval_result_evaluation');

        $evaluation->addForeignKeyConstraint('neuron_eval_result', ['eval_result_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_75E349E7835C606A');
        $evaluation->addForeignKeyConstraint('neuron_agent_version', ['judge_agent_version_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_75E349E7C1BBC303');
        $suggestion->addForeignKeyConstraint('neuron_evaluation', ['evaluation_id'], ['id'], ['onDelete' => 'CASCADE'], 'FK_BB401F89456C5646');
        $result->addForeignKeyConstraint('neuron_evaluation', ['evaluation_id'], ['id'], ['onDelete' => 'SET NULL'], 'FK_145D9530456C5646');
    }

    public function down(Schema $schema): void
    {
        $result = $schema->getTable('neuron_eval_result');
        $result->removeForeignKey('FK_145D9530456C5646');
        $result->dropIndex('idx_neuron_eval_result_evaluation');
        $result->dropColumn('evaluation_id');
        $result->dropColumn('human_rated_by');
        $result->dropColumn('human_rated_at');

        $schema->getTable('neuron_suggestion')->removeForeignKey('FK_BB401F89456C5646');
        $evaluation = $schema->getTable('neuron_evaluation');
        $evaluation->removeForeignKey('FK_75E349E7835C606A');
        $evaluation->removeForeignKey('FK_75E349E7C1BBC303');
        $schema->dropTable('neuron_suggestion');
        $schema->dropTable('neuron_evaluation');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
