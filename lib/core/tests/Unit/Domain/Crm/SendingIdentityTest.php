<?php

/**
 * SendingIdentity value-object contract.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Crm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Crm\SendingIdentity;
use PHPUnit\Framework\TestCase;

final class SendingIdentityTest extends TestCase
{
    public function test_a_identity_round_trips(): void
    {
        $identity = new SendingIdentity('sales', 'Sales', 'sales@example.test', 'reply@example.test', 120);
        $copy     = SendingIdentity::fromArray($identity->toArray());

        $this->assertSame('sales', $copy->id);
        $this->assertSame('sales@example.test', $copy->fromEmail);
        $this->assertSame(120, $copy->dailyCap);
        $this->assertTrue($copy->isActive());
    }

    public function test_a_invalid_from_address_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SendingIdentity('sales', 'Sales', 'not-an-email');
    }

    public function test_status_and_cap_helpers_are_immutable_and_clamped(): void
    {
        $identity = new SendingIdentity('sales', 'Sales', 'sales@example.test');

        $this->assertFalse($identity->withStatus(SendingIdentity::STATUS_PAUSED)->isActive());
        $this->assertSame(SendingIdentity::MAX_DAILY_CAP, $identity->withDailyCap(999999)->dailyCap);
        $this->assertSame(0, $identity->withDailyCap(-5)->dailyCap);
    }
}
