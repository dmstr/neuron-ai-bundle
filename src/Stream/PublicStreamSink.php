<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Stream;

/**
 * The stream of an anonymous conversation
 * ({@see \Dmstr\NeuronAiBundle\Entity\Conversation::isAnonymous()}, public
 * agent conversations included): only what a visitor needs. Wraps the SSE
 * writer, so the stored events stay complete for operators.
 *
 * An allowlist: {@see self::KEYS} names the event types a visitor gets and,
 * per type, the payload keys that stay; any other key is dropped too. Every
 * other type is dropped, including `reasoning`, `tool_call`, `tool_result`
 * and any type a later version adds, so a new event never reaches visitors
 * before it is listed here.
 *
 * - `sources` keeps per item only {@see self::SOURCE_KEYS} (no scores,
 *   chunk content, collection or document ids, file names);
 * - `done` keeps no provider, model, connection or usage;
 * - `terminal_tool` keeps the answer, not the tool's name, call id or
 *   schema errors; `rule` keeps the rendered answer, not the rule's name,
 *   position, match or template; `limit` and `turn_limit` keep the reason,
 *   not the tool-call counts or the forcing mode;
 * - `error` gets a generic message instead of the stored error text.
 */
final class PublicStreamSink implements StreamEventSinkInterface
{
    /** @var array<string, list<string>> event type => payload keys a visitor gets */
    public const array KEYS = [
        StreamEvent::SOURCES => ['messageId', 'sources'],
        StreamEvent::TOKEN => ['text'],
        StreamEvent::LIMIT => ['messageId', 'reason'],
        StreamEvent::TURN_LIMIT => ['messageId', 'reason', 'maxUserTurns', 'turn'],
        StreamEvent::TERMINAL_TOOL => ['messageId', 'kind', 'answer', 'structured'],
        StreamEvent::RULE => ['messageId', 'outcome', 'language', 'message'],
        // `gate` is no secret: `done.closeReason` names it as well.
        StreamEvent::GATE => ['messageId', 'gate', 'language', 'message'],
        StreamEvent::FRAME => ['messageId', 'prefix', 'suffix'],
        StreamEvent::FOLLOW_UPS => ['messageId', 'followUps'],
        StreamEvent::DONE => ['messageId', 'status', 'closeReason'],
        StreamEvent::ERROR => ['messageId', 'status', 'message'],
    ];

    public const array SOURCE_KEYS = ['title', 'sourceUrl', 'link', 'page', 'quote', 'breadcrumb', 'ext'];

    public const string ERROR_MESSAGE = 'The answer could not be completed; please try again later.';

    public function __construct(
        private readonly StreamEventSinkInterface $inner,
    ) {
    }

    public function send(StreamEvent $event): void
    {
        $public = self::filter($event);
        if (null !== $public) {
            $this->inner->send($public);
        }
    }

    public function ping(): void
    {
        $this->inner->ping();
    }

    /**
     * The public form of one event, null for a type a visitor never gets.
     */
    public static function filter(StreamEvent $event): ?StreamEvent
    {
        if (!\array_key_exists($event->type, self::KEYS)) {
            return null;
        }

        $payload = array_intersect_key($event->payload, array_flip(self::KEYS[$event->type]));
        switch ($event->type) {
            case StreamEvent::SOURCES:
                $sources = \is_array($payload['sources'] ?? null) ? $payload['sources'] : [];
                $payload['sources'] = array_map(
                    static fn (mixed $source): array => \is_array($source) ? array_intersect_key($source, array_flip(self::SOURCE_KEYS)) : [],
                    array_values($sources),
                );
                break;
            case StreamEvent::ERROR:
                $payload['message'] = self::ERROR_MESSAGE;
                break;
        }

        return new StreamEvent($event->type, $payload, $event->id);
    }
}
