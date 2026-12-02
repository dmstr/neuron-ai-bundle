<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\ApiConfiguration\Entity\ApiConfiguration;
use Dmstr\NeuronAiBundle\Doctrine\ProviderConnectionDeleteGuard;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The reference queries of the provider connection delete guard per
 * platform: the agent version query reads the JSON configuration with
 * `->>` and `::text` on PostgreSQL and with `JSON_EXTRACT()` and
 * `BIN_TO_UUID()` on MySQL; the connection id is bound through the `uuid`
 * type, and ids read back as 16 bytes are named by their text.
 */
final class ProviderConnectionDeleteGuardPlatformTest extends TestCase
{
    use RecordsSql;

    private const string VERSION = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';
    private const string CONVERSATION = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6e';
    private const string COLLECTION = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6f';

    public function testMySqlQueriesAndBinaryIds(): void
    {
        $connection = new ApiConfiguration();
        $id = $connection->getId()->toRfc4122();
        $rows = [
            'neuron_agent_version' => [['slug' => 'helper', 'version_number' => 2, 'kind' => 'published', 'id' => Uuid::fromString(self::VERSION)->toBinary()]],
            'neuron_conversation' => [['id' => Uuid::fromString(self::CONVERSATION)->toBinary(), 'total' => 1]],
            'neuron_collection' => [['id' => Uuid::fromString(self::COLLECTION)->toBinary(), 'name' => 'handbook', 'is_current' => 1, 'total' => 1]],
        ];
        $database = $this->recordingConnection(self::mySql(), static function (string $method, string $sql) use ($rows): array {
            foreach ($rows as $table => $result) {
                if (str_contains($sql, 'FROM '.$table.' ')) {
                    return $result;
                }
            }

            return [];
        });

        $references = new ProviderConnectionDeleteGuard()->references($connection, $database);

        self::assertSame([
            'agent version 2 of "helper" (/api/agent_versions/'.self::VERSION.')',
            'conversation /api/conversations/'.self::CONVERSATION,
            'collection "handbook" (/api/admin/collections/'.self::COLLECTION.')',
        ], $references);

        [$versions, $conversations, $collections] = $this->statements;
        self::assertStringContainsString("JSON_UNQUOTE(JSON_EXTRACT(v.configuration, '\$.model')) IN (", $versions['sql']);
        self::assertStringContainsString('SELECT BIN_TO_UUID(pm.id) FROM neuron_provider_model pm WHERE pm.api_configuration_id = :id', $versions['sql']);
        self::assertStringContainsString("JSON_UNQUOTE(JSON_EXTRACT(v.configuration, '\$.connection')) = :idText", $versions['sql']);
        self::assertStringNotContainsString('->>', $versions['sql']);
        self::assertStringNotContainsString('::', $versions['sql']);
        self::assertSame(['id' => $id, 'idText' => $id], $versions['params']);
        self::assertSame(['id' => UuidType::NAME], $versions['types']);
        foreach ([$conversations, $collections] as $statement) {
            self::assertSame(['id' => UuidType::NAME, 'limit' => ParameterType::INTEGER], $statement['types']);
        }
    }

    public function testPostgreSqlKeepsItsJsonOperators(): void
    {
        $connection = new ApiConfiguration();
        $database = $this->recordingConnection(self::postgreSql(), static fn (): array => []);

        self::assertSame([], new ProviderConnectionDeleteGuard()->references($connection, $database));

        $versions = $this->statements[0];
        self::assertStringContainsString("WHERE v.configuration->>'model' IN (", $versions['sql']);
        self::assertStringContainsString('SELECT pm.id::text FROM neuron_provider_model pm', $versions['sql']);
        self::assertStringContainsString("OR v.configuration->>'connection' = :id", $versions['sql']);
        self::assertSame(['id' => $connection->getId()->toRfc4122()], $versions['params']);
    }
}
