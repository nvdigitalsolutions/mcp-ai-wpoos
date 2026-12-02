<?php

/**
 * k-nearest neighbours classifier.
 *
 * Training stores the labelled rows; prediction scans them. The estimator is
 * intentionally simple and bounded: a configurable row ceiling prevents a
 * request from degenerating into an unbounded O(n²) scan.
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
use Nvoos\Core\Infrastructure\Ml\Math\Distance;

final class KNearestNeighbors implements ClassifierInterface
{
    private const MAX_TRAINING_ROWS = 20000;

    private int $k;

    private string $metric;

    private string $weights;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var list<array<string,float>> */
    private array $samples = array();

    /** @var list<int|float|string> */
    private array $labels = array();

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->k       = isset($params['k']) ? max(1, (int) $params['k']) : 5;
        $this->metric  = isset($params['metric']) ? (string) $params['metric'] : 'euclidean';
        $this->weights = isset($params['weights']) ? (string) $params['weights'] : 'uniform';

        $this->validate_options();
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('KNearestNeighbors requires samples and matching labels.');
        }

        if (count($samples) > self::MAX_TRAINING_ROWS) {
            throw new InvalidTrainingDataException('KNearestNeighbors training set exceeds the safe row ceiling.');
        }

        $this->feature_names = array_keys($samples[0]);
        $this->samples       = array();
        foreach ($samples as $sample) {
            $point = array();
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('KNearestNeighbors requires numeric feature ' . $name . '.');
                }
                $point[$name] = (float) $sample[$name];
            }
            $this->samples[] = $point;
        }

        $this->labels = array_values($labels);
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
            throw new EstimatorNotFittedException('KNearestNeighbors has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $point      = $this->point($sample);
            $neighbours = array();

            foreach ($this->samples as $index => $training) {
                $neighbours[] = array(
                    'label'    => $this->labels[$index],
                    'distance' => $this->distance($point, $training),
                );
            }

            usort(
                $neighbours,
                static function (array $left, array $right): int {
                    return $left['distance'] <=> $right['distance'];
                }
            );

            $take   = min($this->k, count($neighbours));
            $scores = array();

            for ($index = 0; $index < $take; ++$index) {
                $label = (string) $neighbours[$index]['label'];
                $weight = 'distance' === $this->weights
                    ? 1.0 / max(1.0e-9, $neighbours[$index]['distance'])
                    : 1.0;
                $scores[$label] = ($scores[$label] ?? 0.0) + $weight;
            }

            $total = array_sum($scores);
            $row   = array();
            foreach ($scores as $label => $score) {
                $row[$label] = $total > 0.0 ? $score / $total : 0.0;
            }
            $result[] = $row;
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
            'k'       => $this->k,
            'metric'  => $this->metric,
            'weights' => $this->weights,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('k', $params)) {
            $this->k = max(1, (int) $params['k']);
        }
        if (array_key_exists('metric', $params)) {
            $this->metric = (string) $params['metric'];
        }
        if (array_key_exists('weights', $params)) {
            $this->weights = (string) $params['weights'];
        }

        $this->validate_options();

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
            'samples'       => $this->samples,
            'labels'        => $this->labels,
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

        $samples = array();
        if (isset($state['samples']) && is_array($state['samples'])) {
            foreach ($state['samples'] as $sample) {
                if (! is_array($sample)) {
                    continue;
                }
                $point = array();
                foreach ($sample as $name => $value) {
                    $point[(string) $name] = (float) $value;
                }
                $samples[] = $point;
            }
        }
        $model->samples = $samples;
        $model->labels  = isset($state['labels']) && is_array($state['labels'])
            ? array_values($state['labels'])
            : array();
        $model->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $model->fitted = $samples !== array() && $model->labels !== array();

        return $model;
    }

    /**
     * @param array<string,float|int> $sample Sample.
     *
     * @return array<string,float>
     */
    private function point(array $sample): array
    {
        $point = array();
        foreach ($this->feature_names as $name) {
            if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                throw new InvalidTrainingDataException('KNearestNeighbors input is missing ' . $name . '.');
            }
            $point[$name] = (float) $sample[$name];
        }

        return $point;
    }

    /**
     * @param array<string,float> $a First point.
     * @param array<string,float> $b Second point.
     */
    private function distance(array $a, array $b): float
    {
        if ('manhattan' === $this->metric) {
            return Distance::manhattan($a, $b);
        }
        if ('cosine' === $this->metric) {
            return Distance::cosine($a, $b);
        }

        return Distance::euclidean($a, $b);
    }

    private function validate_options(): void
    {
        if (! in_array($this->metric, array('euclidean', 'manhattan', 'cosine'), true)) {
            throw new InvalidArgumentException('KNearestNeighbors metric must be euclidean, manhattan, or cosine.');
        }

        if (! in_array($this->weights, array('uniform', 'distance'), true)) {
            throw new InvalidArgumentException('KNearestNeighbors weights must be uniform or distance.');
        }
    }

    private function cast_label(string $label): int|float|string
    {
        if (is_numeric($label)) {
            return str_contains($label, '.') ? (float) $label : (int) $label;
        }

        return $label;
    }
}
