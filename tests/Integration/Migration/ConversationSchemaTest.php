<?php

// file generated with AI assistance: Claude Code - 2026-10-01 15:21:48 UTC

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
 * Checks the conversation tables of dmstr/neuron-ai-bundle in the schema
 * that the migrations produce on the test database
 * ({@see \Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase::migrate()}): both tables, the unique message sequence per
 * conversation, the cascading foreign key, the columns and indexes of
 * anonymous conversations, the executed bundle migrations, no
 * pending migration and no ORM diff for either table; further the
 * stream event table (composite index, cascading foreign key), the cancel
 * flag of a conversation, the nullable close reason of a message record,
 * the nullable integer max_user_turns and the nullable JSON variables of a
 * conversation and the nullable JSON frame of a message record, each with
 * its migration. The test only inspects that result; it creates nothing
 * itself.
 *
 * PostgreSQL and MySQL alike, through the DBAL schema manager
 * ({@see TestSql::columns()} gives types, nullability, defaults and
 * lengths the same on both).
 */
#[Group('database')]
final class ConversationSchemaTest extends KernelTestCase
{
    private const BUNDLE_CONVERSATION = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261001152148';
    private const BUNDLE_ANONYMOUS = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261001215419';
    private const BUNDLE_STREAMING = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261001220000';
    private const BUNDLE_CLOSE_REASON = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261002060217';
    private const BUNDLE_USER_TURN_LIMIT = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003065857';
    private const BUNDLE_VARIABLES = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003132755';
    private const BUNDLE_FRAME = 'Dmstr\\NeuronAiBundle\\Migrations\\Version20261003203019';

