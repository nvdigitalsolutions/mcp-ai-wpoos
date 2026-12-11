<?php

/**
 * LostReason value-object contract.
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
use Nvoos\Core\Domain\Crm\LostReason;
use PHPUnit\Framework\TestCase;

final class LostReasonTest extends TestCase
{
    public function test_a_code_from_the_pack_is_accepted(): void
    {
        $reason = new LostReason(LostReason::PRICE);

        $this->assertSame(array('code' => 'price', 'note' => ''), $reason->toArray());
    }

    public function test_other_requires_a_note(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LostReason(LostReason::OTHER, '  ');
    }

    public function test_an_unknown_code_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new LostReason('because');
    }

    public function test_a_stored_row_round_trips(): void
    {
        $reason = new LostReason(LostReason::OTHER, 'Budget moved to Q3.');
        $copy   = LostReason::fromArray($reason->toArray());

        $this->assertSame(LostReason::OTHER, $copy->code);
        $this->assertSame('Budget moved to Q3.', $copy->note);
    }
}
