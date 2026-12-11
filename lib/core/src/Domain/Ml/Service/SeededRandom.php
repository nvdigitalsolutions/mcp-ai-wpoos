<?php

/**
 * Seeded randomness for deterministic ML diagnostics.
 *
 * The benchmark and the degradation suite must produce identical output for
 * identical input, so every draw comes from a `Random\Randomizer` seeded by
 * the caller. No global `mt_srand()`: two diagnostics running in one request
 * would otherwise reseed each other.
 *
 * `getInt()` is used instead of `getFloat()` because the latter is PHP 8.3+
 * and `lib/core` supports 8.2.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Random\Engine\Mt19937;
use Random\Randomizer;

final class SeededRandom
{
    public const DEFAULT_SEED = 42;

    private const SCALE = 1_000_000;

    public static function randomizer(?int $seed = null): Randomizer
    {
        return new Randomizer(new Mt19937($seed ?? self::DEFAULT_SEED));
    }

    /**
     * Uniform draw in [0, 1].
     */
    public static function uniform(Randomizer $randomizer): float
    {
        return $randomizer->getInt(0, self::SCALE) / self::SCALE;
    }

    /**
     * Standard normal draw (Box–Muller).
     */
    public static function gaussian(Randomizer $randomizer): float
    {
        $u1 = max(1.0e-7, self::uniform($randomizer));
        $u2 = self::uniform($randomizer);

        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }
}
