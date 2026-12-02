<?php

// file generated with AI assistance: Claude Code - 2026-12-02 13:10:00 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousConversationCreator;
use Dmstr\NeuronAiBundle\Anonymous\AnonymousConversationResult;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * `POST /public/agents/{slug}/conversations` (`conversation_public_agent`):
 * an anonymous conversation with a public agent
 * ({@see AnonymousConversationCreator::createForPublicAgent()}). The body is
 * optional: `{"language": "de"}` sets the language of the conversation (one
 * of the agent's `languages`, else 422); everything else is ignored.
 *
 * @implements ProcessorInterface<mixed, AnonymousConversationResult>
 */
final class PublicAgentConversationCreateProcessor implements ProcessorInterface
{
    public const string URI_VARIABLE = 'slug';

    public function __construct(
        private readonly AnonymousConversationCreator $creator,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AnonymousConversationResult
    {
        $request = $context['request'] ?? null;
        $request = $request instanceof Request ? $request : null;

        return $this->creator->createForPublicAgent(
            (string) ($uriVariables[self::URI_VARIABLE] ?? ''),
            $request?->getClientIp(),
            self::language($request),
        );
    }

    /**
     * @throws BadRequestHttpException for a body that is not a JSON object or a language that is not a string
     */
    private static function language(?Request $request): ?string
    {
        $body = trim((string) $request?->getContent());
        if ('' === $body) {
            return null;
        }

        try {
            $data = json_decode($body, true, 8, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new BadRequestHttpException('The body must be a JSON object.');
        }
        if (!\is_array($data)) {
            throw new BadRequestHttpException('The body must be a JSON object.');
        }

        $language = $data['language'] ?? null;
        if (null !== $language && (!\is_string($language) || '' === trim($language))) {
            throw new BadRequestHttpException('language must be a non-empty string.');
        }

        return null === $language ? null : trim($language);
    }
}
