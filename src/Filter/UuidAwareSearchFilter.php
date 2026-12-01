<?php

// file generated with AI assistance: Claude Code - 2026-12-01 22:20:15 UTC

declare(strict_types=1);

namespace Dmstr\NeuronAiBundle\Filter;

use ApiPlatform\Doctrine\Common\Filter\SearchFilterInterface;
use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\IdentifiersExtractorInterface;
use ApiPlatform\Metadata\IriConverterInterface;
use ApiPlatform\Metadata\Operation;
use Dmstr\NeuronAiBundle\Doctrine\SqlPlatform;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PropertyAccess\PropertyAccessorInterface;
use Symfony\Component\Serializer\NameConverter\NameConverterInterface;
use Symfony\Component\Uid\Uuid;

/**
 * API Platform's {@see SearchFilter} for the bundle's resources, with the
 * values of UUID properties bound through the `uuid` type, so the filter
 * matches on PostgreSQL and MySQL alike. Declared like the stock filter:
 * `#[ApiFilter(UuidAwareSearchFilter::class, properties: [...])]`.
 *
 * The stock filter binds the value of a relation (`?agent=<uuid>`) or a
 * UUID field without a type: the plain UUID as the string of the request,
 * an IRI as the `Uuid` of the identifier, which ORM binds as its string.
 * The native `UUID` of PostgreSQL casts that string; the `BINARY(16)` of
 * MySQL compares it with the 16 bytes and matches nothing, without an
 * error. dmstr/api-platform-utils-bundle decorates every stock
 * `SearchFilter` service and re-binds `Uuid` values (the IRI case), but
 * leaves a plain UUID string as it is.
 *
 * This filter delegates to a stock `SearchFilter` with the same arguments
 * and then re-binds each parameter it added for a property whose column is
 * a UUID (a field of the type `uuid`, or a relation whose target has a
 * `uuid` identifier, nested properties included), when the parameter has
 * no explicit type and every value is a `Uuid` or an RFC 4122 string: one
 * value with the type `uuid`, a list through {@see SqlPlatform::uuidList()}.
 * Other parameters, e.g. a string field that holds a UUID like
 * `ownerSubject`, and values that are no UUID stay as the stock filter
 * bound them. A parameter is mapped to its property by the name the stock
 * filter gives it (`<field>_p<n>` of `QueryNameGenerator`).
 *
 * The constructor mirrors the service `api_platform.doctrine.orm.search_filter`;
 * API Platform autowires it from the `#[ApiFilter]` attribute.
 */
final class UuidAwareSearchFilter implements FilterInterface, SearchFilterInterface
{
    private readonly SearchFilter $inner;

    /**
     * @param array<string, string|null>|null $properties
     */
    public function __construct(
        ManagerRegistry $managerRegistry,
        #[Autowire(service: 'api_platform.iri_converter')]
        IriConverterInterface $iriConverter,
        #[Autowire(service: 'api_platform.property_accessor')]
        ?PropertyAccessorInterface $propertyAccessor = null,
        ?LoggerInterface $logger = null,
        private readonly ?array $properties = null,
        #[Autowire(service: 'api_platform.identifiers_extractor')]
        ?IdentifiersExtractorInterface $identifiersExtractor = null,
        #[Autowire(service: 'api_platform.name_converter')]
        ?NameConverterInterface $nameConverter = null,
    ) {
        $this->inner = new SearchFilter($managerRegistry, $iriConverter, $propertyAccessor, $logger, $properties, $identifiersExtractor, $nameConverter);
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $before = [];
        foreach ($queryBuilder->getParameters() as $parameter) {
            $before[$parameter->getName()] = true;
        }

        $this->inner->apply($queryBuilder, $queryNameGenerator, $resourceClass, $operation, $context);

        $uuidFields = null;
        foreach ($queryBuilder->getParameters() as $parameter) {
            $name = $parameter->getName();
            if (isset($before[$name]) || $parameter->typeWasSpecified() || 1 !== preg_match('/^(.+)_p\d+$/', $name, $match)) {
                continue;
            }
            $uuidFields ??= $this->uuidFields($queryBuilder, $resourceClass, $context);
            if (true !== ($uuidFields[$match[1]] ?? false)) {
                continue;
            }

            $value = $parameter->getValue();
            if (\is_array($value)) {
                $uuids = array_map(self::toUuid(...), $value);
                if ([] !== $uuids && !\in_array(null, $uuids, true)) {
                    $queryBuilder->setParameter($name, SqlPlatform::uuidList($queryBuilder->getEntityManager()->getConnection(), $uuids), SqlPlatform::UUID_LIST);
                }

                continue;
            }

            $uuid = self::toUuid($value);
            if (null !== $uuid) {
                $queryBuilder->setParameter($name, $uuid, UuidType::NAME);
            }
        }
    }

    public function getDescription(string $resourceClass): array
    {
        return $this->inner->getDescription($resourceClass);
    }

    /**
     * Whether the column a parameter of the stock filter compares is a
     * UUID, by the field name the parameter is named after. A field name
     * shared by a UUID and another property is not re-bound.
     *
     * @param array<string, mixed> $context
     *
     * @return array<string, bool>
     */
    private function uuidFields(QueryBuilder $queryBuilder, string $resourceClass, array $context): array
    {
        $properties = null !== $this->properties ? array_keys($this->properties) : array_keys((array) ($context['filters'] ?? []));
        $fields = [];
        foreach ($properties as $property) {
            $column = self::column($queryBuilder, $resourceClass, (string) $property);
            if (null === $column) {
                continue;
            }
            [$field, $isUuid] = $column;
            $field = str_replace('.', '_', $field);
            $fields[$field] = ($fields[$field] ?? true) && $isUuid;
        }

        return $fields;
    }

    /**
     * The field the stock filter compares for $property and whether its
     * column is a UUID; null when the property is not mapped.
     *
     * @return array{0: string, 1: bool}|null
     */
    private static function column(QueryBuilder $queryBuilder, string $resourceClass, string $property): ?array
    {
        $entityManager = $queryBuilder->getEntityManager();
        $metadata = $entityManager->getClassMetadata($resourceClass);
        $segments = explode('.', $property);
        $last = array_pop($segments);
        foreach ($segments as $segment) {
            if (!$metadata->hasAssociation($segment)) {
                return null;
            }
            $metadata = $entityManager->getClassMetadata($metadata->getAssociationTargetClass($segment));
        }

        if ($metadata->hasField($last)) {
            return [$last, UuidType::NAME === $metadata->getTypeOfField($last)];
        }
        if (!$metadata->hasAssociation($last)) {
            return null;
        }

        $target = $entityManager->getClassMetadata($metadata->getAssociationTargetClass($last));
        $identifier = $target->getIdentifierFieldNames()[0] ?? null;
        if (null === $identifier) {
            return null;
        }
        // As the stock filter: a to-many or inverse relation is joined and
        // compared by the identifier of the target.
        $field = $metadata->isCollectionValuedAssociation($last) || $metadata->isAssociationInverseSide($last) ? $identifier : $last;

        return [$field, self::isUuidIdentifier($target, $identifier)];
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private static function isUuidIdentifier(ClassMetadata $metadata, string $identifier): bool
    {
        return $metadata->hasField($identifier) && UuidType::NAME === $metadata->getTypeOfField($identifier);
    }

    private static function toUuid(mixed $value): ?Uuid
    {
        if ($value instanceof Uuid) {
            return $value;
        }

        return \is_string($value) && Uuid::isValid($value) ? Uuid::fromString($value) : null;
    }
}
