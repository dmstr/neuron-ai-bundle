<?php

// file generated with AI assistance: Claude Code - 2026-10-03 20:23:53 UTC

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
 * Checks the evaluation judge tables of dmstr/neuron-ai-bundle in
 * the schema the migrations produce
 * on the test database: neuron_evaluation
 * and neuron_suggestion with their nullability and defaults, the indexes,
 * the foreign keys with their ON DELETE actions, the new columns of
 * neuron_eval_result (latest evaluation, human rating author and time), the
 * executed migration and no ORM diff for these tables. The test only
 * inspects that result; it creates nothing itself.
 */
#[Group('database')]
final class EvaluationSchemaTest extends KernelTestCase
{
    private const BUNDLE_EVALUATION = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003202353';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testEvaluationTablesExist(): void
    {
        $tables = TestSql::tableNames($this->connection);

        foreach (['neuron_evaluation', 'neuron_suggestion'] as $table) {
            self::assertContains($table, $tables, $table);
        }
    }

    public function testEvaluationColumns(): void
    {
        $columns = $this->columns('neuron_evaluation');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['uuid', 'NO', null, null], $columns['eval_result_id'] ?? null);
        self::assertSame(['string', 'NO', 'pending', 20], $columns['status'] ?? null);
        self::assertSame(['string', 'YES', null, 20], $columns['verdict'] ?? null);
        self::assertSame(['text', 'YES', null, null], $columns['reasoning'] ?? null);
        self::assertSame(['uuid', 'YES', null, null], $columns['judge_agent_version_id'] ?? null);
        self::assertSame(['string', 'YES', null, 255], $columns['model'] ?? null);
        foreach (['tokens_input', 'tokens_output', 'duration_ms'] as $measurement) {
            self::assertSame(['integer', 'YES', null, null], $columns[$measurement] ?? null, $measurement);
        }
        self::assertSame(['text', 'YES', null, null], $columns['error_message'] ?? null);
        self::assertSame(['string', 'YES', null, 36], $columns['job_id'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['updated_at'] ?? null);
        self::assertSame(['datetimetz', 'YES', null, null], $columns['finished_at'] ?? null);
        self::assertSame(['uuid', 'YES', null, null], $columns['provider_model_id'] ?? null);
        // 15 original columns and provider_model_id of the model catalogue
        // reference (Version20261008210000).
        self::assertCount(16, $columns);
    }

    public function testSuggestionColumns(): void
    {
        $columns = $this->columns('neuron_suggestion');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['uuid', 'NO', null, null], $columns['evaluation_id'] ?? null);
        self::assertSame(['string', 'NO', null, 20], $columns['type'] ?? null);
        self::assertSame(['string', 'NO', null, 100], $columns['category'] ?? null);
        self::assertSame(['text', 'NO', null, null], $columns['description'] ?? null);
        self::assertSame(['text', 'NO', null, null], $columns['action'] ?? null);
        self::assertSame(['string', 'NO', null, 20], $columns['priority'] ?? null);
        self::assertSame(['string', 'NO', 'open', 20], $columns['status'] ?? null);
        self::assertSame(['string', 'YES', null, 255], $columns['assignee'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['updated_at'] ?? null);
        self::assertCount(11, $columns);
    }

    public function testResultHasEvaluationAndRatingColumns(): void
    {
        $columns = $this->columns('neuron_eval_result');

        self::assertSame(['uuid', 'YES', null, null], $columns['evaluation_id'] ?? null);
        self::assertSame(['json', 'YES', null, null], $columns['human_rating'] ?? null);
        self::assertSame(['string', 'YES', null, 255], $columns['human_rated_by'] ?? null);
        self::assertSame(['datetimetz', 'YES', null, null], $columns['human_rated_at'] ?? null);
        self::assertSame(['string', 'YES', null, 64], $columns['question_fingerprint'] ?? null);
        // 16 original columns, the three of the judge, retrieval_status and
        // question_fingerprint.
        self::assertCount(21, $columns);

        $indexes = $this->indexes('neuron_eval_result');
        self::assertArrayHasKey('idx_neuron_eval_result_evaluation', $indexes);
        self::assertSame(['evaluation_id'], $indexes['idx_neuron_eval_result_evaluation']->getColumns());
    }

    public function testEvaluationIndexes(): void
    {
        $indexes = $this->indexes('neuron_evaluation');

        self::assertArrayHasKey('idx_neuron_evaluation_eval_result', $indexes);
        self::assertSame(['eval_result_id'], $indexes['idx_neuron_evaluation_eval_result']->getColumns());
        self::assertArrayHasKey('idx_neuron_evaluation_status', $indexes);
        self::assertSame(['status'], $indexes['idx_neuron_evaluation_status']->getColumns());
        self::assertArrayHasKey('idx_neuron_evaluation_judge_agent_version', $indexes);
        self::assertSame(['judge_agent_version_id'], $indexes['idx_neuron_evaluation_judge_agent_version']->getColumns());
    }

    public function testSuggestionIndexes(): void
    {
        $indexes = $this->indexes('neuron_suggestion');

        self::assertArrayHasKey('idx_neuron_suggestion_evaluation', $indexes);
        self::assertSame(['evaluation_id'], $indexes['idx_neuron_suggestion_evaluation']->getColumns());
        self::assertArrayHasKey('idx_neuron_suggestion_status', $indexes);
        self::assertSame(['status'], $indexes['idx_neuron_suggestion_status']->getColumns());
        self::assertArrayHasKey('idx_neuron_suggestion_assignee', $indexes);
        self::assertSame(['assignee'], $indexes['idx_neuron_suggestion_assignee']->getColumns());
    }

    public function testForeignKeysAndTheirDeleteActions(): void
    {
        self::assertSame(['neuron_eval_result', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_evaluation', 'eval_result_id'));
        self::assertSame(['neuron_agent_version', 'SET NULL'], TestSql::foreignKey($this->connection, 'neuron_evaluation', 'judge_agent_version_id'));
        self::assertSame(['neuron_evaluation', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_suggestion', 'evaluation_id'));
        self::assertSame(['neuron_evaluation', 'SET NULL'], TestSql::foreignKey($this->connection, 'neuron_eval_result', 'evaluation_id'));
        self::assertSame(['neuron_provider_model', 'SET NULL'], TestSql::foreignKey($this->connection, 'neuron_evaluation', 'provider_model_id'));
    }

    public function testOrmSchemaToolReportsNoDiffForEvaluationTables(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertDoesNotMatchRegularExpression('/neuron_evaluation|neuron_suggestion|neuron_eval_result/', $statement);
        }
    }

    public function testEvaluationMigrationIsExecutedAndNothingIsPending(): void
    {
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        self::assertCount(0, $factory->getMigrationStatusCalculator()->getNewMigrations());

        $executed = $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        self::assertContains(self::BUNDLE_EVALUATION, $executed);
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
