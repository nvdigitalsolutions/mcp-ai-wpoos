<?php

/**
 * Tests for the OpeningHours value object.
 *
 * Three states must stay distinguishable: open, closed all day, and 24 hours.
 * The failure this prevents is a directory that renders "closed" for a day it
 * simply does not know about.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use PHPUnit\Framework\TestCase;

final class OpeningHoursTest extends TestCase
{
    public function test_it_holds_an_open_window(): void
    {
        $hours = new OpeningHours(DayOfWeek::Monday, '09:00', '22:00');

        $this->assertFalse($hours->closed);
        $this->assertSame('09:00', $hours->opens);
        $this->assertSame('22:00', $hours->closes);
        $this->assertFalse($hours->isAllDay());
        $this->assertFalse($hours->crossesMidnight());
    }

    public function test_a_closed_day_has_no_times_and_serialises_as_zero(): void
    {
        $hours = OpeningHours::closed(DayOfWeek::Tuesday);

        $this->assertTrue($hours->closed);
        $this->assertSame(
            array('day' => 'tuesday', 'opens' => '00:00', 'closes' => '00:00'),
            $hours->toArray()
        );
    }

    public function test_a_closed_day_cannot_carry_times(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OpeningHours(DayOfWeek::Tuesday, '09:00', '17:00', true);
    }

    public function test_an_open_day_needs_both_times(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OpeningHours(DayOfWeek::Monday, '09:00');
    }

    public function test_times_must_be_hh_mm(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OpeningHours(DayOfWeek::Monday, '9am', '5pm');
    }

    public function test_all_day_uses_the_schema_org_form(): void
    {
        $hours = OpeningHours::allDay(DayOfWeek::Sunday);

        $this->assertTrue($hours->isAllDay());
        $this->assertSame('00:00', $hours->opens);
        $this->assertSame('23:59', $hours->closes);
    }

    public function test_a_window_across_midnight_is_recognised(): void
    {
        $this->assertTrue((new OpeningHours(DayOfWeek::Friday, '22:00', '02:00'))->crossesMidnight());
        $this->assertFalse((new OpeningHours(DayOfWeek::Friday, '22:00', '23:59'))->crossesMidnight());
    }

    public function test_days_keep_a_monday_first_index(): void
    {
        $this->assertSame(0, DayOfWeek::Monday->index());
        $this->assertSame(6, DayOfWeek::Sunday->index());
        $this->assertSame('Wednesday', DayOfWeek::Wednesday->label());
        $this->assertCount(7, DayOfWeek::sequence());
    }
}
