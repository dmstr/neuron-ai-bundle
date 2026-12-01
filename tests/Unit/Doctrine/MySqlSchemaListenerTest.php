<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:23:04 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Doctrine;

use Dmstr\NeuronAiBundle\Doctrine\MySqlSchemaListener;
use Dmstr\NeuronAiBundle\Entity\EvalQuestion;
use Dmstr\NeuronAiBundle\Entity\Message;
use Dmstr\NeuronAiBundle\Migrations\Version20261201212304;
use Doctrine\Common\EventManager;
use Doctrine\DBAL\Cache\ArrayResult;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\AbstractPostgreSQLDriver;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MySQL\CollationMetadataProvider;
use Doctrine\DBAL\Platforms\MySQL\Comparator as MySqlComparator;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\MySQLSchemaManager;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Type;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\Query\Query;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\ToolEvents;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * Kernel- and database-free checks of {@see MySqlSchemaListener} and the
 * migration {@see Version20261201212304}: the schema tool runs on the
 * bundle's real mapping over a connection that never reaches a server
 * (the platform comes from `serverVersion`, the only query, the current
 * database, is answered by a stub).
 *
 * On MySQL the generated schema has the generated key columns, their unique
 * indexes and the binary collations, and the migration's statements create
 * exactly these; columns as MySQL's schema manager introspects them compare
 * equal to the generated ones. On PostgreSQL the listener changes nothing
 * and the migration runs no statement. Reserved words of MySQL are quoted
 * in the mapping and compare equal to the unquoted columns on PostgreSQL.
 */
final class MySqlSchemaListenerTest extends TestCase
{
    private const string MIGRATION_ADD_GENERATED_AGENT_VERSION = "ALTER TABLE neuron_agent_version ADD published_version_number INT GENERATED ALWAYS AS (CASE WHEN kind = 'published' THEN version_number END) STORED, ADD preview_candidate_hash VARCHAR(64) COLLATE utf8mb4_0900_bin GENERATED ALWAYS AS (CASE WHEN kind = 'preview' THEN candidate_hash END) STORED";

    private const string MIGRATION_ADD_GENERATED_ARTIFACT = 'ALTER TABLE neuron_artifact ADD path_lower_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(path_lower, 256))) STORED NOT NULL';

    public static function setUpBeforeClass(): void
    {
        if (!Type::hasType('uuid')) {
            Type::addType('uuid', UuidType::class);
        }

        // Migrations are not autoloaded; doctrine/migrations loads them from
        // the migrations path.
        require_once \dirname(__DIR__, 3).'/migrations/Version20261201212304.php';
    }

    public function testMySqlSchemaHasTheGeneratedKeyColumnsOfAgentVersions(): void
    {
        $table = $this->schema(new MySQL80Platform(), true)->getTable('neuron_agent_version');

        $number = $table->getColumn('published_version_number');
        self::assertSame(Type::getType(Types::INTEGER), $number->getType());
        self::assertFalse($number->getNotnull());
        self::assertSame("INT GENERATED ALWAYS AS (CASE WHEN kind = 'published' THEN version_number END) STORED", $number->getColumnDefinition());

        $hash = $table->getColumn('preview_candidate_hash');
        self::assertSame(Type::getType(Types::STRING), $hash->getType());
        self::assertSame(64, $hash->getLength());
        self::assertFalse($hash->getNotnull());
        self::assertSame('utf8mb4_0900_bin', $hash->getPlatformOption('collation'));
        self::assertSame("VARCHAR(64) COLLATE utf8mb4_0900_bin GENERATED ALWAYS AS (CASE WHEN kind = 'preview' THEN candidate_hash END) STORED", $hash->getColumnDefinition());

        $numberIndex = $table->getIndex('uniq_neuron_agent_version_agent_number');
        self::assertTrue($numberIndex->isUnique());
        self::assertSame(['agent_id', 'published_version_number'], $numberIndex->getColumns());
        self::assertFalse($numberIndex->hasOption('where'));

        $hashIndex = $table->getIndex('uniq_neuron_agent_version_agent_hash');
        self::assertTrue($hashIndex->isUnique());
        self::assertSame(['agent_id', 'preview_candidate_hash'], $hashIndex->getColumns());
        self::assertFalse($hashIndex->hasOption('where'));
    }

