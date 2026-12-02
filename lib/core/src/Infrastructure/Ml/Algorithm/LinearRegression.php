<?php

/**
 * Ordinary least squares with optional ridge regularisation.
 *
 * The normal equations are solved directly; a non-zero ridge term makes the
 * system well-conditioned and doubles as the fallback for collinear features.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Ml\Algorithm;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\RegressorInterface;
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Service\RegressionMetrics;
use Nvoos\Core\Infrastructure\Ml\Math\Matrix;
use Nvoos\Core\Infrastructure\Ml\Math\Stats;

final class LinearRegression implements RegressorInterface
{
    private bool $fit_intercept = true;

    private float $ridge_lambda = 0.0;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var array<string,float> */
    private array $coefficients = array();

    private float $intercept = 0.0;

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->set_params($params);
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('LinearRegression requires samples and matching labels.');
        }

        $this->feature_names = array_keys($samples[0]);
        if ($this->feature_names === array()) {
            throw new InvalidTrainingDataException('LinearRegression requires at least one feature.');
        }

        $x = $this->design_matrix($samples);
        $y = array();
        foreach ($labels as $label) {
            if (! is_numeric($label)) {
                throw new InvalidTrainingDataException('LinearRegression labels must be numeric.');
            }
            $y[] = (float) $label;
        }

        $mean_x = array_fill(0, count($this->feature_names), 0.0);
        $mean_y = 0.0;

        if ($this->fit_intercept) {
            $count = count($x);
            for ($row = 0; $row < $count; ++$row) {
                foreach ($x[$row] as $column => $value) {
                    $mean_x[$column] += $value;
                }
                $mean_y += $y[$row];
            }
            foreach ($mean_x as $column => $value) {
                $mean_x[$column] = $value / $count;
            }
            $mean_y /= $count;

            for ($row = 0; $row < $count; ++$row) {
                foreach ($x[$row] as $column => $value) {
                    $x[$row][$column] = $value - $mean_x[$column];
                }
                $y[$row] -= $mean_y;
            }
        }

        $xt       = Matrix::transpose($x);
        $xtx      = Matrix::multiply($xt, $x);
        $xty      = array();
        foreach ($xt as $row) {
            $xty[] = Matrix::dot($row, $y);
        }

        if ($this->ridge_lambda > 0.0) {
            foreach ($xtx as $index => $row) {
                $xtx[$index][$index] += $this->ridge_lambda;
            }
        }

        $beta = Matrix::solve($xtx, $xty);

        $this->coefficients = array();
        foreach ($this->feature_names as $index => $name) {
            $this->coefficients[$name] = $beta[$index];
        }

        if ($this->fit_intercept) {
            $intercept = $mean_y;
            foreach ($this->coefficients as $name => $coefficient) {
                $intercept -= $coefficient * $mean_x[array_search($name, $this->feature_names, true)];
            }
            $this->intercept = $intercept;
        } else {
            $this->intercept = 0.0;
        }

        $this->fitted = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('LinearRegression has not been fitted.');
        }

        $predictions = array();
        foreach ($samples as $sample) {
            $value = $this->intercept;
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('LinearRegression input is missing ' . $name . '.');
                }
                $value += $this->coefficients[$name] * (float) $sample[$name];
            }
            $predictions[] = $value;
        }

        return $predictions;
    }

    public function score(array $samples, array $labels): float
    {
        $numeric = array_map('floatval', $labels);

        return RegressionMetrics::r2($numeric, $this->predict($samples));
    }

    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return array(
            'fit_intercept' => $this->fit_intercept,
            'ridge_lambda'  => $this->ridge_lambda,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('fit_intercept', $params)) {
            $this->fit_intercept = (bool) $params['fit_intercept'];
        }

        if (array_key_exists('ridge_lambda', $params)) {
            $lambda = (float) $params['ridge_lambda'];
            if ($lambda < 0.0) {
                throw new InvalidArgumentException('ridge_lambda must be >= 0.');
            }
            $this->ridge_lambda = $lambda;
        }

        return $this;
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    /** @return array<string,float> */
    public function coefficients(): array
    {
        return $this->coefficients;
    }

    public function intercept(): float
    {
        return $this->intercept;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'coefficients'  => $this->coefficients,
            'intercept'     => $this->intercept,
            'feature_names' => $this->feature_names,
            'params'        => $this->get_params(),
        );
    }

    /**
     * @param array<string,mixed> $state Exported state.
     */
    public static function import(array $state): self
    {
        $model = new self(isset($state['params']) && is_array($state['params']) ? $state['params'] : array());

        $coefficients = array();
        if (isset($state['coefficients']) && is_array($state['coefficients'])) {
            foreach ($state['coefficients'] as $name => $value) {
                $coefficients[(string) $name] = (float) $value;
            }
        }
        $model->coefficients = $coefficients;

        $model->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $model->intercept = isset($state['intercept']) ? (float) $state['intercept'] : 0.0;
        $model->fitted    = $coefficients !== array();

        return $model;
    }

    /**
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<list<float>>
     */
    private function design_matrix(array $samples): array
    {
        $matrix = array();
        foreach ($samples as $sample) {
            $row = array();
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('LinearRegression requires numeric feature ' . $name . '.');
                }
                $row[] = (float) $sample[$name];
            }
            $matrix[] = $row;
        }

        return $matrix;
    }
}
