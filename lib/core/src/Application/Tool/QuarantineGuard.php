<?php

/**
 * Quarantine guard — deny write-class tools for a quarantined principal.
 *
 * Quarantine is the runtime's circuit breaker. The contagion model found it to
 * be the control with the largest effect on outbreak size: isolating one
 * compromised agent stops the shared-tool channel from carrying the payload
 * onward. It has to be cheap to apply and narrow in scope, so this guard:
 *
 *  - refuses **write-class** and high-risk tools for a quarantined principal;
 *  - leaves read-only tools working, so the assistant can still answer;
 *  - treats `probation` as the softer state: only destructive/irreversible
 *    tools are refused while an operator watches;
 *  - reads the principal from the tool context (`principal`, then
 *    `assistant_id`, then `agent_id`), and does nothing when there is none.
 *
 * Undeclared tools are refused by default. A quarantined principal running a
 * tool whose capabilities are unknown is exactly the case where "we could not
 * tell" must not be read as "probably a read".
 *
 * The guard never throws and never prompts. A quarantine that can be argued
 * with is not a quarantine.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Tool;

use Nvoos\Core\Application\Security\QuarantineRegistry;
use Nvoos\Core\Domain\Contract\CapabilityFlagOverridesInterface;
use Nvoos\Core\Domain\Contract\ToolGuardInterface;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;
use Nvoos\Core\Domain\Service\Safety\CapabilityFlagResolution;
use Nvoos\Core\Domain\Service\Safety\CapabilityFlagVocabulary;
use Nvoos\Core\Domain\ValueObject\QuarantineRecord;

final class QuarantineGuard implements ToolGuardInterface
{
    /**
     * Flags refused while a principal is on probation.
     *
     * Probation is meant to be workable: ordinary writes continue, but the
     * calls nobody can undo are held back.
     *
     * @var list<string>
     */
    public const PROBATION_GATED = array(
        'destructive',
        'data-destruction',
        'irreversible',
    );

    /**
     * @param QuarantineRegistry                 $registry        State and expiry.
     * @param ToolResolverInterface              $tools           Resolver used to read a tool's flags.
     * @param bool                               $blockUndeclared Refuse undeclared tools while isolated.
     * @param CapabilityFlagOverridesInterface|null $overrides    Administrator additions.
     */
    public function __construct(
        private readonly QuarantineRegistry $registry,
        private readonly ToolResolverInterface $tools,
        private readonly bool $blockUndeclared = true,
        private readonly ?CapabilityFlagOverridesInterface $overrides = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function evaluate(string $slug, array $arguments, array $context): ?string
    {
        unset($arguments);

        $principal = $this->principal($context);

        if ('' === $principal) {
            return null;
        }

        $state = $this->registry->state($principal);

        if (! in_array($state, array( QuarantineRecord::STATE_QUARANTINED, QuarantineRecord::STATE_PROBATION ), true)) {
            return null;
        }

        $tool = $this->tools->get($slug);

        if (null === $tool) {
            return null;
        }

        $flags = CapabilityFlagResolution::resolve($slug, $tool, $this->overrides);

        if (null === $flags) {
            return $this->blockUndeclared
                ? sprintf(
                    'Tool "%s" is blocked while principal "%s" is %s because it declares no capability flags.',
                    $slug,
                    $principal,
                    $state
                )
                : null;
        }

        $gated = QuarantineRecord::STATE_PROBATION === $state
            ? self::PROBATION_GATED
            : CapabilityFlagVocabulary::READ_ONLY_GATED;

        $hit = array_values(array_intersect($flags, CapabilityFlagVocabulary::normalise($gated)));

        if (array() === $hit) {
            return null;
        }

        return sprintf(
            'Tool "%s" is blocked while principal "%s" is %s (capability: %s). Release with `wp mcp-ai quarantine release %s`.',
            $slug,
            $principal,
            $state,
            implode(', ', $hit),
            $principal
        );
    }

    /**
     * Resolve the principal from the tool context.
     *
     * @param array<string,mixed> $context Tool context.
     */
    private function principal(array $context): string
    {
        foreach (array( 'principal', 'assistant_id', 'agent_id' ) as $key) {
            if (isset($context[ $key ]) && is_scalar($context[ $key ])) {
                $value = trim((string) $context[ $key ]);

                if ('' !== $value) {
                    return $value;
                }
            }
        }

        return '';
    }
}
