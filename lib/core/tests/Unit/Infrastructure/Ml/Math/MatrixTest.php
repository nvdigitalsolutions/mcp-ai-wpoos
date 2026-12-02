<?php

/**
 * Matrix, distance, and seeded-random tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.0.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Ml\Math;

use Nvoos\Core\Domain\Ml\Exception\SingularMatrixException;
use Nvoos\Core\Infrastructure\Ml\Math\Distance;
use Nvoos\Core\Infrastructure\Ml\Math\Matrix;
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;
use Nvoos\Core\Infrastructure\Ml\Math\Stats;
use PHPUnit\Framework\TestCase;

final class MatrixTest extends TestCase
{
    public function test_multiply_and_transpose(): void
    {
        $a = array(array(1.0, 2.0), array(3.0, 4.0));
        $b = array(array(5.0, 6.0), array(7.0, 8.0));

        $this->assertSame(array(array(19.0, 22.0), array(43.0, 50.0)), Matrix::multiply($a, $b));
        $this->assertSame(array(array(1.0, 3.0), array(2.0, 4.0)), Matrix::transpose($a));
    }

    public function test_solve_linear_system(): void
    {
        $solution = Matrix::solve(array(array(2.0, 1.0), array(1.0, 3.0)), array(5.0, 10.0));

        $this->assertEqualsWithDelta(1.0, $solution[0], 1.0e-9);
        $this->assertEqualsWithDelta(3.0, $solution[1], 1.0e-9);
    }

    public function test_inverse_and_determinant(): void
    {
        $matrix  = array(array(4.0, 7.0), array(2.0, 6.0));
        $inverse = Matrix::inverse($matrix);

        $product = Matrix::multiply($matrix, $inverse);
        $this->assertEqualsWithDelta(1.0, $product[0][0], 1.0e-9);
        $this->assertEqualsWithDelta(0.0, $product[0][1], 1.0e-9);
        $this->assertEqualsWithDelta(10.0, Matrix::determinant($matrix), 1.0e-9);
    }

    public function test_singular_matrix_throws(): void
    {
        $this->expectException(SingularMatrixException::class);
        Matrix::solve(array(array(1.0, 2.0), array(2.0, 4.0)), array(1.0, 2.0));
    }

    public function test_distance_metrics(): void
    {
        $a = array('x' => 0.0, 'y' => 0.0);
        $b = array('x' => 3.0, 'y' => 4.0);

        $this->assertEqualsWithDelta(5.0, Distance::euclidean($a, $b), 1.0e-9);
        $this->assertEqualsWithDelta(25.0, Distance::squared_euclidean($a, $b), 1.0e-9);
        $this->assertEqualsWithDelta(7.0, Distance::manhattan($a, $b), 1.0e-9);
    }

    public function test_stats_are_numerically_stable(): void
    {
        $this->assertEqualsWithDelta(2.0, Stats::mean(array(1.0, 2.0, 3.0)), 1.0e-9);
        $this->assertEqualsWithDelta(2.0, Stats::median(array(3.0, 1.0, 2.0)), 1.0e-9);
        $this->assertEqualsWithDelta(0.5, Stats::sigmoid(0.0), 1.0e-9);
        $this->assertEqualsWithDelta(0.0, Stats::log_sum_exp(array(0.0, 0.0)) - log(2.0), 1.0e-9);
    }

    public function test_seeded_random_is_deterministic(): void
    {
        $left  = new SeededRandom(42);
        $right = new SeededRandom(42);

        $this->assertSame($left->int(0, 100), $right->int(0, 100));
        $this->assertSame($left->sample_indices(10, 3), $right->sample_indices(10, 3));
    }
}
