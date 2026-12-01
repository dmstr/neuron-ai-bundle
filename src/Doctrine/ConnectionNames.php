<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Doctrine;

use Dmstr\ApiConfiguration\Entity\ApiConfiguration;

/**
 * Exact name matching of connections (`dmstr_api_configuration.name`).
 *
 * The table belongs to dmstr/api-configuration-bundle and keeps the
 * database's default collation. On PostgreSQL `name = :name` compares the
 * bytes; on MySQL the default collations ignore case and accents and, with
 * `*_unicode_ci`, trailing spaces, so `findBy(['name' => 'Main'])` also
 * returns `main`, `Maín` and `main `. Every lookup of a connection by name
 * therefore loads the candidates the database finds and keeps those whose
 * name is equal in PHP, which behaves like PostgreSQL on both platforms.
 *
 * @internal
 */
final class ConnectionNames
{
    /**
     * The connections of $connections named exactly $name, in their order.
     *
     * @template T of ApiConfiguration
     *
     * @param iterable<T> $connections
     *
     * @return list<T>
     */
    public static function exactly(iterable $connections, string $name): array
    {
        $matches = [];
        foreach ($connections as $connection) {
            if ($connection->getName() === $name) {
                $matches[] = $connection;
            }
        }

        return $matches;
    }
}
