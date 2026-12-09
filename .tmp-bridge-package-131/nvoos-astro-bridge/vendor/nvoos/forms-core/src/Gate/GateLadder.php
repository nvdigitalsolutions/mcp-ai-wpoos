<?php

/**
 * The ordered gate ladder — first failure wins.
 *
 * Order is not incidental. A cross-site request must be refused before a
 * rate-limit bucket is charged; a captcha must not be solved before the origin
 * is trusted. The ladder makes that order explicit and testable instead of
 * leaving it implied by the line ordering of one very long method.
 *
 * Gates are injected as callables keyed by a stable name, so a verdict can be
 * attributed to the gate that produced it — which is what the conformance table
 * asserts against.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Gate;

use Nvoos\FormsCore\Config\IngressConfig;
use Nvoos\FormsCore\Http\RequestSnapshot;
use Nvoos\FormsCore\Http\Verdict;
use UnexpectedValueException;

/**
 * Sequential evaluation with a first-failure short circuit.
 */
final class GateLadder
{
    /**
     * Gate name to `callable(RequestSnapshot, IngressConfig): Verdict`.
     *
     * @var array<string,callable>
     */
    private $gates;

    /**
     * Constructor.
     *
     * @param array<string,callable> $gates Gate name to evaluator.
     *
     * @throws UnexpectedValueException When a gate is not callable.
     */
    public function __construct(array $gates)
    {
        foreach ($gates as $name => $gate) {
            if (! is_callable($gate)) {
                throw new UnexpectedValueException(sprintf('Gate "%s" is not callable.', (string) $name));
            }
        }

        $this->gates = $gates;
    }

    /**
     * Run every gate in order and return the first non-allow verdict.
     *
     * A gate that returns something other than a Verdict is a programming
     * error, and the ladder fails closed rather than letting the request
     * continue on an unexamined path.
     *
     * @param RequestSnapshot $request Request parts.
     * @param IngressConfig   $config  Ladder configuration.
     * @return Verdict
     */
    public function evaluate(RequestSnapshot $request, IngressConfig $config): Verdict
    {
        foreach ($this->gates as $gate) {
            $verdict = call_user_func($gate, $request, $config);

            if (! $verdict instanceof Verdict) {
                return Verdict::reject('gate_error', 500);
            }

            if (Verdict::ALLOW !== $verdict->kind()) {
                return $verdict;
            }
        }

        return Verdict::allow();
    }

    /**
     * Gate names, in evaluation order.
     *
     * @return string[]
     */
    public function names(): array
    {
        return array_keys($this->gates);
    }
}
