<?php

// file generated with AI assistance: Claude Code - 2026-10-03 18:38:08 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\Migration;

use Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase;
use Dmstr\NeuronAiBundle\Tests\Support\TestSql;
use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Checks the evaluation tables of dmstr/neuron-ai-bundle in the
 * schema the migrations produce on the test database: the three tables
 * with their nullability and defaults, the unique question key, the unique
 * (run, question) pair of the results (the batch job's idempotence
 * guarantee), the indexes, the foreign keys with their ON DELETE actions,
 * the new neuron_conversation.origin column with its index, the retrieval
 * columns (neuron_eval_result.retrieval_status, the run
 * aggregates recall, mrr and the four denominators), the
 * neuron_eval_run.retrieval_only flag, the executed
 * migrations and no ORM diff for these tables. The test only inspects that
 * result; it creates nothing itself.
 */
#[Group('database')]
final class EvalSchemaTest extends KernelTestCase
{
    private const BUNDLE_EVAL = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003183808';

    private const BUNDLE_RETRIEVAL_METRICS = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003222135';

    private const BUNDLE_RETRIEVAL_ONLY = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003233000';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testEvalTablesExist(): void
    {
        $tables = TestSql::tableNames($this->connection);

        foreach (['neuron_eval_question', 'neuron_eval_run', 'neuron_eval_result'] as $table) {
            self::assertContains($table, $tables, $table);
        }
    }

    public function testQuestionColumns(): void
    {
        $columns = $this->columns('neuron_eval_question');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['string', 'NO', null, 100], $columns['key'] ?? null);
        self::assertSame(['text', 'NO', null, null], $columns['question'] ?? null);
        self::assertSame(['json', 'YES', null, null], $columns['request_data'] ?? null);
        self::assertSame(['text', 'NO', null, null], $columns['expected_answer'] ?? null);
        self::assertSame(['string', 'NO', 'active', 20], $columns['status'] ?? null);
        self::assertSame(['json', 'YES', null, null], $columns['markers'] ?? null);
        self::assertSame(['boolean', 'YES', null, null], $columns['negative'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['updated_at'] ?? null);
        self::assertCount(10, $columns);
    }

