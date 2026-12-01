<?php

// file generated with AI assistance: Claude Code - 2026-10-03 22:15:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\ConversationReplay;

use Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase;
use Dmstr\NeuronAiBundle\Tests\Support\TestSql;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Schema of the conversation replay (migration `Version20261003220000`)
 * as the migrations create it: the delete rules of the three
 * foreign keys at database level (the source with SET NULL, because the
 * anonymous purge deletes with DQL and no ORM cascade runs; the replay
 * conversation with CASCADE; the target version with RESTRICT), the named
 * indexes, and an empty ORM schema diff for the table . Needs the migrated
 * test database; runs in CI, on PostgreSQL and MySQL (through the DBAL
 * schema manager, {@see TestSql}).
 */
#[Group('database')]
final class ConversationReplaySchemaTest extends KernelTestCase
{
    private const string TABLE = 'neuron_conversation_replay';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    /**
     * @return iterable<string, array{0: string, 1: string, 2: string}>
     */
    public static function foreignKeys(): iterable
    {
        // RESTRICT reads as NO ACTION on MySQL, see testForeignKeyDeleteRules().
        yield 'replay conversation' => ['conversation_id', 'neuron_conversation', 'CASCADE'];
        yield 'source' => ['source_conversation_id', 'neuron_conversation', 'SET NULL'];
        yield 'target version' => ['target_version_id', 'neuron_agent_version', 'RESTRICT'];
    }

    #[DataProvider('foreignKeys')]
    public function testForeignKeyDeleteRules(string $column, string $references, string $rule): void
    {
        // MySQL treats RESTRICT and NO ACTION alike and reports no difference.
        $expected = 'RESTRICT' === $rule ? TestSql::restrict($this->connection) : $rule;

        self::assertSame([$references, $expected], TestSql::foreignKey($this->connection, self::TABLE, $column));
    }

    public function testNamedIndexes(): void
    {
        $indexes = TestSql::indexes($this->connection, self::TABLE);

        self::assertArrayHasKey('uniq_neuron_conversation_replay_conversation', $indexes);
        self::assertTrue($indexes['uniq_neuron_conversation_replay_conversation']->isUnique());
        self::assertSame(['conversation_id'], $indexes['uniq_neuron_conversation_replay_conversation']->getColumns());
        foreach (['source', 'target_version', 'owner_subject', 'status'] as $suffix) {
            self::assertArrayHasKey('idx_neuron_conversation_replay_'.$suffix, $indexes);
        }
        foreach (array_keys($indexes) as $name) {
            self::assertStringStartsNotWith('idx_c957', strtolower((string) $name), 'no implicit index');
        }
    }

    public function testOrmSchemaToolReportsNoDiffForTheReplayTable(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertStringNotContainsString(self::TABLE, $statement);
        }
    }
}

// - revised 2026-12-01 (MySQL 8)
