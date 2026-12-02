<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:40:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Stream;

use Dmstr\NeuronAiBundle\Stream\PublicStreamSink;
use Dmstr\NeuronAiBundle\Stream\StreamEvent;
use Dmstr\NeuronAiBundle\Stream\StreamEventSinkInterface;
use PHPUnit\Framework\TestCase;

/**
 * The stream of a public conversation carries no reasoning, tool events,
 * retrieval internals, usage or stored error text ({@see PublicStreamSink}).
 */
final class PublicStreamSinkTest extends TestCase
{
    public function testFiltersEventsForVisitors(): void
    {
        $recorder = new class implements StreamEventSinkInterface {
            /** @var list<StreamEvent> */
            public array $events = [];

            public function send(StreamEvent $event): void
            {
                $this->events[] = $event;
            }

            public function ping(): void
            {
            }
        };
        $sink = new PublicStreamSink($recorder);

        $sink->send(new StreamEvent(StreamEvent::SOURCES, ['messageId' => 'm', 'sources' => [[
            'content' => 'internal chunk', 'score' => 0.9, 'collectionId' => 'c', 'filename' => 'secret.pdf',
            'title' => 'Opening hours', 'sourceUrl' => 'https://example.org/a', 'quote' => 'Mon-Fri', 'page' => 2,
        ]]], 1));
        $sink->send(new StreamEvent(StreamEvent::REASONING, ['delta' => 'thinking'], 2));
        $sink->send(new StreamEvent(StreamEvent::TOOL_CALL, ['name' => 'db'], 3));
        $sink->send(new StreamEvent(StreamEvent::TOOL_RESULT, ['result' => 'rows'], 4));
        $sink->send(new StreamEvent(StreamEvent::TOKEN, ['delta' => 'Hello'], 5));
        $sink->send(new StreamEvent(StreamEvent::DONE, ['messageId' => 'm', 'status' => 'complete', 'closeReason' => null, 'provider' => 'p', 'model' => 'x', 'usage' => ['total' => 9]], 6));
        $sink->send(new StreamEvent(StreamEvent::ERROR, ['messageId' => 'm', 'status' => 'error', 'message' => 'provider key invalid'], 7));

        self::assertSame([StreamEvent::SOURCES, StreamEvent::TOKEN, StreamEvent::DONE, StreamEvent::ERROR], array_map(static fn (StreamEvent $e): string => $e->type, $recorder->events));
        self::assertSame([['title' => 'Opening hours', 'sourceUrl' => 'https://example.org/a', 'quote' => 'Mon-Fri', 'page' => 2]], $recorder->events[0]->payload['sources']);
        self::assertSame(1, $recorder->events[0]->id, 'ids stay for resumption');
        self::assertSame(['delta' => 'Hello'], $recorder->events[1]->payload);
        self::assertSame(['messageId' => 'm', 'status' => 'complete', 'closeReason' => null], $recorder->events[2]->payload);
        self::assertSame(PublicStreamSink::ERROR_MESSAGE, $recorder->events[3]->payload['message']);
    }
}