    public function testMySqlSchemaKeysArtifactsByTheHashOfTheLowerCasedPath(): void
    {
        $table = $this->schema(new MySQL80Platform(), true)->getTable('neuron_artifact');

        $hash = $table->getColumn('path_lower_hash');
        self::assertSame(Type::getType(Types::BINARY), $hash->getType());
        self::assertSame(32, $hash->getLength());
        self::assertTrue($hash->getFixed());
        self::assertTrue($hash->getNotnull());
        self::assertSame('BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(path_lower, 256))) STORED NOT NULL', $hash->getColumnDefinition());

        $index = $table->getIndex('uniq_neuron_artifact_owner_path_lower');
        self::assertTrue($index->isUnique());
        self::assertSame(['owner_subject', 'path_lower_hash'], $index->getColumns());
    }

    public function testMySqlSchemaGivesTheTextKeysTheBinaryCollation(): void
    {
        $schema = $this->schema(new MySQL80Platform(), true);

        $expected = [
            'neuron_agent' => ['slug'],
            'neuron_artifact' => ['owner_subject', 'path_lower'],
            'neuron_collection' => ['name'],
            'neuron_conversation' => ['owner_subject'],
            'neuron_conversation_replay' => ['owner_subject'],
            'neuron_eval_question' => ['key'],
            'neuron_eval_run' => ['owner_subject'],
            'neuron_feedback' => ['subject'],
            'neuron_mcp_tool' => ['name'],
            'neuron_provider_model' => ['name'],
        ];
        self::assertSame($expected, MySqlSchemaListener::BINARY_COLLATION_COLUMNS);

        $collated = [];
        foreach ($schema->getTables() as $table) {
            foreach ($table->getColumns() as $column) {
                if ('utf8mb4_0900_bin' === ($column->getPlatformOptions()['collation'] ?? null)) {
                    $collated[$table->getName()][] = $column->getName();
                }
            }
        }
        ksort($collated);

        $expected['neuron_agent_version'] = ['preview_candidate_hash'];
        ksort($expected);
        self::assertSame($expected, $collated);
    }

    /**
     * Ownership is decided by equality on the subject columns (owner filter
     * of conversations, owner subjects of replays, evaluation runs and
     * artifacts, the submitter of feedback): every such column of a
     * `neuron_*` table compares byte-wise on MySQL, a new one included.
     */
    public function testEveryOwnerSubjectColumnHasTheBinaryCollationOnMySql(): void
    {
        $subjects = [];
        foreach ($this->schema(new MySQL80Platform(), true)->getTables() as $table) {
            if (!str_starts_with($table->getName(), 'neuron_')) {
                continue;
            }
            foreach ($table->getColumns() as $column) {
                if (str_ends_with($column->getName(), 'subject')) {
                    $subjects[] = $table->getName().'.'.$column->getName();
                    self::assertSame('utf8mb4_0900_bin', $column->getPlatformOptions()['collation'] ?? null, $table->getName().'.'.$column->getName());
                }
            }
        }
        sort($subjects);

        self::assertSame([
            'neuron_artifact.owner_subject',
            'neuron_conversation.owner_subject',
            'neuron_conversation_replay.owner_subject',
            'neuron_eval_run.owner_subject',
            'neuron_feedback.subject',
        ], $subjects);
    }

