<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Artifact\DoctrineArtifactLedger;
use Doctrine\DBAL\Types\Types;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * The artifact ledger per platform: the upsert is `ON CONFLICT` on
 * PostgreSQL and `ON DUPLICATE KEY UPDATE` on MySQL; on MySQL the
 * lower-cased path is compared byte by byte, and the conversation is looked
 * up through the `uuid` type while `created_by`/`updated_by` keep its text.
 */
final class ArtifactLedgerPlatformTest extends TestCase
{
    use RecordsSql;

    private const string CONVERSATION = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    public function testMySqlUpsertsOnDuplicateKey(): void
    {
        new DoctrineArtifactLedger($this->recordingConnection(self::mySql()))->record('alice', 'Reports/Q1.md', 120, self::CONVERSATION);

        [$statement] = $this->statements;
        self::assertSame('executeStatement', $statement['method']);
        self::assertStringContainsString(') AS incoming', $statement['sql']);
        self::assertStringContainsString('ON DUPLICATE KEY UPDATE', $statement['sql']);
        self::assertStringContainsString('path = incoming.path, size_bytes = incoming.size_bytes, updated_at = incoming.updated_at, updated_by = incoming.updated_by', $statement['sql']);
        self::assertStringNotContainsString('ON CONFLICT', $statement['sql']);
        self::assertStringContainsString('WHERE c.id = :conversationId', $statement['sql']);
        self::assertSame('reports/q1.md', $statement['params']['pathLower']);
        self::assertSame(self::CONVERSATION, $statement['params']['conversation']);
        self::assertSame(self::CONVERSATION, $statement['params']['conversationId']);
        self::assertSame(UuidType::NAME, $statement['types']['conversationId']);
        self::assertArrayNotHasKey('conversation', $statement['types']);
        self::assertSame(UuidType::NAME, $statement['types']['id']);
        self::assertSame(Types::DATETIMETZ_IMMUTABLE, $statement['types']['now']);
        self::assertSame('UTC', $statement['params']['now']->getTimezone()->getName());
    }

    public function testPostgreSqlUpsertsOnConflict(): void
    {
        new DoctrineArtifactLedger($this->recordingConnection(self::postgreSql()))->record('alice', 'Reports/Q1.md', 120, self::CONVERSATION);

        [$statement] = $this->statements;
        self::assertStringContainsString('ON CONFLICT (owner_subject, path_lower) DO UPDATE', $statement['sql']);
        self::assertStringContainsString('WHERE c.id = :conversation)', $statement['sql']);
        self::assertArrayNotHasKey('conversationId', $statement['params']);
        self::assertSame(UuidType::NAME, $statement['types']['id']);
    }

    public function testMySqlComparesPathsByteByByte(): void
    {
        $ledger = new DoctrineArtifactLedger($this->recordingConnection(self::mySql(), static fn (string $method): mixed => 'fetchAssociative' === $method ? ['path' => 'Café.md', 'size_bytes' => '7'] : 0));

        $entry = $ledger->find('alice', 'café.md');
        $ledger->countInFolder('alice', 'Reports_2026/');

        self::assertNotNull($entry);
        self::assertSame(7, $entry->sizeBytes);
        self::assertSame('SELECT path, size_bytes FROM neuron_artifact WHERE owner_subject = :owner AND CAST(path_lower AS BINARY) = CAST(:path AS BINARY)', $this->statements[0]['sql']);
        self::assertSame(['owner' => 'alice', 'path' => 'café.md'], $this->statements[0]['params']);
        self::assertSame('SELECT count(*) FROM neuron_artifact WHERE owner_subject = :owner AND CAST(path_lower AS BINARY) LIKE CAST(:path AS BINARY)', $this->statements[1]['sql']);
        self::assertSame(['owner' => 'alice', 'path' => 'reports\_2026/%'], $this->statements[1]['params']);
    }

    public function testPostgreSqlComparesPathsPlainly(): void
    {
        $ledger = new DoctrineArtifactLedger($this->recordingConnection(self::postgreSql(), static fn (string $method): mixed => 'fetchAssociative' === $method ? false : 0));

        self::assertNull($ledger->find('alice', 'café.md'));
        $ledger->countInFolder('alice', 'reports');

        self::assertSame('SELECT path, size_bytes FROM neuron_artifact WHERE owner_subject = :owner AND path_lower = :path', $this->statements[0]['sql']);
        self::assertSame('SELECT count(*) FROM neuron_artifact WHERE owner_subject = :owner AND path_lower LIKE :path', $this->statements[1]['sql']);
    }
}
