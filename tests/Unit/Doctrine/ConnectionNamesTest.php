<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Doctrine;

use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\ApiConfiguration\Entity\ApiConfiguration;
use Dmstr\ApiPlatformUtils\Service\UuidResolver;
use Dmstr\NeuronAiBundle\Doctrine\ConnectionNames;
use Dmstr\NeuronAiBundle\Mcp\McpConnectionResolver;
use Dmstr\NeuronAiBundle\Provider\Connection\ProviderConnectionReferenceException;
use Dmstr\NeuronAiBundle\Provider\Connection\ProviderConnectionResolver;
use Dmstr\NeuronAiBundle\Testing\ProviderConnectionFixtures;
use Dmstr\NeuronAiBundle\Tests\Support\MySqlDefaultCollation;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Kernel-free: connection names resolve exactly, as on PostgreSQL, when
 * the repository answers like MySQL's default collation and also returns
 * names differing in case, accents or trailing spaces
 * (`dmstr_api_configuration` keeps that collation).
 */
final class ConnectionNamesTest extends TestCase
{
    /** @var list<ApiConfiguration> */
    private array $stored = [];

    public function testKeepsOnlyExactNamesInOrder(): void
    {
        $first = ProviderConnectionFixtures::ollama('main');
        $second = ProviderConnectionFixtures::anthropic('main');

        self::assertSame(
            [$first, $second],
            ConnectionNames::exactly([ProviderConnectionFixtures::ollama('Main'), $first, ProviderConnectionFixtures::ollama('main '), ProviderConnectionFixtures::ollama('maín'), $second], 'main'),
        );
        self::assertSame([], ConnectionNames::exactly([], 'main'));
    }

    public function testProviderNameResolvesToTheExactMatchAmongCollationMatches(): void
    {
        $main = ProviderConnectionFixtures::ollama('main');
        $this->stored = [ProviderConnectionFixtures::ollama('Main'), ProviderConnectionFixtures::ollama('MAIN'), $main];

        self::assertSame($main, $this->providerResolver()->resolveChat('main'));
    }

    public function testProviderNameEqualOnlyUnderTheCollationIsUnknown(): void
    {
        $this->stored = [ProviderConnectionFixtures::ollama('Main')];

        try {
            $this->providerResolver()->resolveChat('main');
            self::fail('A name differing in case resolved.');
        } catch (ProviderConnectionReferenceException $e) {
            self::assertSame(ProviderConnectionReferenceException::UNKNOWN, $e->reason);
        }
    }

    public function testMcpNameResolvesToTheExactMatchAmongCollationMatches(): void
    {
        $docs = self::mcp('docs');
        $this->stored = [self::mcp('Docs'), self::mcp('DOCS'), self::mcp('döcs'), $docs];

        self::assertSame($docs, $this->mcpResolver()->resolve('docs'));
    }

    public function testMcpNameEqualOnlyUnderTheCollationIsUnknown(): void
    {
        $this->stored = [self::mcp('Docs')];

        $this->expectException(UnprocessableEntityHttpException::class);
        $this->expectExceptionMessage('Unknown MCP connection "docs"');

        $this->mcpResolver()->resolve('docs');
    }

    private function providerResolver(): ProviderConnectionResolver
    {
        return new ProviderConnectionResolver($this->entityManager(), $this->createStub(IriConverterInterface::class), $this->createStub(UuidResolver::class));
    }

    private function mcpResolver(): McpConnectionResolver
    {
        return new McpConnectionResolver($this->entityManager(), $this->createStub(IriConverterInterface::class), $this->createStub(UuidResolver::class));
    }

    private function entityManager(): EntityManagerInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $criteria, ?array $orderBy = null, ?int $limit = null): array => \array_slice(array_values(array_filter(
            $this->stored,
            static fn (ApiConfiguration $c): bool => \in_array($c->getType(), (array) $criteria['type'], true) && MySqlDefaultCollation::equal($c->getName(), $criteria['name']),
        )), 0, $limit));

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return $entityManager;
    }

    private static function mcp(string $name): ApiConfiguration
    {
        return (new ApiConfiguration())
            ->setName($name)
            ->setConfigJson(['type' => 'mcp', 'endpoint_type' => 'rest', 'url' => 'https://example.org']);
    }
}
