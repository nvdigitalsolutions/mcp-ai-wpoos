<?php

/**
 * Minimal linear algebra for the ML engine.
 *
 * Matrices are lists of rows; vectors are lists of floats. Operations are
 * written for clarity and bounded input sizes, not for large-scale BLAS
 * performance.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Math;

use InvalidArgumentException;
use Nvoos\Core\Domain\Ml\Exception\SingularMatrixException;

final class Matrix
{
    private const PIVOT_EPSILON = 1.0e-12;

    /**
     * @return list<list<float>>
     */
    public static function identity(int $n): array
    {
        if ($n < 1) {
            throw new InvalidArgumentException('Identity size must be >= 1.');
        }

        $matrix = array();
        for ($row = 0; $row < $n; ++$row) {
            $line = array_fill(0, $n, 0.0);
            $line[$row] = 1.0;
            $matrix[] = $line;
        }

        return $matrix;
    }

    /**
     * @return list<list<float>>
     */
    public static function zeros(int $rows, int $columns): array
    {
        if ($rows < 1 || $columns < 1) {
            throw new InvalidArgumentException('Matrix dimensions must be >= 1.');
        }

        $matrix = array();
        for ($row = 0; $row < $rows; ++$row) {
            $matrix[] = array_fill(0, $columns, 0.0);
        }

        return $matrix;
    }

    /**
     * @param list<list<float>> $a Left matrix.
     * @param list<list<float>> $b Right matrix.
     *
     * @return list<list<float>>
     */
    public static function multiply(array $a, array $b): array
    {
        $a_rows = count($a);
        $a_cols = $a_rows > 0 ? count($a[0]) : 0;
        $b_rows = count($b);
        $b_cols = $b_rows > 0 ? count($b[0]) : 0;

        if ($a_cols !== $b_rows) {
            throw new InvalidArgumentException('Matrix multiply dimension mismatch.');
        }

        $result = array();
        for ($row = 0; $row < $a_rows; ++$row) {
            $line = array_fill(0, $b_cols, 0.0);
            for ($inner = 0; $inner < $a_cols; ++$inner) {
                $factor = $a[$row][$inner];
                if (0.0 === $factor) {
                    continue;
                }
                for ($column = 0; $column < $b_cols; ++$column) {
                    $line[$column] += $factor * $b[$inner][$column];
                }
            }
            $result[] = $line;
        }

        return $result;
    }

    /**
     * @param list<list<float>> $a Matrix.
     *
     * @return list<list<float>>
     */
    public static function transpose(array $a): array
    {
        $rows = count($a);
        if (0 === $rows) {
            return array();
        }

        $columns = count($a[0]);
        $result  = array();
        for ($column = 0; $column < $columns; ++$column) {
            $line = array();
            for ($row = 0; $row < $rows; ++$row) {
                $line[] = $a[$row][$column];
            }
            $result[] = $line;
        }

        return $result;
    }

    /**
     * @param list<list<float>> $a Left matrix.
     * @param list<list<float>> $b Right matrix.
     *
     * @return list<list<float>>
     */
    public static function add(array $a, array $b): array
    {
        if (count($a) !== count($b)) {
            throw new InvalidArgumentException('Matrix add dimension mismatch.');
        }

        $result = array();
        foreach ($a as $row => $line) {
            if (count($line) !== count($b[$row])) {
                throw new InvalidArgumentException('Matrix add dimension mismatch.');
            }

            $sum = array();
            foreach ($line as $column => $value) {
                $sum[] = $value + $b[$row][$column];
            }
            $result[] = $sum;
        }

        return $result;
    }

    /**
     * @param list<list<float>> $a      Matrix.
     * @param float             $factor Scale factor.
     *
     * @return list<list<float>>
     */
    public static function scale(array $a, float $factor): array
    {
        $result = array();
        foreach ($a as $line) {
            $scaled = array();
            foreach ($line as $value) {
                $scaled[] = $value * $factor;
            }
            $result[] = $scaled;
        }

        return $result;
    }

    /**
     * Solve A·x = b with partial-pivoted Gauss-Jordan elimination.
     *
     * @param list<list<float>> $a Square matrix.
     * @param list<float>       $b Right-hand side.
     *
     * @return list<float>
     */
    public static function solve(array $a, array $b): array
    {
        $n = count($a);
        if ($n < 1 || count($b) !== $n) {
            throw new InvalidArgumentException('Solve requires a square matrix and matching vector.');
        }

        $augmented = array();
        for ($row = 0; $row < $n; ++$row) {
            if (count($a[$row]) !== $n) {
                throw new InvalidArgumentException('Solve requires a square matrix.');
            }

            $line = array();
            foreach ($a[$row] as $value) {
                $line[] = (float) $value;
            }
            $line[]   = (float) $b[$row];
            $augmented[] = $line;
        }

        for ($column = 0; $column < $n; ++$column) {
            $pivot_row = self::pivot_row($augmented, $column);
            self::swap_rows($augmented, $column, $pivot_row);

            $pivot = $augmented[$column][$column];
            if (abs($pivot) < self::PIVOT_EPSILON) {
                throw new SingularMatrixException('Matrix is singular or ill-conditioned.');
            }

            for ($c = $column; $c <= $n; ++$c) {
                $augmented[$column][$c] /= $pivot;
            }

            for ($row = 0; $row < $n; ++$row) {
                if ($row === $column) {
                    continue;
                }

                $factor = $augmented[$row][$column];
                if (0.0 === $factor) {
                    continue;
                }

                for ($c = $column; $c <= $n; ++$c) {
                    $augmented[$row][$c] -= $factor * $augmented[$column][$c];
                }
            }
        }

        $solution = array();
        for ($row = 0; $row < $n; ++$row) {
            $solution[] = $augmented[$row][$n];
        }

        return $solution;
    }

    /**
     * @param list<list<float>> $a Square matrix.
     *
     * @return list<list<float>>
     */
    public static function inverse(array $a): array
    {
        $n = count($a);
        if ($n < 1) {
            throw new InvalidArgumentException('Inverse requires a non-empty matrix.');
        }

        $augmented = array();
        for ($row = 0; $row < $n; ++$row) {
            if (count($a[$row]) !== $n) {
                throw new InvalidArgumentException('Inverse requires a square matrix.');
            }

            $line = array();
            foreach ($a[$row] as $value) {
                $line[] = (float) $value;
            }
            for ($column = 0; $column < $n; ++$column) {
                $line[] = $row === $column ? 1.0 : 0.0;
            }
            $augmented[] = $line;
        }

        for ($column = 0; $column < $n; ++$column) {
            $pivot_row = self::pivot_row($augmented, $column);
            self::swap_rows($augmented, $column, $pivot_row);

            $pivot = $augmented[$column][$column];
            if (abs($pivot) < self::PIVOT_EPSILON) {
                throw new SingularMatrixException('Matrix is singular or ill-conditioned.');
            }

            for ($c = 0; $c < 2 * $n; ++$c) {
                $augmented[$column][$c] /= $pivot;
            }

            for ($row = 0; $row < $n; ++$row) {
                if ($row === $column) {
                    continue;
                }

                $factor = $augmented[$row][$column];
                if (0.0 === $factor) {
                    continue;
                }

                for ($c = 0; $c < 2 * $n; ++$c) {
                    $augmented[$row][$c] -= $factor * $augmented[$column][$c];
                }
            }
        }

        $inverse = array();
        for ($row = 0; $row < $n; ++$row) {
            $line = array();
            for ($column = $n; $column < 2 * $n; ++$column) {
                $line[] = $augmented[$row][$column];
            }
            $inverse[] = $line;
        }

        return $inverse;
    }

    /**
     * @param list<list<float>> $a Square matrix.
     */
    public static function determinant(array $a): float
    {
        $n = count($a);
        if ($n < 1) {
            throw new InvalidArgumentException('Determinant requires a non-empty matrix.');
        }

        $matrix = array();
        for ($row = 0; $row < $n; ++$row) {
            if (count($a[$row]) !== $n) {
                throw new InvalidArgumentException('Determinant requires a square matrix.');
            }

            $line = array();
            foreach ($a[$row] as $value) {
                $line[] = (float) $value;
            }
            $matrix[] = $line;
        }

        $determinant = 1.0;
        $sign        = 1.0;

        for ($column = 0; $column < $n; ++$column) {
            $pivot_row = self::pivot_row($matrix, $column);
            if ($pivot_row !== $column) {
                self::swap_rows($matrix, $column, $pivot_row);
                $sign *= -1.0;
            }

            $pivot = $matrix[$column][$column];
            if (abs($pivot) < self::PIVOT_EPSILON) {
                return 0.0;
            }

            $determinant *= $pivot;

            for ($row = $column + 1; $row < $n; ++$row) {
                $factor = $matrix[$row][$column] / $pivot;
                if (0.0 === $factor) {
                    continue;
                }

                for ($c = $column; $c < $n; ++$c) {
                    $matrix[$row][$c] -= $factor * $matrix[$column][$c];
                }
            }
        }

        return $sign * $determinant;
    }

    /**
     * @param list<float> $a Left vector.
     * @param list<float> $b Right vector.
     */
    public static function dot(array $a, array $b): float
    {
        if (count($a) !== count($b)) {
            throw new InvalidArgumentException('Dot product dimension mismatch.');
        }

        $sum = 0.0;
        foreach ($a as $index => $value) {
            $sum += $value * $b[$index];
        }

        return $sum;
    }

    /**
     * @param list<list<float>> $matrix Augmented matrix.
     */
    private static function pivot_row(array $matrix, int $column): int
    {
        $pivot = $column;
        $max   = abs($matrix[$column][$column]);
        $rows  = count($matrix);

        for ($row = $column + 1; $row < $rows; ++$row) {
            $candidate = abs($matrix[$row][$column]);
            if ($candidate > $max) {
                $max   = $candidate;
                $pivot = $row;
            }
        }

        return $pivot;
    }

    /**
     * @param list<list<float>> $matrix Augmented matrix.
     */
    private static function swap_rows(array &$matrix, int $left, int $right): void
    {
        if ($left === $right) {
            return;
        }

        $temporary      = $matrix[$left];
        $matrix[$left]  = $matrix[$right];
        $matrix[$right] = $temporary;
    }
}
