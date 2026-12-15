<?php

/**
 * DndState value-object contract.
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
use Nvoos\Core\Domain\Crm\DndState;
use PHPUnit\Framework\TestCase;

final class DndStateTest extends TestCase
{
    public function test_a_global_block_stops_every_outbound_channel(): void
    {
        $state = DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_OUTBOUND, array(), 'customer_request');

        $this->assertTrue($state->isBlocked());
        $this->assertTrue($state->blocksOutbound('email'));
        $this->assertTrue($state->blocksOutbound('whatsapp'));
        $this->assertFalse($state->blocksInbound());
    }

    public function test_a_channel_block_only_stops_the_named_channels(): void
    {
        $state = DndState::blocked(
            DndState::SCOPE_CHANNEL,
            DndState::DIRECTION_BOTH,
            array('SMS', 'WhatsApp', 'sms'),
            'manual'
        );

        $this->assertSame(array('sms', 'whatsapp'), $state->channels);
        $this->assertTrue($state->blocksOutbound('sms'));
        $this->assertTrue($state->blocksOutbound('whatsapp'));
        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertTrue($state->blocksInbound());
    }

    public function test_an_inbound_block_does_not_stop_outbound(): void
    {
        $state = DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_INBOUND, array(), 'customer_request');

        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertTrue($state->blocksInbound());
    }

    public function test_clear_allows_both_directions(): void
    {
        $state = DndState::clear(9);

        $this->assertTrue($state->isClear());
        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertFalse($state->blocksInbound());
        $this->assertSame(9, $state->setBy);
    }

    public function test_an_unrecorded_contact_is_clear_without_a_write_timestamp(): void
    {
        $state = DndState::unrecorded();
        $row   = $state->toArray();

        $this->assertTrue($state->isClear());
        $this->assertFalse($state->isUnknown());
        $this->assertFalse($state->isBlocked());
        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertFalse($state->blocksInbound());
        $this->assertNull($row['updated_at']);
        $this->assertSame(0, $row['set_by']);
    }

    public function test_unknown_is_not_clear(): void
    {
        $state = DndState::unknown('unreadable');

        $this->assertTrue($state->isUnknown());
        $this->assertFalse($state->isClear());
        $this->assertFalse($state->blocksOutbound('email'));
        $this->assertFalse($state->blocksInbound());
    }

    public function test_a_malformed_row_reads_back_as_unknown(): void
    {
        $this->assertTrue(DndState::fromArray(array('status' => 'sideways'))->isUnknown());
        $this->assertTrue(DndState::fromArray(array('status' => 'blocked', 'scope' => 'channel', 'channels' => array()))->isUnknown());
        $this->assertTrue(DndState::fromArray(array())->isUnknown());
    }

    public function test_a_stored_row_round_trips(): void
    {
        $state = DndState::blocked(
            DndState::SCOPE_CHANNEL,
            DndState::DIRECTION_BOTH,
            array('email'),
            'legal',
            'Lawful opt-out request.',
            12
        );

        $copy = DndState::fromArray($state->toArray());

        $this->assertTrue($copy->isBlocked());
        $this->assertSame(DndState::SCOPE_CHANNEL, $copy->scope);
        $this->assertSame(array('email'), $copy->channels);
        $this->assertSame('legal', $copy->reasonCode);
        $this->assertSame('Lawful opt-out request.', $copy->note);
        $this->assertSame(12, $copy->setBy);
    }

    public function test_a_channel_block_needs_a_channel(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DndState::blocked(DndState::SCOPE_CHANNEL, DndState::DIRECTION_BOTH, array(), 'manual');
    }

    public function test_a_block_needs_a_reason(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_BOTH, array(), '');
    }

    public function test_a_reason_outside_the_pack_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_BOTH, array(), 'because');
    }

    public function test_to_array_exposes_the_gate_verdicts(): void
    {
        $row = DndState::blocked(DndState::SCOPE_GLOBAL, DndState::DIRECTION_BOTH, array(), 'complaint')->toArray();

        $this->assertTrue($row['is_blocked']);
        $this->assertFalse($row['is_unknown']);
        $this->assertTrue($row['blocks_inbound']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) $row['updated_at']);
    }
}
