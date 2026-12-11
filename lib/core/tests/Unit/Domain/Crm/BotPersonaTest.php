<?php

/**
 * BotPersona contract.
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
use Nvoos\Core\Domain\Crm\BotPersona;
use PHPUnit\Framework\TestCase;

final class BotPersonaTest extends TestCase
{
    public function test_a_persona_round_trips(): void
    {
        $persona = new BotPersona('whatsapp', 'support-v2', 0.7);
        $copy    = BotPersona::fromArray($persona->toArray());

        $this->assertSame('whatsapp', $copy->channel);
        $this->assertSame('support-v2', $copy->personaId);
        $this->assertSame(0.7, $copy->confidenceThreshold);
    }

    public function test_low_confidence_hands_over_at_the_threshold(): void
    {
        $persona = new BotPersona('whatsapp', 'support', 0.6);

        $this->assertTrue($persona->shouldHandover(0.59));
        $this->assertFalse($persona->shouldHandover(0.6));
        $this->assertFalse($persona->shouldHandover(0.9));
    }

    public function test_an_invalid_threshold_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new BotPersona('whatsapp', 'support', 1.5);
    }
}
