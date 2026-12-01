<?php

// file generated with AI assistance: Claude Code - 2026-12-01 21:09:40 UTC

declare(strict_types=1);

/*
 * Migrates a fresh PostgreSQL database version by version and writes a
 * canonical dump of the schema after each of the bundle's migrations.
 *
 *     DATABASE_URL=postgresql://... TMPDIR=/tmp/side \
 *         php tests/Migration/schema-steps.php <checkout> <out-dir>
 *
 * <checkout> is a checkout of this bundle with its own `composer install`;
 * it may be another version than the one this script lives in (the
 * comparison in schema-equality.sh runs it against tag 0.2.0). Everything
 * is loaded from <checkout>: its `tests/Kernel/bootstrap.php` (the vendor
 * autoloader), its `TestKernel` (the bundles, the Doctrine and migrations
 * configuration) and the list of versions in its `migrations/` directory.
 * This file defines no class, so it never collides with the classes of
 * <checkout>.
 *
 * For each bundle version, in the order of the class names, a new test
 * kernel runs `doctrine:migrations:migrate <version>`: every registered
 * migration up to and including that version, those of the other bundles
 * included (they sort around the bundle's by class name). A new kernel per
 * step, because the migrations dependency factory freezes after its first
 * command. After each step the executed bundle versions are checked
 * against the expected prefix and the schema is dumped to
 * `<out-dir>/NN-VersionYYYYMMDDHHMMSS.txt`; the migration output (with the
 * executed SQL) goes to `<out-dir>/log/` of the same name.
 *
 * The dump is read from the PostgreSQL catalogs, not through Doctrine's
 * schema introspection, which normalizes exactly the details in question.
 * It covers every non-system schema: extensions, schemas, the executed
 * migration versions (without timestamps), relations with their columns
 * (type, nullability, default, identity, collation, comment), indexes
 * (`pg_get_indexdef()`, which includes method, column order and the
 * predicate of partial indexes), constraints (`pg_get_constraintdef()`),
 * triggers, sequences, views, functions and user-defined types. Objects of
 * extensions are left out; OIDs, timestamps and sequence values never
 * appear. Lines are sorted by name with the "C" collation.
 *
 * The store table of the knowledge base is not created on either side:
 * no migration owns it, and the script runs only the migrations.
 *
 * The database must be empty; the script refuses to run otherwise.
 */

namespace Dmstr\NeuronAiBundle\Tests\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\KernelInterface;

const KERNEL_CLASS = 'Dmstr\\NeuronAiBundle\\Tests\\Kernel\\TestKernel';
const KERNEL_ENVIRONMENT = 'test';
const VERSION_NAMESPACE = 'Dmstr\\NeuronAiBundle\\Migrations\\';
const VERSIONS_TABLE = 'doctrine_migration_versions';

/** Schemas of the dump: everything but the system schemas. */
const SCHEMA_FILTER = "n.nspname !~ '^(pg_|information_schema$)'";

function fail(string $message): never
{
    fwrite(\STDERR, 'schema-steps: '.$message."\n");
    exit(1);
}

/**
 * Bundle versions of the checkout, as class names in migration order.
 *
 * @return list<string>
 */
function bundleVersions(string $checkout): array
{
    $files = glob($checkout.'/migrations/Version*.php');
    if (false === $files || [] === $files) {
        fail('no migrations found in '.$checkout.'/migrations');
    }

    $versions = array_map(
        static fn (string $file): string => VERSION_NAMESPACE.basename($file, '.php'),
        $files,
    );
    sort($versions, \SORT_STRING);

    return $versions;
}

function bootKernel(): KernelInterface
{
    $class = KERNEL_CLASS;
    if (!class_exists($class)) {
        fail('the checkout has no '.$class);
    }

    // No debug mode: no container freshness checks against the sources
    // and no error handler that turns deprecations into exceptions.
    $kernel = new $class(KERNEL_ENVIRONMENT, false);
    if (!$kernel instanceof KernelInterface) {
        fail($class.' is not a kernel');
    }
    $kernel->boot();

    return $kernel;
}

