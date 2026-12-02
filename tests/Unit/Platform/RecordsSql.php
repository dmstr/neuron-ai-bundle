<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;

/**
 * A DBAL connection stub on a given platform that records every statement
 * (method, SQL, parameters, types) and answers through a closure; nothing
 * connects to a database.
 */
trait RecordsSql
{
    /** @var list<array{method: string, sql: string, params: array<array-key, mixed>, types: array<array-key, mixed>}> */
    private array $statements = [];

    private static function postgreSql(): AbstractPlatform
    {
        return DriverManager::getConnection(['driver' => 'pdo_pgsql'])->getDriver()->getDatabasePlatform();
    }

    private static function mySql(): AbstractPlatform
    {
        return DriverManager::getConnection(['driver' => 'pdo_mysql'])->getDriver()->getDatabasePlatform();
    }

    /**
     * @param (\Closure(string, string, array<array-key, mixed>): mixed)|null $answer result of a statement by method, SQL and parameters; null: nothing found
     */
    private function recordingConnection(AbstractPlatform $platform, ?\Closure $answer = null, int|string $lastInsertId = '1'): Connection
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('lastInsertId')->willReturn($lastInsertId);

        $defaults = [
            'fetchOne' => false,
            'fetchAssociative' => false,
            'fetchAllAssociative' => [],
            'fetchFirstColumn' => [],
            'executeStatement' => 1,
        ];
        foreach ($defaults as $method => $default) {
            $connection->method($method)->willReturnCallback(function (string $sql, array $params = [], array $types = []) use ($method, $default, $answer): mixed {
                $this->statements[] = ['method' => $method, 'sql' => $sql, 'params' => $params, 'types' => $types];

                return null !== $answer ? $answer($method, $sql, $params) : $default;
            });
        }

        return $connection;
    }

    /**
     * The SQL of all recorded statements, in order.
     *
     * @return list<string>
     */
    private function recordedSql(): array
    {
        return array_map(static fn (array $statement): string => $statement['sql'], $this->statements);
    }
}
