<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:47:54 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Integration\Artifact;

use Dmstr\NeuronAiBundle\Artifact\ArtifactLedgerEntry;
use Dmstr\NeuronAiBundle\Artifact\ArtifactPath;
use Dmstr\NeuronAiBundle\Artifact\DoctrineArtifactLedger;
use Dmstr\NeuronAiBundle\Tests\Kernel\TestDatabase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * The upsert of {@see DoctrineArtifactLedger::record()} against the unique
 * key over owner and lower-cased path, on PostgreSQL (`ON CONFLICT` on
 * `(owner_subject, path_lower)`) and MySQL (`ON DUPLICATE KEY UPDATE` on
 * `(owner_subject, path_lower_hash)`, the generated SHA-256 of the path):
 *
 * - two paths of {@see ArtifactPath::MAX_PATH_BYTES} bytes that differ only
 *   in the last byte are two rows (a prefix index would merge them);
 * - the same path written twice is one row, updated: new size, spelling
 *   and updater, the creator kept;
 * - two spellings that differ only in case are one row (the key is the
 *   lower-cased path), with the spelling of the last write;
 * - an accented and a plain spelling are two rows: the key compares bytes,
 *   as PostgreSQL does, not MySQL's default accent-insensitive collation.
 *
 * The ledger runs on the connection of the test kernel. Every test writes
 * under an owner of its own with the prefix {@see self::OWNER_PREFIX};
 * those rows are removed before and after each test.
 */
#[Group('database')]
final class ArtifactLedgerUpsertTest extends KernelTestCase
{
    private const string OWNER_PREFIX = 'test-ledger-upsert-';

    private Connection $connection;

    private DoctrineArtifactLedger $ledger;

    private string $owner;

    protected function setUp(): void
    {
        $kernel = static::bootKernel();
        TestDatabase::migrate($kernel);
        $this->connection = TestDatabase::connection($kernel);
        $this->ledger = new DoctrineArtifactLedger($this->connection);
        $this->owner = self::OWNER_PREFIX.bin2hex(random_bytes(6));
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    public function testLongPathsDifferingOnlyInTheLastByteAreTwoRows(): void
    {
        $first = self::longPath('a');
        $second = self::longPath('b');
        self::assertSame(ArtifactPath::MAX_PATH_BYTES, \strlen($first));
        self::assertSame(substr($first, 0, -1), substr($second, 0, -1));
        self::assertNull(ArtifactPath::invalidReason($first));

        $this->ledger->record($this->owner, $first, 10, self::conversationId());
        $this->ledger->record($this->owner, $second, 20, self::conversationId());

        self::assertSame([$first => 10, $second => 20], $this->sizesByPath());
        self::assertEquals(new ArtifactLedgerEntry($first, 10), $this->ledger->find($this->owner, ArtifactPath::lower($first)));
        self::assertEquals(new ArtifactLedgerEntry($second, 20), $this->ledger->find($this->owner, ArtifactPath::lower($second)));
        self::assertSame(30, $this->ledger->totalSize($this->owner));
    }

    public function testTheSamePathWrittenTwiceIsOneUpdatedRow(): void
    {
        $path = self::longPath('a');
        $creator = self::conversationId();
        $updater = self::conversationId();

        $this->ledger->record($this->owner, $path, 10, $creator);
        $this->ledger->record($this->owner, $path, 25, $updater);

        self::assertSame([$path => 25], $this->sizesByPath());
        self::assertSame([[$creator, $updater]], $this->connection->fetchAllNumeric(
            'SELECT created_by, updated_by FROM neuron_artifact WHERE owner_subject = :owner',
            ['owner' => $this->owner],
        ));
        self::assertEquals(new ArtifactLedgerEntry($path, 25), $this->ledger->find($this->owner, ArtifactPath::lower($path)));
        self::assertSame(25, $this->ledger->totalSize($this->owner));
    }

    public function testSpellingsDifferingOnlyInCaseAreOneRow(): void
    {
        $lower = self::longPath('a');
        $upper = strtoupper($lower);
        self::assertNotSame($lower, $upper);

        $this->ledger->record($this->owner, $lower, 10, self::conversationId());
        $this->ledger->record($this->owner, $upper, 30, self::conversationId());

        // One row with the spelling and size of the last write.
        self::assertSame([$upper => 30], $this->sizesByPath());
        self::assertEquals(new ArtifactLedgerEntry($upper, 30), $this->ledger->find($this->owner, ArtifactPath::lower($upper)));
    }

    public function testAccentedAndPlainSpellingsAreTwoRows(): void
    {
        $this->ledger->record($this->owner, 'notes/café.md', 10, self::conversationId());
        $this->ledger->record($this->owner, 'notes/cafe.md', 20, self::conversationId());

        self::assertSame(['notes/cafe.md' => 20, 'notes/café.md' => 10], $this->sizesByPath());
        self::assertEquals(new ArtifactLedgerEntry('notes/cafe.md', 20), $this->ledger->find($this->owner, 'notes/cafe.md'));
        self::assertEquals(new ArtifactLedgerEntry('notes/café.md', 10), $this->ledger->find($this->owner, 'notes/café.md'));
        self::assertSame(2, $this->ledger->countInFolder($this->owner, 'notes'));
    }

    /**
     * A relative path of exactly {@see ArtifactPath::MAX_PATH_BYTES} bytes:
     * four folders of 200 bytes and a file name ending in $last, every name
     * within {@see ArtifactPath::MAX_NAME_BYTES}.
     */
    private static function longPath(string $last): string
    {
        $folders = str_repeat(str_repeat('d', 200).'/', 4);

        return $folders.str_repeat('f', ArtifactPath::MAX_PATH_BYTES - \strlen($folders) - 1).$last;
    }

    private static function conversationId(): string
    {
        // No conversation with this id exists: the ledger stores a null
        // conversation and keeps the id as creator and updater.
        return Uuid::v4()->toRfc4122();
    }

    /**
     * The rows of the test's owner as path => size, sorted by path in PHP
     * (the collations of the databases order differently).
     *
     * @return array<string, int>
     */
    private function sizesByPath(): array
    {
        $sizes = [];
        foreach ($this->connection->fetchAllAssociative(
            'SELECT path, size_bytes FROM neuron_artifact WHERE owner_subject = :owner',
            ['owner' => $this->owner],
        ) as $row) {
            $sizes[(string) $row['path']] = (int) $row['size_bytes'];
        }
        ksort($sizes, \SORT_STRING);

        return $sizes;
    }

    private function cleanUp(): void
    {
        $this->connection->executeStatement(
            'DELETE FROM neuron_artifact WHERE owner_subject LIKE :prefix',
            ['prefix' => self::OWNER_PREFIX.'%'],
        );
    }
}
