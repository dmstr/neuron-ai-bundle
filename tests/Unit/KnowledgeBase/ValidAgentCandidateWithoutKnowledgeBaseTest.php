<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use Dmstr\NeuronAiBundle\Validator\ValidAgentCandidate;
use Dmstr\NeuronAiBundle\Validator\ValidAgentCandidateValidator;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

/**
 * The agent candidate (`POST /agents`, `PATCH /agents/{id}`) without the
 * knowledge base: collections are a violation at `candidate/collections`
 * (422 through the validation), a candidate without collections is valid,
 * and structure errors are reported alone as before.
 *
 * @extends ConstraintValidatorTestCase<ValidAgentCandidateValidator>
 */
final class ValidAgentCandidateWithoutKnowledgeBaseTest extends ConstraintValidatorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->setPropertyPath('candidate');
    }

    protected function createValidator(): ConstraintValidatorInterface
    {
        return new ValidAgentCandidateValidator(new KnowledgeBaseAvailability(false));
    }

    public function testCollectionsAreAViolation(): void
    {
        $this->validator->validate(['collections' => ['docs']] + Agent::candidateDefaults(), new ValidAgentCandidate());

        $violations = iterator_to_array($this->context->getViolations(), false);
        self::assertCount(1, $violations);
        self::assertInstanceOf(ConstraintViolationInterface::class, $violations[0]);
        self::assertSame('candidate/collections', $violations[0]->getPropertyPath());
        self::assertStringContainsString(KnowledgeBaseUnavailableException::MESSAGE, (string) $violations[0]->getMessage());
    }

    public function testACandidateWithoutCollectionsIsValid(): void
    {
        $this->validator->validate(Agent::candidateDefaults(), new ValidAgentCandidate());

        $this->assertNoViolation();
    }

    public function testStructureErrorsComeAlone(): void
    {
        $this->validator->validate(['collections' => ['docs'], 'unknown' => 1], new ValidAgentCandidate());

        $paths = array_map(
            static fn (ConstraintViolationInterface $violation): string => $violation->getPropertyPath(),
            iterator_to_array($this->context->getViolations(), false),
        );
        self::assertSame(['candidate'], $paths);
    }

    public function testWithTheKnowledgeBaseCollectionsAreNotChecked(): void
    {
        $validator = new ValidAgentCandidateValidator(new KnowledgeBaseAvailability(true));
        $validator->initialize($this->context);

        $validator->validate(['collections' => ['docs']] + Agent::candidateDefaults(), new ValidAgentCandidate());

        $this->assertNoViolation();
    }
}
