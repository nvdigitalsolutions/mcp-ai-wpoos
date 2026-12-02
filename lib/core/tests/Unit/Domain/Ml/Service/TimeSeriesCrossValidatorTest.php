<?php

/**
 * Time-series cross-validation tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\TimeSeriesCrossValidator;
use PHPUnit\Framework\TestCase;

final class TimeSeriesCrossValidatorTest extends TestCase
{
    public function test_splits_are_expanding_and_ordered(): void
    {
        $folds = TimeSeriesCrossValidator::splits($this->rows(10), 't', 3, 0);

        $this->assertCount(3, $folds);

        $previous_train_size = 0;
        foreach ($folds as $fold) {
            list($train, $test) = $fold;

            $this->assertNotEmpty($train);
            $this->assertNotEmpty($test);
            $this->assertGreaterThan($previous_train_size, count($train));

            $train_max = (int) max(array_column($train, 't'));
            $test_min  = (int) min(array_column($test, 't'));
            $this->assertLessThan($test_min, $train_max);

            $previous_train_size = count($train);
        }
    }

    public function test_gap_leaves_rows_out_between_train_and_test(): void
    {
        $folds = TimeSeriesCrossValidator::splits($this->rows(10), 't', 3, 1);
        list($train, $test) = $folds[0];

        $this->assertSame(1, (int) max(array_column($train, 't')));
        $this->assertSame(3, (int) min(array_column($test, 't')));
    }

    public function test_train_test_uses_a_held_out_tail(): void
    {
        list($train, $test) = TimeSeriesCrossValidator::trainTest($this->rows(10), 't', 0.2, 1);

        $this->assertCount(7, $train);
        $this->assertCount(2, $test);
        $this->assertSame(7, (int) max(array_column($train, 't')));
        $this->assertSame(9, (int) min(array_column($test, 't')));
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rows(int $count): array
    {
        $rows = array();
        for ($index = 1; $index <= $count; ++$index) {
            $rows[] = array('t' => $index, 'x' => (float) $index);
        }

        return $rows;
    }
}