function connection(KernelInterface $kernel): Connection
{
    $registry = $kernel->getContainer()->get('doctrine');
    if (!$registry instanceof ManagerRegistry) {
        fail('the container holds no Doctrine registry');
    }
    $connection = $registry->getConnection();
    if (!$connection instanceof Connection) {
        fail('the container holds no DBAL connection');
    }

    return $connection;
}

/**
 * Runs `doctrine:migrations:migrate <version>` and returns its output
 * (with the executed SQL); throws with the output when it fails.
 */
function migrateTo(KernelInterface $kernel, string $version): string
{
    $application = new Application($kernel);
    $application->setAutoExit(false);
    $output = new BufferedOutput(OutputInterface::VERBOSITY_VERY_VERBOSE);

    $input = new ArrayInput([
        'command' => 'doctrine:migrations:migrate',
        'version' => $version,
        '--no-interaction' => true,
    ]);
    $input->setInteractive(false);

    $exitCode = $application->run($input, $output);
    $display = $output->fetch();
    if (0 !== $exitCode) {
        throw new \RuntimeException(\sprintf("doctrine:migrations:migrate %s exited with %d:\n%s", $version, $exitCode, $display));
    }

    return $display;
}

/**
 * @return list<string>
 */
function executedBundleVersions(Connection $connection): array
{
    $versions = array_values(array_filter(
        array_map('strval', $connection->fetchFirstColumn('SELECT version FROM '.VERSIONS_TABLE)),
        static fn (string $version): bool => str_starts_with($version, VERSION_NAMESPACE),
    ));
    sort($versions, \SORT_STRING);

    return $versions;
}

function assertEmpty(Connection $connection): void
{
    $relations = $connection->fetchFirstColumn(
        'SELECT n.nspname::text || \'.\' || c.relname::text FROM pg_class c'
        .' JOIN pg_namespace n ON n.oid = c.relnamespace'
        .' WHERE '.SCHEMA_FILTER
        .' ORDER BY n.nspname COLLATE "C", c.relname COLLATE "C" LIMIT 5',
    );
    if ([] !== $relations) {
        fail('the database is not empty (e.g. '.implode(', ', $relations).'); the comparison needs a fresh database');
    }
}

function value(mixed $value): string
{
    return match (true) {
        null === $value => 'null',
        \is_bool($value) => $value ? 'true' : 'false',
        \is_int($value) => (string) $value,
        default => json_encode((string) $value, \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_THROW_ON_ERROR),
    };
}

/**
 * @param array<string, mixed> $row
 * @param list<string>         $keys
 */
function fields(array $row, array $keys): string
{
    return implode(' ', array_map(
        static fn (string $key): string => $key.'='.value($row[$key]),
        $keys,
    ));
}

/** SQL condition: the object is not a member of an extension. */
function notInExtension(string $catalog, string $oid): string
{
    return "NOT EXISTS (SELECT 1 FROM pg_depend x WHERE x.classid = '".$catalog."'::regclass"
        .' AND x.objid = '.$oid." AND x.deptype = 'e')";
}

/**
 * The canonical schema dump, one line per object or detail.
 *
 * @return list<string>
 */
