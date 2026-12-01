<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Stream\StreamEventStore;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The stream event store per platform: the id of a new row comes from
 * `RETURNING` on PostgreSQL and from `lastInsertId()` on MySQL; UUIDs are
 * bound through the `uuid` type on both.
 */
final class StreamEventStorePlatformTest extends TestCase
{
    use RecordsSql;

    private const string CONVERSATION = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';
    private const string MESSAGE = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6e';

    public function testMySqlAppendReadsTheLastInsertId(): void
    {
        $store = new StreamEventStore($this->recordingConnection(self::mySql(), lastInsertId: '41'));

        self::assertSame(41, $store->append(Uuid::fromString(self::CONVERSATION), Uuid::fromString(self::MESSAGE), 'token', ['text' => 'Hi']));

        [$statement] = $this->statements;
        self::assertSame('executeStatement', $statement['method']);
        self::assertStringNotContainsString('RETURNING', $statement['sql']);
        self::assertSame(UuidType::NAME, $statement['types']['conversation']);
        self::assertSame(UuidType::NAME, $statement['types']['message']);
        self::assertSame('UTC', $statement['params']['created']->getTimezone()->getName());
    }

    public function testPostgreSqlAppendReturnsTheId(): void
    {
        $store = new StreamEventStore($this->recordingConnection(self::postgreSql(), static fn (): mixed => 7));

        self::assertSame(7, $store->append(Uuid::fromString(self::CONVERSATION), Uuid::fromString(self::MESSAGE), 'token', ['text' => 'Hi']));

        [$statement] = $this->statements;
        self::assertSame('fetchOne', $statement['method']);
        self::assertStringEndsWith(' RETURNING id', $statement['sql']);
        self::assertSame(self::CONVERSATION, $statement['params']['conversation']);
    }

    public function testMySqlAppendWithoutIdFails(): void
    {
        $store = new StreamEventStore($this->recordingConnection(self::mySql(), lastInsertId: '0'));

        $this->expectException(\RuntimeException::class);

        $store->append(Uuid::fromString(self::CONVERSATION), Uuid::fromString(self::MESSAGE), 'token', []);
    }

    public function testReadsBindTheConversationAsUuid(): void
    {
        $store = new StreamEventStore($this->recordingConnection(self::mySql(), static fn (string $method): mixed => match ($method) {
            'fetchAllAssociative' => [],
            'executeStatement' => 0,
            default => false,
        }));
        $id = Uuid::fromString(self::CONVERSATION);

        $store->after($id, 3);
        $store->hasEvents($id);
        $store->hasTerminal($id);
        $store->deleteFor($id);

        self::assertCount(4, $this->statements);
        foreach ($this->statements as $statement) {
            self::assertSame(self::CONVERSATION, $statement['params']['conversation']);
            self::assertSame(UuidType::NAME, $statement['types']['conversation']);
        }
        self::assertSame(ParameterType::INTEGER, $this->statements[0]['types']['after']);
    }
}
