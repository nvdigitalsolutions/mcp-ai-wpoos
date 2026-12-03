<?php

/**
 * Evaluates a rule's condition map against a subject, resource, and action.
 *
 * Paths are explicit (`subject.*`, `resource.*`, `action`), operators are
 * closed (`any`, `none`, `contains`, `in`, `exists`), and all entries in a
 * condition map must match. Capability flags are matched through the shared
 * vocabulary, so spelling drift cannot change a decision.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Policy;

use Nvoos\Core\Domain\Service\Safety\CapabilityFlagVocabulary;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;

final class PolicyConditionMatcher
{
    /**
     * @param array<string, mixed> $when     Condition map.
     * @param PolicySubject        $subject  Normalised claims.
     * @param PolicyResource       $resource Resource under evaluation.
     * @param string               $action   Action name.
     */
    public function matches(array $when, PolicySubject $subject, PolicyResource $resource, string $action): bool
    {
        foreach ($when as $path => $condition) {
            if (! \is_string($path) || ! \is_array($condition)) {
                return false;
            }

            $actual = $this->resolve($path, $subject, $resource, $action);

            if (! $this->matchCondition($actual, $condition, 'resource.capability_flags' === $path)) {
                return false;
            }
        }

        return true;
    }

    private function resolve(string $path, PolicySubject $subject, PolicyResource $resource, string $action): mixed
    {
        switch ($path) {
            case 'subject.authenticated':
                return $subject->authenticated;
            case 'subject.roles':
                return $subject->roles;
            case 'subject.scopes':
                return $subject->scopes;
            case 'subject.capabilities':
                return $subject->capabilities;
            case 'subject.tenant_id':
                return $subject->tenantId;
            case 'resource.type':
                return $resource->type;
            case 'resource.id':
                return $resource->id;
            case 'resource.tier':
                return $resource->tier;
            case 'resource.capability_flags':
                return $resource->capabilityFlags;
            case 'resource.connection_id':
                return $resource->connectionId;
            case 'resource.tenant_scoped':
                return $resource->tenantScoped;
            case 'action':
                return $action;
        }

        if (\str_starts_with($path, 'subject.')) {
            return $subject->attributes[\substr($path, 8)] ?? null;
        }

        if (\str_starts_with($path, 'resource.')) {
            return $resource->attributes[\substr($path, 9)] ?? null;
        }

        return null;
    }

    /**
     * @param array<mixed> $condition Condition map with exactly one operator.
     */
    private function matchCondition(mixed $actual, array $condition, bool $normaliseFlags): bool
    {
        $operators = \array_keys($condition);

        if (1 !== \count($operators)) {
            return false;
        }

        $operator = $operators[0];

        if (! \is_string($operator)) {
            return false;
        }

        $expected = $condition[$operator];

        if ('exists' === $operator) {
            return \is_bool($expected) && (null !== $actual) === $expected;
        }

        if ($normaliseFlags && \is_array($expected)) {
            $strings  = \array_values(\array_filter($expected, static fn (mixed $value): bool => \is_string($value)));
            $expected = CapabilityFlagVocabulary::normalise($strings);
        }

        switch ($operator) {
            case 'any':
            case 'in':
                return \is_array($expected) && $this->anyMatch($actual, $expected);
            case 'none':
                return \is_array($expected) && ! $this->anyMatch($actual, $expected);
            case 'contains':
                return $this->contains($actual, $expected);
            default:
                return false;
        }
    }

    /**
     * @param array<mixed> $expected Allowed values.
     */
    private function anyMatch(mixed $actual, array $expected): bool
    {
        if (\is_array($actual)) {
            foreach ($actual as $value) {
                if (\in_array($value, $expected, true)) {
                    return true;
                }
            }

            return false;
        }

        if (null === $actual) {
            return false;
        }

        return \in_array($actual, $expected, true);
    }

    private function contains(mixed $actual, mixed $expected): bool
    {
        if (\is_array($actual)) {
            return \in_array($expected, $actual, true);
        }

        if (\is_string($actual) && \is_string($expected)) {
            return \str_contains($actual, $expected);
        }

        return false;
    }
}
