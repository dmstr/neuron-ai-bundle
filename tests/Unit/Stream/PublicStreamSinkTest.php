<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:40:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\Stream;

use Dmstr\NeuronAiBundle\Stream\PublicStreamSink;
use Dmstr\NeuronAiBundle\Stream\StreamEvent;
use Dmstr\NeuronAiBundle\Stream\StreamEventSinkInterface;
use PHPUnit\Framework\TestCase;

/**
 * The stream of an anonymous conversation carries no reasoning, tool events,
 * retrieval internals, usage or stored error text ({@see PublicStreamSink}),
 * and no event type it does not list.
 */
final class PublicStreamSinkTest extends TestCase
{
    public function testFiltersEventsForVisitors(): void
    {
        $recorder = self::recorder();
        $sink = new PublicStreamSink($recorder);

        $sink->send(new StreamEvent(StreamEvent::SOURCES, ['messageId' => 'm', 'sources' => [[
            'content' => 'internal chunk', 'score' => 0.9, 'collectionId' => 'c', 'filename' => 'secret.pdf',
            'title' => 'Opening hours', 'sourceUrl' => 'https://example.org/a', 'quote' => 'Mon-Fri', 'page' => 2,
        ]]], 1));
        $sink->send(new StreamEvent(StreamEvent::REASONING, ['delta' => 'thinking'], 2));
        $sink->send(new StreamEvent(StreamEvent::TOOL_CALL, ['name' => 'db'], 3));
        $sink->send(new StreamEvent(StreamEvent::TOOL_RESULT, ['result' => 'rows'], 4));
        $sink->send(new StreamEvent(StreamEvent::TOKEN, ['text' => 'Hello'], 5));
        $sink->send(new StreamEvent(StreamEvent::DONE, ['messageId' => 'm', 'status' => 'complete', 'closeReason' => null, 'provider' => 'p', 'model' => 'x', 'usage' => ['total' => 9]], 6));
        $sink->send(new StreamEvent(StreamEvent::ERROR, ['messageId' => 'm', 'status' => 'error', 'message' => 'provider key invalid'], 7));

        self::assertSame([StreamEvent::SOURCES, StreamEvent::TOKEN, StreamEvent::DONE, StreamEvent::ERROR], array_map(static fn (StreamEvent $e): string => $e->type, $recorder->events));
        self::assertSame([['title' => 'Opening hours', 'sourceUrl' => 'https://example.org/a', 'quote' => 'Mon-Fri', 'page' => 2]], $recorder->events[0]->payload['sources']);
        self::assertSame(1, $recorder->events[0]->id, 'ids stay for resumption');
        self::assertSame(['text' => 'Hello'], $recorder->events[1]->payload);
        self::assertSame(['messageId' => 'm', 'status' => 'complete', 'closeReason' => null], $recorder->events[2]->payload);
        self::assertSame(PublicStreamSink::ERROR_MESSAGE, $recorder->events[3]->payload['message']);
    }

    public function testKeepsTheAnswerButNotTheInternalsOfStructuredEvents(): void
    {
        $recorder = self::recorder();
        $sink = new PublicStreamSink($recorder);

        $sink->send(new StreamEvent(StreamEvent::TERMINAL_TOOL, ['messageId' => 'm', 'step' => 1, 'name' => 'lookup_permit', 'callId' => 'c1', 'kind' => 'schema', 'answer' => 'Granted', 'structured' => ['ok' => true], 'schemaErrors' => null], 1));
        $sink->send(new StreamEvent(StreamEvent::RULE, ['messageId' => 'm', 'index' => 2, 'rule' => 'no-legal-advice', 'match' => 'pattern', 'outcome' => 'refuse', 'template' => 'refusal', 'language' => 'de', 'message' => 'Dazu keine Auskunft.'], 2));
        $sink->send(new StreamEvent(StreamEvent::LIMIT, ['messageId' => 'm', 'step' => 4, 'reason' => 'Enough steps.', 'maxToolCalls' => 3, 'toolCalls' => 3, 'mode' => 'fallback'], 3));
        $sink->send(new StreamEvent(StreamEvent::TURN_LIMIT, ['messageId' => 'm', 'step' => 1, 'reason' => 'Last question.', 'maxUserTurns' => 5, 'turn' => 5, 'mode' => 'fallback'], 4));
        $sink->send(new StreamEvent(StreamEvent::GATE, ['messageId' => 'm', 'gate' => 'injection', 'language' => 'de', 'message' => 'Nicht möglich.'], 5));
        $sink->send(new StreamEvent(StreamEvent::FRAME, ['messageId' => 'm', 'prefix' => 'Hi. ', 'suffix' => ''], 6));
        $sink->send(new StreamEvent(StreamEvent::FOLLOW_UPS, ['messageId' => 'm', 'followUps' => ['When?']], 7));

        self::assertSame(
            [
                ['messageId' => 'm', 'kind' => 'schema', 'answer' => 'Granted', 'structured' => ['ok' => true]],
                ['messageId' => 'm', 'outcome' => 'refuse', 'language' => 'de', 'message' => 'Dazu keine Auskunft.'],
                ['messageId' => 'm', 'reason' => 'Enough steps.'],
                ['messageId' => 'm', 'reason' => 'Last question.', 'maxUserTurns' => 5, 'turn' => 5],
                ['messageId' => 'm', 'gate' => 'injection', 'language' => 'de', 'message' => 'Nicht möglich.'],
                ['messageId' => 'm', 'prefix' => 'Hi. ', 'suffix' => ''],
                ['messageId' => 'm', 'followUps' => ['When?']],
            ],
            array_map(static fn (StreamEvent $e): array => $e->payload, $recorder->events),
        );
    }

    /**
     * An allowlist: a type it does not name never reaches a visitor, so an
     * event added later stays internal until it is listed.
     */
    public function testDropsEveryTypeItDoesNotList(): void
    {
        $recorder = self::recorder();
        $sink = new PublicStreamSink($recorder);

        $sink->send(new StreamEvent('debug_trace', ['secret' => 'x'], 1));

        self::assertSame([], $recorder->events);
        self::assertNull(PublicStreamSink::filter(new StreamEvent('debug_trace', [], 2)));
    }

    /**
     * Every type of the stream vocabulary is decided: listed for visitors,
     * or one of the internal types.
     */
    public function testEveryTypeOfTheVocabularyIsDecided(): void
    {
        $internal = [StreamEvent::REASONING, StreamEvent::TOOL_CALL, StreamEvent::TOOL_RESULT];
        $types = array_values(array_filter(
            new \ReflectionClass(StreamEvent::class)->getConstants(),
            static fn (mixed $value, string $name): bool => \is_string($value) && 'RESERVED' !== $name,
            \ARRAY_FILTER_USE_BOTH,
        ));

        foreach ($types as $type) {
            self::assertTrue(\array_key_exists($type, PublicStreamSink::KEYS) xor \in_array($type, $internal, true), $type);
        }
    }

    /**
     * A sink that keeps the events it gets in its public `events` list.
     */
    private static function recorder(): object
    {
        return new class implements StreamEventSinkInterface {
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
    }
}