    public function testMySqlCreateTableSqlDeclaresTheGeneratedColumnsIndexesAndCollations(): void
    {
        $sql = implode(";\n", $this->schema(new MySQL80Platform(), true)->toSql(new MySQL80Platform()));

        foreach ([
            "published_version_number INT GENERATED ALWAYS AS (CASE WHEN kind = 'published' THEN version_number END) STORED",
            "preview_candidate_hash VARCHAR(64) COLLATE utf8mb4_0900_bin GENERATED ALWAYS AS (CASE WHEN kind = 'preview' THEN candidate_hash END) STORED",
            'UNIQUE INDEX uniq_neuron_agent_version_agent_number (agent_id, published_version_number)',
            'UNIQUE INDEX uniq_neuron_agent_version_agent_hash (agent_id, preview_candidate_hash)',
            'path_lower_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(path_lower, 256))) STORED NOT NULL',
            'UNIQUE INDEX uniq_neuron_artifact_owner_path_lower (owner_subject, path_lower_hash)',
            'owner_subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'path_lower VARCHAR(1024) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'slug VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            '`key` VARCHAR(100) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'UNIQUE INDEX uniq_neuron_eval_question_key (`key`)',
            'subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'INDEX idx_neuron_conversation_owner_subject (owner_subject)',
            '`usage` JSON DEFAULT NULL',
        ] as $fragment) {
            self::assertStringContainsString($fragment, $sql);
        }
        self::assertStringNotContainsString('(owner_subject, path_lower)', $sql);
        self::assertStringNotContainsString('(agent_id, version_number)', $sql);
        self::assertStringNotContainsString('(agent_id, candidate_hash)', $sql);
    }

    public function testPostgreSqlSchemaIsUnchanged(): void
    {
        $platform = new PostgreSQLPlatform();

        $with = $this->schema($platform, true);
        $without = $this->schema($platform, false);

        self::assertSame($without->toSql($platform), $with->toSql($platform));
        self::assertFalse($with->getTable('neuron_agent_version')->hasColumn('published_version_number'));
        self::assertFalse($with->getTable('neuron_artifact')->hasColumn('path_lower_hash'));
        self::assertSame(['agent_id', 'version_number'], $with->getTable('neuron_agent_version')->getIndex('uniq_neuron_agent_version_agent_number')->getColumns());
        self::assertSame("((kind)::text = 'published'::text)", $with->getTable('neuron_agent_version')->getIndex('uniq_neuron_agent_version_agent_number')->getOption('where'));
        self::assertSame(['owner_subject', 'path_lower'], $with->getTable('neuron_artifact')->getIndex('uniq_neuron_artifact_owner_path_lower')->getColumns());
        self::assertArrayNotHasKey('collation', $with->getTable('neuron_agent')->getColumn('slug')->getPlatformOptions());
        self::assertArrayNotHasKey('collation', $with->getTable('neuron_conversation')->getColumn('owner_subject')->getPlatformOptions());
    }

