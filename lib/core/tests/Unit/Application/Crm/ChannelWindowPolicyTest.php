<?php

/**
 * The WhatsApp customer-service window policy.
 *
 * These assertions pin the compliance boundary rather than a preference:
 * free-form is allowed inside 24 hours, refused outside it, templates are
 * always allowed, and an unknown window is not treated as open.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use DateTimeImmutable;
use Nvoos\Core\Application\Crm\ChannelWindowPolicy;
use Nvoos\Core\Domain\Crm\ChannelWindowStatus;
use PHPUnit\Framework\TestCase;

final class ChannelWindowPolicyTest extends TestCase
{
    private ChannelWindowPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new ChannelWindowPolicy();
    }

    public function test_a_non_whatsapp_channel_is_not_subject_to_the_window(): void
    {
        $status = $this->policy->status('email', null, $this->at('2026-12-10T12:00:00Z'));

        $this->assertTrue($status->isOpen());
        $this->assertSame(ChannelWindowPolicy::REASON_NOT_APPLICABLE, $status->reasonCode);
        $this->assertTrue($this->policy->allowsFreeForm($status, false));
    }

    public function test_no_inbound_message_is_unknown_and_blocks_free_form(): void
    {
        $status = $this->policy->status('whatsapp', null, $this->at('2026-12-10T12:00:00Z'));

        $this->assertTrue($status->isUnknown());
        $this->assertFalse($this->policy->allowsFreeForm($status, false));
        $this->assertSame(
            ChannelWindowPolicy::REASON_WINDOW_UNKNOWN,
            $this->policy->reasonFor($status, false)
        );
    }

    public function test_a_message_inside_the_window_is_open(): void
    {
        $last = $this->at('2026-12-10T12:00:00Z');

        $status = $this->policy->status('whatsapp', $last, $this->at('2026-12-11T11:59:59Z'));

        $this->assertTrue($status->isOpen());
        $this->assertTrue($this->policy->allowsFreeForm($status, false));
        $this->assertNull($this->policy->reasonFor($status, false));
        $this->assertSame('2026-12-11T12:00:00Z', $status->toArray()['expires_at']);
    }

    public function test_the_exact_expiry_is_closed(): void
    {
        $last = $this->at('2026-12-10T12:00:00Z');

        $status = $this->policy->status('whatsapp', $last, $this->at('2026-12-11T12:00:00Z'));

        $this->assertTrue($status->isClosed());
        $this->assertFalse($this->policy->allowsFreeForm($status, false));
        $this->assertSame(
            ChannelWindowPolicy::REASON_WINDOW_CLOSED,
            $this->policy->reasonFor($status, false)
        );
    }

    public function test_a_template_is_allowed_outside_the_window(): void
    {
        $last   = $this->at('2026-12-01T12:00:00Z');
        $status = $this->policy->status('whatsapp', $last, $this->at('2026-12-10T12:00:00Z'));

        $this->assertTrue($status->isClosed());
        $this->assertTrue($this->policy->allowsFreeForm($status, true));
        $this->assertNull($this->policy->reasonFor($status, true));
    }

    public function test_a_template_is_allowed_when_the_window_is_unknown(): void
    {
        $status = $this->policy->status('whatsapp', null, $this->at('2026-12-10T12:00:00Z'));

        $this->assertTrue($status->isUnknown());
        $this->assertTrue($this->policy->allowsFreeForm($status, true));
        $this->assertNull($this->policy->reasonFor($status, true));
    }

    public function test_a_later_inbound_message_resets_the_window(): void
    {
        $first = $this->at('2026-12-01T12:00:00Z');

        $closed = $this->policy->status('whatsapp', $first, $this->at('2026-12-03T12:00:00Z'));
        $this->assertTrue($closed->isClosed());

        $reset = $this->policy->status('whatsapp', $this->at('2026-12-03T11:00:00Z'), $this->at('2026-12-03T12:00:00Z'));
        $this->assertTrue($reset->isOpen());
    }

    public function test_the_status_serialises_without_losing_the_evidence(): void
    {
        $last   = $this->at('2026-12-10T12:00:00Z');
        $status = $this->policy->status('whatsapp', $last, $this->at('2026-12-11T13:00:00Z'));

        $array = $status->toArray();

        $this->assertSame('closed', $array['state']);
        $this->assertSame('whatsapp', $array['channel']);
        $this->assertSame('2026-12-10T12:00:00Z', $array['last_inbound_at']);
        $this->assertSame('2026-12-11T12:00:00Z', $array['expires_at']);
        $this->assertSame(ChannelWindowPolicy::REASON_WINDOW_CLOSED, $array['reason_code']);
        $this->assertFalse($array['is_open']);
        $this->assertTrue($array['is_closed']);
        $this->assertFalse($array['is_unknown']);
    }

    public function test_the_window_constant_is_twenty_four_hours(): void
    {
        $this->assertSame(24, ChannelWindowPolicy::WINDOW_HOURS);
        $this->assertSame('whatsapp', ChannelWindowPolicy::WHATSAPP);
        $this->assertSame(ChannelWindowStatus::STATE_CLOSED, 'closed');
    }

    private function at(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value);
    }
}
