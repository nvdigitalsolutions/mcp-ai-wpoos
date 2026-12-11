<?php

/**
 * WaitUntil computation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Workflow;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Nvoos\Core\Domain\Workflow\WaitUntil;
use PHPUnit\Framework\TestCase;

final class WaitUntilTest extends TestCase
{
    public function test_a_duration_is_clamped(): void
    {
        $from = new DateTimeImmutable('2026-06-03 00:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-03 01:00:00', WaitUntil::after($from, 3600)->format('Y-m-d H:i:s'));
        $this->assertSame('2026-06-03 00:00:00', WaitUntil::after($from, -50)->format('Y-m-d H:i:s'));
        $this->assertSame('2027-06-03 00:00:00', WaitUntil::after($from, WaitUntil::MAX_SECONDS + 999)->format('Y-m-d H:i:s'));
    }

    public function test_an_absolute_time_is_read_in_the_fallback_timezone(): void
    {
        $utc = WaitUntil::at('2026-06-01 10:00:00', new DateTimeZone('Europe/Zurich'));

        // June is CEST (UTC+2).
        $this->assertSame('2026-06-01 08:00:00', $utc->format('Y-m-d H:i:s'));
    }

    public function test_an_invalid_timestamp_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        WaitUntil::at('not-a-date');
    }

    public function test_before_the_window_resumes_at_the_opening(): void
    {
        $now = new DateTimeImmutable('2026-06-03 08:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-03 09:00:00', WaitUntil::nextBusinessWindow($now, 'UTC')->format('Y-m-d H:i:s'));
    }

    public function test_inside_the_window_resumes_now(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-03 10:00:00', WaitUntil::nextBusinessWindow($now, 'UTC')->format('Y-m-d H:i:s'));
    }

    public function test_after_the_window_resumes_the_next_weekday(): void
    {
        $now = new DateTimeImmutable('2026-06-03 18:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-04 09:00:00', WaitUntil::nextBusinessWindow($now, 'UTC')->format('Y-m-d H:i:s'));
    }

    public function test_a_friday_evening_resumes_on_monday(): void
    {
        $now = new DateTimeImmutable('2026-06-05 18:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-08 09:00:00', WaitUntil::nextBusinessWindow($now, 'UTC')->format('Y-m-d H:i:s'));
    }

    public function test_a_saturday_resumes_on_monday(): void
    {
        $now = new DateTimeImmutable('2026-06-06 12:00:00', new DateTimeZone('UTC'));

        $this->assertSame('2026-06-08 09:00:00', WaitUntil::nextBusinessWindow($now, 'UTC')->format('Y-m-d H:i:s'));
    }

    public function test_the_window_is_interpreted_in_the_contact_timezone(): void
    {
        $now = new DateTimeImmutable('2026-06-03 06:30:00', new DateTimeZone('UTC'));

        // 08:30 in Zurich; the window opens at 09:00 local = 07:00 UTC.
        $this->assertSame(
            '2026-06-03 07:00:00',
            WaitUntil::nextBusinessWindow($now, 'Europe/Zurich')->format('Y-m-d H:i:s')
        );
    }

    public function test_an_invalid_window_is_refused(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00', new DateTimeZone('UTC'));

        $this->expectException(InvalidArgumentException::class);

        WaitUntil::nextBusinessWindow($now, 'UTC', '17:00', '09:00');
    }
}
