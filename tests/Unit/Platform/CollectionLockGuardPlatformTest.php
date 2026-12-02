<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Platform;

use Dmstr\NeuronAiBundle\Entity\Collection;
use Dmstr\NeuronAiBundle\Knowledge\CollectionLockGuard;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Doctrine\Types\UuidType;

/**
 * {@see CollectionLockGuard} binds the collection id with the `uuid` type,
 * which converts it per platform (native UUID on PostgreSQL, BINARY(16) on
 * MySQL), instead of as RFC 4122 text, which matches no row on MySQL.
 */
final class CollectionLockGuardPlatformTest extends TestCase
{
    use RecordsSql;

    /**
     * @return iterable<string, array{AbstractPlatform}>
     */
    public static function platforms(): iterable
    {
        yield 'PostgreSQL' => [self::postgreSql()];
        yield 'MySQL' => [self::mySql()];
    }

    #[DataProvider('platforms')]
    public function testBindsTheCollectionIdAsUuid(AbstractPlatform $platform): void
    {
        $collection = (new Collection())->setName('handbook')->setEmbeddingModel('nomic-embed-text');
        $guard = new CollectionLockGuard($this->recordingConnection(
            $platform,
            static fn (): ?string => '2026-12-01 12:00:00',
        ));

        self::assertFalse($guard->isWritable($collection));

        self::assertCount(1, $this->statements);
        self::assertSame('SELECT locked_at FROM neuron_collection WHERE id = :id', $this->statements[0]['sql']);
        self::assertTrue($collection->getId()->equals($this->statements[0]['params']['id']));
        self::assertSame(['id' => UuidType::NAME], $this->statements[0]['types']);
    }

    public function testCollectionWithoutRowIsWritable(): void
    {
        $collection = (new Collection())->setName('new')->setEmbeddingModel('nomic-embed-text');

        self::assertTrue((new CollectionLockGuard($this->recordingConnection(self::mySql())))->isWritable($collection));
    }
}
