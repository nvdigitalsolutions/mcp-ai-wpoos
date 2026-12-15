<?php

/**
 * SpeedToLeadStatus computation.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use DateTimeImmutable;
use DateTimeZone;
use Nvoos\Core\Domain\Crm\SpeedToLeadStatus;
use PHPUnit\Framework\TestCase;

final class SpeedToLeadStatusTest extends TestCase
{
    private DateTimeImmutable $createdAt;

    protected function setUp(): void
    {
        $this->createdAt = new DateTimeImmutable('2026-06-03 10:00:00', new DateTimeZone('UTC'));
    }

    public function test_the_due_time_defaults_to_five_minutes(): void
    {
        $status = SpeedToLeadStatus::fromLead($this->createdAt);

        $this->assertSame('2026-06-03 10:05:00', $status->dueAt->format('Y-m-d H:i:s'));
    }

    public function test_no_response_before_the_due_time_is_pending(): void
    {
        $status = SpeedToLeadStatus::fromLead($this->createdAt);
        $now    = $this->createdAt->modify('+2 minutes');

        $this->assertSame(SpeedToLeadStatus::PENDING, $status->state($now));
        $this->assertSame(3, $status->toArray($now)['minutes_remaining']);
    }

    public function test_no_response_after_the_due_time_is_breached(): void
    {
        $status = SpeedToLeadStatus::fromLead($this->createdAt);

        $this->assertSame(SpeedToLeadStatus::BREACHED, $status->state($this->createdAt->modify('+6 minutes')));
        $this->assertTrue($status->toArray($this->createdAt->modify('+6 minutes'))['breached']);
    }

    public function test_a_response_inside_the_window_is_met(): void
    {
        $status = new SpeedToLeadStatus(
            $this->createdAt->modify('+5 minutes'),
            $this->createdAt->modify('+4 minutes')
        );

        $this->assertSame(SpeedToLeadStatus::MET, $status->state($this->createdAt->modify('+1 day')));
    }

    public function test_a_response_after_the_window_is_breached(): void
    {
        $status = new SpeedToLeadStatus(
            $this->createdAt->modify('+5 minutes'),
            $this->createdAt->modify('+7 minutes')
        );

        $this->assertSame(SpeedToLeadStatus::BREACHED, $status->state($this->createdAt->modify('+1 day')));
    }
}