    /**
     * The migration on the MySQL schema the earlier migrations leave (the
     * mapping's schema without the three keys MySQL had none of): exactly
     * these statements, in this order, and each collation statement
     * restates the column as the listener's schema declares it.
     */
    public function testMySqlMigrationCreatesWhatTheListenerExpects(): void
    {
        $platform = new MySQL80Platform();
        $before = $this->schema($platform, false);
        $before->getTable('neuron_agent_version')->dropIndex('uniq_neuron_agent_version_agent_number');
        $before->getTable('neuron_agent_version')->dropIndex('uniq_neuron_agent_version_agent_hash');
        $before->getTable('neuron_artifact')->dropIndex('uniq_neuron_artifact_owner_path_lower');

        $migration = new Version20261201212304($this->connection($platform), new NullLogger());
        $migration->up($before);

        self::assertSame([
            'ALTER TABLE neuron_agent MODIFY slug VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_artifact MODIFY owner_subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_0900_bin`, MODIFY path_lower VARCHAR(1024) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_collection MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_conversation MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_conversation_replay MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_eval_question MODIFY `key` VARCHAR(100) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_eval_run MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_feedback MODIFY subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_mcp_tool MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            'ALTER TABLE neuron_provider_model MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_0900_bin`',
            self::MIGRATION_ADD_GENERATED_ARTIFACT,
            'CREATE UNIQUE INDEX uniq_neuron_artifact_owner_path_lower ON neuron_artifact (owner_subject, path_lower_hash)',
            self::MIGRATION_ADD_GENERATED_AGENT_VERSION,
            'CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version (agent_id, published_version_number)',
            'CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_hash ON neuron_agent_version (agent_id, preview_candidate_hash)',
        ], self::statements($migration));

        // The same definitions as the listener's schema.
        $expected = $this->schema($platform, true);
        foreach (MySqlSchemaListener::BINARY_COLLATION_COLUMNS as $tableName => $columns) {
            foreach ($columns as $columnName) {
                $column = $expected->getTable($tableName)->getColumn($columnName);
                $declaration = $platform->getColumnDeclarationSQL($column->getQuotedName($platform), $column->toArray());
                self::assertStringContainsString('MODIFY '.$declaration, implode("\n", self::statements($migration)));
            }
        }
        self::assertStringContainsString('ADD path_lower_hash '.MySqlSchemaListener::PATH_LOWER_HASH_DEFINITION, self::MIGRATION_ADD_GENERATED_ARTIFACT);
        self::assertStringContainsString('ADD published_version_number '.MySqlSchemaListener::PUBLISHED_VERSION_NUMBER_DEFINITION.',', self::MIGRATION_ADD_GENERATED_AGENT_VERSION);
        self::assertStringEndsWith('ADD preview_candidate_hash '.MySqlSchemaListener::PREVIEW_CANDIDATE_HASH_DEFINITION, self::MIGRATION_ADD_GENERATED_AGENT_VERSION);
    }

    public function testMySqlMigrationDownRestoresTheTableCollation(): void
    {
        $platform = new MySQL80Platform();
        $after = $this->schema($platform, true);
        foreach ($after->getTables() as $table) {
            $table->addOption('collation', 'utf8mb4_unicode_ci');
        }

        $migration = new Version20261201212304($this->connection($platform), new NullLogger());
        $migration->down($after);

        self::assertSame([
            'DROP INDEX uniq_neuron_agent_version_agent_hash ON neuron_agent_version',
            'DROP INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version',
            'ALTER TABLE neuron_agent_version DROP preview_candidate_hash, DROP published_version_number',
            'DROP INDEX uniq_neuron_artifact_owner_path_lower ON neuron_artifact',
            'ALTER TABLE neuron_artifact DROP path_lower_hash',
            'ALTER TABLE neuron_agent MODIFY slug VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_artifact MODIFY owner_subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_unicode_ci`, MODIFY path_lower VARCHAR(1024) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_collection MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_conversation MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_conversation_replay MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_eval_question MODIFY `key` VARCHAR(100) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_eval_run MODIFY owner_subject VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_feedback MODIFY subject VARCHAR(255) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_mcp_tool MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
            'ALTER TABLE neuron_provider_model MODIFY name VARCHAR(190) NOT NULL COLLATE `utf8mb4_unicode_ci`',
        ], self::statements($migration));
    }

    public function testMigrationRunsNothingOnPostgreSql(): void
    {
        $platform = new PostgreSQLPlatform();
        $schema = $this->schema($platform, false);
        $toSql = $schema->toSql($platform);

        $up = new Version20261201212304($this->connection($platform), new NullLogger());
        $up->up($schema);
        $down = new Version20261201212304($this->connection($platform), new NullLogger());
        $down->down($schema);

        self::assertSame([], $up->getSql());
        self::assertSame([], $down->getSql());
        self::assertSame($toSql, $schema->toSql($platform));
        self::assertTrue($up->isTransactional());
    }

