<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\ProviderConnection;

use Dmstr\ApiConfiguration\Entity\ApiConfiguration;
use Dmstr\NeuronAiBundle\Testing\ProviderConnectionFixtures;
use Dmstr\NeuronAiBundle\Tests\Support\MySqlDefaultCollation;
use Dmstr\NeuronAiBundle\Validator\ProviderConnectionNameUnique;
use Dmstr\NeuronAiBundle\Validator\ProviderConnectionNameUniqueValidator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * Kernel-free: the name uniqueness of provider connections compares names
 * exactly, as PostgreSQL does, also when the repository answers like
 * MySQL's default collation (`dmstr_api_configuration` keeps it), which
 * returns names differing in case, accents or trailing spaces.
 *
 * @extends ConstraintValidatorTestCase<ProviderConnectionNameUniqueValidator>
 */
final class ProviderConnectionNameCollationTest extends ConstraintValidatorTestCase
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
            static fn (ApiConfiguration $c): bool => \in_array($c->getType(), (array) $criteria['type'], true) && MySqlDefaultCollation::equal($c->getName(), $criteria['name']),
        )));

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($repository);

        return new ProviderConnectionNameUniqueValidator($entityManager);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function namesDifferentOnPostgreSql(): iterable
    {
        yield 'case' => ['Main'];
        yield 'accent' => ['maín'];
        yield 'trailing space' => ['main '];
    }

    #[DataProvider('namesDifferentOnPostgreSql')]
    public function testNameEqualOnlyUnderTheCollationIsValid(string $name): void
    {
        $this->stored = [ProviderConnectionFixtures::anthropic('main')];

        $this->validator->validate(ProviderConnectionFixtures::ollama($name), new ProviderConnectionNameUnique());

        $this->assertNoViolation();
    }

    public function testExactNameAmongCollationMatchesIsReported(): void
    {
        $this->stored = [ProviderConnectionFixtures::anthropic('Main'), ProviderConnectionFixtures::anthropic('main')];

        $this->validator->validate(ProviderConnectionFixtures::ollama('main'), new ProviderConnectionNameUnique());

        $this->buildViolation('A provider connection named {{ name }} already exists.')
            ->setParameter('{{ name }}', '"main"')
            ->setCode(ProviderConnectionNameUnique::NOT_UNIQUE_ERROR)
            ->setInvalidValue('main')
            ->atPath('name')
            ->assertRaised();
    }
}
