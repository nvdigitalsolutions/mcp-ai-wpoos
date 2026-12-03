<?php

/**
 * Claim policy guard — applies a policy profile as the final pre-dispatch gate.
 *
 * The evaluator is the pure half; this is the adapter that turns a tool call
 * plus its execution context into a {@see PolicySubject} and a
 * {@see PolicyResource}, and turns the resulting decision into the deny-only
 * shape {@see ToolGuardInterface} requires. Anything the guard cannot prove is
 * denied:
 *
 *   - an unauthenticated subject is denied;
 *   - a tenant-scoped call without a verified tenant claim is denied;
 *   - a tool whose capability flags are undeclared is denied when the profile
 *     contains a rule that reads those flags;
 *   - `require_approval` without a ticket store is denied.
 *
 * The tenant id is read from `$context['tenant_id']` only. A request header is
 * caller-controlled, and a policy decision made on a caller-controlled tenant
 * is not a tenant boundary.
 *
 * The guard runs after the `tools/pre_execute` waterfall and before the tool
 * body, like every other guard, so no listener can re-allow a denied call.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Tool;

use Nvoos\Core\Domain\Contract\ApprovalTicketInterface;
use Nvoos\Core\Domain\Contract\CapabilityFlagOverridesInterface;
use Nvoos\Core\Domain\Contract\ToolGuardInterface;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;
use Nvoos\Core\Domain\Service\Policy\PolicyEvaluator;
use Nvoos\Core\Domain\Service\Safety\CapabilityFlagResolution;
use Nvoos\Core\Domain\ValueObject\ApprovalRequest;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyDecision;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyProfile;
use Nvoos\Core\Domain\ValueObject\Policy\PolicyResource;
use Nvoos\Core\Domain\ValueObject\Policy\PolicySubject;

/**
 * Deny-only guard that delegates the decision to a validated policy profile.
 *
 * @since 3.0.0
 */
