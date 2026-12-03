<?php

/**
 * Deterministic policy evaluator.
 *
 * Rules are evaluated in ascending priority; the first match wins. No match
 * falls back to the profile's default. The decision id is a hash of the
 * normalised input and policy version, so the same call always produces the
 * same id and a replay can prove the evaluator is deterministic.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Service\Policy;

use Nvoos\Core\Domain\ValueObject\Policy\PolicyDecision;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyRule;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;
use Nvoos\Core\Support\CanonicalJson;

final class PolicyEvaluator
{
    private PolicyConditionMatcher $matcher;

    public function __construct(?PolicyConditionMatcher $matcher = null)
    {
        $this->matcher = $matcher ?? new PolicyConditionMatcher();
    }

    /**
     * Evaluate one call against a profile.
     *
     * @param array<string, mixed> $context Reserved for host context; excluded from the decision id.
     */
    public function evaluate(
        PolicyProfile $profile,
        PolicySubject $subject,
        PolicyResource $resource,
        string $action,
        array $context = array()
    ): PolicyDecision {
        /** @var list<array{0: int, 1: PolicyRule}> $ordered */
        $ordered = array();

        foreach ($profile->rules as $index => $rule) {
            $ordered[] = array($index, $rule);
        }

        \usort(
            $ordered,
            static function (array $left, array $right): int {
                $byPriority = $left[1]->priority <=> $right[1]->priority;

                return 0 !== $byPriority ? $byPriority : $left[0] <=> $right[0];
            }
        );

        foreach ($ordered as $entry) {
            $rule = $entry[1];

            if (! $this->matcher->matches($rule->when, $subject, $resource, $action)) {
                continue;
            }

            return $this->decide(
                $profile,
                $subject,
                $resource,
                $action,
                $rule->effect,
                $rule->id,
                $rule->reason ?? \sprintf('Matched rule "%s".', $rule->id),
                $rule->obligations
            );
        }

        $effect = $profile->defaultEffect;
        $reason = PolicyProfile::DEFAULT_DENY === $effect
            ? 'No rule matched; default deny.'
            : 'No rule matched; default allow.';

        return $this->decide($profile, $subject, $resource, $action, $effect, null, $reason, array());
    }

    /**
     * @param array<string, mixed> $obligations
     */
    private function decide(
        PolicyProfile $profile,
        PolicySubject $subject,
        PolicyResource $resource,
        string $action,
        string $effect,
        ?string $ruleId,
        string $reason,
        array $obligations
    ): PolicyDecision {
        return new PolicyDecision(
            $effect,
            $ruleId,
            $reason,
            $obligations,
            $this->decisionId($profile, $subject, $resource, $action),
            $profile->version,
            $profile->profile
        );
    }

    private function decisionId(
        PolicyProfile $profile,
        PolicySubject $subject,
        PolicyResource $resource,
        string $action
    ): string {
        $payload = array(
            'policy'   => array(
                'version' => $profile->version,
                'profile' => $profile->profile,
                'default' => $profile->defaultEffect,
            ),
            'subject'  => array(
                'authenticated' => $subject->authenticated,
                'roles'         => $this->sorted($subject->roles),
                'scopes'        => $this->sorted($subject->scopes),
                'capabilities'  => $this->sorted($subject->capabilities),
                'tenant_id'     => $subject->tenantId,
                'attributes'    => $this->normaliseValue($subject->attributes),
            ),
            'resource' => array(
                'type'             => $resource->type,
                'id'               => $resource->id,
                'tier'             => $resource->tier,
                'capability_flags' => $this->sorted($resource->capabilityFlags),
                'connection_id'    => $resource->connectionId,
                'tenant_scoped'    => $resource->tenantScoped,
                'attributes'       => $this->normaliseValue($resource->attributes),
            ),
            'action'   => $action,
        );

        return 'dec_' . \substr(\hash('sha256', CanonicalJson::encode($payload)), 0, 32);
    }

    /**
     * @param list<string> $values
     *
     * @return list<string>
     */
    private function sorted(array $values): array
    {
        \sort($values, SORT_STRING);

        return \array_values($values);
    }

    private function normaliseValue(mixed $value): mixed
    {
        if (! \is_array($value)) {
            return $value;
        }

        if (\array_is_list($value)) {
            return \array_map(fn (mixed $item): mixed => $this->normaliseValue($item), $value);
        }

        \ksort($value, SORT_STRING);

        foreach ($value as $key => $item) {
            $value[$key] = $this->normaliseValue($item);
        }

        return $value;
    }
}
