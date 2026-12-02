<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Entity\EvalRun;
use Dmstr\NeuronAiBundle\Evaluation\RunAggregates;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * The retrieval aggregate query per platform: the reciprocal rank divides
 * an exact numeric `1.0` on PostgreSQL and a DOUBLE `1E0` on MySQL, whose
 * DECIMAL division keeps only 4 more decimals.
 */
final class RunAggregatesPlatformTest extends TestCase
{
    use RecordsSql;

    public function testMySqlDividesAsDouble(): void
    {
        $run = new EvalRun();
        $this->aggregates($this->recordingConnection(self::mySql(), static fn (): array => []))->refreshRetrieval($run);

        $statement = $this->statements[0];
        self::assertStringContainsString('THEN 1E0 / first_relevant_rank', $statement['sql']);
        self::assertSame(['run' => $run->getId()->toRfc4122()], $statement['params']);
        self::assertSame(['run' => UuidType::NAME], $statement['types']);
    }

    public function testPostgreSqlKeepsItsNumericDivision(): void
    {
        $this->aggregates($this->recordingConnection(self::postgreSql(), static fn (): array => []))->refreshRetrieval(new EvalRun());

        self::assertStringContainsString('THEN 1.0 / first_relevant_rank', $this->statements[0]['sql']);
    }

    private function aggregates(Connection $connection): RunAggregates
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);

        return new RunAggregates($entityManager);
    }
}
