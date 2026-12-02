<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:23:04 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Migrations;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * MySQL only: the keys PostgreSQL enforces since Version20261013210000 and
 * Version20261016090000, case-sensitive unique keys on text and exact
 * owner subjects. On PostgreSQL this migration does nothing.
 *
 * - `neuron_agent_version`: STORED generated columns
 *   `published_version_number` (the version number of a published version,
 *   else NULL) and `preview_candidate_hash` (the candidate hash of a
 *   preview, else NULL) with the unique indexes
 *   `uniq_neuron_agent_version_agent_number (agent_id,
 *   published_version_number)` and `uniq_neuron_agent_version_agent_hash
 *   (agent_id, preview_candidate_hash)`: the partial unique indexes of
 *   PostgreSQL, since MySQL unique indexes admit any number of NULLs.
 * - `neuron_artifact`: STORED generated column `path_lower_hash`, the binary
 *   sha256 of `path_lower`, and the unique index
 *   `uniq_neuron_artifact_owner_path_lower (owner_subject,
 *   path_lower_hash)`; `(owner_subject, path_lower)` itself exceeds the
 *   3072 bytes of an InnoDB key in utf8mb4.
 * - The text columns of the unique keys (`neuron_agent.slug`,
 *   `neuron_collection.name`, `neuron_eval_question.key`,
 *   `neuron_provider_model.name`, `neuron_mcp_tool.name`,
 *   `neuron_artifact.owner_subject` and `path_lower`) and the user
 *   identifiers that decide ownership by equality
 *   (`neuron_conversation.owner_subject`,
 *   `neuron_conversation_replay.owner_subject`,
 *   `neuron_eval_run.owner_subject`, `neuron_feedback.subject`) get the
 *   collation `utf8mb4_0900_bin`: byte-wise and NO PAD, equal exactly when
 *   PostgreSQL finds them equal. With the default collation `Alice` and
 *   `alice`, `müller` and `muller`, `bob ` and `bob` would be one owner.
 *
 * SQL rather than the schema API: the generated columns have no schema API
 * in DBAL 3, and the collations are changed before the generated columns
 * refer to `path_lower`. The collation statements restate each column as
 * introspected, with only the collation changed. The ORM side is
 * `Doctrine\MySqlSchemaListener`, which adds the same columns and indexes
 * to the generated schema.
 *
 * up() fails when MySQL already holds rows that break the new keys (two
 * published versions of an agent with one number, two previews of an agent
 * with one hash); these rows break the keys on PostgreSQL as well.
 */
final class Version20261201212304 extends AbstractMigration
{
    private const string COLLATION = 'utf8mb4_0900_bin';

    /** @var array<string, list<string>> */
    private const array COLUMNS = [
        'neuron_agent' => ['slug'],
        'neuron_artifact' => ['owner_subject', 'path_lower'],
        'neuron_collection' => ['name'],
        'neuron_conversation' => ['owner_subject'],
        'neuron_conversation_replay' => ['owner_subject'],
        'neuron_eval_question' => ['key'],
        'neuron_eval_run' => ['owner_subject'],
        'neuron_feedback' => ['subject'],
        'neuron_mcp_tool' => ['name'],
        'neuron_provider_model' => ['name'],
    ];

    public function getDescription(): string
    {
        return 'MySQL: generated key columns of neuron_agent_version and neuron_artifact, binary collation of unique text keys and owner subjects (dmstr/neuron-ai-bundle)';
    }

    public function up(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            return;
        }
        $this->abortIf(!$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');
        \assert($platform instanceof AbstractMySQLPlatform);

        $this->collate($schema, $platform, static fn (): string => self::COLLATION);

        $this->addSql('ALTER TABLE neuron_artifact ADD path_lower_hash BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(path_lower, 256))) STORED NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_neuron_artifact_owner_path_lower ON neuron_artifact (owner_subject, path_lower_hash)');

        $this->addSql("ALTER TABLE neuron_agent_version ADD published_version_number INT GENERATED ALWAYS AS (CASE WHEN kind = 'published' THEN version_number END) STORED, ADD preview_candidate_hash VARCHAR(64) COLLATE utf8mb4_0900_bin GENERATED ALWAYS AS (CASE WHEN kind = 'preview' THEN candidate_hash END) STORED");
        $this->addSql('CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version (agent_id, published_version_number)');
        $this->addSql('CREATE UNIQUE INDEX uniq_neuron_agent_version_agent_hash ON neuron_agent_version (agent_id, preview_candidate_hash)');
    }

    public function down(Schema $schema): void
    {
        $platform = $this->connection->getDatabasePlatform();
        if ($platform instanceof PostgreSQLPlatform) {
            return;
        }
        $this->abortIf(!$platform instanceof AbstractMySQLPlatform, 'Unsupported database platform '.$platform::class.'.');
        \assert($platform instanceof AbstractMySQLPlatform);

        $this->addSql('DROP INDEX uniq_neuron_agent_version_agent_hash ON neuron_agent_version');
        $this->addSql('DROP INDEX uniq_neuron_agent_version_agent_number ON neuron_agent_version');
        $this->addSql('ALTER TABLE neuron_agent_version DROP preview_candidate_hash, DROP published_version_number');

        $this->addSql('DROP INDEX uniq_neuron_artifact_owner_path_lower ON neuron_artifact');
        $this->addSql('ALTER TABLE neuron_artifact DROP path_lower_hash');

        // Back to the table's collation.
        $this->collate($schema, $platform, static function (string $tableName) use ($schema): ?string {
            $table = $schema->getTable($tableName);
            $collation = $table->hasOption('collation') ? $table->getOption('collation') : null;

            return \is_string($collation) ? $collation : null;
        });
    }

    public function isTransactional(): bool
    {
        // DDL commits implicitly on MySQL.
        return !$this->connection->getDatabasePlatform() instanceof AbstractMySQLPlatform;
    }

    /**
     * One ALTER TABLE per table that restates the columns as they are, with
     * the collation $collation($table) (none: the charset's default).
     *
     * @param \Closure(string): ?string $collation
     */
    private function collate(Schema $schema, AbstractMySQLPlatform $platform, \Closure $collation): void
    {
        foreach (self::COLUMNS as $tableName => $columnNames) {
            $table = $schema->getTable($tableName);
            $target = $collation($tableName);
            $modifications = [];
            foreach ($columnNames as $columnName) {
                $column = $table->getColumn($columnName);
                $options = $column->toArray();
                unset($options['collation']);
                if (null !== $target) {
                    $options['collation'] = $target;
                }
                $modifications[] = 'MODIFY '.$platform->getColumnDeclarationSQL($column->getQuotedName($platform), $options);
            }
            $this->addSql('ALTER TABLE '.$tableName.' '.implode(', ', $modifications));
        }
    }
}
