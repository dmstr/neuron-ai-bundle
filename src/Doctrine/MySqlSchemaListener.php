<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:23:04 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Doctrine;

use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Tools\Event\GenerateSchemaEventArgs;

/**
 * Makes the schema the ORM generates from the mapping (`postGenerateSchema`)
 * on MySQL equal to the schema the migrations create there
 * (`Version20261201212304`), so the schema tool reports no diff. On every
 * other platform it changes nothing.
 *
 * PostgreSQL enforces three keys that MySQL cannot express as declared in
 * the mapping; on MySQL they are built on STORED generated columns, which
 * the database maintains and the ORM never writes (they are not mapped as
 * fields, they exist only in the generated schema):
 *
 * - `uniq_neuron_agent_version_agent_number`, partial on PostgreSQL
 *   (published versions only, every preview has number 0): on MySQL unique
 *   `(agent_id, published_version_number)`, the version number of a
 *   published version and NULL otherwise; MySQL unique indexes allow any
 *   number of NULLs.
 * - `uniq_neuron_agent_version_agent_hash`, partial on PostgreSQL (previews
 *   only): unique `(agent_id, preview_candidate_hash)`, the candidate hash
 *   of a preview and NULL otherwise.
 * - `uniq_neuron_artifact_owner_path_lower`: `(owner_subject, path_lower)`
 *   exceeds the 3072 bytes of an InnoDB key in utf8mb4, and a prefix index
 *   would treat long paths with a common prefix as equal. On MySQL the key
 *   is `(owner_subject, path_lower_hash)`, the binary sha256 of
 *   `path_lower`. Writers upsert against this key
 *   (`INSERT ... ON DUPLICATE KEY UPDATE`) and never set the hash.
 *
 * The text columns of the unique keys and the user identifiers that decide
 * ownership by equality (the owner filter of conversations, the owner
 * subjects of replays, evaluation runs and artifacts, the submitter of
 * feedback) get the collation {@see self::COLLATION}: PostgreSQL compares
 * them byte by byte, MySQL's defaults (`utf8mb4_unicode_ci`,
 * `utf8mb4_0900_ai_ci`) ignore case and accents, and the `*_unicode_ci` and
 * `utf8mb4_bin` collations also ignore trailing spaces (PAD SPACE).
 * `utf8mb4_0900_bin` compares the bytes and is NO PAD, so two values are
 * equal on MySQL exactly when they are equal on PostgreSQL; with the
 * default collation `Alice` and `alice` would see each other's
 * conversations. `path_lower` is part of the artifact key as well, although
 * the index holds its hash: lookups by `(owner_subject, path_lower)` must
 * find the row the key considers equal.
 *
 * DBAL 3 does not introspect generation expressions (MySQLSchemaManager
 * reads type, nullability, default, charset and collation), and
 * AbstractPlatform::columnsEqual() ignores `columnDefinition`, so the
 * generated columns compare by type, length, nullability and collation;
 * `columnDefinition` carries the generation clause for `schema:create`.
 */
final class MySqlSchemaListener
{
    /** Byte-wise and NO PAD: equality as on PostgreSQL (MySQL >= 8.0.17). */
    public const string COLLATION = 'utf8mb4_0900_bin';

    /**
     * The text columns of the unique keys and the owner subjects, table =>
     * columns.
     *
     * @var array<string, list<string>>
     */
    public const array BINARY_COLLATION_COLUMNS = [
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

    public const string AGENT_VERSION_TABLE = 'neuron_agent_version';
    public const string AGENT_NUMBER_INDEX = 'uniq_neuron_agent_version_agent_number';
    public const string AGENT_HASH_INDEX = 'uniq_neuron_agent_version_agent_hash';
    public const string PUBLISHED_VERSION_NUMBER = 'published_version_number';
    public const string PUBLISHED_VERSION_NUMBER_DEFINITION = "INT GENERATED ALWAYS AS (CASE WHEN kind = 'published' THEN version_number END) STORED";
    public const string PREVIEW_CANDIDATE_HASH = 'preview_candidate_hash';
    public const string PREVIEW_CANDIDATE_HASH_DEFINITION = 'VARCHAR(64) COLLATE '.self::COLLATION." GENERATED ALWAYS AS (CASE WHEN kind = 'preview' THEN candidate_hash END) STORED";

    public const string ARTIFACT_TABLE = 'neuron_artifact';
    public const string ARTIFACT_INDEX = 'uniq_neuron_artifact_owner_path_lower';
    public const string PATH_LOWER_HASH = 'path_lower_hash';
    public const string PATH_LOWER_HASH_DEFINITION = 'BINARY(32) GENERATED ALWAYS AS (UNHEX(SHA2(path_lower, 256))) STORED NOT NULL';

    public function postGenerateSchema(GenerateSchemaEventArgs $args): void
    {
        if (!$args->getEntityManager()->getConnection()->getDatabasePlatform() instanceof AbstractMySQLPlatform) {
            return;
        }

        $schema = $args->getSchema();

        foreach (self::BINARY_COLLATION_COLUMNS as $tableName => $columns) {
            if (!$schema->hasTable($tableName)) {
                continue;
            }
            $table = $schema->getTable($tableName);
            foreach ($columns as $column) {
                $table->getColumn($column)->setPlatformOption('collation', self::COLLATION);
            }
        }

        if ($schema->hasTable(self::AGENT_VERSION_TABLE)) {
            $this->agentVersion($schema->getTable(self::AGENT_VERSION_TABLE));
        }

        if ($schema->hasTable(self::ARTIFACT_TABLE)) {
            $this->artifact($schema->getTable(self::ARTIFACT_TABLE));
        }
    }

    private function agentVersion(Table $table): void
    {
        $table->addColumn(self::PUBLISHED_VERSION_NUMBER, Types::INTEGER, [
            'notnull' => false,
            'columnDefinition' => self::PUBLISHED_VERSION_NUMBER_DEFINITION,
        ]);
        $table->addColumn(self::PREVIEW_CANDIDATE_HASH, Types::STRING, [
            'length' => 64,
            'notnull' => false,
            'platformOptions' => ['collation' => self::COLLATION],
            'columnDefinition' => self::PREVIEW_CANDIDATE_HASH_DEFINITION,
        ]);

        // The mapping's partial indexes, whose predicate MySQL would drop.
        self::replaceIndex($table, self::AGENT_NUMBER_INDEX, ['agent_id', self::PUBLISHED_VERSION_NUMBER]);
        self::replaceIndex($table, self::AGENT_HASH_INDEX, ['agent_id', self::PREVIEW_CANDIDATE_HASH]);
    }

    private function artifact(Table $table): void
    {
        $table->addColumn(self::PATH_LOWER_HASH, Types::BINARY, [
            'length' => 32,
            'fixed' => true,
            'notnull' => true,
            'columnDefinition' => self::PATH_LOWER_HASH_DEFINITION,
        ]);

        self::replaceIndex($table, self::ARTIFACT_INDEX, ['owner_subject', self::PATH_LOWER_HASH]);
    }

    /**
     * @param list<string> $columns
     */
    private static function replaceIndex(Table $table, string $name, array $columns): void
    {
        if ($table->hasIndex($name)) {
            $table->dropIndex($name);
        }
        $table->addUniqueIndex($columns, $name);
    }
}
