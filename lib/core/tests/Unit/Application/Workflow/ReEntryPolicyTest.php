<?php

/**
 * ReEntryPolicy contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Workflow;

use DateTimeImmutable;
use InvalidArgumentException;
use Nvoos\Core\Application\Workflow\ReEntryPolicy;
use PHPUnit\Framework\TestCase;

final class ReEntryPolicyTest extends TestCase
{
    public function test_once_allows_a_first_run_only(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00');

        $this->assertTrue(ReEntryPolicy::allows(ReEntryPolicy::MODE_ONCE, null, $now));
        $this->assertFalse(ReEntryPolicy::allows(ReEntryPolicy::MODE_ONCE, $now->modify('-1 year'), $now));
    }

    public function test_always_allows_every_run(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00');

        $this->assertTrue(ReEntryPolicy::allows(ReEntryPolicy::MODE_ALWAYS, $now->modify('-1 hour'), $now, 30));
    }

    public function test_after_days_waits_for_the_window(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00');

        $this->assertFalse(ReEntryPolicy::allows(ReEntryPolicy::MODE_AFTER_DAYS, $now->modify('-2 days'), $now, 3));
        $this->assertTrue(ReEntryPolicy::allows(ReEntryPolicy::MODE_AFTER_DAYS, $now->modify('-3 days'), $now, 3));
    }

    public function test_after_days_floors_the_window_at_one_day(): void
    {
        $now = new DateTimeImmutable('2026-06-03 10:00:00');

        $this->assertFalse(ReEntryPolicy::allows(ReEntryPolicy::MODE_AFTER_DAYS, $now->modify('-1 hour'), $now, 0));
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ReEntryPolicy::allows('sometimes', null, new DateTimeImmutable('2026-06-03 10:00:00'));
    }
}
