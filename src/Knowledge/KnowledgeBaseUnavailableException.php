<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Knowledge;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Knowledge collections were named while the knowledge base is not
 * installed (the package {@see KnowledgeBaseAvailability::STORE_PACKAGE} is
 * missing): 422 with {@see self::MESSAGE}, so a request that names
 * collections never runs silently without retrieval.
 */
final class KnowledgeBaseUnavailableException extends UnprocessableEntityHttpException
{
    public const string MESSAGE = 'Knowledge collections are not available: the knowledge base needs the package "'.KnowledgeBaseAvailability::STORE_PACKAGE.'", which is not installed. Remove the collections or install the package.';

    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct(self::MESSAGE, $previous);
    }
}
