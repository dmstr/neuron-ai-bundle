<?php

// file generated with AI assistance: Claude Code - 2026-10-03 21:15:00 UTC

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
 * Checks the feedback table of dmstr/neuron-ai-bundle in the
 * schema the migrations produce
 * on the test database: neuron_feedback
 * with its nullability, the indexes, the foreign keys with their ON DELETE
 * actions (conversation CASCADE, message SET NULL), the review columns
 * `status` and `review_note`, the executed migration
 * and no ORM diff for the table. The test only inspects that result; it
 * creates nothing itself.
 */
#[Group('database')]
final class FeedbackSchemaTest extends KernelTestCase
{
    private const BUNDLE_FEEDBACK = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003211500';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testFeedbackColumns(): void
    {
        $columns = $this->columns('neuron_feedback');

        self::assertSame(['uuid', 'NO', null, null], $columns['id'] ?? null);
        self::assertSame(['uuid', 'NO', null, null], $columns['conversation_id'] ?? null);
        self::assertSame(['uuid', 'YES', null, null], $columns['message_id'] ?? null);
        self::assertSame(['string', 'YES', null, 10], $columns['rating'] ?? null);
        self::assertSame(['string', 'YES', null, 255], $columns['reason'] ?? null);
        self::assertSame(['text', 'YES', null, null], $columns['comment'] ?? null);
        self::assertSame(['string', 'NO', null, 20], $columns['source'] ?? null);
        self::assertSame(['string', 'NO', null, 255], $columns['subject'] ?? null);
        self::assertSame(['datetimetz', 'NO', null, null], $columns['created_at'] ?? null);
        self::assertSame(['string', 'NO', 'open', 20], $columns['status'] ?? null);
        self::assertSame(['text', 'YES', null, null], $columns['review_note'] ?? null);
        self::assertCount(11, $columns);
    }

    public function testFeedbackIndexes(): void
    {
        $indexes = TestSql::indexes($this->connection, 'neuron_feedback');

        self::assertArrayHasKey('idx_neuron_feedback_conversation', $indexes);
        self::assertSame(['conversation_id'], $indexes['idx_neuron_feedback_conversation']->getColumns());
        self::assertArrayHasKey('idx_neuron_feedback_message', $indexes);
        self::assertSame(['message_id'], $indexes['idx_neuron_feedback_message']->getColumns());
    }

    public function testForeignKeysAndTheirDeleteActions(): void
    {
        self::assertSame(['neuron_conversation', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_feedback', 'conversation_id'));
        self::assertSame(['neuron_message', 'SET NULL'], TestSql::foreignKey($this->connection, 'neuron_feedback', 'message_id'));
    }

    public function testOrmSchemaToolReportsNoDiffForFeedbackTable(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertDoesNotMatchRegularExpression('/neuron_feedback/', $statement);
        }
    }

    public function testFeedbackMigrationIsExecutedAndNothingIsPending(): void
    {
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        self::assertCount(0, $factory->getMigrationStatusCalculator()->getNewMigrations());

        $executed = $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        self::assertContains(self::BUNDLE_FEEDBACK, $executed);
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
}

// - revised 2026-12-01 (MySQL 8)
