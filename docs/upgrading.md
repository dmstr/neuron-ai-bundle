<!-- file generated with AI assistance: Claude Code - 2026-12-14 22:33:44 UTC -->

# Upgrading

[Documentation index](README.md) · [Package README](../README.md)

Steps for the releases that need action. All other changes, and the releases that need none (0.3.1, 0.3.2, 0.6.0, 0.7.0, 0.8.0), are listed in the [CHANGELOG](../CHANGELOG.md).

## 0.7.0 to 0.7.1

`dmstr/openapi-json-schema-bundle` is raised to `^0.7.0`; it installs only next to the releases of `dmstr/api-configuration-bundle` and `dmstr/symfony-job-queue-bundle` that allow 0.7 as well, so a host that pins an older release of one of them stays on 0.7.0. Where the bundle queues a job with an operation name (reindex, replay, evaluation, scans), input that violates the schema is now rejected with the dependency's `InputValidationException` instead of Symfony's `UnprocessableEntityHttpException`; status code (422) and message are unchanged, so only a host that catches the exception class needs a change.

## 0.4.x to 0.5.0

The dmstr dependencies are raised to dmstr/api-configuration-bundle `^0.9`, dmstr/api-platform-utils-bundle `^0.11`, dmstr/openapi-json-schema-bundle `^0.6` and dmstr/symfony-job-queue-bundle `^0.8`. A host that pins an older version of one of them stays on 0.4.0.

1. Raise the constraint on this bundle and update the four bundles together with it: `composer update 'dmstr/*'`.
2. Set `api_platform.serializer.hydra_prefix: true`, or switch the per-caller filter of dmstr/api-platform-utils-bundle off (`dmstr_api_platform_utils.discovery.filter_operations_by_security: false`); otherwise `/api/docs.jsonld` is answered without classes.
3. Run `bin/console cache:pool:clear cache.app`, as dmstr/api-configuration-bundle 0.8.0 asks.
4. A host that serves the knowledge base as MCP tools needs dmstr/mcp-endpoint-bundle 0.1.1 or later.

There is no migration of this bundle in 0.5.0.

## 0.3.x to 0.4.0

1. Run `bin/console doctrine:migrations:migrate` (`Version20261202120000`: the agent columns `public_access`, `public_calls_per_address_and_hour` and `public_mcp_tools`; both switches are off for existing agents).
2. Raise the constraint on this bundle to `^0.4`.
3. Clients of anonymous conversations get fewer fields: capability-token callers see the public fields of conversations and messages only, and the stream of every anonymous conversation is reduced to an allowlist of events and keys. A client that read provider, model, usage, tool input or results from an anonymous conversation has to stop relying on them.
4. To use [public agents](anonymous-and-public-access.md#public-agents), add the access control rows of their public routes. A host that builds its own `AnonymousAccessPolicy` can pass `publicCallsPerAddressAndHour`; the argument is optional.

## 0.2.x to 0.3.0

dmstr/neuron-pgvector-store moved from `require` to `require-dev` and `suggest`, and the knowledge base loads only when the package is installed.

1. A host that uses the knowledge base requires the store itself: `composer require dmstr/neuron-pgvector-store`.
2. Raise the constraint on this bundle to `^0.3`.
3. A host with a table of a column type DBAL does not know (for example the `vector` column of the store table) maps the type in `doctrine.dbal.mapping_types` or keeps the table out of its `schema_filter`; otherwise `doctrine:migrations:migrate` can fail with `Unknown database type vector requested`.

See also: [installation.md](installation.md), [migrations.md](migrations.md), [anonymous-and-public-access.md](anonymous-and-public-access.md)
