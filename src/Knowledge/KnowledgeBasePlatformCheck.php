<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Knowledge;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

/**
 * Boot check of an installed knowledge base: the vector store
 * (`dmstr/neuron-pgvector-store`) works on PostgreSQL with pgvector only, so
 * a default connection on another platform stops the kernel boot with a
 * clear error instead of failing at the first search or ingest.
 *
 * The platform is taken from the connection's driver, which does not
 * connect to the database. Registered by
 * {@see \Dmstr\NeuronAiBundle\DmstrNeuronAiBundle} only with the knowledge
 * base installed and run from its `boot()`.
 */
final class KnowledgeBasePlatformCheck
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @throws \LogicException when the default connection is not PostgreSQL
     */
    public function assertSupported(): void
    {
        $platform = $this->connection->getDriver()->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            return;
        }

        throw new \LogicException(self::message(get_debug_type($platform)));
    }

    /**
     * The boot error for the detected platform $platform.
     */
    public static function message(string $platform): string
    {
        return \sprintf(
            'The knowledge base of dmstr/neuron-ai-bundle needs PostgreSQL with pgvector: the package "%1$s" is installed, but the database platform of the default Doctrine connection is %2$s. Point the default connection to PostgreSQL with the pgvector extension, or remove the package "%1$s" (composer remove %1$s) to run the bundle without the knowledge base.',
            KnowledgeBaseAvailability::STORE_PACKAGE,
            $platform,
        );
    }
}
