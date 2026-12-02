<?php

/**
 * Binary logistic regression.
 *
 * IRLS (Newton-Raphson on the log-likelihood) is the default solver; gradient
 * descent is available for large or ill-conditioned problems. All probability
 * arithmetic uses the stable sigmoid and a log-space denominator.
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
use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Exception\SingularMatrixException;
use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Infrastructure\Ml\Math\Matrix;
use Nvoos\Core\Infrastructure\Ml\Math\Stats;

final class LogisticRegression implements ClassifierInterface
{
    private string $solver;

    private float $learning_rate;

    private int $max_iter;

    private float $tolerance;

    private float $l2;

    private bool $fit_intercept;

    private ?string $class_weight;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var array<string,float> */
    private array $coefficients = array();

    private float $intercept = 0.0;

    /** @var list<int|float|string> */
    private array $classes = array();

    /** @var list<string> */
    private array $warnings = array();

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->solver        = isset($params['solver']) ? (string) $params['solver'] : 'irls';
        $this->learning_rate = isset($params['learning_rate']) ? (float) $params['learning_rate'] : 0.1;
        $this->max_iter      = isset($params['max_iter']) ? max(1, (int) $params['max_iter']) : 500;
        $this->tolerance     = isset($params['tolerance']) ? (float) $params['tolerance'] : 1.0e-6;
        $this->l2            = isset($params['l2']) ? (float) $params['l2'] : 0.0;
        $this->fit_intercept = isset($params['fit_intercept']) ? (bool) $params['fit_intercept'] : true;
        $this->class_weight  = isset($params['class_weight']) ? (string) $params['class_weight'] : null;

        if (! in_array($this->solver, array('irls', 'gd'), true)) {
            throw new InvalidArgumentException('LogisticRegression solver must be irls or gd.');
        }

        if ($this->l2 < 0.0) {
            throw new InvalidArgumentException('LogisticRegression l2 must be >= 0.');
        }

        if ($this->class_weight !== null && 'balanced' !== $this->class_weight) {
            throw new InvalidArgumentException('LogisticRegression class_weight must be null or balanced.');
        }
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('LogisticRegression requires samples and matching labels.');
        }

        $this->feature_names = array_keys($samples[0]);
        $this->classes       = array();
        foreach ($labels as $label) {
            if (! in_array($label, $this->classes, true)) {
                $this->classes[] = $label;
            }
        }

        if (count($this->classes) !== 2) {
            throw new InvalidTrainingDataException('LogisticRegression supports exactly two classes.');
        }

        $x = $this->design_matrix($samples);
        $y = array();
        foreach ($labels as $label) {
            $y[] = $label === $this->classes[1] ? 1.0 : 0.0;
        }

        $weights = $this->class_weights($y);
        $this->warnings = array();

        $this->coefficients = array_fill_keys($this->feature_names, 0.0);
        $this->intercept    = 0.0;

        if ('irls' === $this->solver) {
            $this->fit_irls($x, $y, $weights);
        } else {
            $this->fit_gd($x, $y, $weights);
        }

        $this->fitted = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        $probabilities = $this->predict_proba($samples);
        $predictions   = array();

        foreach ($probabilities as $row) {
            $predictions[] = $row[(string) $this->classes[1]] >= 0.5
                ? $this->classes[1]
                : $this->classes[0];
        }

        return $predictions;
    }

    public function predict_proba(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('LogisticRegression has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $eta = $this->intercept;
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('LogisticRegression input is missing ' . $name . '.');
                }
                $eta += $this->coefficients[$name] * (float) $sample[$name];
            }

            $positive = Stats::sigmoid($eta);
            $result[] = array(
                (string) $this->classes[0] => 1.0 - $positive,
                (string) $this->classes[1] => $positive,
            );
        }

        return $result;
    }

    public function score(array $samples, array $labels): float
    {
        return ClassificationMetrics::accuracy($labels, $this->predict($samples));
    }

    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return array(
            'solver'        => $this->solver,
            'learning_rate' => $this->learning_rate,
            'max_iter'      => $this->max_iter,
            'tolerance'     => $this->tolerance,
            'l2'            => $this->l2,
            'fit_intercept' => $this->fit_intercept,
            'class_weight'  => $this->class_weight,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('solver', $params)) {
            $solver = (string) $params['solver'];
            if (! in_array($solver, array('irls', 'gd'), true)) {
                throw new InvalidArgumentException('LogisticRegression solver must be irls or gd.');
            }
            $this->solver = $solver;
        }
        if (array_key_exists('learning_rate', $params)) {
            $this->learning_rate = (float) $params['learning_rate'];
        }
        if (array_key_exists('max_iter', $params)) {
            $this->max_iter = max(1, (int) $params['max_iter']);
        }
        if (array_key_exists('tolerance', $params)) {
            $this->tolerance = (float) $params['tolerance'];
        }
        if (array_key_exists('l2', $params)) {
            $l2 = (float) $params['l2'];
            if ($l2 < 0.0) {
                throw new InvalidArgumentException('LogisticRegression l2 must be >= 0.');
            }
            $this->l2 = $l2;
        }
        if (array_key_exists('fit_intercept', $params)) {
            $this->fit_intercept = (bool) $params['fit_intercept'];
        }
        if (array_key_exists('class_weight', $params)) {
            $this->class_weight = $params['class_weight'] === null ? null : (string) $params['class_weight'];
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

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'coefficients'  => $this->coefficients,
            'intercept'     => $this->intercept,
            'classes'       => $this->classes,
            'feature_names' => $this->feature_names,
            'warnings'      => $this->warnings,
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
        $model->intercept    = isset($state['intercept']) ? (float) $state['intercept'] : 0.0;
        $model->classes      = isset($state['classes']) && is_array($state['classes'])
            ? array_values($state['classes'])
            : array();
        $model->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $model->warnings = isset($state['warnings']) && is_array($state['warnings'])
            ? array_values(array_map('strval', $state['warnings']))
            : array();
        $model->fitted = $coefficients !== array() && count($model->classes) === 2;

        return $model;
    }

    /**
     * @param list<list<float>> $x       Design matrix.
     * @param list<float>       $y       Binary labels.
     * @param list<float>       $weights Observation weights.
     */
    private function fit_irls(array $x, array $y, array $weights): void
    {
        $count    = count($x);
        $features = count($x[0]);

        for ($iteration = 0; $iteration < $this->max_iter; ++$iteration) {
            $xtwx = Matrix::zeros($features, $features);
            $xtwz = array_fill(0, $features, 0.0);
            $max_change = 0.0;

            for ($row = 0; $row < $count; ++$row) {
                $eta        = $this->linear_predictor($x[$row]);
                $probability = Stats::sigmoid($eta);
                $clamped    = min(1.0 - 1.0e-12, max(1.0e-12, $probability));
                $weight     = $weights[$row] * $clamped * (1.0 - $clamped);
                $working    = $eta + ($y[$row] - $probability) / ($clamped * (1.0 - $clamped));

                for ($left = 0; $left < $features; ++$left) {
                    $left_value = $x[$row][$left];
                    $xtwz[$left] += $weight * $left_value * $working;
                    for ($right = 0; $right < $features; ++$right) {
                        $xtwx[$left][$right] += $weight * $left_value * $x[$row][$right];
                    }
                }
            }

            if ($this->l2 > 0.0) {
                for ($index = 0; $index < $features; ++$index) {
                    $xtwx[$index][$index] += $this->l2;
                }
            }

            try {
                $beta = Matrix::solve($xtwx, $xtwz);
            } catch (SingularMatrixException $exception) {
                for ($index = 0; $index < $features; ++$index) {
                    $xtwx[$index][$index] += 1.0e-8;
                }

                try {
                    $beta = Matrix::solve($xtwx, $xtwz);
                } catch (SingularMatrixException $retry) {
                    $this->warnings[] = 'irls_singular_matrix';
                    break;
                }
            }

            foreach ($beta as $index => $value) {
                $max_change = max($max_change, abs($value - $this->beta_at($index)));
            }

            $this->set_beta($beta);

            if ($max_change < $this->tolerance) {
                break;
            }
        }

        if (max(array_map('abs', array_values($this->coefficients))) > 30.0) {
            $this->warnings[] = 'possible_separation';
        }
    }

    /**
     * @param list<list<float>> $x       Design matrix.
     * @param list<float>       $y       Binary labels.
     * @param list<float>       $weights Observation weights.
     */
    private function fit_gd(array $x, array $y, array $weights): void
    {
        $count    = count($x);
        $features = count($x[0]);
        $beta     = array_fill(0, $features, 0.0);

        for ($iteration = 0; $iteration < $this->max_iter; ++$iteration) {
            $gradient = array_fill(0, $features, 0.0);

            for ($row = 0; $row < $count; ++$row) {
                $prediction = Stats::sigmoid(Matrix::dot($beta, $x[$row]));
                $error      = ($prediction - $y[$row]) * $weights[$row];
                foreach ($x[$row] as $index => $value) {
                    $gradient[$index] += $error * $value;
                }
            }

            $max_change = 0.0;
            foreach ($gradient as $index => $value) {
                $regularised = ($value / $count) + ($this->l2 * $beta[$index]);
                $update      = $this->learning_rate * $regularised;
                $beta[$index] -= $update;
                $max_change   = max($max_change, abs($update));
            }

            if ($max_change < $this->tolerance) {
                break;
            }
        }

        $this->set_beta($beta);
    }

    /**
     * @param list<float> $row Design row.
     */
    private function linear_predictor(array $row): float
    {
        $sum    = $this->intercept;
        $offset = $this->fit_intercept ? 1 : 0;

        foreach ($this->feature_names as $index => $name) {
            $sum += ($this->coefficients[$name] ?? 0.0) * ($row[$index + $offset] ?? 0.0);
        }

        return $sum;
    }

    /**
     * @param list<float> $beta Coefficients, intercept first when enabled.
     */
    private function set_beta(array $beta): void
    {
        $offset = 0;
        if ($this->fit_intercept) {
            $this->intercept = $beta[0];
            $offset          = 1;
        } else {
            $this->intercept = 0.0;
        }

        foreach ($this->feature_names as $index => $name) {
            $this->coefficients[$name] = $beta[$index + $offset] ?? 0.0;
        }
    }

    private function beta_at(int $index): float
    {
        $offset = 0;
        if ($this->fit_intercept) {
            if (0 === $index) {
                return $this->intercept;
            }
            $offset = 1;
        }

        $name = $this->feature_names[$index - $offset] ?? '';

        return $this->coefficients[$name] ?? 0.0;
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
            if ($this->fit_intercept) {
                $row[] = 1.0;
            }
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('LogisticRegression requires numeric feature ' . $name . '.');
                }
                $row[] = (float) $sample[$name];
            }
            $matrix[] = $row;
        }

        return $matrix;
    }

    /**
     * @param list<float> $y Binary labels.
     *
     * @return list<float>
     */
    private function class_weights(array $y): array
    {
        if ('balanced' !== $this->class_weight) {
            return array_fill(0, count($y), 1.0);
        }

        $positive = 0;
        foreach ($y as $label) {
            $positive += $label > 0.5 ? 1 : 0;
        }
        $negative = count($y) - $positive;
        $total    = count($y);

        $positive_weight = $positive > 0 ? $total / (2.0 * $positive) : 1.0;
        $negative_weight = $negative > 0 ? $total / (2.0 * $negative) : 1.0;

        $weights = array();
        foreach ($y as $label) {
            $weights[] = $label > 0.5 ? $positive_weight : $negative_weight;
        }

        return $weights;
    }
}
