<?php

// file generated with AI assistance: Claude Code - 2026-12-01 20:31:02 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Tests\Unit\KnowledgeBase;

use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Post;
use Dmstr\ApiPlatformUtils\Service\UuidResolver;
use Dmstr\NeuronAiBundle\Agent\AgentConfigurationValidator;
use Dmstr\NeuronAiBundle\Agent\AgentPreviewFactory;
use Dmstr\NeuronAiBundle\Agent\AgentReferenceResolver;
use Dmstr\NeuronAiBundle\Conversation\ConversationReferences;
use Dmstr\NeuronAiBundle\Entity\Agent;
use Dmstr\NeuronAiBundle\Entity\AgentVersion;
use Dmstr\NeuronAiBundle\Entity\EvalRun;
use Dmstr\NeuronAiBundle\Evaluation\BatchRunner;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseAvailability;
use Dmstr\NeuronAiBundle\Knowledge\KnowledgeBaseUnavailableException;
use Dmstr\NeuronAiBundle\Mcp\McpConnectionResolver;
use Dmstr\NeuronAiBundle\Provider\ModelAvailabilityCheck;
use Dmstr\NeuronAiBundle\Provider\ModelListerInterface;
use Dmstr\NeuronAiBundle\Provider\ProviderModelResolver;
use Dmstr\NeuronAiBundle\State\EvalRunStartProcessor;
use Dmstr\NeuronAiBundle\State\InputBodyValidator;
use Dmstr\OpenApiJsonSchema\Service\OperationInputSchemaResolver;
use Dmstr\SymfonyJobQueue\Entity\Job;
use Dmstr\SymfonyJobQueue\Service\JobQueueService;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Uid\Uuid;

/**
 * `POST /eval_runs/start` (`EvalRun/start.input.json`) without the
 * knowledge base: mode `retrieval`, a retrieval-only run and a version with
 * knowledge collections answer 422 with the knowledge-base message before
 * a run or a job exists; an agent run on a version without collections
 * starts as before.
 */
final class EvalRunStartWithoutKnowledgeBaseTest extends TestCase
{
    private const string ENTITY_ROOT = __DIR__.'/../../../src/Entity';
    private const string COLLECTION = '0199a1b2-0000-7000-8000-0000000000c1';

    /** @var list<AgentVersion> */
    private array $versions = [];

    /** @var list<object> */
    private array $persisted = [];

    /** @var list<string> */
    private array $dispatched = [];

    /**
     * @return iterable<string, array{0: list<string>, 1: array<string, mixed>}>
     */
    public static function refusedStarts(): iterable
    {
        yield 'version with collections, derived mode' => [[self::COLLECTION], []];
        yield 'version with collections, mode agent' => [[self::COLLECTION], ['mode' => BatchRunner::MODE_AGENT]];
        yield 'mode retrieval' => [[], ['mode' => BatchRunner::MODE_RETRIEVAL]];
        yield 'retrieval only' => [[], ['retrievalOnly' => true]];
        yield 'retrieval only on a version with collections' => [[self::COLLECTION], ['retrievalOnly' => true]];
    }

    /**
     * @param list<string>         $collections
     * @param array<string, mixed> $body
     */
    #[DataProvider('refusedStarts')]
    public function testRefusedWithoutTheKnowledgeBase(array $collections, array $body): void
    {
        $version = $this->version($collections);

        try {
            $this->start(['agentVersion' => '/api/agent_versions/'.$version->getId()] + $body);
            self::fail('Expected a 422.');
        } catch (KnowledgeBaseUnavailableException $e) {
            self::assertSame(422, $e->getStatusCode());
            self::assertSame(KnowledgeBaseUnavailableException::MESSAGE, $e->getMessage());
        }

        self::assertSame([], $this->persisted);
        self::assertSame([], $this->dispatched);
    }

    public function testAnAgentRunWithoutCollectionsStarts(): void
    {
        $version = $this->version([]);

        $run = $this->start(['agentVersion' => '/api/agent_versions/'.$version->getId()]);

        self::assertSame(BatchRunner::MODE_AGENT, $run->getMode());
        self::assertSame([EvalRun::JOB_TYPE_START], $this->dispatched);
    }

    /**
     * @param list<string> $collections
     */
    private function version(array $collections): AgentVersion
    {
        $agent = new Agent()->setName('Agent')->setSlug('eval-agent');
        $version = new AgentVersion($agent, 1, ['collections' => $collections] + Agent::candidateDefaults(), 'test-admin');
        $agent->setCurrentVersion($version);
        $this->versions[] = $version;

        return $version;
    }

    /**
     * @param array<string, mixed> $body
     */
    private function start(array $body): EvalRun
    {
        $request = Request::create('/api/eval_runs/start', 'POST', content: json_encode($body, \JSON_THROW_ON_ERROR));

        return $this->processor()->process(null, new Post(name: EvalRun::OPERATION_START), [], ['request' => $request]);
    }

    private function processor(): EvalRunStartProcessor
    {
        $questions = $this->createStub(EntityRepository::class);
        $questions->method('count')->willReturn(2);

        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getRepository')->willReturn($questions);
        $entityManager->method('find')->willReturnCallback(function (string $class, mixed $id): ?AgentVersion {
            foreach ($this->versions as $version) {
                if ($id instanceof Uuid && $version->getId()->equals($id)) {
                    return $version;
                }
            }

            return null;
        });
        $entityManager->method('persist')->willReturnCallback(function (object $entity): void {
            $this->persisted[] = $entity;
        });

        $jobQueue = $this->createStub(JobQueueService::class);
        $jobQueue->method('createAndDispatch')->willReturnCallback(function (string $type, array $input): Job {
            $this->dispatched[] = $type;

            return new Job()->setType($type)->setInputData($input);
        });

        $tokenStorage = new TokenStorage();
        $tokenStorage->setToken(new UsernamePasswordToken(new InMemoryUser('eval-admin', null, ['ROLE_EVAL_ADMIN']), 'api', ['ROLE_EVAL_ADMIN']));

        $iriConverter = $this->createStub(IriConverterInterface::class);
        $uuidResolver = $this->createStub(UuidResolver::class);
        $connectionResolver = new McpConnectionResolver($entityManager, $iriConverter, $uuidResolver);
        $knowledgeBase = new KnowledgeBaseAvailability(false);

        return new EvalRunStartProcessor(
            new InputBodyValidator(new OperationInputSchemaResolver([], [[self::ENTITY_ROOT, 'Dmstr\\NeuronAiBundle\\Entity']])),
            $entityManager,
            $jobQueue,
            $tokenStorage,
            new AgentReferenceResolver($entityManager),
            new AgentPreviewFactory($entityManager, new AgentConfigurationValidator(
                new ProviderModelResolver($iriConverter, $uuidResolver),
                new ModelAvailabilityCheck($this->createStub(ModelListerInterface::class)),
                new ConversationReferences($entityManager, $connectionResolver, $knowledgeBase),
                $connectionResolver,
                $entityManager,
            )),
            $knowledgeBase,
        );
    }
}
