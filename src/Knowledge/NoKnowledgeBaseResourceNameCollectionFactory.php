<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Knowledge;

use ApiPlatform\Metadata\Resource\Factory\ResourceNameCollectionFactoryInterface;
use ApiPlatform\Metadata\Resource\ResourceNameCollection;
use Dmstr\NeuronAiBundle\Entity\Collection;

/**
 * Without the knowledge base the Collection API does not exist: this
 * decorator of API Platform's resource name collection factory drops
 * {@see Collection} (and every class listed in {@see self::HIDDEN}), so
 * there is no route, no OpenAPI path and no Hydra class for it, and API
 * Platform does not treat it as a resource class.
 *
 * The entity itself stays ORM-mapped (its table exists on every database
 * that ran the migrations). Registered by
 * {@see \Dmstr\NeuronAiBundle\DmstrNeuronAiBundle} only without the
 * knowledge base; with it the resource is the entity's `#[ApiResource]`,
 * unchanged.
 */
final class NoKnowledgeBaseResourceNameCollectionFactory implements ResourceNameCollectionFactoryInterface
{
    /** Resource classes of the knowledge base. */
    public const array HIDDEN = [Collection::class];

    public function __construct(
        private readonly ResourceNameCollectionFactoryInterface $decorated,
    ) {
    }

    public function create(): ResourceNameCollection
    {
        $classes = [];
        foreach ($this->decorated->create() as $class) {
            if (!\in_array($class, self::HIDDEN, true)) {
                $classes[] = $class;
            }
        }

        return new ResourceNameCollection($classes);
    }
}
