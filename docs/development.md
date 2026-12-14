<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Development

[Documentation index](README.md) · [Package README](../README.md)

## Testing

The repository ships no Docker Compose file: the suites run on a host or container with PHP 8.5 (`pdo_pgsql` or `pdo_mysql`, plus the extensions listed in [installation.md](installation.md#requirements)) and a database server reached through `DATABASE_URL`.

The PHPUnit suites live in this repository (configuration `./phpunit.dist.xml`, PHPUnit 12 or 13):

- `unit` (`./tests/Unit`): no kernel, no database.
- `integration` (`./tests/Integration`): boots the test kernel `./tests/Kernel/TestKernel.php`, a minimal host application with the dependency bundles, the [test seams](test-seams.md) as provider, model lister and describer, MCP transport and JWT provider, header-based test authentication (`X-Test-User`, `X-Test-Roles`) with neutral test roles (`tests/Kernel/TestRoles.php`) and a test permission voter that maps the bundle's permissions to them. The [host application ports](installation.md#host-application-ports) are in-memory doubles (`./tests/Support/Port`), reset after every test by the PHPUnit extension `ResetTestPortsExtension`. The database comes from `DATABASE_URL` (default in `./phpunit.dist.xml`: a local PostgreSQL); the kernel configuration is the same for PostgreSQL and MySQL, the platform follows from the URL. `./tests/Kernel/TestDatabase.php` creates the schema once per process by running all registered migrations, the bundle's own ones included, and then, with the knowledge base, the store table `embedding` with `PgVectorStore::setupTable()`, because no migration owns it.

Test groups:

- `database`: needs the database server from `DATABASE_URL`, PostgreSQL (with pgvector when dmstr/neuron-pgvector-store is installed) or MySQL >= 8.0.19.
- `knowledge-base`: needs dmstr/neuron-pgvector-store and PostgreSQL with pgvector; a run without the package excludes it.
- `postgresql`: checks what happens on PostgreSQL only (the data rewrites of the migrations); a run on MySQL excludes it as well.

The knowledge base of the test kernel follows the installed packages, as in a host application; to test without it, remove the package (`composer remove --dev dmstr/neuron-pgvector-store`).

```bash
composer install
vendor/bin/phpunit --testsuite unit
vendor/bin/phpunit --testsuite integration --exclude-group database
# PostgreSQL with pgvector (e.g. the image pgvector/pgvector:0.8.6-pg16), with the store:
DATABASE_URL='postgresql://app:app@127.0.0.1:5432/neuron_ai_test?serverVersion=16&charset=utf8' vendor/bin/phpunit
# PostgreSQL without pgvector (e.g. postgres:16), store package removed:
DATABASE_URL='postgresql://app:app@127.0.0.1:5432/neuron_ai_test?serverVersion=16&charset=utf8' vendor/bin/phpunit --exclude-group knowledge-base
# MySQL 8 (e.g. mysql:8.4.11), store package removed:
DATABASE_URL='mysql://root:app@127.0.0.1:3306/neuron_ai_test?serverVersion=8.4.11&charset=utf8mb4' vendor/bin/phpunit --exclude-group knowledge-base --exclude-group postgresql
```

On MySQL the tests use the `root` user, because they create a trigger, which needs `SUPER` with binary logging on (the default of the image).

**Schema comparison.** `./tests/Migration/schema-equality.sh` migrates two empty PostgreSQL databases version by version, one from a checkout of tag 0.2.0 and one from the current checkout (each with its own `composer install`), dumps the schema from the PostgreSQL catalogs after each version (columns with types, defaults and comments, indexes with predicates, constraints, sequences, triggers) and fails with the diff of the first version whose schema differs. Versions that exist only in the current checkout are listed, not compared:

```bash
git worktree add --detach ../neuron-ai-bundle-0.2.0 0.2.0
composer install --working-dir=../neuron-ai-bundle-0.2.0
SCHEMA_OLD_DATABASE_URL='postgresql://app:app@127.0.0.1:5432/neuron_schema_old?serverVersion=16&charset=utf8' \
SCHEMA_NEW_DATABASE_URL='postgresql://app:app@127.0.0.1:5432/neuron_schema_new?serverVersion=16&charset=utf8' \
    ./tests/Migration/schema-equality.sh ../neuron-ai-bundle-0.2.0 .
```

Both databases must exist and be empty; the script refuses to run otherwise.

No test contacts a model server or an MCP server. CI is the GitHub Action `./.github/workflows/tests.yml` (PHP 8.5 with `pdo_pgsql` and `pdo_mysql`). It runs both suites in three forms: with dmstr/neuron-pgvector-store on PostgreSQL with pgvector (`pgvector/pgvector:0.8.6-pg16`), with the package removed on PostgreSQL without the extension (`postgres:16`, group `knowledge-base` excluded), and with the package removed on MySQL 8.4 (`mysql:8.4.11`, groups `knowledge-base` and `postgresql` excluded). The form with the store also runs the schema comparison against tag 0.2.0.

See also: [test-seams.md](test-seams.md), [migrations.md](migrations.md), [databases.md](databases.md)
