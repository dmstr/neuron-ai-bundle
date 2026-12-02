<?php

// file generated with AI assistance: Claude Code - 2026-12-02 15:00:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Controller;

use Dmstr\NeuronAiBundle\Anonymous\AnonymousAccessPolicyInterface;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousCreationRateLimiter;
use Dmstr\NeuronAiBundle\Anonymous\ClientAddressHasher;
use Dmstr\NeuronAiBundle\Anonymous\ShareToken;
use Dmstr\NeuronAiBundle\Conversation\MessageKind;
use Dmstr\NeuronAiBundle\Conversation\MessageStatus;
use Dmstr\NeuronAiBundle\Entity\Conversation;
use Dmstr\NeuronAiBundle\Entity\Message;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

/**
 * `GET /public/shares/{share}`: the read-only report of a public
 * conversation, addressed by its share id ({@see ShareToken}), without
 * credentials. Returns the language and the latest complete answer
 * (`content`, `structured`); `?kind=` limits it to an answer whose
 * `structured.kind` matches (e.g. a recommendation). Nothing else of the
 * conversation is shown: no questions, sources, tools or usage.
 *
 * 404 for an invalid share, a conversation that is gone or not public, an
 * agent that is no longer public, and when no answer matches. Every read
 * counts as one call of the client address on the agent's call limit.
 */
final class PublicShareController
{
    /** Message kinds that are an answer to the visitor. */
    public const array ANSWER_KINDS = [
        MessageKind::TEXT,
        MessageKind::SCHEMA,
        MessageKind::RULE_ANSWER,
        MessageKind::RULE_REFUSAL,
        MessageKind::INJECTION_REFUSAL,
        MessageKind::UNANSWERABLE_REFUSAL,
    ];

    public function __construct(
        private readonly ShareToken $shareToken,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClientAddressHasher $addressHasher,
        private readonly ?AnonymousAccessPolicyInterface $policy = null,
        private readonly ?AnonymousCreationRateLimiter $publicCallRateLimiter = null,
    ) {
    }

    public function report(Request $request, string $share): JsonResponse
    {
        $id = $this->shareToken->verify($share);
        $conversation = null === $id ? null : $this->entityManager->find(Conversation::class, Uuid::fromString($id));
        $agent = $conversation?->getAgentVersion()?->getAgent();
        if (null === $conversation || !$conversation->isPublicOrigin() || null === $agent || !$agent->isEnabled() || !$agent->isPublicAccess()) {
            throw new NotFoundHttpException('No report.');
        }

        $limit = $this->policy?->current()->forPublicAgent($agent)->publicCallsPerAddressAndHour;
        if (null !== $this->publicCallRateLimiter && null !== $limit) {
            $address = $request->getClientIp() ?? throw new BadRequestHttpException('The client address of the request is unknown.');
            $this->publicCallRateLimiter->consume($agent->getId().':'.$this->addressHasher->hash($address), $limit);
        }

        $kind = $request->query->get('kind');
        $answer = $this->latestAnswer($conversation, \is_string($kind) && '' !== $kind ? $kind : null)
            ?? throw new NotFoundHttpException('No report.');

        return new JsonResponse([
            'language' => $conversation->getLanguage(),
            'answer' => ['content' => $answer->getContent(), 'structured' => $answer->getStructured()],
        ], 200, ['Cache-Control' => 'no-store']);
    }

    private function latestAnswer(Conversation $conversation, ?string $kind): ?Message
    {
        $messages = $this->entityManager->getRepository(Message::class)->findBy(
            ['conversation' => $conversation, 'role' => Message::SPEAKER_ASSISTANT, 'status' => MessageStatus::COMPLETE],
            ['sequence' => 'DESC'],
        );

        foreach ($messages as $message) {
            if (!\in_array($message->getKind(), self::ANSWER_KINDS, true)) {
                continue;
            }
            $structured = $message->getStructured();
            if (null === $kind || (\is_array($structured) && ($structured['kind'] ?? null) === $kind)) {
                return $message;
            }
        }

        return null;
    }
}
