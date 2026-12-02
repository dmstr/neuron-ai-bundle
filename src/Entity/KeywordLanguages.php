<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:24:10 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Entity;

/**
 * Languages of the keyword (full-text) part of hybrid retrieval, the
 * allowed values of {@see Collection}'s `keywordLanguage`. The values are
 * the same as `KEYWORD_LANGUAGES` of the pgvector store, kept in the bundle
 * so the entity does not depend on the store package.
 */
final class KeywordLanguages
{
    /** @var list<string> */
    public const array ALL = ['german', 'english'];

    private function __construct()
    {
    }
}
