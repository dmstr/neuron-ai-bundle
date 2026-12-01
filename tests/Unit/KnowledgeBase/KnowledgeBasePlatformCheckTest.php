<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBasePlatformCheck;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The boot check of an installed knowledge base: PostgreSQL passes, every
 * other platform stops the boot with an error that names the package, the
 * detected platform and what to do. Nothing connects: the platform comes
 * from the driver.
 */
final class KnowledgeBasePlatformCheckTest extends TestCase
{
    /**
     * @return iterable<string, array{0: string}>
     */
    public static function postgreSql(): iterable
    {
        yield 'pdo_pgsql' => ['pdo_pgsql'];
        yield 'pgsql' => ['pgsql'];
    }

    #[DataProvider('postgreSql')]
    public function testPostgreSqlPasses(string $driver): void
    {
        $check = new KnowledgeBasePlatformCheck(DriverManager::getConnection(['driver' => $driver, 'host' => '127.0.0.1', 'dbname' => 'app']));

        $check->assertSupported();

        $this->addToAssertionCount(1);
    }

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function otherPlatforms(): iterable
    {
        yield 'mysql' => ['pdo_mysql', 'MySQLPlatform'];
        yield 'mysqli' => ['mysqli', 'MySQLPlatform'];
        yield 'sqlite' => ['pdo_sqlite', 'SqlitePlatform'];
    }

    #[DataProvider('otherPlatforms')]
    public function testOtherPlatformsStopTheBoot(string $driver, string $platform): void
    {
        $check = new KnowledgeBasePlatformCheck(DriverManager::getConnection(['driver' => $driver, 'host' => '127.0.0.1', 'dbname' => 'app']));

        try {
            $check->assertSupported();
            self::fail('Expected the boot error.');
        } catch (\LogicException $e) {
            self::assertStringContainsString('needs PostgreSQL with pgvector', $e->getMessage());
            self::assertStringContainsString('the package "dmstr/neuron-pgvector-store" is installed', $e->getMessage());
            self::assertStringContainsString($platform, $e->getMessage());
            self::assertStringContainsString('composer remove dmstr/neuron-pgvector-store', $e->getMessage());
        }
    }

    public function testMessage(): void
    {
        self::assertSame(
            'The knowledge base of dmstr/neuron-ai-bundle needs PostgreSQL with pgvector: the package "dmstr/neuron-pgvector-store" is installed, but the database platform of the default Doctrine connection is Doctrine\DBAL\Platforms\MySQLPlatform. Point the default connection to PostgreSQL with the pgvector extension, or remove the package "dmstr/neuron-pgvector-store" (composer remove dmstr/neuron-pgvector-store) to run the bundle without the knowledge base.',
            KnowledgeBasePlatformCheck::message('Doctrine\DBAL\Platforms\MySQLPlatform'),
        );
    }
}