function dump(Connection $connection): array
{
    $lines = [];

    foreach ($connection->fetchAllAssociative(
        'SELECT e.extname AS name, e.extversion AS version, n.nspname AS schema FROM pg_extension e'
        .' JOIN pg_namespace n ON n.oid = e.extnamespace ORDER BY e.extname COLLATE "C"',
    ) as $row) {
        $lines[] = 'extension '.$row['name'].' '.fields($row, ['version', 'schema']);
    }

    foreach ($connection->fetchFirstColumn(
        'SELECT n.nspname FROM pg_namespace n WHERE '.SCHEMA_FILTER.' ORDER BY n.nspname COLLATE "C"',
    ) as $schema) {
        $lines[] = 'schema '.$schema;
    }

    $versionsTable = $connection->fetchOne('SELECT to_regclass(:table)::text', ['table' => VERSIONS_TABLE]);
    if (null !== $versionsTable && false !== $versionsTable) {
        foreach ($connection->fetchFirstColumn(
            'SELECT version FROM '.VERSIONS_TABLE.' ORDER BY version COLLATE "C"',
        ) as $version) {
            $lines[] = 'executed '.$version;
        }
    }

    $relations = $connection->fetchAllAssociative(
        'SELECT c.oid::bigint AS oid, n.nspname AS schema, c.relname AS name, c.relkind::text AS kind,'
        .' c.relpersistence::text AS persistence, c.reloptions::text AS options,'
        ." obj_description(c.oid, 'pg_class') AS comment"
        .' FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace'
        ." WHERE c.relkind IN ('r', 'p', 'f', 'v', 'm') AND ".SCHEMA_FILTER
        .' AND '.notInExtension('pg_class', 'c.oid')
        .' ORDER BY n.nspname COLLATE "C", c.relname COLLATE "C"',
    );
    foreach ($relations as $relation) {
        $oid = (int) $relation['oid'];
        $lines[] = '';
        $lines[] = 'relation '.$relation['schema'].'.'.$relation['name'].' '.fields($relation, ['kind', 'persistence', 'options', 'comment']);
        array_push($lines, ...relationDetails($connection, $oid, \in_array($relation['kind'], ['v', 'm'], true)));
    }

    $lines[] = '';
    foreach ($connection->fetchAllAssociative(
        'SELECT n.nspname AS schema, c.relname AS name, format_type(s.seqtypid, NULL) AS type,'
        .' s.seqstart::text AS start, s.seqincrement::text AS increment, s.seqmin::text AS min,'
        .' s.seqmax::text AS max, s.seqcache::text AS cache, s.seqcycle AS cycle,'
        ." (SELECT tc.relname::text || '.' || ta.attname::text || ' (' || d.deptype::text || ')'"
        .'   FROM pg_depend d JOIN pg_class tc ON tc.oid = d.refobjid'
        .'   JOIN pg_attribute ta ON ta.attrelid = d.refobjid AND ta.attnum = d.refobjsubid'
        ."   WHERE d.classid = 'pg_class'::regclass AND d.objid = c.oid"
        ."   AND d.refclassid = 'pg_class'::regclass AND d.deptype IN ('a', 'i')"
        .'   ORDER BY tc.relname COLLATE "C", ta.attname COLLATE "C" LIMIT 1) AS owned_by'
        .' FROM pg_sequence s JOIN pg_class c ON c.oid = s.seqrelid'
        .' JOIN pg_namespace n ON n.oid = c.relnamespace'
        .' WHERE '.SCHEMA_FILTER.' AND '.notInExtension('pg_class', 'c.oid')
        .' ORDER BY n.nspname COLLATE "C", c.relname COLLATE "C"',
    ) as $row) {
        $lines[] = 'sequence '.$row['schema'].'.'.$row['name'].' '.fields($row, ['type', 'start', 'increment', 'min', 'max', 'cache', 'cycle', 'owned_by']);
    }

    foreach ($connection->fetchAllAssociative(
        'SELECT n.nspname AS schema, p.proname AS name, p.prokind::text AS kind,'
        .' pg_get_function_identity_arguments(p.oid) AS arguments,'
        ." CASE WHEN p.prokind IN ('f', 'p') THEN pg_get_functiondef(p.oid) END AS definition"
        .' FROM pg_proc p JOIN pg_namespace n ON n.oid = p.pronamespace'
        .' WHERE '.SCHEMA_FILTER.' AND '.notInExtension('pg_proc', 'p.oid')
        .' ORDER BY n.nspname COLLATE "C", p.proname COLLATE "C",'
        .' pg_get_function_identity_arguments(p.oid) COLLATE "C"',
    ) as $row) {
        $lines[] = 'function '.$row['schema'].'.'.$row['name'].'('.$row['arguments'].') '.fields($row, ['kind', 'definition']);
    }

    // Enums, domains and stand-alone composite types; the row types of
    // tables are covered by their relations.
    foreach ($connection->fetchAllAssociative(
        'SELECT n.nspname AS schema, t.typname AS name, t.typtype::text AS kind,'
        ." (SELECT string_agg(l.enumlabel::text, ',' ORDER BY l.enumsortorder) FROM pg_enum l"
        .'   WHERE l.enumtypid = t.oid) AS labels,'
        ." CASE WHEN t.typtype = 'd' THEN format_type(t.typbasetype, t.typtypmod) END AS base,"
        ." t.typnotnull AS not_null, t.typdefault AS default,"
        ." (SELECT string_agg(k.conname::text || ': ' || pg_get_constraintdef(k.oid, true), '; '"
        .'   ORDER BY k.conname COLLATE "C") FROM pg_constraint k WHERE k.contypid = t.oid) AS constraints,'
        ." (SELECT string_agg(a.attname::text || ' ' || format_type(a.atttypid, a.atttypmod), ', '"
        .'   ORDER BY a.attnum) FROM pg_attribute a WHERE a.attrelid = t.typrelid'
        .'   AND a.attnum > 0 AND NOT a.attisdropped) AS attributes'
        .' FROM pg_type t JOIN pg_namespace n ON n.oid = t.typnamespace'
        .' LEFT JOIN pg_class r ON r.oid = t.typrelid'
        ." WHERE t.typtype IN ('e', 'd', 'c') AND (t.typrelid = 0 OR r.relkind = 'c')"
        .' AND '.SCHEMA_FILTER.' AND '.notInExtension('pg_type', 't.oid')
        .' ORDER BY n.nspname COLLATE "C", t.typname COLLATE "C"',
    ) as $row) {
        $lines[] = 'type '.$row['schema'].'.'.$row['name'].' '.fields($row, ['kind', 'labels', 'base', 'not_null', 'default', 'constraints', 'attributes']);
    }

    return $lines;
}

