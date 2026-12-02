<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Stream;

/**
 * The stream of a public conversation ({@see \Dmstr\NeuronAiBundle\Entity\Conversation::isPublicOrigin()}):
 * only what a visitor needs. Wraps the SSE writer, so the stored events stay
 * complete for operators.
 *
 * - `reasoning`, `tool_call` and `tool_result` are dropped;
 * - `sources` keeps per item only {@see self::SOURCE_KEYS} (no scores,
 *   chunk content, collection or document ids, file names);
 * - `done` keeps only {@see self::DONE_KEYS} (no provider, model,
 *   connection or usage);
 * - `error` gets a generic message instead of the stored error text;
 * - every other event is passed on unchanged.
 */
final class PublicStreamSink implements StreamEventSinkInterface
{
    public const array DROPPED = [StreamEvent::REASONING, StreamEvent::TOOL_CALL, StreamEvent::TOOL_RESULT];

    public const array SOURCE_KEYS = ['title', 'sourceUrl', 'link', 'page', 'quote', 'breadcrumb', 'ext'];

    public const array DONE_KEYS = ['messageId', 'status', 'closeReason'];

    public const string ERROR_MESSAGE = 'The answer could not be completed; please try again later.';

    public function __construct(
        private readonly StreamEventSinkInterface $inner,
    ) {
    }

    public function send(StreamEvent $event): void
    {
        if (\in_array($event->type, self::DROPPED, true)) {
            return;
        }

        $this->inner->send(self::filter($event));
    }

    public function ping(): void
    {
        $this->inner->ping();
    }

    /**
     * The public form of one event (dropped types are not handled here).
     */
    public static function filter(StreamEvent $event): StreamEvent
    {
        $payload = $event->payload;
        switch ($event->type) {
            case StreamEvent::SOURCES:
                $sources = \is_array($payload['sources'] ?? null) ? $payload['sources'] : [];
                $payload['sources'] = array_map(
                    static fn (mixed $source): array => \is_array($source) ? array_intersect_key($source, array_flip(self::SOURCE_KEYS)) : [],
                    array_values($sources),
                );
                break;
            case StreamEvent::DONE:
                $payload = array_intersect_key($payload, array_flip(self::DONE_KEYS));
                break;
            case StreamEvent::ERROR:
                $payload['message'] = self::ERROR_MESSAGE;
                break;
            default:
                return $event;
        }

        return new StreamEvent($event->type, $payload, $event->id);
    }
}
