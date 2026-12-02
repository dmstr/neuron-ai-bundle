<?php

// file generated with AI assistance: Claude Code - 2026-10-02 21:49:46 UTC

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
 * Checks the agent tables of dmstr/neuron-ai-bundle in the
 * schema the migrations produce
 * on the test database: both tables, the
 * unique slug, the unique version number per agent, the foreign keys
 * between agent and version (no cascade) and from
 * neuron_conversation.agent_version to the version, the nullable integer
 * current_version_number (the audited mirror), the executed migration,
 * no pending migration and no ORM diff for the three tables. The test only
 * inspects that result; it creates nothing itself.
 *
 * PostgreSQL and MySQL alike, through the DBAL schema manager
 * ({@see TestSql}). The keys per kind are partial unique indexes on
 * PostgreSQL; MySQL has no partial index, so `Version20261201212304`
 * builds them on STORED generated columns, which the test checks there.
 */
#[Group('database')]
final class AgentSchemaTest extends KernelTestCase
{
    private const BUNDLE_AGENT = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261002214946';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testAgentTablesExist(): void
    {
        $tables = TestSql::tableNames($this->connection);

        self::assertContains('neuron_agent', $tables);
        self::assertContains('neuron_agent_version', $tables);
    }

    public function testAgentSlugIsUnique(): void
    {
        $indexes = $this->indexes('neuron_agent');

        self::assertArrayHasKey('uniq_neuron_agent_slug', $indexes);
        self::assertTrue($indexes['uniq_neuron_agent_slug']->isUnique());
        self::assertSame(['slug'], $indexes['uniq_neuron_agent_slug']->getColumns());
        if (TestSql::isMySql($this->connection)) {
            // Byte-wise as on PostgreSQL: slugs differing in case are distinct.
            self::assertSame('utf8mb4_0900_bin', TestSql::table($this->connection, 'neuron_agent')->getColumn('slug')->getPlatformOptions()['collation'] ?? null);
        }
        self::assertArrayHasKey('idx_neuron_agent_current_version', $indexes);
        self::assertSame(['current_version_id'], $indexes['idx_neuron_agent_current_version']->getColumns());
    }

    public function testVersionNumberIsUniquePerAgent(): void
    {
        $indexes = $this->indexes('neuron_agent_version');

        // Partial since the preview versions (Version20261013210000): the
        // number is unique among published versions, the candidate hash
        // among previews.
        foreach (['uniq_neuron_agent_version_agent_number', 'uniq_neuron_agent_version_agent_hash'] as $name) {
            self::assertArrayHasKey($name, $indexes);
            self::assertTrue($indexes[$name]->isUnique(), $name);
        }
        if (TestSql::isMySql($this->connection)) {
            // No partial index on MySQL: the keys are built on the generated
            // columns of Version20261201212304, NULL outside their kind (a
            // unique index allows any number of NULLs).
            self::assertSame(['agent_id', 'published_version_number'], $indexes['uniq_neuron_agent_version_agent_number']->getColumns());
            self::assertSame(['agent_id', 'preview_candidate_hash'], $indexes['uniq_neuron_agent_version_agent_hash']->getColumns());
            $columns = TestSql::columns($this->connection, 'neuron_agent_version');
            self::assertSame(['integer', 'YES', null, null], $columns['published_version_number'] ?? null);
            self::assertSame(['string', 'YES', null, 64], $columns['preview_candidate_hash'] ?? null);
            self::assertSame('utf8mb4_0900_bin', TestSql::table($this->connection, 'neuron_agent_version')->getColumn('preview_candidate_hash')->getPlatformOptions()['collation'] ?? null);
            foreach ([
                'published_version_number' => ['published', 'version_number'],
                'preview_candidate_hash' => ['preview', 'candidate_hash'],
            ] as $column => [$kind, $source]) {
                $generated = TestSql::mySqlGeneratedColumn($this->connection, 'neuron_agent_version', $column);
                self::assertNotNull($generated, $column);
                self::assertStringContainsString('STORED GENERATED', $generated[1], $column);
                self::assertStringContainsString($kind, $generated[0], $column);
                self::assertStringContainsString($source, $generated[0], $column);
            }
        } else {
            self::assertSame(['agent_id', 'version_number'], $indexes['uniq_neuron_agent_version_agent_number']->getColumns());
            self::assertSame("((kind)::text = 'published'::text)", $indexes['uniq_neuron_agent_version_agent_number']->getOption('where'));
            self::assertSame(['agent_id', 'candidate_hash'], $indexes['uniq_neuron_agent_version_agent_hash']->getColumns());
            self::assertSame("((kind)::text = 'preview'::text)", $indexes['uniq_neuron_agent_version_agent_hash']->getOption('where'));
        }
        self::assertArrayHasKey('idx_neuron_agent_version_agent', $indexes);
        self::assertSame(['agent_id'], $indexes['idx_neuron_agent_version_agent']->getColumns());
    }

    public function testKindDefaultsToPublishedAndCandidateHashIsNullable(): void
    {
        $columns = TestSql::columns($this->connection, 'neuron_agent_version');

        self::assertSame(['string', 'NO', 'published', 16], $columns['kind'] ?? null);
        self::assertSame(['string', 'YES', null, 64], $columns['candidate_hash'] ?? null);
    }

    public function testEnabledDefaultsToTrue(): void
    {
        self::assertSame(['boolean', 'NO', true, null], TestSql::columns($this->connection, 'neuron_agent')['enabled'] ?? null);
    }

    public function testCurrentVersionNumberIsNullableInteger(): void
    {
        $column = TestSql::columns($this->connection, 'neuron_agent')['current_version_number'] ?? null;

        self::assertSame(['integer', 'YES'], null === $column ? null : [$column[0], $column[1]]);
    }

    public function testVersionReferencesAgentWithoutCascade(): void
    {
        self::assertSame(['neuron_agent', 'NO ACTION'], TestSql::foreignKey($this->connection, 'neuron_agent_version', 'agent_id'));
    }

    public function testAgentReferencesItsCurrentVersionWithoutCascade(): void
    {
        self::assertSame(['neuron_agent_version', 'NO ACTION'], TestSql::foreignKey($this->connection, 'neuron_agent', 'current_version_id'));
    }

    public function testConversationReferencesTheAgentVersion(): void
    {
        self::assertSame(['neuron_agent_version', 'NO ACTION'], TestSql::foreignKey($this->connection, 'neuron_conversation', 'agent_version'));

        $indexes = $this->indexes('neuron_conversation');
        self::assertArrayHasKey('idx_604506e26d4fb169', $indexes);
        self::assertSame(['agent_version'], $indexes['idx_604506e26d4fb169']->getColumns());
    }

    public function testOrmSchemaToolReportsNoDiffForAgentTables(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertDoesNotMatchRegularExpression('/neuron_agent|neuron_agent_version|neuron_conversation/', $statement);
        }
    }

    public function testAgentMigrationIsExecutedAndNothingIsPending(): void
    {
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        self::assertCount(0, $factory->getMigrationStatusCalculator()->getNewMigrations());

        $executed = $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        self::assertContains(self::BUNDLE_AGENT, $executed);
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