final class ClaimPolicyGuard implements ToolGuardInterface
{
    /**
     * @param PolicyProfile                       $profile   Validated profile to evaluate.
     * @param ToolResolverInterface|null          $tools     Resolver used to read capability flags.
     * @param ApprovalTicketInterface|null        $tickets   Ticket store for `require_approval`.
     * @param PolicyEvaluator                     $evaluator Pure evaluator.
     * @param string                              $resourceType Resource type reported to the policy.
     * @param bool                                $failClosedOnIncompleteSubject Deny when identity is incomplete.
     * @param CapabilityFlagOverridesInterface|null $overrides Administrator flag additions.
     */
    public function __construct(
        private readonly PolicyProfile $profile,
        private readonly ?ToolResolverInterface $tools = null,
        private readonly ?ApprovalTicketInterface $tickets = null,
        private readonly PolicyEvaluator $evaluator = new PolicyEvaluator(),
        private readonly string $resourceType = 'tool',
        private readonly bool $failClosedOnIncompleteSubject = true,
        private readonly ?CapabilityFlagOverridesInterface $overrides = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function evaluate(string $slug, array $arguments, array $context): ?string
    {
        $subject = $this->subjectFrom($context);

        if ($this->failClosedOnIncompleteSubject) {
            if (! $subject->authenticated) {
                return \sprintf('Tool "%s" denied: the call has no authenticated subject.', $slug);
            }

            if ($this->isTenantScoped($context) && null === $subject->tenantId) {
                return \sprintf(
                    'Tool "%s" denied: the call is tenant-scoped but carries no verified tenant claim.',
                    $slug
                );
            }
        }

        $flags = $this->capabilityFlags($slug, $context);

        if (null === $flags && $this->profileReadsCapabilityFlags()) {
            return \sprintf(
                'Tool "%s" denied: the policy profile reads capability flags but the tool declares none.',
                $slug
            );
        }

        $resourceAttributes = $context['resource_attributes'] ?? array();
        if (! \is_array($resourceAttributes)) {
            $resourceAttributes = array();
        }

        $resource = new PolicyResource(
            $this->resourceType,
            $slug,
            $this->stringOrNull($context['tier'] ?? null),
            $flags ?? array(),
            $this->stringOrNull($context['connection_id'] ?? null),
            $this->isTenantScoped($context),
            $resourceAttributes
        );

        $decision = $this->evaluator->evaluate($this->profile, $subject, $resource, 'execute');

        if ($decision->isAllowed()) {
            return null;
        }

        if ($decision->isDenied()) {
            return $this->denial($slug, $decision);
        }

        return $this->approval($slug, $arguments, $context, $decision);
    }

    /**
     * Normalise execution context into a policy subject.
     *
     * @param array<string, mixed> $context Execution context.
     */
    private function subjectFrom(array $context): PolicySubject
    {
        $attributes = $context['attributes'] ?? array();
        if (! \is_array($attributes)) {
            $attributes = array();
        }

        return new PolicySubject(
            $this->isAuthenticated($context),
            $this->stringList($context['roles'] ?? null),
            $this->stringList($context['scopes'] ?? null),
            $this->stringList($context['capabilities'] ?? null),
            $this->verifiedTenant($context),
            $attributes
        );
    }

    /**
     * Whether the token behind this call was validated.
     *
     * An explicit boolean wins; otherwise a positive user id or a non-empty
     * subject claim is the signal the host adapters provide.
     *
     * @param array<string, mixed> $context Execution context.
     */
    private function isAuthenticated(array $context): bool
    {
        if (isset($context['authenticated']) && \is_bool($context['authenticated'])) {
            return $context['authenticated'];
        }

        $userId = $context['user_id'] ?? null;

        if (\is_int($userId) && $userId > 0) {
            return true;
        }

        if (\is_string($userId) && \ctype_digit($userId) && (int) $userId > 0) {
            return true;
        }

        return isset($context['sub']) && \is_string($context['sub']) && '' !== \trim($context['sub']);
    }

    /**
     * The verified tenant claim, or null.
     *
     * @param array<string, mixed> $context Execution context.
     */
    private function verifiedTenant(array $context): ?string
    {
        $tenant = $context['tenant_id'] ?? null;

        if (! \is_string($tenant) || '' === \trim($tenant)) {
            return null;
        }

        return \trim($tenant);
    }

    /**
     * @param array<string, mixed> $context Execution context.
     */
    private function isTenantScoped(array $context): bool
    {
        return true === ($context['tenant_scoped'] ?? false);
    }

    /**
     * Effective capability flags for a tool.
     *
     * The resolver path is authoritative: a tool that declares no flags and has
     * no catalogue entry stays undeclared. Only when no resolver is bound does
     * the context supply flags directly (hosts that pre-resolve them).
     *
     * @param array<string, mixed> $context Execution context.
     *
     * @return list<string>|null Null when nothing declares anything.
     */
    private function capabilityFlags(string $slug, array $context): ?array
    {
        if (null !== $this->tools) {
            $tool = $this->tools->get($slug);

            if (null === $tool) {
                return null;
            }

            return CapabilityFlagResolution::resolve($slug, $tool, $this->overrides);
        }

        $declared = CapabilityFlagResolution::resolve($slug, null, $this->overrides);

        if (null !== $declared) {
            return $declared;
        }

        $flags = $this->stringList($context['capability_flags'] ?? null);

        return array() === $flags ? null : $flags;
    }

    /**
     * Whether any rule reads `resource.capability_flags`.
     *
     * Undeclared flags are only a hazard when a rule depends on them: a `none`
     * condition over an unknown set would otherwise read as safe.
     */
    private function profileReadsCapabilityFlags(): bool
    {
        foreach ($this->profile->rules as $rule) {
            foreach (\array_keys($rule->when) as $path) {
                if ('resource.capability_flags' === $path) {
                    return true;
                }
            }
        }

        return false;
    }

    private function denial(string $slug, PolicyDecision $decision): string
    {
        return \sprintf(
            'Tool "%s" denied by policy "%s" (rule %s): %s',
            $slug,
            $decision->profile,
            $decision->ruleId ?? 'default',
            $decision->reason
        );
    }

    /**
     * @param array<string, mixed> $arguments Tool arguments.
     * @param array<string, mixed> $context   Execution context.
     */
    private function approval(string $slug, array $arguments, array $context, PolicyDecision $decision): ?string
    {
        if (null === $this->tickets) {
            return \sprintf(
                'approval_required: tool "%s" cannot run because no approval ticket store is bound (rule %s).',
                $slug,
                $decision->ruleId ?? 'default'
            );
        }

        $request = new ApprovalRequest(
            $slug,
            $arguments,
            $this->requesterId($context),
            $this->stringOrNull($context['session_id'] ?? null),
            $decision->reason
        );

        if ($this->tickets->consume($request)) {
            return null;
        }

        $ticketId = $this->tickets->request($request);

        return \sprintf(
            'approval_required: tool "%s" (ticket %s): %s',
            $slug,
            $ticketId,
            $decision->reason
        );
    }

    /**
     * @param array<string, mixed> $context Execution context.
     */
    private function requesterId(array $context): ?int
    {
        $userId = $context['user_id'] ?? null;

        if (\is_int($userId) && $userId > 0) {
            return $userId;
        }

        if (\is_string($userId) && \ctype_digit($userId) && (int) $userId > 0) {
            return (int) $userId;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! \is_array($value)) {
            return array();
        }

        $out = array();

        foreach ($value as $item) {
            if (\is_string($item) && '' !== \trim($item)) {
                $out[] = $item;
            }
        }

        return \array_values($out);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return \is_string($value) && '' !== \trim($value) ? $value : null;
    }
}