/**
 * Columns, indexes, constraints and triggers of a table, or columns and
 * definition of a view. Columns are numbered by their position among the
 * live columns: dropped columns leave gaps in `attnum` that no client sees.
 *
 * @return list<string>
 */
function relationDetails(Connection $connection, int $oid, bool $view): array
{
    $lines = [];
    $parameters = ['oid' => $oid];

    $position = 0;
    foreach ($connection->fetchAllAssociative(
        'SELECT a.attname AS name, format_type(a.atttypid, a.atttypmod) AS type,'
        .' a.attnotnull AS not_null, pg_get_expr(d.adbin, d.adrelid) AS default,'
        .' a.attidentity::text AS identity, a.attgenerated::text AS generated,'
        .' CASE WHEN a.attcollation <> t.typcollation THEN co.collname END AS collation,'
        .' col_description(a.attrelid, a.attnum) AS comment'
        .' FROM pg_attribute a JOIN pg_type t ON t.oid = a.atttypid'
        .' LEFT JOIN pg_attrdef d ON d.adrelid = a.attrelid AND d.adnum = a.attnum'
        .' LEFT JOIN pg_collation co ON co.oid = a.attcollation'
        .' WHERE a.attrelid = CAST(:oid AS oid) AND a.attnum > 0 AND NOT a.attisdropped'
        .' ORDER BY a.attnum',
        $parameters,
    ) as $row) {
        ++$position;
        $lines[] = '  column '.$position.' '.$row['name'].' '.fields($row, ['type', 'not_null', 'default', 'identity', 'generated', 'collation', 'comment']);
    }

    if ($view) {
        $definition = $connection->fetchOne('SELECT pg_get_viewdef(CAST(:oid AS oid), true)', $parameters);
        $lines[] = '  definition '.value($definition);

        return $lines;
    }

    foreach ($connection->fetchAllAssociative(
        'SELECT ic.relname AS name, i.indisprimary AS primary, i.indisunique AS unique,'
        .' i.indisvalid AS valid, pg_get_indexdef(i.indexrelid) AS definition'
        .' FROM pg_index i JOIN pg_class ic ON ic.oid = i.indexrelid'
        .' WHERE i.indrelid = CAST(:oid AS oid) ORDER BY ic.relname COLLATE "C"',
        $parameters,
    ) as $row) {
        $lines[] = '  index '.$row['name'].' '.fields($row, ['primary', 'unique', 'valid']).': '.$row['definition'];
    }

    foreach ($connection->fetchAllAssociative(
        'SELECT k.conname AS name, k.contype::text AS type, k.condeferrable AS deferrable,'
        .' k.condeferred AS deferred, k.convalidated AS validated,'
        .' k.confupdtype::text AS on_update, k.confdeltype::text AS on_delete,'
        .' k.confmatchtype::text AS match, pg_get_constraintdef(k.oid, true) AS definition'
        .' FROM pg_constraint k WHERE k.conrelid = CAST(:oid AS oid)'
        .' ORDER BY k.conname COLLATE "C", k.contype',
        $parameters,
    ) as $row) {
        $lines[] = '  constraint '.$row['name'].' '.fields($row, ['type', 'deferrable', 'deferred', 'validated', 'on_update', 'on_delete', 'match']).': '.$row['definition'];
    }

    foreach ($connection->fetchAllAssociative(
        'SELECT tg.tgname AS name, tg.tgenabled::text AS enabled,'
        .' pg_get_triggerdef(tg.oid, true) AS definition FROM pg_trigger tg'
        .' WHERE tg.tgrelid = CAST(:oid AS oid) AND NOT tg.tgisinternal'
        .' ORDER BY tg.tgname COLLATE "C"',
        $parameters,
    ) as $row) {
        $lines[] = '  trigger '.$row['name'].' '.fields($row, ['enabled']).': '.$row['definition'];
    }

    return $lines;
}