    /**
     * The generated columns and a collated column as MySQL's schema manager
     * builds them from information_schema.COLUMNS (no generation
     * expression, `EXTRA` = `STORED GENERATED`, charset and collation only
     * for character columns) compare equal to the listener's columns.
     */
    public function testIntrospectedMySqlColumnsCompareEqualToTheGeneratedSchema(): void
    {
        $platform = new MySQL80Platform();
        $schema = $this->schema($platform, true);
        $comparator = new MySqlComparator($platform, new class implements CollationMetadataProvider {
            public function getCollationCharset(string $collation): ?string
            {
                return str_starts_with($collation, 'utf8mb4_') ? 'utf8mb4' : null;
            }
        });
        $introspect = $this->introspector($platform);

        $rows = [
            'neuron_agent_version' => [
                ['field' => 'published_version_number', 'type' => 'int', 'null' => 'YES', 'default' => null, 'extra' => 'STORED GENERATED', 'comment' => '', 'characterset' => null, 'collation' => null],
                ['field' => 'preview_candidate_hash', 'type' => 'varchar(64)', 'null' => 'YES', 'default' => null, 'extra' => 'STORED GENERATED', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
            ],
            'neuron_artifact' => [
                ['field' => 'path_lower_hash', 'type' => 'binary(32)', 'null' => 'NO', 'default' => null, 'extra' => 'STORED GENERATED', 'comment' => '', 'characterset' => null, 'collation' => null],
                ['field' => 'owner_subject', 'type' => 'varchar(255)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
                ['field' => 'path_lower', 'type' => 'varchar(1024)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
            ],
            'neuron_eval_question' => [
                ['field' => 'key', 'type' => 'varchar(100)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
            ],
            'neuron_conversation' => [
                ['field' => 'owner_subject', 'type' => 'varchar(190)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
            ],
            'neuron_feedback' => [
                ['field' => 'subject', 'type' => 'varchar(255)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'],
            ],
        ];

        foreach ($rows as $tableName => $tableRows) {
            $expected = $schema->getTable($tableName);
            $expected->addOption('charset', 'utf8mb4');
            $expected->addOption('collation', 'utf8mb4_unicode_ci');
            $replaced = [];
            foreach ($tableRows as $row) {
                $replaced[strtolower($row['field'])] = $introspect($row);
            }
            $introspected = self::withColumns($expected, $replaced);

            self::assertTrue($comparator->compareTables($introspected, $expected)->isEmpty(), $tableName);
        }

        // Without the collation the introspected column differs, so the
        // comparison above is not vacuous.
        $ciRow = ['field' => 'slug', 'type' => 'varchar(190)', 'null' => 'NO', 'default' => null, 'extra' => '', 'comment' => '', 'characterset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'];
        $agent = $schema->getTable('neuron_agent');
        $agent->addOption('charset', 'utf8mb4');
        $agent->addOption('collation', 'utf8mb4_unicode_ci');
        self::assertFalse($comparator->compareTables(self::withColumns($agent, ['slug' => $introspect($ciRow)]), $agent)->isEmpty());
    }

    public function testMySqlReservedWordsAreQuotedInTheMapping(): void
    {
        $em = $this->entityManager(new MySQL80Platform(), false);
        $quoteStrategy = $em->getConfiguration()->getQuoteStrategy();

        self::assertTrue($em->getClassMetadata(EvalQuestion::class)->getFieldMapping('key')->quoted ?? false);
        self::assertTrue($em->getClassMetadata(Message::class)->getFieldMapping('usage')->quoted ?? false);

        foreach ([new MySQL80Platform(), new MySQL84Platform()] as $platform) {
            $keywords = $platform->getReservedKeywordsList();
            foreach ($em->getMetadataFactory()->getAllMetadata() as $metadata) {
                if (!str_starts_with($metadata->getTableName(), 'neuron_')) {
                    continue;
                }
                self::assertFalse($keywords->isKeyword($metadata->getTableName()), $metadata->getTableName());
                foreach ($metadata->getFieldNames() as $field) {
                    $column = $metadata->getColumnName($field);
                    if ($keywords->isKeyword($column)) {
                        self::assertSame('`'.$column.'`', $quoteStrategy->getColumnName($field, $metadata, $platform), $metadata->getTableName().'.'.$column);
                    }
                }
            }
        }

        $pg = new PostgreSQLPlatform();
        self::assertSame('"key"', $quoteStrategy->getColumnName('key', $em->getClassMetadata(EvalQuestion::class), $pg));
        self::assertSame('"usage"', $quoteStrategy->getColumnName('usage', $em->getClassMetadata(Message::class), $pg));
    }

    /**
     * PostgreSQL introspects `key` and `usage` unquoted; the quoted columns
     * of the mapping address the same lower-case columns and compare equal.
     */
    public function testQuotedColumnsCompareEqualToTheUnquotedColumnsOnPostgreSql(): void
    {
        $platform = new PostgreSQLPlatform();
        $mapped = $this->schema($platform, true);
        self::assertStringContainsString('"key" VARCHAR(100) NOT NULL', implode("\n", $mapped->toSql($platform)));

        $introspected = clone $mapped;
        $question = $introspected->getTable('neuron_eval_question');
        $question->dropColumn('key');
        $question->addColumn('key', Types::STRING, ['length' => 100]);
        $message = $introspected->getTable('neuron_message');
        $message->dropColumn('usage');
        $message->addColumn('usage', Types::JSON, ['notnull' => false]);
        self::assertFalse($question->getColumn('key')->isQuoted());

        self::assertTrue((new Comparator($platform))->compareSchemas($introspected, $mapped)->isEmpty());
    }

    /**
     * @return list<string>
     */
    private static function statements(Version20261201212304 $migration): array
    {
        return array_map(static fn (Query $query): string => $query->getStatement(), $migration->getSql());
    }

    /**
     * A copy of $table with the given columns (lower-case name => column)
     * replaced.
     *
     * @param array<string, Column> $columns
     */
    private static function withColumns(Table $table, array $columns): Table
    {
        $all = [];
        foreach ($table->getColumns() as $column) {
            $all[] = $columns[strtolower($column->getName())] ?? $column;
        }

        return new Table($table->getName(), $all, $table->getIndexes(), [], $table->getForeignKeys(), $table->getOptions());
    }

    /**
     * MySQL's conversion of an information_schema.COLUMNS row into a
     * column.
     *
     * @return \Closure(array<string, string|null>): Column
     */
    private function introspector(AbstractMySQLPlatform $platform): \Closure
    {
        $manager = new class($this->connection($platform), $platform) extends MySQLSchemaManager {
            /**
             * @param array<string, string|null> $row
             */
            public function column(array $row): Column
            {
                return $this->_getPortableTableColumnDefinition($row);
            }
        };

        return $manager->column(...);
    }

    private function schema(AbstractPlatform $platform, bool $listener): Schema
    {
        $em = $this->entityManager($platform, $listener);

        return (new SchemaTool($em))->getSchemaFromMetadata($em->getMetadataFactory()->getAllMetadata());
    }

    private function entityManager(AbstractPlatform $platform, bool $listener): EntityManager
    {
        $config = ORMSetup::createAttributeMetadataConfig([
            \dirname(__DIR__, 3).'/src/Entity',
            \dirname(__DIR__, 3).'/vendor/dmstr/api-configuration-bundle/src/Entity',
        ], true);
        $config->enableNativeLazyObjects(true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER, true));

        $events = new EventManager();
        if ($listener) {
            $events->addEventListener([ToolEvents::postGenerateSchema], new MySqlSchemaListener());
        }

        return new EntityManager($this->connection($platform), $config, $events);
    }

    /**
     * A connection on $platform's driver that never reaches a server: the
     * platform follows from `serverVersion`, and the one query the schema
     * tool sends (the current database) is answered by a stub.
     */
    private function connection(AbstractPlatform $platform): Connection
    {
        $driverConnection = $this->createStub(Driver\Connection::class);
        $driverConnection->method('query')->willReturn(new ArrayResult([['database' => 'neuron']]));

        if ($platform instanceof AbstractMySQLPlatform) {
            $driver = new class($driverConnection) extends AbstractMySQLDriver {
                public function __construct(private readonly Driver\Connection $connection)
                {
                }

                public function connect(array $params): Driver\Connection
                {
                    return $this->connection;
                }
            };
            $params = [
                'serverVersion' => $platform instanceof MySQL84Platform ? '8.4.0' : '8.0.36',
                'charset' => 'utf8mb4',
                'defaultTableOptions' => ['charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci'],
            ];
        } else {
            self::assertInstanceOf(PostgreSQLPlatform::class, $platform);
            $driver = new class($driverConnection) extends AbstractPostgreSQLDriver {
                public function __construct(private readonly Driver\Connection $connection)
                {
                }

                public function connect(array $params): Driver\Connection
                {
                    return $this->connection;
                }
            };
            $params = ['serverVersion' => '16'];
        }

        return new Connection($params, $driver);
    }
}