    private Connection $connection;

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        self::bootKernel();
        $this->connection = self::getContainer()->get('doctrine.dbal.default_connection');
    }

    public function testConversationTablesExist(): void
    {
        $tables = TestSql::tableNames($this->connection);

        self::assertContains('neuron_conversation', $tables);
        self::assertContains('neuron_message', $tables);
        self::assertContains('neuron_stream_event', $tables);
    }

    public function testMessageSequenceIsUniquePerConversation(): void
    {
        $indexes = TestSql::indexes($this->connection, 'neuron_message');

        self::assertArrayHasKey('uniq_neuron_message_conversation_sequence', $indexes);
        self::assertTrue($indexes['uniq_neuron_message_conversation_sequence']->isUnique());
        self::assertSame(['conversation_id', 'sequence'], $indexes['uniq_neuron_message_conversation_sequence']->getColumns());
        self::assertArrayHasKey('idx_neuron_message_conversation', $indexes);
        self::assertArrayHasKey('idx_neuron_message_status', $indexes);
    }

    public function testConversationIndexes(): void
    {
        $indexes = TestSql::indexes($this->connection, 'neuron_conversation');

        self::assertArrayHasKey('idx_neuron_conversation_owner_subject', $indexes);
        self::assertSame(['owner_subject'], $indexes['idx_neuron_conversation_owner_subject']->getColumns());
        self::assertArrayHasKey('idx_neuron_conversation_status', $indexes);
        self::assertSame(['status'], $indexes['idx_neuron_conversation_status']->getColumns());
    }

    public function testMessageReferencesConversationWithCascade(): void
    {
        self::assertSame(['neuron_conversation', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_message', 'conversation_id'));
    }

    public function testStreamEventIndexAndCascade(): void
    {
        $indexes = TestSql::indexes($this->connection, 'neuron_stream_event');

        self::assertArrayHasKey('idx_neuron_stream_event_conversation', $indexes);
        self::assertSame(['conversation_id', 'id'], $indexes['idx_neuron_stream_event_conversation']->getColumns());

        self::assertSame(['neuron_conversation', 'CASCADE'], TestSql::foreignKey($this->connection, 'neuron_stream_event', 'conversation_id'));
    }

    public function testConversationHasANullableCancelFlag(): void
    {
        self::assertSame(['datetimetz', 'YES'], self::typeAndNullability(TestSql::columns($this->connection, 'neuron_conversation')['cancel_requested_at'] ?? null));
    }

    public function testMessageHasANullableCloseReason(): void
    {
        $column = TestSql::columns($this->connection, 'neuron_message')['close_reason'] ?? null;

        self::assertSame(['string', 'YES'], self::typeAndNullability($column));
        self::assertSame(20, $column[3] ?? null);
    }

    public function testConversationHasANullableMaxUserTurns(): void
    {
        self::assertSame(['integer', 'YES', null, null], TestSql::columns($this->connection, 'neuron_conversation')['max_user_turns'] ?? null, 'max_user_turns');
    }

    public function testConversationHasANullableVariablesColumn(): void
    {
        self::assertSame(['json', 'YES', null, null], TestSql::columns($this->connection, 'neuron_conversation')['variables'] ?? null, 'variables');
    }

    public function testMessageHasANullableFrameColumn(): void
    {
        self::assertSame(['json', 'YES', null, null], TestSql::columns($this->connection, 'neuron_message')['frame'] ?? null, 'frame');
    }

    public function testToolErrorDefaultsToFalse(): void
    {
        $column = TestSql::columns($this->connection, 'neuron_message')['tool_error'] ?? null;

        self::assertSame(['NO', false], null === $column ? null : [$column[1], $column[2]]);
    }

    public function testAnonymousColumns(): void
    {
        $columns = TestSql::columns($this->connection, 'neuron_conversation');

        self::assertSame(['boolean', 'NO', false, null], $columns['anonymous'] ?? null);
        self::assertSame(['string', 'YES', null, 64], $columns['token_hash'] ?? null);
        self::assertSame(['string', 'YES', null, 64], $columns['address_hash'] ?? null);
        self::assertSame(['integer', 'NO', '0', null], $columns['turn_count'] ?? null);
        self::assertSame(['integer', 'NO', '0', null], $columns['tokens_used'] ?? null);
        self::assertSame(['datetimetz', 'YES', null, null], $columns['closed_at'] ?? null);
        self::assertSame(['string', 'YES', null, 20], $columns['close_reason'] ?? null);
        // The status keeps its length; `closed` fits.
        self::assertSame(['string', 'NO', null, 20], $columns['status'] ?? null);
    }

    public function testAnonymousIndexes(): void
    {
        $indexes = TestSql::indexes($this->connection, 'neuron_conversation');

        self::assertArrayHasKey('uniq_neuron_conversation_token_hash', $indexes);
        self::assertTrue($indexes['uniq_neuron_conversation_token_hash']->isUnique());
        self::assertSame(['token_hash'], $indexes['uniq_neuron_conversation_token_hash']->getColumns());
        self::assertArrayHasKey('idx_neuron_conversation_anonymous_closed_at', $indexes);
        self::assertSame(['anonymous', 'closed_at'], $indexes['idx_neuron_conversation_anonymous_closed_at']->getColumns());
    }

    public function testOrmSchemaToolReportsNoDiffForConversationTables(): void
    {
        /** @var EntityManagerInterface $em */
        $em = self::getContainer()->get('doctrine.orm.entity_manager');

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        foreach ($statements as $statement) {
            self::assertDoesNotMatchRegularExpression('/neuron_conversation|neuron_message|neuron_stream_event/', $statement);
        }
    }

    public function testConversationMigrationIsExecutedAndNothingIsPending(): void
    {
        /** @var DependencyFactory $factory */
        $factory = self::getContainer()->get('doctrine.migrations.dependency_factory');

        self::assertCount(0, $factory->getMigrationStatusCalculator()->getNewMigrations());

        $executed = $this->connection->fetchFirstColumn('SELECT version FROM doctrine_migration_versions');
        self::assertContains(self::BUNDLE_CONVERSATION, $executed);
        self::assertContains(self::BUNDLE_ANONYMOUS, $executed);
        self::assertContains(self::BUNDLE_STREAMING, $executed);
        self::assertContains(self::BUNDLE_CLOSE_REASON, $executed);
        self::assertContains(self::BUNDLE_USER_TURN_LIMIT, $executed);
        self::assertContains(self::BUNDLE_VARIABLES, $executed);
        self::assertContains(self::BUNDLE_FRAME, $executed);
    }

    /**
     * Type and nullability of a column of {@see TestSql::columns()}.
     *
     * @param array{0: string, 1: string, 2: mixed, 3: ?int}|null $column
     *
     * @return list<string>|null
     */
    private static function typeAndNullability(?array $column): ?array
    {
        return null === $column ? null : [$column[0], $column[1]];
    }
}

// - revised 2026-12-01 (MySQL 8)
