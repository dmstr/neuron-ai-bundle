<?php

// file generated with AI assistance: Claude Code - 2026-11-25 21:50:20 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Kernel;

use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Dmstr\NeuronPgvectorStore\PgVectorStore;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\HttpKernel\KernelInterface;

/**
 * Schema and isolation of the test database (tests of the group
 * `database`).
 *
 * {@see self::migrate()} creates the schema once per PHPUnit process: all
 * registered migrations (`doctrine:migrations:migrate`) of
 * dmstr/api-configuration-bundle, dmstr/symfony-job-queue-bundle,
 * dmstr/doctrine-audit-log-bundle and this
 * bundle's `Dmstr\NeuronAiBundle\Migrations\*`, then, when the kernel loads
 * the knowledge base ({@see TestKernel::hasKnowledgeBase()}), the store
 * table {@see TestKernel::STORE_TABLE} with `PgVectorStore::setupTable()`
 * (the extension `vector`, the table and its keyword indexes; no migration
 * owns it). Without dmstr/neuron-pgvector-store nothing of pgvector is
 * created, so the database needs no extension. Already executed migrations
 * are skipped and the table is created only when missing, so a database
 * reused between runs stays valid.
 *
 * Isolation: all database tests share one database. A test that depends on
 * the set of all rows of a table (lists, counts, "the only connection")
 * calls {@see self::purge()} in setUp(); tests that only read their own
 * fixtures clean up by name prefix as before. {@see self::truncate()}
 * empties single tables.
 *
 *     protected function setUp(): void
 *     {
 *         static::bootKernel();
 *         TestDatabase::migrate(static::$kernel);
 *         TestDatabase::purge(TestDatabase::connection(static::$kernel));
 *     }
 */
final class TestDatabase
{
    /**
     * Tables the tests write. The schema and the migrations metadata stay;
     * {@see self::truncate()} takes care of the order.
     */
    public const array TABLES = [
        TestKernel::STORE_TABLE,
        'neuron_agent',
        'neuron_agent_version',
        'neuron_artifact',
        'neuron_collection',
        'neuron_conversation',
        'neuron_conversation_replay',
        'neuron_eval_question',
        'neuron_eval_result',
        'neuron_eval_run',
        'neuron_evaluation',
        'neuron_feedback',
        'neuron_mcp_tool',
        'neuron_message',
        'neuron_provider_model',
        'neuron_stream_event',
        'neuron_suggestion',
        'dmstr_job',
        'dmstr_log_entries',
        'dmstr_api_configuration',
    ];

    private static bool $migrated = false;

    private static bool $storeTable = false;

    public static function migrate(KernelInterface $kernel): void
    {
        if (!self::$migrated) {
            self::run($kernel);
            self::$migrated = true;
        }

        // Separately: a kernel without the knowledge base may migrate first.
        if (!self::$storeTable && $kernel instanceof TestKernel && $kernel->hasKnowledgeBase()) {
            self::setUpStoreTable($kernel);
            self::$storeTable = true;
        }
    }

    /**
     * Runs `doctrine:migrations:migrate` unconditionally and returns its
     * output; throws when the command fails.
     */
    public static function run(KernelInterface $kernel): string
    {
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $output = new BufferedOutput();

        $exitCode = $application->run(new ArrayInput([
            'command' => 'doctrine:migrations:migrate',
            '--no-interaction' => true,
            '--allow-no-migration' => true,
        ]), $output);

        $display = $output->fetch();
        if (0 !== $exitCode) {
            throw new \RuntimeException('Running the migrations failed: '.$display);
        }

        // See the class comment: the transactions doctrine/migrations opened
        // for the other bundles' migrations ended with their first DDL
        // statement, but the connection still counts them.
        $connection = self::connection($kernel);
        if (SqlPlatform::isMySql($connection)) {
            $connection->close();
        }

        return $display;
    }

    /**
     * Creates the store table with the store of the container
     * (`PgVectorStore::setupTable()`, idempotent); needs
     * dmstr/neuron-pgvector-store and a kernel with the knowledge base.
     */
    public static function setUpStoreTable(KernelInterface $kernel): void
    {
        $store = $kernel->getContainer()->get('test.service_container')->get(PgVectorStore::class);
        if (!$store instanceof PgVectorStore) {
            throw new \LogicException('The container holds no PgVectorStore.');
        }

        $store->setupTable();
    }

