<?php

// file generated with AI assistance: Claude Code - 2026-10-13 23:10:57 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Types\Types;
use Doctrine\Migrations\AbstractMigration;

/**
 * Preview versions: `neuron_agent_version.kind` (`published` or `preview`,
 * every existing row is published through the default) and
 * `candidate_hash` (sha256 hex of a preview's configuration, null for
 * published versions).
 *
 * The plain unique index on `(agent_id, version_number)` becomes partial
 * (published versions only, all previews have number 0), and a second
 * partial unique index makes `(agent_id, candidate_hash)` unique among the
 * previews. The predicates are written as PostgreSQL renders them
 * (pg_get_expr), which is the `where` option of the ORM mapping, so the
 * schema tool sees no diff.
 *
 * down() fails while previews exist (the plain unique index would collide
 * on number 0 when an agent has two previews); delete them first.
 */
final class Version20261013210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add neuron_agent_version.kind and candidate_hash, partial unique indexes per kind (preview versions of dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof PostgreSQLPlatform) {
            // SQL on PostgreSQL: the partial unique indexes need their
            // predicates and the new column kind, and addSql statements would
            // run before the SQL of the schema diff.
            $this->addSql("ALTER TABLE neuron_agent_version ADD kind VARCHAR(16) DEFAULT 'published' NOT NULL");
            $this->addSql('ALTER TABLE neuron_agent_version ADD candidate_hash VARCHAR(64) DEFAULT NULL');
            $this->addSql('DROP INDEX uniq_neuron_agent_version_agent_number');
            $this->addSql("CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version (agent_id, version_number) WHERE ((kind)::text = 'published'::text)");
            $this->addSql("CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_hash ON neuron_agent_version (agent_id, candidate_hash) WHERE ((kind)::text = 'preview'::text)");

            return;
        }

        $this->abortIf(!$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');

        // Schema API on MySQL. The plain unique index goes, because previews
        // all have number 0; MySQL has no partial index for the PostgreSQL
        // ones, unique (agent_id, version_number) WHERE kind = 'published'
        // and unique (agent_id, candidate_hash) WHERE kind = 'preview'.
        $version = $schema->getTable('neuron_agent_version');
        $version->addColumn('kind', Types::STRING, ['length' => 16, 'default' => 'published']);
        $version->addColumn('candidate_hash', Types::STRING, ['length' => 64, 'notnull' => false]);
        $version->dropIndex('uniq_neuron_agent_version_agent_number');
        // TODO: MySQL equivalent of uniq_neuron_agent_version_agent_number (added by a later migration with the MySQL mapping work)
        // TODO: MySQL equivalent of uniq_neuron_agent_version_agent_hash (added by a later migration with the MySQL mapping work)
    }

    public function down(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();

        if ($platform instanceof PostgreSQLPlatform) {
            // SQL on PostgreSQL: the index keeps its name and loses only its
            // predicate.
            $this->addSql('DROP INDEX uniq_neuron_agent_version_agent_hash');
            $this->addSql('DROP INDEX uniq_neuron_agent_version_agent_number');
            $this->addSql('CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version (agent_id, version_number)');
            $this->addSql('ALTER TABLE neuron_agent_version DROP candidate_hash');
            $this->addSql('ALTER TABLE neuron_agent_version DROP kind');

            return;
        }

        $this->abortIf(!$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');

        $version = $schema->getTable('neuron_agent_version');
        $version->addUniqueIndex(['agent_id', 'version_number'], 'uniq_neuron_agent_version_agent_number');
        $version->dropColumn('candidate_hash');
        $version->dropColumn('kind');
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }
}
