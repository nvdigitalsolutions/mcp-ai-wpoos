<?php

/**
 * Per-identity delivery counters.
 *
 * The host owns the raw events; this contract is the read model the reputation
 * policy consumes. A host that cannot count returns zeros, which the policy
 * treats as insufficient data, never as a good score.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

interface ReputationStoreInterface
{
    /**
     * @param string $identityId Identity id.
     * @param int    $days       Window in days.
     * @return array{sent: int, complaints: int, bounces: int}
     */
    public function metrics(string $identityId, int $days = 7): array;
}
