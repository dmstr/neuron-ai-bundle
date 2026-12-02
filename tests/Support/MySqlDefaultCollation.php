<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:12:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Support;

/**
 * Equality of two strings as MySQL's default collations decide it for the
 * test values (`utf8mb4_unicode_ci`: case and accents ignored, trailing
 * spaces ignored by PAD SPACE), for repository stubs that answer a
 * `findBy(['name' => …])` the way MySQL does. Covers the letters the tests
 * use, not the full Unicode collation.
 */
final class MySqlDefaultCollation
{
    private const array ACCENTS = ['á' => 'a', 'à' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ö' => 'o', 'ú' => 'u', 'ü' => 'u'];

    public static function equal(string $a, string $b): bool
    {
        return self::fold($a) === self::fold($b);
    }

    private static function fold(string $value): string
    {
        return strtr(mb_strtolower(rtrim($value, ' ')), self::ACCENTS);
    }
}
