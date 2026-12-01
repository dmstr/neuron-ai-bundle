<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:20:15 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use ApiPlatform\Metadata\Exception\InvalidArgumentException;
use ApiPlatform\Metadata\IriConverterInterface;
use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Feedback;
use Dmstr\NeuronAiBundle\Filter\UuidAwareSearchFilter;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Types\Type;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Mapping\UnderscoreNamingStrategy;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Query\Parameter;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/**
 * The parameters {@see UuidAwareSearchFilter} binds per platform: values of
 * UUID relations (also nested) and UUID fields through the `uuid` type,
 * whether they came as a plain UUID or as an IRI; string fields and values
 * that are no UUID as the stock filter binds them. No database is
 * involved: the entity manager reads the bundle's attribute mapping and
 * never connects.
 */
final class UuidAwareSearchFilterPlatformTest extends TestCase
{
    private const string ID = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6d';

    private const string OTHER = '0198a3c4-5e6f-7a8b-9c0d-1e2f3a4b5c6e';

    private const string IRI = '/api/agent_versions/'.self::ID;

    public static function setUpBeforeClass(): void
    {
        if (!Type::hasType(UuidType::NAME)) {
            Type::addType(UuidType::NAME, UuidType::class);
        }
    }

    public function testAPlainUuidOfARelationIsBoundAsUuidOnMySql(): void
    {
        $parameter = self::only($this->apply('mysql', Conversation::class, ['agentVersion' => self::ID]));

        self::assertEquals(Uuid::fromString(self::ID), $parameter->getValue());
        self::assertSame(UuidType::NAME, $parameter->getType());
    }

    public function testAPlainUuidOfARelationIsBoundAsUuidOnPostgreSql(): void
    {
        $parameter = self::only($this->apply('postgresql', Conversation::class, ['agentVersion' => strtoupper(self::ID)]));

        self::assertEquals(Uuid::fromString(self::ID), $parameter->getValue());
        self::assertSame(UuidType::NAME, $parameter->getType());
    }

    public function testAnIriOfARelationIsBoundAsUuid(): void
    {
        $parameter = self::only($this->apply('mysql', Conversation::class, ['agentVersion' => self::IRI]));

        self::assertEquals(Uuid::fromString(self::ID), $parameter->getValue());
        self::assertSame(UuidType::NAME, $parameter->getType());
    }

    public function testSeveralValuesAreBoundAsAListOfThePlatform(): void
    {
        $mySql = self::only($this->apply('mysql', Conversation::class, ['agentVersion' => [self::ID, self::IRI, self::OTHER]]));
        self::assertSame([Uuid::fromString(self::ID)->toBinary(), Uuid::fromString(self::ID)->toBinary(), Uuid::fromString(self::OTHER)->toBinary()], $mySql->getValue());
        self::assertSame(SqlPlatform::UUID_LIST, $mySql->getType());

        $postgreSql = self::only($this->apply('postgresql', Conversation::class, ['agentVersion' => [self::ID, self::OTHER]]));
        self::assertSame([self::ID, self::OTHER], $postgreSql->getValue());
        self::assertSame(SqlPlatform::UUID_LIST, $postgreSql->getType());
    }

    public function testANestedRelationIsBoundAsUuid(): void
    {
        $queryBuilder = $this->apply('mysql', Feedback::class, ['conversation.agentVersion.agent' => self::ID]);
        $parameter = self::only($queryBuilder);

        self::assertStringStartsWith('agent_p', $parameter->getName());
        self::assertEquals(Uuid::fromString(self::ID), $parameter->getValue());
        self::assertSame(UuidType::NAME, $parameter->getType());
    }

    public function testAStringFieldHoldingAUuidStaysAString(): void
    {
        $parameter = self::only($this->apply('mysql', Conversation::class, ['ownerSubject' => self::ID]));

        self::assertSame(self::ID, $parameter->getValue());
        self::assertSame(ParameterType::STRING, $parameter->getType());
    }

    public function testAValueThatIsNoUuidStaysAsTheStockFilterBindsIt(): void
    {
        $parameter = self::only($this->apply('mysql', Conversation::class, ['agentVersion' => '0198a3c4']));

        self::assertSame('0198a3c4', $parameter->getValue());
        self::assertSame(ParameterType::STRING, $parameter->getType());
    }

    public function testParametersOfOtherFiltersStayUntouched(): void
    {
        $queryBuilder = $this->queryBuilder('mysql', Conversation::class);
        $queryBuilder->andWhere('o.agentVersion = :earlier')->setParameter('earlier', self::ID);

        $this->filter($queryBuilder)->apply($queryBuilder, new QueryNameGenerator(), Conversation::class, null, ['filters' => ['ownerSubject' => 'someone']]);

        $earlier = $queryBuilder->getParameter('earlier');
        self::assertInstanceOf(Parameter::class, $earlier);
        self::assertSame(self::ID, $earlier->getValue());
        self::assertFalse($earlier->typeWasSpecified());
    }

    /**
     * @param array<string, mixed> $filters
     */
    private function apply(string $platform, string $resourceClass, array $filters): QueryBuilder
    {
        $queryBuilder = $this->queryBuilder($platform, $resourceClass);
        $this->filter($queryBuilder)->apply($queryBuilder, new QueryNameGenerator(), $resourceClass, null, ['filters' => $filters]);

        return $queryBuilder;
    }

    private function filter(QueryBuilder $queryBuilder): UuidAwareSearchFilter
    {
        $registry = $this->createStub(ManagerRegistry::class);
        $registry->method('getManagerForClass')->willReturn($queryBuilder->getEntityManager());

        $iriConverter = $this->createStub(IriConverterInterface::class);
        $iriConverter->method('getResourceFromIri')->willReturnCallback(static function (string $iri): object {
            if (!str_starts_with($iri, '/api/')) {
                throw new InvalidArgumentException(\sprintf('No route matches "%s".', $iri));
            }
            $item = new \stdClass();
            $item->id = Uuid::fromString(substr($iri, (int) strrpos($iri, '/') + 1));

            return $item;
        });

        return new UuidAwareSearchFilter($registry, $iriConverter, properties: [
            'ownerSubject' => 'exact',
            'agentVersion' => 'exact',
            'conversation.agentVersion.agent' => 'exact',
        ]);
    }

    private function queryBuilder(string $platform, string $resourceClass): QueryBuilder
    {
        $config = ORMSetup::createAttributeMetadataConfig([
            \dirname(__DIR__, 3).'/src/Entity',
            \dirname(__DIR__, 3).'/vendor/dmstr/api-configuration-bundle/src/Entity',
        ], true);
        $config->enableNativeLazyObjects(true);
        $config->setNamingStrategy(new UnderscoreNamingStrategy(\CASE_LOWER, true));
        $connection = DriverManager::getConnection('mysql' === $platform
            ? ['driver' => 'pdo_mysql', 'serverVersion' => '8.4.11']
            : ['driver' => 'pdo_pgsql', 'serverVersion' => '16']);

        return new EntityManager($connection, $config)->createQueryBuilder()->select('o')->from($resourceClass, 'o');
    }

    private static function only(QueryBuilder $queryBuilder): Parameter
    {
        self::assertCount(1, $queryBuilder->getParameters());
        $parameter = $queryBuilder->getParameters()->first();
        self::assertInstanceOf(Parameter::class, $parameter);

        return $parameter;
    }
}
