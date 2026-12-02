<?php

/**
 * Gaussian and multinomial naive Bayes.
 *
 * All likelihood arithmetic is performed in log space; class probabilities
 * are produced with a log-sum-exp denominator so long feature vectors do not
 * underflow.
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
use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Infrastructure\Ml\Math\Stats;

final class NaiveBayes implements ClassifierInterface
{
    private const VARIANCE_FLOOR = 1.0e-9;

    private string $variant;

    private float $alpha;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var list<int|float|string> */
    private array $classes = array();

    /** @var array<string,float> */
    private array $priors = array();

    /** @var array<string,array<string,float>> */
    private array $means = array();

    /** @var array<string,array<string,float>> */
    private array $variances = array();

    /** @var array<string,array<string,float>> */
    private array $token_counts = array();

    /** @var array<string,float> */
    private array $token_totals = array();

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->variant = isset($params['variant']) ? (string) $params['variant'] : 'gaussian';
        $this->alpha   = isset($params['alpha']) ? (float) $params['alpha'] : 1.0;

        if (! in_array($this->variant, array('gaussian', 'multinomial'), true)) {
            throw new InvalidArgumentException('NaiveBayes variant must be gaussian or multinomial.');
        }

        if ($this->alpha < 0.0) {
            throw new InvalidArgumentException('NaiveBayes alpha must be >= 0.');
        }
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('NaiveBayes requires samples and matching labels.');
        }

        $this->feature_names = array_keys($samples[0]);
        $grouped             = array();

        foreach ($samples as $index => $sample) {
            $label = (string) $labels[$index];
            if (! in_array($labels[$index], $this->classes, true)) {
                $this->classes[] = $labels[$index];
            }
            $grouped[$label][] = $this->numeric_row($sample);
        }

        $total = count($samples);
        $this->priors = array();
        foreach ($grouped as $label => $rows) {
            $this->priors[$label] = count($rows) / $total;
        }

        if ('gaussian' === $this->variant) {
            $this->fit_gaussian($grouped);
        } else {
            $this->fit_multinomial($grouped);
        }

        $this->fitted = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        $probabilities = $this->predict_proba($samples);
        $predictions   = array();

        foreach ($probabilities as $row) {
            $best_label = null;
            $best       = -1.0;
            foreach ($row as $label => $probability) {
                if ($probability > $best) {
                    $best       = $probability;
                    $best_label = $label;
                }
            }
            $predictions[] = $this->cast_label((string) $best_label);
        }

        return $predictions;
    }

    public function predict_proba(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('NaiveBayes has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row     = $this->numeric_row($sample);
            $log_scores = array();

            foreach ($this->classes as $class) {
                $key = (string) $class;
                $log_scores[$key] = log(max(1.0e-300, $this->priors[$key] ?? 0.0))
                    + ('gaussian' === $this->variant
                        ? $this->gaussian_log_likelihood($key, $row)
                        : $this->multinomial_log_likelihood($key, $row));
            }

            $denominator = Stats::log_sum_exp(array_values($log_scores));
            $probabilities = array();
            foreach ($log_scores as $label => $score) {
                $probabilities[$label] = exp($score - $denominator);
            }
            $result[] = $probabilities;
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
            'variant' => $this->variant,
            'alpha'   => $this->alpha,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('variant', $params)) {
            $variant = (string) $params['variant'];
            if (! in_array($variant, array('gaussian', 'multinomial'), true)) {
                throw new InvalidArgumentException('NaiveBayes variant must be gaussian or multinomial.');
            }
            $this->variant = $variant;
        }
        if (array_key_exists('alpha', $params)) {
            $alpha = (float) $params['alpha'];
            if ($alpha < 0.0) {
                throw new InvalidArgumentException('NaiveBayes alpha must be >= 0.');
            }
            $this->alpha = $alpha;
        }

        return $this;
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'classes'       => $this->classes,
            'priors'        => $this->priors,
            'means'         => $this->means,
            'variances'     => $this->variances,
            'token_counts'  => $this->token_counts,
            'token_totals'  => $this->token_totals,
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

        $model->classes = isset($state['classes']) && is_array($state['classes'])
            ? array_values($state['classes'])
            : array();
        $model->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();

        $model->priors = self::float_map(isset($state['priors']) && is_array($state['priors']) ? $state['priors'] : array());
        $model->means = self::nested_float_map(isset($state['means']) && is_array($state['means']) ? $state['means'] : array());
        $model->variances = self::nested_float_map(isset($state['variances']) && is_array($state['variances']) ? $state['variances'] : array());
        $model->token_counts = self::nested_float_map(isset($state['token_counts']) && is_array($state['token_counts']) ? $state['token_counts'] : array());
        $model->token_totals = self::float_map(isset($state['token_totals']) && is_array($state['token_totals']) ? $state['token_totals'] : array());
        $model->fitted = $model->classes !== array() && $model->feature_names !== array();

        return $model;
    }

    /**
     * @param array<string|int,mixed> $values Values.
     *
     * @return array<string,float>
     */
    private static function float_map(array $values): array
    {
        $result = array();
        foreach ($values as $key => $value) {
            $result[(string) $key] = (float) $value;
        }

        return $result;
    }

    /**
     * @param array<string|int,mixed> $values Values.
     *
     * @return array<string,array<string,float>>
     */
    private static function nested_float_map(array $values): array
    {
        $result = array();
        foreach ($values as $key => $nested) {
            if (! is_array($nested)) {
                continue;
            }
            $result[(string) $key] = self::float_map($nested);
        }

        return $result;
    }

    /**
     * @param array<string,array<int,array<string,float>>> $grouped Rows keyed by class.
     */
    private function fit_gaussian(array $grouped): void
    {
        $this->means     = array();
        $this->variances = array();

        foreach ($grouped as $label => $rows) {
            foreach ($this->feature_names as $name) {
                $values = array();
                foreach ($rows as $row) {
                    $values[] = $row[$name];
                }

                $this->means[$label][$name]     = Stats::mean($values);
                $this->variances[$label][$name] = max(self::VARIANCE_FLOOR, Stats::variance($values));
            }
        }
    }

    /**
     * @param array<string,array<int,array<string,float>>> $grouped Rows keyed by class.
     */
    private function fit_multinomial(array $grouped): void
    {
        $this->token_counts  = array();
        $this->token_totals  = array();

        foreach ($grouped as $label => $rows) {
            $totals = array_fill_keys($this->feature_names, 0.0);
            foreach ($rows as $row) {
                foreach ($row as $name => $value) {
                    $totals[$name] += max(0.0, $value);
                }
            }

            $this->token_counts[$label] = $totals;
            $this->token_totals[$label] = array_sum($totals);
        }
    }

    /**
     * @param array<string,float> $row Row.
     */
    private function gaussian_log_likelihood(string $label, array $row): float
    {
        $score = 0.0;
        foreach ($this->feature_names as $name) {
            $mean     = $this->means[$label][$name] ?? 0.0;
            $variance = max(self::VARIANCE_FLOOR, $this->variances[$label][$name] ?? self::VARIANCE_FLOOR);
            $delta    = $row[$name] - $mean;
            $score   += -0.5 * log(2.0 * M_PI * $variance) - ($delta * $delta) / (2.0 * $variance);
        }

        return $score;
    }

    /**
     * @param array<string,float> $row Row.
     */
    private function multinomial_log_likelihood(string $label, array $row): float
    {
        $score      = 0.0;
        $total      = $this->token_totals[$label] ?? 0.0;
        $vocabulary = max(1, count($this->feature_names));
        $denominator = $total + $this->alpha * $vocabulary;

        foreach ($this->feature_names as $name) {
            if ($denominator <= 0.0) {
                continue;
            }
            $probability = (($this->token_counts[$label][$name] ?? 0.0) + $this->alpha) / $denominator;
            $score      += $row[$name] * log(max(1.0e-300, $probability));
        }

        return $score;
    }

    /**
     * @param array<string,float|int> $sample Sample.
     *
     * @return array<string,float>
     */
    private function numeric_row(array $sample): array
    {
        $row = array();
        foreach ($this->feature_names as $name) {
            if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                throw new InvalidTrainingDataException('NaiveBayes requires numeric feature ' . $name . '.');
            }
            $row[$name] = (float) $sample[$name];
        }

        return $row;
    }

    private function cast_label(string $label): int|float|string
    {
        if (is_numeric($label)) {
            return str_contains($label, '.') ? (float) $label : (int) $label;
        }

        return $label;
    }
}
