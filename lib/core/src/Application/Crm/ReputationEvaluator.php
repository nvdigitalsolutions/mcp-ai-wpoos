<?php

/**
 * Reads an identity's counters and applies the shared policy.
 *
 * The evaluator is the one place a host asks "may this identity send, and at
 * what cap?". A paused identity can still read its report; the verdict carries
 * the action so the caller can decide whether to persist the pause.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\ReputationStoreInterface;
use Nvoos\Core\Domain\Contract\SendingIdentityStoreInterface;
use Nvoos\Core\Domain\Crm\ReputationPolicy;

final class ReputationEvaluator
{
    public function __construct(
        private readonly SendingIdentityStoreInterface $identities,
        private readonly ReputationStoreInterface $reputation,
        private readonly ReputationPolicy $policy,
    ) {
    }

    /**
     * @param int $days Window in days.
     * @return array<string, mixed>
     */
    public function evaluate(string $identityId, int $days = 7): array
    {
        $identity = $this->identities->getIdentity($identityId);

        if (null === $identity) {
            throw new InvalidArgumentException('No sending identity with that id exists.');
        }

        $days    = max(1, min(90, $days));
        $metrics = $this->reputation->metrics($identityId, $days);

        return array(
            'identity' => $identity->toArray(),
            'days'     => $days,
            'metrics'  => $metrics,
            'verdict'  => $this->policy->evaluate($metrics, $identity->dailyCap),
        );
    }
}
