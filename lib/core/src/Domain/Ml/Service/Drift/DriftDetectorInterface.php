<?php

/**
 * Drift detector contract.
 *
 * A detector answers one question: has the distribution moved? Implementations
 * are pure — they read the request and return a signal — so they can be
 * composed, benchmarked, and selected per model without shared state.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

interface DriftDetectorInterface
{
    /**
     * Stable identifier used in settings, measurement context, and the
     * benchmark output.
     */
    public function name(): string;

    /**
     * Evaluate one request.
     *
     * Returns a `no_signal` result rather than throwing when the request does
     * not carry what this detector needs.
     */
    public function detect(DriftRequest $request): DriftSignal;
}
