<?php

/**
 * Tests for CostCalculator provider pricing tables.
 *
 * @package Nvoos\Core\Tests
 * @since   3.9.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Cost;

use Nvoos\Core\Infrastructure\Cost\CostCalculator;
use PHPUnit\Framework\TestCase;

final class CostCalculatorTest extends TestCase
{
    public function testUnslothIsFreeForAnyModel(): void
    {
        $calculator = new CostCalculator();

        $this->assertSame(0.0, $calculator->calculate('unsloth', 'default', 1000, 1000));
        $this->assertSame(
            0.0,
            $calculator->calculate('unsloth', 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', 5000, 2000)
        );
    }
}
