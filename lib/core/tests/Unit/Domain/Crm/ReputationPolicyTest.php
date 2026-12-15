<?php

/**
 * ReputationPolicy thresholds.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use Nvoos\Core\Domain\Crm\ReputationPolicy;
use PHPUnit\Framework\TestCase;

final class ReputationPolicyTest extends TestCase
{
    public function test_no_data_is_not_a_good_score(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 0), 200);

        $this->assertSame(ReputationPolicy::ACTION_NONE, $verdict['action']);
        $this->assertContains('insufficient_data', $verdict['reasons']);
        $this->assertSame(200, $verdict['daily_cap']);
    }

    public function test_a_clean_window_does_nothing(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 1000), 200);

        $this->assertSame(ReputationPolicy::ACTION_NONE, $verdict['action']);
        $this->assertFalse($verdict['paused']);
    }

    public function test_the_complaint_warning_line_halves_the_cap(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 1000, 'complaints' => 1), 200);

        $this->assertSame(ReputationPolicy::ACTION_THROTTLE, $verdict['action']);
        $this->assertContains('complaint_rate_warn', $verdict['reasons']);
        $this->assertSame(100, $verdict['daily_cap']);
    }

    public function test_the_complaint_stop_line_pauses(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 1000, 'complaints' => 3), 200);

        $this->assertSame(ReputationPolicy::ACTION_PAUSE, $verdict['action']);
        $this->assertTrue($verdict['paused']);
        $this->assertSame(0, $verdict['daily_cap']);
    }

    public function test_the_bounce_warning_line_halves_the_cap(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 1000, 'bounces' => 15), 80);

        $this->assertSame(ReputationPolicy::ACTION_THROTTLE, $verdict['action']);
        $this->assertSame(40, $verdict['daily_cap']);
    }

    public function test_the_bounce_stop_line_pauses(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(array('sent' => 1000, 'bounces' => 20), 200);

        $this->assertSame(ReputationPolicy::ACTION_PAUSE, $verdict['action']);
        $this->assertContains('bounce_rate_stop', $verdict['reasons']);
    }

    public function test_a_stop_beats_a_warning_on_the_other_metric(): void
    {
        $verdict = ( new ReputationPolicy() )->evaluate(
            array('sent' => 1000, 'complaints' => 1, 'bounces' => 20),
            200
        );

        $this->assertSame(ReputationPolicy::ACTION_PAUSE, $verdict['action']);
        $this->assertContains('complaint_rate_warn', $verdict['reasons']);
        $this->assertContains('bounce_rate_stop', $verdict['reasons']);
    }
}
