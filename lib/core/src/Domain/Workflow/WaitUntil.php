<?php

/**
 * Computes when a workflow should resume.
 *
 * Three forms are supported: a relative duration, an absolute timestamp, and
 * the next business-hours window in the contact's timezone. The computation is
 * pure and returns a UTC instant; scheduling is the host's job.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Workflow;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class WaitUntil
{
    /** One year; a longer wait is a scheduling mistake, not a pause. */
    public const MAX_SECONDS = 31536000;

    /**
     * Resume a duration after a node completed.
     */
    public static function after(DateTimeImmutable $from, int $seconds): DateTimeImmutable
    {
        $seconds = max(0, min(self::MAX_SECONDS, $seconds));

        return $from->setTimezone(new DateTimeZone('UTC'))->modify("+{$seconds} seconds");
    }

    /**
     * Resume at an absolute instant, interpreted in the fallback timezone when
     * the string carries no offset.
     */
    public static function at(string $iso, ?DateTimeZone $fallback = null): DateTimeImmutable
    {
        try {
            $instant = new DateTimeImmutable($iso, $fallback);
        } catch (\Exception $exception) {
            throw new InvalidArgumentException('The wait timestamp is not a valid date.', 0, $exception);
        }

        return $instant->setTimezone(new DateTimeZone('UTC'));
    }

    /**
     * The next moment the window is open: `now` when it is already open,
     * otherwise the next opening within eight days.
     *
     * @param list<int> $weekdays ISO-8601 weekday numbers (1 = Monday).
     */
    public static function nextBusinessWindow(
        DateTimeImmutable $now,
        string $timezone,
        string $start = '09:00',
        string $end = '17:00',
        array $weekdays = array( 1, 2, 3, 4, 5 )
    ): DateTimeImmutable {
        try {
            $tz = new DateTimeZone($timezone);
        } catch (\Exception $exception) {
            throw new InvalidArgumentException('The workflow timezone is not valid.', 0, $exception);
        }

        [ $startHour, $startMinute ] = self::clock($start);
        [ $endHour, $endMinute ]     = self::clock($end);

        if (( $endHour * 60 + $endMinute ) <= ( $startHour * 60 + $startMinute )) {
            throw new InvalidArgumentException('The business window end must be after its start.');
        }

        $weekdays = array_values(array_unique(array_filter(
            array_map('intval', $weekdays),
            static fn (int $day): bool => $day >= 1 && $day <= 7
        )));

        if (array() === $weekdays) {
            throw new InvalidArgumentException('A business window needs at least one weekday.');
        }

        $local = $now->setTimezone($tz);

        for ($offset = 0; $offset < 8; $offset++) {
            $date = $local->modify("+{$offset} days");

            if (! in_array((int) $date->format('N'), $weekdays, true)) {
                continue;
            }

            $open  = $date->setTime($startHour, $startMinute);
            $close = $date->setTime($endHour, $endMinute);

            // Today: resume now when the window is open, otherwise at its
            // opening. The first allowed weekday after today resumes at its
            // opening; carrying today's clock time into that day was the bug.
            if (0 === $offset) {
                if ($local < $open) {
                    return $open->setTimezone(new DateTimeZone('UTC'));
                }

                if ($local < $close) {
                    return $local->setTimezone(new DateTimeZone('UTC'));
                }

                continue;
            }

            return $open->setTimezone(new DateTimeZone('UTC'));
        }

        throw new InvalidArgumentException('No business window is open in the next seven days.');
    }

    /**
     * @return array{0: int, 1: int}
     */
    private static function clock(string $value): array
    {
        if (1 !== preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $value, $matches)) {
            throw new InvalidArgumentException('A business window time must be HH:MM (24-hour).');
        }

        return array( (int) $matches[1], (int) $matches[2] );
    }
}
