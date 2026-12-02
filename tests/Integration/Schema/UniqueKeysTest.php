<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:23:04 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\Schema;

use Dmstr\NeuronAiBundle\Agent\AgentVersionKind;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The unique keys of the bundle as the database enforces them, written
 * for every supported platform (PostgreSQL: partial unique indexes; MySQL:
 * unique indexes on the generated columns of `Version20261201212304`):
 * a published version number and a preview's candidate hash are unique per
 * agent, while one agent may have any number of previews (all with number
 * 0) and two agents may share a number; agent slugs that differ only in
 * case are distinct. The ORM schema tool reports no diff for any `neuron_*`
 * table.
 *
 * Rows go through the entities; the flush that breaks a key fails at the
 * database with {@see UniqueConstraintViolationException}. Fixtures carry
 * the slug prefix {@see self::PREFIX} and are removed before and after
 * each test.
 */
#[Group('database')]
final class UniqueKeysTest extends KernelTestCase
{
    private const string PREFIX = 'test-unique-keys-';

    private const string HASH_A = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';
    private const string HASH_B = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    /** @var list<string> ids of the agents created, for their audit entries */
    private array $agentIds = [];

    protected function setUp(): void
    {
        TestDatabase::migrate(static::bootKernel());
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    public function testDuplicatePublishedVersionNumberOfAnAgentFails(): void
    {
        $agent = $this->agent('published');
        $this->flush($agent, $this->published($agent, 1));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->flush($this->published($agent, 1));
    }

    public function testDuplicatePreviewHashOfAnAgentFails(): void
    {
        $agent = $this->agent('preview');
        $this->flush($agent, $this->preview($agent, self::HASH_A));

        $this->expectException(UniqueConstraintViolationException::class);
        $this->flush($this->preview($agent, self::HASH_A));
    }

    public function testTwoPreviewsOfAnAgentAndPublishedVersionsSucceed(): void
    {
        $agent = $this->agent('mixed');
        $this->flush(
            $agent,
            $this->preview($agent, self::HASH_A),
            $this->preview($agent, self::HASH_B),
            $this->published($agent, 1),
            $this->published($agent, 2),
        );

        self::assertSame(4, $this->versionCount($agent));
    }

    public function testAgentsMayShareNumbersAndHashes(): void
    {
        $first = $this->agent('first');
        $second = $this->agent('second');
        $this->flush(
            $first,
            $second,
            $this->published($first, 1),
            $this->published($second, 1),
            $this->preview($first, self::HASH_A),
            $this->preview($second, self::HASH_A),
        );

        self::assertSame(2, $this->versionCount($first));
        self::assertSame(2, $this->versionCount($second));
    }

    public function testSlugsDifferingOnlyInCaseAreDistinct(): void
    {
        $this->flush($this->agent('case'), $this->agent('CASE'));

        self::assertSame(2, (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM neuron_agent WHERE slug IN (:slugs)',
            ['slugs' => [self::PREFIX.'case', self::PREFIX.'CASE']],
            ['slugs' => ArrayParameterType::STRING],
        ));
    }

    public function testOrmSchemaToolReportsNoDiffForTheBundleTables(): void
    {
        $em = $this->entityManager();

        $statements = (new SchemaTool($em))->getUpdateSchemaSql($em->getMetadataFactory()->getAllMetadata());

        self::assertSame([], array_values(array_filter(
            $statements,
            static fn (string $statement): bool => str_contains($statement, 'neuron_'),
        )));
    }

    private function agent(string $slug): Agent
    {
        $agent = new Agent();
        $agent->setName('Unique keys '.$slug);
        $agent->setSlug(self::PREFIX.$slug);
        $this->agentIds[] = (string) $agent->getId();

        return $agent;
    }

    private function published(Agent $agent, int $number): AgentVersion
    {
        return new AgentVersion($agent, $number, [], 'test-unique-keys');
    }

    private function preview(Agent $agent, string $hash): AgentVersion
    {
        return new AgentVersion($agent, 0, [], 'test-unique-keys', null, AgentVersionKind::PREVIEW, $hash);
    }

    private function flush(object ...$entities): void
    {
        $em = $this->entityManager();
        foreach ($entities as $entity) {
            $em->persist($entity);
        }
        $em->flush();
    }

    private function versionCount(Agent $agent): int
    {
        return (int) $this->connection()->fetchOne(
            'SELECT COUNT(*) FROM neuron_agent_version WHERE agent_id = :agent',
            ['agent' => $agent->getId()],
            ['agent' => 'uuid'],
        );
    }

    private function cleanUp(): void
    {
        // A failed flush closes the entity manager; the connection stays.
        $connection = $this->connection();
        $prefix = ['prefix' => self::PREFIX.'%'];
        $connection->executeStatement('DELETE FROM neuron_agent_version WHERE agent_id IN (SELECT id FROM neuron_agent WHERE slug LIKE :prefix)', $prefix);
        $connection->executeStatement('DELETE FROM neuron_agent WHERE slug LIKE :prefix', $prefix);
        if ([] !== $this->agentIds) {
            $connection->executeStatement(
                'DELETE FROM dmstr_log_entries WHERE object_class = :class AND object_id IN (:ids)',
                ['class' => Agent::class, 'ids' => $this->agentIds],
                ['ids' => ArrayParameterType::STRING],
            );
        }
    }

    private function entityManager(): EntityManagerInterface
    {
        $em = self::getContainer()->get('doctrine.orm.entity_manager');
        self::assertInstanceOf(EntityManagerInterface::class, $em);

        return $em;
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get('doctrine.dbal.default_connection');
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
