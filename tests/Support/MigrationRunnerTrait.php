<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:10:58 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\Migrations\DependencyFactory;
use Doctrine\Migrations\Query\Query;
use Doctrine\Migrations\Version\Direction;

/**
 * Runs one direction of one registered migration against the test database
 * the way doctrine/migrations' `DbalExecutor` runs it, for the migration
 * tests of the group `database` (KernelTestCase, migrated test database).
 *
 * The parts come from the dependency factory the test kernel configures
 * (`doctrine.migrations.dependency_factory`): its migration repository loads
 * the class, its migration factory creates a fresh instance (an executed
 * migration is frozen), and its schema diff provider introspects the
 * database as from-schema and clones it as to-schema. The order is the
 * executor's: a transaction for a transactional migration, pre<Direction>()
 * with the from-schema, up() or down() with the to-schema, the addSql
 * statements first and the SQL of the schema diff after them, then
 * post<Direction>(), commit; any exception (an `abortIf()` included) rolls
 * the transaction back and is rethrown.
 *
 * Unlike the executor, the version is not recorded in or removed from the
 * metadata table: the tests run up() of versions the test database has
 * already executed, which the executor's insert would refuse. The tests
 * open a transaction in setUp() and roll it back in tearDown(), so the
 * migration's own transaction is a savepoint (`use_savepoints` of the test
 * kernel) and the database ends as it was.
 */
trait MigrationRunnerTrait
{
    /**
     * Runs up() or down() of the migration class and returns the statements
     * that ran (at least one).
     *
     * @param string $direction {@see Direction::UP} or {@see Direction::DOWN}
     *
     * @return list<Query>
     */
    private function runMigration(string $version, string $direction): array
    {
        self::assertContains($direction, [Direction::UP, Direction::DOWN]);

        $dependencyFactory = static::getContainer()->get('doctrine.migrations.dependency_factory');
        self::assertInstanceOf(DependencyFactory::class, $dependencyFactory);
        self::assertTrue($dependencyFactory->getMigrationRepository()->hasMigration($version), $version.' is a registered migration.');

        $connection = $dependencyFactory->getConnection();
        self::assertSame(
            static::getContainer()->get('doctrine.dbal.default_connection'),
            $connection,
            'The migration runs on the connection of the test, inside its transaction.',
        );

        $migration = $dependencyFactory->getMigrationFactory()->createVersion($version);
        $schemaProvider = $dependencyFactory->getSchemaDiffProvider();
        $transactional = $migration->isTransactional();

        if ($transactional) {
            $connection->beginTransaction();
        }

        try {
            $fromSchema = $schemaProvider->createFromSchema();
            $migration->{'pre'.ucfirst($direction)}($fromSchema);

            $toSchema = $schemaProvider->createToSchema($fromSchema);
            $migration->{$direction}($toSchema);

            $queries = $migration->getSql();
            foreach ($schemaProvider->getSqlDiffToMigrate($fromSchema, $toSchema) as $sql) {
                $queries[] = new Query($sql);
            }
            $migration->freeze();

            self::assertNotEmpty($queries, $version.' '.$direction.'() runs statements.');
            foreach ($queries as $query) {
                $connection->executeQuery($query->getStatement(), $query->getParameters(), $query->getTypes());
            }

            $migration->{'post'.ucfirst($direction)}($toSchema);
        } catch (\Throwable $e) {
            if ($transactional) {
                $connection->rollBack();
            }

            throw $e;
        }

        if ($transactional) {
            $connection->commit();
        }

        return array_values($queries);
    }
}
