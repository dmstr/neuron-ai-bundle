<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Mcp;

use Dmstr\ApiConfiguration\Entity\ApiConfiguration;
use Dmstr\NeuronAiBundle\Tests\Support\MySqlDefaultCollation;
use Dmstr\NeuronAiBundle\Validator\McpConnectionNameUnique;
use Dmstr\NeuronAiBundle\Validator\McpConnectionNameUniqueValidator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * Kernel-free: the name uniqueness of mcp connections compares names
 * exactly, as PostgreSQL does, also when the repository answers like
 * MySQL's default collation (`dmstr_api_configuration` keeps it), which
 * returns names differing in case, accents or trailing spaces.
 *
 * @extends ConstraintValidatorTestCase<McpConnectionNameUniqueValidator>
 */
final class McpConnectionNameCollationTest extends ConstraintValidatorTestCase
{
    /** @var list<ApiConfiguration> */
    private array $stored = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setPropertyPath('');
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        $repository = $this->createStub(EntityRepository::class);
        $repository->method('findBy')->willReturnCallback(fn (array $criteria): array => array_values(array_filter(
            $this->stored,
            static fn (ApiConfiguration $c): bool => $c->getType() === $criteria['type'] && MySqlDefaultCollation::equal($c->getName(), $criteria['name']),
        )));

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new McpConnectionNameUniqueValidator($entityManager);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesDifferentOnPostgreSql(): iterable
    {
        yield 'case' => ['Docs'];
        yield 'accent' => ['döcs'];
        yield 'trailing space' => ['docs '];
    }

    #[DataProvider('namesDifferentOnPostgreSql')]
    public function testNameEqualOnlyUnderTheCollationIsValid(string $name): void
    {
        $this->stored = [self::connection('docs')];

        $this->validator->validate(self::connection($name), new McpConnectionNameUnique());

        $this->assertNoViolation();
    }

    public function testExactNameAmongCollationMatchesIsReported(): void
    {
        $this->stored = [self::connection('DOCS'), self::connection('docs')];

        $this->validator->validate(self::connection('docs'), new McpConnectionNameUnique());

        $this->buildViolation('An MCP connection named {{ name }} already exists.')
            ->setParameter('{{ name }}', '"docs"')
            ->setCode(McpConnectionNameUnique::NOT_UNIQUE_ERROR)
            ->setInvalidValue('docs')
            ->atPath('name')
            ->assertRaised();
    }

    private static function connection(string $name): ApiConfiguration
    {
        return (new ApiConfiguration())
            ->setName($name)
            ->setConfigJson(['type' => 'mcp', 'endpoint_type' => 'rest', 'url' => 'https://example.org']);
    }
}
