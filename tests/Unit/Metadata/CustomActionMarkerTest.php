<?php

// file generated with AI assistance: Claude Code - 2026-12-08 11:48:38 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Metadata;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\HttpOperation;
use Dmstr\ApiPlatformUtils\Metadata\CustomAction;
use PHPUnit\Framework\TestCase;

/**
 * Guard of the custom-action marker: dmstr/api-platform-utils-bundle >= 0.8
 * announces an operation as `schema:Action` in `/api/docs.jsonld` only when
 * it carries `extraProperties: ['custom_action' => true]`
 * ({@see CustomAction::MARKER}); the former rule by URI depth is gone.
 *
 * The bundle marks exactly the operations that rule classified, so the Hydra
 * documentation stays as it was: every operation whose URI template is
 * deeper than `/resource` or `/resource/{id}` carries the marker, no other
 * one does. A new operation below a resource therefore fails here until it
 * is marked (or this rule is changed on purpose).
 */
final class CustomActionMarkerTest extends TestCase
{
    private const string SOURCE = __DIR__.'/../../../src';

    /**
     * The marked operations as `<METHOD> <uriTemplate>`; a change of this
     * list changes the Hydra documentation for clients.
     */
    private const array CUSTOM_ACTIONS = [
        'GET /conversations/{conversationId}/messages',
        'GET /conversations/{id}/replay_run',
        'GET /eval_runs/{id}/compare/{baselineId}',
        'GET /provider_models/{id}/options_schema',
        'POST /agents/{id}/chat',
        'POST /agents/{id}/publish',
        'POST /agents/{id}/rollback',
        'POST /collections/{id}/lock',
        'POST /collections/{id}/reindex',
        'POST /collections/{id}/reindex/cancel',
        'POST /collections/{id}/unlock',
        'POST /conversations/anonymous',
        'POST /conversations/{id}/cancel',
        'POST /conversations/{id}/messages',
        'POST /conversations/{id}/replay',
        'POST /conversations/{id}/replay_run/cancel',
        'POST /eval_results/{id}/evaluate',
        'POST /eval_results/{id}/rate',
        'POST /eval_runs/start',
        'POST /eval_runs/{id}/cancel',
        'POST /mcp_tools/scan',
        'POST /mcp_tools/{id}/sync',
        'POST /provider_models/scan',
        'POST /provider_models/{id}/sync',
        'POST /public/agents/{slug}/conversations',
    ];

    public function testOperationsBelowAResourceAreMarkedAndNoOthers(): void
    {
        $checked = 0;
        foreach (self::operations() as $class => $operation) {
            $template = $operation->getUriTemplate();
            $label = sprintf('%s: %s %s', $class, $operation->getMethod(), $template ?? '(default)');

            self::assertSame(
                null !== $template && self::belowAResource($template),
                CustomAction::isCustomAction($operation),
                $label,
            );
            ++$checked;
        }

        self::assertGreaterThan(\count(self::CUSTOM_ACTIONS), $checked, 'No API Platform operations found.');
    }

    public function testTheMarkedOperationsAreTheKnownActions(): void
    {
        $marked = [];
        foreach (self::operations() as $operation) {
            if (CustomAction::isCustomAction($operation)) {
                $marked[] = $operation->getMethod().' '.$operation->getUriTemplate();
            }
        }
        sort($marked);

        $expected = self::CUSTOM_ACTIONS;
        sort($expected);

        self::assertSame($expected, $marked);
    }

    /**
     * Whether a URI template is deeper than `/resource` or `/resource/{id}`,
     * the rule of dmstr/api-platform-utils-bundle before 0.8.
     */
    private static function belowAResource(string $template): bool
    {
        $segments = explode('/', trim($template, '/'));

        return match (\count($segments)) {
            1 => str_starts_with($segments[0], '{'),
            2 => !str_starts_with($segments[1], '{'),
            default => true,
        };
    }

    /**
     * The HTTP operations of every `#[ApiResource]` class below src/, as
     * declared on the attribute (the bundle sets no marker on a resource).
     *
     * @return iterable<string, HttpOperation>
     */
    private static function operations(): iterable
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS));
        $source = realpath(self::SOURCE);
        self::assertIsString($source);

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || 'php' !== $file->getExtension()) {
                continue;
            }
            $path = $file->getRealPath();
            if (false === $path || !str_contains((string) file_get_contents($path), '#[ApiResource')) {
                continue;
            }

            $class = 'Dmstr\\NeuronAiBundle\\'.str_replace('/', '\\', substr($path, \strlen($source) + 1, -4));
            self::assertTrue(class_exists($class), $class);

            foreach ((new \ReflectionClass($class))->getAttributes(ApiResource::class) as $attribute) {
                $resource = $attribute->newInstance();
                self::assertSame([], array_intersect_key($resource->getExtraProperties() ?? [], [CustomAction::MARKER => true]), $class.': marker on the resource');

                foreach ($resource->getOperations() ?? [] as $operation) {
                    if ($operation instanceof HttpOperation) {
                        yield $class => $operation;
                    }
                }
            }
        }
    }
}
