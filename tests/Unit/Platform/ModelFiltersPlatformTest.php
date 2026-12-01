<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:21:51 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use Dmstr\NeuronAiBundle\Entity\Refs\ProviderModel;
use Dmstr\NeuronAiBundle\Filter\CapabilityFilter;
use Dmstr\NeuronAiBundle\Filter\ModelSearchFilter;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The pre-queries of the model catalogue filters per platform and the id
 * restriction they add: ids come back as text (PostgreSQL) or 16 bytes
 * (MySQL) and are bound in the form of the platform.
 */
final class ModelFiltersPlatformTest extends TestCase
{
    use RecordsSql;

    private const string ID = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    public function testSearchOnPostgreSqlUsesIlikeAndUuidText(): void
    {
        $queryBuilder = $this->filter(new ModelSearchFilter(), ModelSearchFilter::PARAMETER, '0198A3C4', $this->recordingConnection(self::postgreSql(), static fn (): array => [self::ID]));

        self::assertSame("SELECT id FROM neuron_provider_model WHERE name ILIKE :name OR REPLACE(id::text, '-', '') LIKE :prefix", $this->statements[0]['sql']);
        self::assertSame(['name' => '%0198A3C4%', 'prefix' => '0198a3c4%'], $this->statements[0]['params']);
        self::assertRestriction($queryBuilder, [self::ID]);
    }

    public function testSearchOnMySqlUsesLowerLikeAndHex(): void
    {
        $binary = Uuid::fromString(self::ID)->toBinary();
        $queryBuilder = $this->filter(new ModelSearchFilter(), ModelSearchFilter::PARAMETER, '0198a3c4-5e6f', $this->recordingConnection(self::mySql(), static fn (): array => [$binary]));

        self::assertSame('SELECT id FROM neuron_provider_model WHERE LOWER(name) LIKE LOWER(:name) OR LOWER(HEX(id)) LIKE :prefix', $this->statements[0]['sql']);
        self::assertSame(['name' => '%0198a3c4-5e6f%', 'prefix' => '0198a3c45e6f%'], $this->statements[0]['params']);
        self::assertRestriction($queryBuilder, [$binary]);
    }

    public function testSearchOnMySqlForANameOnly(): void
    {
        $queryBuilder = $this->filter(new ModelSearchFilter(), ModelSearchFilter::PARAMETER, 'Llama_3', $this->recordingConnection(self::mySql(), static fn (): array => []));

        self::assertSame('SELECT id FROM neuron_provider_model WHERE LOWER(name) LIKE LOWER(:name)', $this->statements[0]['sql']);
        self::assertSame(['name' => '%Llama\_3%'], $this->statements[0]['params']);
        self::assertSame(['1 = 0'], array_map('strval', $queryBuilder->getDQLPart('where')?->getParts() ?? []));
    }

    public function testCapabilityOnPostgreSqlUsesJsonbContainment(): void
    {
        $queryBuilder = $this->filter(new CapabilityFilter(), CapabilityFilter::PARAMETER, ['vision', 'tools'], $this->recordingConnection(self::postgreSql(), static fn (): array => [self::ID]));

        self::assertSame('SELECT id FROM neuron_provider_model WHERE capabilities @> CAST(:caps AS jsonb)', $this->statements[0]['sql']);
        self::assertSame(['caps' => '["tools","vision"]'], $this->statements[0]['params']);
        self::assertRestriction($queryBuilder, [self::ID]);
    }

    public function testCapabilityOnMySqlUsesJsonContains(): void
    {
        $binary = Uuid::fromString(self::ID)->toBinary();
        $queryBuilder = $this->filter(new CapabilityFilter(), CapabilityFilter::PARAMETER, 'tools', $this->recordingConnection(self::mySql(), static fn (): array => [$binary]));

        self::assertSame('SELECT id FROM neuron_provider_model WHERE JSON_CONTAINS(capabilities, CAST(:caps AS JSON))', $this->statements[0]['sql']);
        self::assertSame(['caps' => '["tools"]'], $this->statements[0]['params']);
        self::assertRestriction($queryBuilder, [$binary]);
    }

    /**
     * @param list<string> $values
     */
    private static function assertRestriction(QueryBuilder $queryBuilder, array $values): void
    {
        $parameter = $queryBuilder->getParameters()->first();
        self::assertInstanceOf(Parameter::class, $parameter);
        self::assertSame($values, $parameter->getValue());
        self::assertSame(ArrayParameterType::STRING, $parameter->getType());
        self::assertStringContainsString('m.id IN (:'.$parameter->getName().')', (string) $queryBuilder->getDQLPart('where'));
    }

    private function filter(AbstractFilter $filter, string $property, mixed $value, Connection $connection): QueryBuilder
    {
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConnection')->willReturn($connection);
        $queryBuilder = new QueryBuilder($entityManager)->select('m')->from(ProviderModel::class, 'm');

        new \ReflectionMethod($filter, 'filterProperty')->invoke($filter, $property, $value, $queryBuilder, new QueryNameGenerator(), ProviderModel::class);

        return $queryBuilder;
    }
}
