<?php

/**
 * Whether a workflow may start for a contact again.
 *
 * `once` is the default: a contact runs a workflow at most once. `after_days`
 * allows a new run only after the window measured from the last start.
 * `always` allows every trigger. The host stores the last start; the policy is
 * shared so the simulator and the executor answer identically.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Workflow;

use DateTimeImmutable;
use InvalidArgumentException;

final class ReEntryPolicy
{
    public const MODE_ONCE       = 'once';
    public const MODE_AFTER_DAYS = 'after_days';
    public const MODE_ALWAYS     = 'always';

    public const MODES = array(self::MODE_ONCE, self::MODE_AFTER_DAYS, self::MODE_ALWAYS);

    /**
     * @param string                 $mode          One of MODES; unknown modes throw.
     * @param DateTimeImmutable|null $lastStartedAt Last run start, null for never.
     * @param DateTimeImmutable      $now           Clock.
     * @param int                    $afterDays     Window for after_days (floored at 1).
     */
    public static function allows(
        string $mode,
        ?DateTimeImmutable $lastStartedAt,
        DateTimeImmutable $now,
        int $afterDays = 1
    ): bool {
        $mode = strtolower(trim($mode));

        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException('Unknown re-entry mode.');
        }

        if (self::MODE_ALWAYS === $mode) {
            return true;
        }

        if (null === $lastStartedAt) {
            return true;
        }

        if (self::MODE_ONCE === $mode) {
            return false;
        }

        $days = max(1, $afterDays);
        $next = $lastStartedAt->modify("+{$days} days");

        return $now >= $next;
    }
}
