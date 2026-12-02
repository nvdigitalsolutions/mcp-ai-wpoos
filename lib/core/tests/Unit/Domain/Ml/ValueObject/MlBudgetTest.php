<?php

/**
 * Resource budget tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\ValueObject;

use Nvoos\Core\Domain\Ml\ValueObject\MlBudget;
use PHPUnit\Framework\TestCase;

final class MlBudgetTest extends TestCase
{
    public function test_a_caller_can_lower_caps(): void
    {
        $budget = new MlBudget(10, 5, 3, 2, 30, 2048);

        $this->assertSame(10, $budget->maxRows);
        $this->assertSame(5, $budget->maxFeatures);
        $this->assertSame(3, $budget->maxTrees);
        $this->assertSame(2, $budget->maxDepth);
        $this->assertSame(30, $budget->maxSeconds);
        $this->assertSame(2048, $budget->maxPayloadBytes);
    }

    public function test_a_caller_cannot_raise_caps(): void
    {
        $budget = new MlBudget(
            MlBudget::MAX_ROWS + 1,
            MlBudget::MAX_FEATURES + 1,
            MlBudget::MAX_TREES + 1,
            MlBudget::MAX_DEPTH + 1,
            MlBudget::MAX_SECONDS + 1,
            MlBudget::MAX_PAYLOAD_BYTES + 1
        );

        $this->assertSame(MlBudget::MAX_ROWS, $budget->maxRows);
        $this->assertSame(MlBudget::MAX_FEATURES, $budget->maxFeatures);
        $this->assertSame(MlBudget::MAX_TREES, $budget->maxTrees);
        $this->assertSame(MlBudget::MAX_DEPTH, $budget->maxDepth);
        $this->assertSame(MlBudget::MAX_SECONDS, $budget->maxSeconds);
        $this->assertSame(MlBudget::MAX_PAYLOAD_BYTES, $budget->maxPayloadBytes);
    }

    public function test_round_trip(): void
    {
        $budget   = new MlBudget(10, 5, 3, 2, 30, 2048);
        $restored = MlBudget::fromArray($budget->toArray());

        $this->assertSame($budget->toArray(), $restored->toArray());
    }
}