function writeFile(string $path, string $content): void
{
    if (false === file_put_contents($path, $content)) {
        fail('cannot write '.$path);
    }
}

// --- main -----------------------------------------------------------------

if (3 !== $argc) {
    fail('usage: php schema-steps.php <checkout> <out-dir>');
}

$checkout = realpath($argv[1]);
if (false === $checkout || !is_file($checkout.'/tests/Kernel/bootstrap.php')) {
    fail('not a checkout with tests/Kernel/bootstrap.php: '.$argv[1]);
}
$outDir = $argv[2];
if (!is_dir($outDir.'/log') && !mkdir($outDir.'/log', 0o755, true)) {
    fail('cannot create '.$outDir.'/log');
}
if ('' === (string) getenv('DATABASE_URL')) {
    fail('DATABASE_URL is not set');
}

require $checkout.'/tests/Kernel/bootstrap.php';

$versions = bundleVersions($checkout);
writeFile($outDir.'/versions.txt', implode("\n", $versions)."\n");
fwrite(\STDOUT, \sprintf("schema-steps: %s, %d bundle versions\n", $checkout, \count($versions)));

$step = 'checking that the database is empty';
$version = '-';
try {
    $kernel = bootKernel();
    assertEmpty(connection($kernel));
    connection($kernel)->close();
    $kernel->shutdown();

    foreach ($versions as $index => $version) {
        $name = \sprintf('%02d-%s', $index + 1, substr($version, \strlen(VERSION_NAMESPACE)));

        $step = 'migrating';
        $kernel = bootKernel();
        $log = $outDir.'/log/'.$name.'.log';
        try {
            writeFile($log, migrateTo($kernel, $version));
        } catch (\RuntimeException $exception) {
            writeFile($log, $exception->getMessage());

            throw $exception;
        }

        $step = 'checking the executed versions';
        $connection = connection($kernel);
        $expected = \array_slice($versions, 0, $index + 1);
        $executed = executedBundleVersions($connection);
        if ($executed !== $expected) {
            throw new \RuntimeException(\sprintf(
                "executed bundle versions differ from the expected ones.\nmissing: %s\nunexpected: %s",
                implode(', ', array_diff($expected, $executed)) ?: '-',
                implode(', ', array_diff($executed, $expected)) ?: '-',
            ));
        }

        $step = 'dumping the schema';
        writeFile($outDir.'/'.$name.'.txt', '# schema after '.$version."\n".implode("\n", dump($connection))."\n");

        $connection->close();
        $kernel->shutdown();
        fwrite(\STDOUT, \sprintf("  %s ok\n", $name));
    }
} catch (\Throwable $exception) {
    fail(\sprintf(
        "%s failed at version %s (checkout %s):\n%s: %s\n%s",
        $step,
        $version,
        $checkout,
        $exception::class,
        $exception->getMessage(),
        $exception->getTraceAsString(),
    ));
}

fwrite(\STDOUT, "schema-steps: done\n");
