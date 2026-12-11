<?php

/**
 * Shared-state access guard — read/write asymmetry for tainted turns.
 *
 * The contagion model that motivates this guard says the dangerous channel is
 * not agent-to-agent speech but the shared tool layer: a poisoned read is
 * indistinguishable from a command once it is in the model's context. The
 * defence is not "inspect harder"; it is to make reads and writes asymmetric.
 * A turn that has consumed untrusted content may keep reading, but it may not
 * change state that another turn will later read.
 *
 * Two rules, both deny-only:
 *
 *  1. **Shape.** A tool that declares both `shared-state-read` and
 *     `shared-state-write` without `trusted-bridge` is refused outright. A tool
 *     that can read the namespace it writes is a confused deputy by
 *     construction; the estate has to say that it trusts the bridge.
 *  2. **Taint.** Once the turn has handled untrusted content, a tool that
 *     declares `shared-state-write` is refused unless it also declares
 *     `trusted-bridge`.
 *
 * The guard is a no-op when the turn carries no tracker, which is how the
 * feature stays off until a runtime wires one. It reads flags through
 * {@see CapabilityFlagResolution} for the same reason every other guard does:
 * one lookup order, one spelling.
 *
 * @package Nvoos\Core
 * @since   3.6.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Tool;

use Nvoos\Core\Application\Chat\TurnTrustTracker;
use Nvoos\Core\Domain\Contract\CapabilityFlagOverridesInterface;
use Nvoos\Core\Domain\Contract\ToolGuardInterface;
use Nvoos\Core\Domain\Contract\ToolResolverInterface;
use Nvoos\Core\Domain\Service\Safety\CapabilityFlagResolution;

final class SharedStateAccessGuard implements ToolGuardInterface
{
    public const FLAG_SHARED_READ    = 'shared-state-read';
    public const FLAG_SHARED_WRITE   = 'shared-state-write';
    public const FLAG_TRUSTED_BRIDGE = 'trusted-bridge';

    /**
     * Context key carrying the turn's {@see TurnTrustTracker}.
     */
    public const CONTEXT_KEY = 'turn_trust';

    /**
     * @param ToolResolverInterface              $tools          Resolver used to read a tool's flags.
     * @param bool                               $blockUndeclared Block undeclared tools on a tainted turn.
     * @param CapabilityFlagOverridesInterface|null $overrides   Administrator additions.
     */
    public function __construct(
        private readonly ToolResolverInterface $tools,
        private readonly bool $blockUndeclared = false,
        private readonly ?CapabilityFlagOverridesInterface $overrides = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function evaluate(string $slug, array $arguments, array $context): ?string
    {
        unset($arguments);

        $tool = $this->tools->get($slug);

        if (null === $tool) {
            // Unknown slugs are the registry's problem, not this guard's.
            return null;
        }

        $flags = CapabilityFlagResolution::resolve($slug, $tool, $this->overrides);

        $tracker = $context[ self::CONTEXT_KEY ] ?? null;
        $tainted = $tracker instanceof TurnTrustTracker && $tracker->isTainted();

                if (null === $flags) {
                    return $tainted && $this->blockUndeclared
                        ? sprintf(
                            'Tool "%s" is blocked because it declares no capability flags and this turn has handled untrusted content (%s).',
                            $slug,
                            $this->level($tracker)
                        )
                        : null;
                }

        $reads  = in_array(self::FLAG_SHARED_READ, $flags, true);
        $writes = in_array(self::FLAG_SHARED_WRITE, $flags, true);
        $bridge = in_array(self::FLAG_TRUSTED_BRIDGE, $flags, true);

        if ($reads && $writes && ! $bridge) {
            return sprintf(
                'Tool "%s" declares both %s and %s without %s; split the capability or declare the bridge.',
                $slug,
                self::FLAG_SHARED_READ,
                self::FLAG_SHARED_WRITE,
                self::FLAG_TRUSTED_BRIDGE
            );
        }

        if (! $tainted || ! $writes || $bridge) {
            return null;
        }

        return sprintf(
            'Tool "%s" writes shared state, but this turn has handled untrusted content (%s). Reads remain available; writes require a declared %s.',
            $slug,
            $this->level($tracker),
            self::FLAG_TRUSTED_BRIDGE
        );
    }

    private function level(?object $tracker): string
    {
        return $tracker instanceof TurnTrustTracker ? $tracker->level() : TurnTrustTracker::LEVEL_CLEAN;
    }
}
