<?php

/**
 * Rate-limit storage port.
 *
 * The counter is host state: the Forge Bridge uses a transient, a different
 * host might use Redis or a table. The gate only needs "count this hit and tell
 * me where the window stands", so that is the whole interface.
 *
 * @package Nvoos\FormsCore
 * @since   0.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\FormsCore\Port;

/**
 * Counts hits per key inside a sliding window.
 */
interface RateLimitStore
{
    /**
     * Record one hit and return the window state.
     *
     * The returned `count` INCLUDES the hit being recorded: a limit of 5 means
     * the fifth request is allowed and the sixth is refused.
     *
     * @param string $key           Bucket key (the resolved client address).
     * @param int    $windowSeconds Window length.
     * @return array{count: int, reset_in: int} Count so far and seconds until reset.
     */
    public function hit(string $key, int $windowSeconds): array;
}
