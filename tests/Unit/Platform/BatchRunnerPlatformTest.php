<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:20:15 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Entity\EvalRun;
use Dmstr\NeuronAiBundle\Evaluation\BatchRunner;
use Doctrine\DBAL\Cache\ArrayResult;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\AbstractMySQLDriver;
use Doctrine\DBAL\Driver\AbstractPostgreSQLDriver;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The questions a redelivered evaluation run already answered, as
 * {@see BatchRunner} reads them: `IDENTITY()` returns the question ids as
 * stored (text on PostgreSQL, 16 bytes on MySQL), and they must come out
 * as the RFC 4122 keys the active questions have, or the run inserts a
 * second result for an answered question. The query runs through a real
 * entity manager on a driver stub that answers with the stored form.
 */
final class BatchRunnerPlatformTest extends TestCase
{
    private const string RUN = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    private const array QUESTIONS = ['0198a3c4-0000-7000-8000-000000000001', '0198a3c4-0000-7000-8000-000000000002'];

    /** @var list<mixed> values bound to the query */
    private array $bound = [];

    public static function setUpBeforeClass(): void
    {
        if (!Type::hasType(UuidType::NAME)) {
            Type::addType(UuidType::NAME, UuidType::class);
        }
    }

    public function testAnsweredQuestionsOnMySqlAreRfc4122Keys(): void
    {
        $stored = array_map(static fn (string $id): string => Uuid::fromString($id)->toBinary(), self::QUESTIONS);

        self::assertSame(array_fill_keys(self::QUESTIONS, true), $this->answered(true, $stored));
        self::assertSame([Uuid::fromString(self::RUN)->toBinary()], $this->bound);
    }

    public function testAnsweredQuestionsOnPostgreSqlAreRfc4122Keys(): void
    {
        self::assertSame(array_fill_keys(self::QUESTIONS, true), $this->answered(false, self::QUESTIONS));
        self::assertSame([self::RUN], $this->bound);
    }

    /**
     * @param list<string> $stored the question ids as the database returns them
     *
     * @return array<string, true>
     */
    private function answered(bool $mySql, array $stored): array
    {
        $runner = new \ReflectionClass(BatchRunner::class)->newInstanceWithoutConstructor();
        $entityManager = $this->entityManager($mySql, $stored);
        (fn () => $this->entityManager = $entityManager)->call($runner);

        $run = new \ReflectionClass(EvalRun::class)->newInstanceWithoutConstructor();
        $id = Uuid::fromString(self::RUN);
        (fn () => $this->id = $id)->call($run);

        /** @var array<string, true> */
        return new \ReflectionMethod($runner, 'answeredQuestionIds')->invoke($runner, $run);
    }

    /**
     * @param list<string> $stored
     */
    private function entityManager(bool $mySql, array $stored): EntityManager
    {
        $statement = $this->createStub(Driver\Statement::class);
        $statement->method('bindValue')->willReturnCallback(function (mixed $param, mixed $value): void {
            $this->bound[] = $value;
        });
        $statement->method('execute')->willReturnCallback(static fn (): Driver\Result => new ArrayResult(array_map(static fn (string $id): array => ['sclr_0' => $id], $stored)));
        $driverConnection = $this->createStub(Driver\Connection::class);
        $driverConnection->method('prepare')->willReturn($statement);

        $driver = $mySql
            ? new class($driverConnection) extends AbstractMySQLDriver {
                public function __construct(private readonly Driver\Connection $connection)
                {
                }

                public function connect(array $params): Driver\Connection
                {
                    return $this->connection;
                }
            }
            : new class($driverConnection) extends AbstractPostgreSQLDriver {
                public function __construct(private readonly Driver\Connection $connection)
                {
                }

                public function connect(array $params): Driver\Connection
                {
                    return $this->connection;
                }
            };

        $config = ORMSetup::createAttributeMetadataConfig([
            \dirname(__DIR__, 3).'/src/Entity',
            \dirname(__DIR__, 3).'/vendor/dmstr/api-configuration-bundle/src/Entity',
        ], true);
        $config->enableNativeLazyObjects(true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER, true));

        return new EntityManager(new Connection(['serverVersion' => $mySql ? '8.4.11' : '16'], $driver), $config);
    }
}