    /**
     * Deletes every row of {@see self::TABLES} and of the tables that
     * reference them. Tables that do not exist, like the store table
     * without the knowledge base, are skipped.
     */
    public static function purge(Connection $connection): void
    {
        self::truncate($connection, ...self::TABLES);
    }

    /**
     * Empties the given tables and the tables whose rows reference them,
     * directly or through other tables (PostgreSQL: one `TRUNCATE ...
     * CASCADE`); missing tables are skipped. Existence is checked without
     * the `schema_filter` of the connection ({@see self::tableNames()}):
     * the filter hides the store table from the schema tool, not from the
     * purge.
     *
     * MySQL has no `TRUNCATE ... CASCADE`, and its `TRUNCATE` commits
     * implicitly and resets the auto-increment counters, unlike
     * PostgreSQL's. There the tables and every table that references them
     * (found through the foreign keys of the schema) are emptied with
     * `DELETE` while the session ignores foreign keys: transactional, the
     * counters keep running as on PostgreSQL, and the order does not matter
     * (the agent and its versions reference each other).
     */
    public static function truncate(Connection $connection, string ...$tables): void
    {
        $names = array_map(strtolower(...), self::tableNames($connection));
        $existing = array_values(array_filter(
            $tables,
            static fn (string $table): bool => \in_array(strtolower($table), $names, true),
        ));
        if ([] === $existing) {
            return;
        }

        if (!SqlPlatform::isMySql($connection)) {
            $connection->executeStatement('TRUNCATE TABLE '.implode(', ', array_map($connection->quoteIdentifier(...), $existing)).' CASCADE');

            return;
        }

        $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (self::withReferencingTables($connection, $existing) as $table) {
                $connection->executeStatement('DELETE FROM '.$connection->quoteIdentifier($table));
            }
        } finally {
            $connection->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /**
     * $tables and every table with a foreign key to one of them, directly
     * or through other tables of the result.
     *
     * @param list<string> $tables
     *
     * @return list<string>
     */
    private static function withReferencingTables(Connection $connection, array $tables): array
    {
        $schemaManager = $connection->createSchemaManager();
        $referencing = [];
        foreach (self::tableNames($connection) as $table) {
            foreach ($schemaManager->listTableForeignKeys($table) as $foreignKey) {
                $referencing[strtolower($foreignKey->getForeignTableName())][] = $table;
            }
        }

        $result = [];
        $pending = $tables;
        while ([] !== $pending) {
            $table = array_shift($pending);
            if (isset($result[strtolower($table)])) {
                continue;
            }
            $result[strtolower($table)] = $table;
            foreach ($referencing[strtolower($table)] ?? [] as $child) {
                $pending[] = $child;
            }
        }

        return array_values($result);
    }

    /**
     * Whether the table $table exists, whatever the `schema_filter` of the
     * connection hides (the store table with the knowledge base).
     */
    public static function tableExists(Connection $connection, string $table): bool
    {
        return \in_array(strtolower($table), array_map(strtolower(...), self::tableNames($connection)), true);
    }

    /**
     * The tables of the connection's database without the `schema_filter`
     * of the connection: DBAL's `listTableNames()` and `tablesExist()` apply
     * it, and the test kernel excludes the store table and the messenger
     * table with it.
     *
     * @return list<string>
     */
    private static function tableNames(Connection $connection): array
    {
        $configuration = $connection->getConfiguration();
        $filter = $configuration->getSchemaAssetsFilter();
        $configuration->setSchemaAssetsFilter(static fn (): bool => true);
        try {
            return array_values($connection->createSchemaManager()->listTableNames());
        } finally {
            // DBAL deprecates setting null; without a filter, all pass.
            $configuration->setSchemaAssetsFilter($filter ?? static fn (): bool => true);
        }
    }

    public static function connection(KernelInterface $kernel): Connection
    {
        $connection = $kernel->getContainer()->get('test.service_container')->get('doctrine.dbal.default_connection');
        if (!$connection instanceof Connection) {
            throw new \LogicException('The container holds no DBAL connection.');
        }

        return $connection;
    }
}

// - revised 2026-12-01 (store table only with the knowledge base)
// - revised 2026-12-01 (MySQL: purge by DELETE over the referencing tables, connection reset after migrating)
// - revised 2026-12-01 (table existence without the schema filter: the purge empties the store table again)