    public function testRunColumns(): void
    {
        $columns = $this->columns('neuron_eval_run');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['uuid', 'NO', null, null], $columns['agent_version_id'] ?? null);
        self::assertSame(['string', 'NO', null, 190], $columns['owner_subject'] ?? null);
        self::assertSame(['string', 'NO', 'pending', 20], $columns['status'] ?? null);
        self::assertSame(['string', 'YES', null, 20], $columns['mode'] ?? null);
        self::assertSame(['boolean', 'NO', false, null], $columns['retrieval_only'] ?? null);
        self::assertSame(['string', 'YES', null, 36], $columns['job_id'] ?? null);
        self::assertSame(['datetimetz', 'YES', null, null], $columns['cancel_requested_at'] ?? null);
        foreach (['questions_total', 'tokens_total', 'interactions_total'] as $counter) {
            self::assertSame(['integer', 'NO', '0', null], $columns[$counter] ?? null, $counter);
        }
        self::assertSame(['json', 'YES', null, null], $columns['verdict_counts'] ?? null);
        self::assertSame(['float', 'YES', null, null], $columns['recall'] ?? null);
        self::assertSame(['float', 'YES', null, null], $columns['mrr'] ?? null);
        foreach (['questions_measured', 'questions_negative', 'questions_unmeasured', 'questions_retrieval_failed'] as $denominator) {
            self::assertSame(['integer', 'YES', null, null], $columns[$denominator] ?? null, $denominator);
        }
        self::assertSame(['datetimetz', 'YES', null, null], $columns['started_at'] ?? null);
        self::assertSame(['datetimetz', 'YES', null, null], $columns['finished_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['updated_at'] ?? null);
        self::assertCount(22, $columns);
    }

    public function testResultColumns(): void
    {
        $columns = $this->columns('neuron_eval_result');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['uuid', 'YES', null, null], $columns['eval_run_id'] ?? null);
        self::assertSame(['uuid', 'NO', null, null], $columns['eval_question_id'] ?? null);
        self::assertSame(['uuid', 'YES', null, null], $columns['conversation_id'] ?? null);
        self::assertSame(['string', 'NO', null, 20], $columns['source'] ?? null);
        self::assertSame(['string', 'NO', 'pending', 20], $columns['status'] ?? null);
        self::assertSame(['text', 'YES', null, null], $columns['error_message'] ?? null);
        foreach (['duration_ms', 'tokens_input', 'tokens_output', 'interactions', 'first_relevant_rank'] as $measurement) {
            self::assertSame(['integer', 'YES', null, null], $columns[$measurement] ?? null, $measurement);
        }
        self::assertSame(['json', 'YES', null, null], $columns['human_rating'] ?? null);
        self::assertSame(['boolean', 'YES', null, null], $columns['recall_hit'] ?? null);
        self::assertSame(['string', 'YES', null, 64], $columns['question_fingerprint'] ?? null);
        self::assertSame(['string', 'YES', null, 20], $columns['retrieval_status'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['updated_at'] ?? null);
        self::assertCount(21, $columns);
    }

    public function testQuestionKeyIsUnique(): void
    {
        $indexes = $this->indexes('neuron_eval_question');

        self::assertArrayHasKey('uniq_neuron_eval_question_key', $indexes);
        self::assertTrue($indexes['uniq_neuron_eval_question_key']->isUnique());
        self::assertSame(['key'], $indexes['uniq_neuron_eval_question_key']->getColumns());
    }

    public function testRunIndexes(): void
    {
        $indexes = $this->indexes('neuron_eval_run');

        self::assertArrayHasKey('idx_neuron_eval_run_status', $indexes);
        self::assertSame(['status'], $indexes['idx_neuron_eval_run_status']->getColumns());
        self::assertArrayHasKey('idx_neuron_eval_run_owner_subject', $indexes);
        self::assertSame(['owner_subject'], $indexes['idx_neuron_eval_run_owner_subject']->getColumns());
        self::assertArrayHasKey('idx_neuron_eval_run_agent_version', $indexes);
        self::assertSame(['agent_version_id'], $indexes['idx_neuron_eval_run_agent_version']->getColumns());
    }

    public function testResultRunAndQuestionAreUniqueTogether(): void
    {
        $indexes = $this->indexes('neuron_eval_result');

        self::assertArrayHasKey('uniq_neuron_eval_result_run_question', $indexes);
        self::assertTrue($indexes['uniq_neuron_eval_result_run_question']->isUnique());
        self::assertSame(['eval_run_id', 'eval_question_id'], $indexes['uniq_neuron_eval_result_run_question']->getColumns());
        // Not partial: NULL runs are distinct for PostgreSQL anyway.
        self::assertFalse($indexes['uniq_neuron_eval_result_run_question']->hasOption('where'));

        self::assertArrayHasKey('idx_neuron_eval_result_run', $indexes);
        self::assertSame(['eval_run_id'], $indexes['idx_neuron_eval_result_run']->getColumns());
        self::assertArrayHasKey('idx_neuron_eval_result_question', $indexes);
        self::assertSame(['eval_question_id'], $indexes['idx_neuron_eval_result_question']->getColumns());
        self::assertArrayHasKey('idx_neuron_eval_result_conversation', $indexes);
        self::assertSame(['conversation_id'], $indexes['idx_neuron_eval_result_conversation']->getColumns());
    }

    public function testForeignKeysAndTheirDeleteActions(): void
    {
        // RESTRICT reads as NO ACTION on MySQL, which treats both alike.
        self::assertSame(['neuron_agent_version', TestSql::restrict($this->connection)], TestSql::foreignKey($this->connection, 'neuron_eval_run', 'agent_version_id'));
        self::assertSame(['neuron_eval_run', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_eval_result', 'eval_run_id'));
        self::assertSame(['neuron_eval_question', TestSql::restrict($this->connection)], TestSql::foreignKey($this->connection, 'neuron_eval_result', 'eval_question_id'));
        self::assertSame(['neuron_conversation', 'SET NULL'], TestSql::foreignKey($this->connection, 'neuron_eval_result', 'conversation_id'));
    }

    public function testConversationHasIndexedOrigin(): void
    {
        $columns = $this->columns('neuron_conversation');
        self::assertSame(['string', 'YES', null, 20], $columns['origin'] ?? null);

        $indexes = $this->indexes('neuron_conversation');
        self::assertArrayHasKey('idx_neuron_conversation_origin', $indexes);
        self::assertSame(['origin'], $indexes['idx_neuron_conversation_origin']->getColumns());
    }

    public function testOrmSchemaToolReportsNoDiffForEvalTables(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertDoesNotMatchRegularExpression('/neuron_eval_question|neuron_eval_run|neuron_eval_result|neuron_conversation/', $statement);
        }
    }

    public function testEvalMigrationIsExecutedAndNothingIsPending(): void
    {
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        self::assertCount(0, $factory->getMigrationStatusCalculator()->getNewMigrations());

        $executed = $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        self::assertContains(self::BUNDLE_EVAL, $executed);
        self::assertContains(self::BUNDLE_RETRIEVAL_METRICS, $executed);
        self::assertContains(self::BUNDLE_RETRIEVAL_ONLY, $executed);
    }

    /**
     * The columns of $table as `[type, nullable, default, length]`, the same
     * on PostgreSQL and MySQL ({@see TestSql::columns()}): DBAL type names
     * (`string`, `datetimetz`, ...), a default as DBAL reads it (`DEFAULT
     * NULL`, which PostgreSQL may keep as `NULL::...`, is null).
     *
     * @return array<string, array{0: string, 1: string, 2: mixed, 3: ?int}>
     */
    private function columns(string $table): array
    {
        return TestSql::columns($this->connection, $table);
    }

    /**
     * @return array<string, \Doctrine\DBAL\Schema\Index> by lower-case index name
     */
    private function indexes(string $table): array
    {
        return TestSql::indexes($this->connection, $table);
    }
}

// - revised 2026-12-01 (MySQL 8)
