<?php

/**
 * Clock port.
 *
 * The timestamp gate is a pure function of "now", so "now" is injected. Calling
 * `time()` inside the core would make the gate untestable at a boundary and
 * would put a side effect in a package that claims to have none.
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
 * Supplies the current time.
 */
interface Clock
{
    /**
     * Current Unix time in milliseconds.
     *
     * Milliseconds, not seconds, because the browser carries `Date.now()` and
     * converting at the boundary loses the sub-second ordering the freshness
     * window is expressed in.
     *
     * @return int
     */
    public function nowMs(): int;
}
