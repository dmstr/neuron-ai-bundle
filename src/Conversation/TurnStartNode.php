<?php

// file generated with AI assistance: Claude Code - 2026-12-15 20:07:48 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Conversation;

use NeuronAI\Agent\AgentResources;
use NeuronAI\Agent\Events\AgentStartEvent;
use NeuronAI\Agent\Nodes\AgentStartNode;
use NeuronAI\Chat\Messages\Message;
use NeuronAI\Chat\Messages\ToolResultMessage;

/**
 * The entry node of a turn ({@see TurnAgent::entryNodes()}): upstream's
 * start node, except that a history ending in tool results is a closed
 * turn.
 *
 * Since neuron-ai 4.1.17 the start node closes a turn an earlier run left
 * open (`ClosesOpenTurn`). `ToolResultMessage` extends `UserMessage`, so a
 * history that ends in tool results followed by a new user message counts
 * as an unanswered question there, and upstream inserts the synthetic
 * assistant message "My previous response was interrupted before it was
 * completed." In this bundle that history is a turn a terminal tool ended,
 * replayed faithfully as its tool call and results
 * ({@see HistoryReconstructor}): the terminal tool's result is the answer,
 * so the turn is complete and the provider must see it unchanged. Such a
 * history keeps upstream's handling of the inbound (a message the history
 * already holds is dropped) without the synthetic answer; every other
 * history is closed by upstream's rule.
 *
 * `requestMessages()` is the override point upstream documents for this
 * ("Override it to start a turn another way").
 */
final class TurnStartNode extends AgentStartNode
{
    /**
     * @return Message[]
     */
    protected function requestMessages(AgentStartEvent $event, AgentResources $resources): array
    {
        $messages = $resources->history->getMessages();
        if (!end($messages) instanceof ToolResultMessage) {
            return parent::requestMessages($event, $resources);
        }

        $held = array_map(static fn (Message $message): string => $message->getId(), $messages);

        return array_values(array_filter(
            $event->messages,
            static fn (Message $message): bool => !\in_array($message->getId(), $held, true),
        ));
    }
}
