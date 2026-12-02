<?php

/**
 * CART decision tree classifier.
 *
 * Numeric features only; categorical features are one-hot encoded upstream.
 * The fitted tree is a nested array so it serialises to JSON without custom
 * object hydration.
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
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;

final class DecisionTree implements ClassifierInterface
{
    private string $criterion;

    private int $max_depth;

    private int $min_samples_split;

    private int $min_samples_leaf;

    private int|string|null $max_features;

    private ?int $seed;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var list<string> */
    private array $classes = array();

    /** @var array<string,mixed> */
    private array $tree = array();

    /** @var array<string,float> */
    private array $importances = array();

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->criterion         = isset($params['criterion']) ? (string) $params['criterion'] : 'gini';
        $this->max_depth         = isset($params['max_depth']) ? max(1, (int) $params['max_depth']) : 10;
        $this->min_samples_split = isset($params['min_samples_split']) ? max(2, (int) $params['min_samples_split']) : 2;
        $this->min_samples_leaf  = isset($params['min_samples_leaf']) ? max(1, (int) $params['min_samples_leaf']) : 1;
        $this->max_features      = isset($params['max_features']) ? $params['max_features'] : null;
        $this->seed              = isset($params['seed']) ? (int) $params['seed'] : null;

        if (! in_array($this->criterion, array('gini', 'entropy'), true)) {
            throw new InvalidArgumentException('DecisionTree criterion must be gini or entropy.');
        }
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('DecisionTree requires samples and matching labels.');
        }

        $this->feature_names = array_keys($samples[0]);
        $this->classes       = array();
        foreach ($labels as $label) {
            if (! in_array((string) $label, $this->classes, true)) {
                $this->classes[] = (string) $label;
            }
        }

        $rows     = $this->numeric_rows($samples);
        $strings  = array_map('strval', $labels);
        $this->importances = array_fill_keys($this->feature_names, 0.0);
        $this->tree        = $this->build_node($rows, $strings, 0);

        $total = array_sum($this->importances);
        if ($total > 0.0) {
            foreach ($this->importances as $name => $value) {
                $this->importances[$name] = $value / $total;
            }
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
            throw new EstimatorNotFittedException('DecisionTree has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row  = $this->numeric_row($sample);
            $node = $this->tree;

            while (true) {
                if (! empty($node['leaf'])) {
                    $result[] = $node['distribution'];
                    break;
                }

                $feature = (string) $node['feature'];
                $node    = $row[$feature] <= (float) $node['threshold'] ? $node['left'] : $node['right'];
            }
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
            'criterion'         => $this->criterion,
            'max_depth'         => $this->max_depth,
            'min_samples_split' => $this->min_samples_split,
            'min_samples_leaf'  => $this->min_samples_leaf,
            'max_features'      => $this->max_features,
            'seed'              => $this->seed,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('criterion', $params)) {
            $criterion = (string) $params['criterion'];
            if (! in_array($criterion, array('gini', 'entropy'), true)) {
                throw new InvalidArgumentException('DecisionTree criterion must be gini or entropy.');
            }
            $this->criterion = $criterion;
        }
        if (array_key_exists('max_depth', $params)) {
            $this->max_depth = max(1, (int) $params['max_depth']);
        }
        if (array_key_exists('min_samples_split', $params)) {
            $this->min_samples_split = max(2, (int) $params['min_samples_split']);
        }
        if (array_key_exists('min_samples_leaf', $params)) {
            $this->min_samples_leaf = max(1, (int) $params['min_samples_leaf']);
        }
        if (array_key_exists('max_features', $params)) {
            $this->max_features = $params['max_features'];
        }
        if (array_key_exists('seed', $params)) {
            $this->seed = $params['seed'] === null ? null : (int) $params['seed'];
        }

        return $this;
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    /** @return array<string,float> */
    public function feature_importances(): array
    {
        return $this->importances;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'tree'           => $this->tree,
            'feature_names'  => $this->feature_names,
            'classes'        => $this->classes,
            'importances'    => $this->importances,
            'params'         => $this->get_params(),
        );
    }

    /**
     * @param array<string,mixed> $state Exported state.
     */
    public static function import(array $state): self
    {
        $tree = new self(isset($state['params']) && is_array($state['params']) ? $state['params'] : array());
        $tree->tree          = isset($state['tree']) && is_array($state['tree']) ? $state['tree'] : array();
        $tree->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $tree->classes       = isset($state['classes']) && is_array($state['classes'])
            ? array_values(array_map('strval', $state['classes']))
            : array();

        $importances = array();
        if (isset($state['importances']) && is_array($state['importances'])) {
            foreach ($state['importances'] as $name => $value) {
                $importances[(string) $name] = (float) $value;
            }
        }
        $tree->importances = $importances;
        $tree->fitted      = $tree->tree !== array();

        return $tree;
    }

    /**
     * @param list<array<string,float>> $rows   Rows.
     * @param list<string>              $labels Labels.
     *
     * @return array<string,mixed>
     */
    private function build_node(array $rows, array $labels, int $depth): array
    {
        $count = count($rows);
        $leaf  = $this->leaf($labels);

        if ($count < $this->min_samples_split || $depth >= $this->max_depth || count($this->class_counts($labels)) === 1) {
            return $leaf;
        }

        $features = $this->candidate_features();
        $parent   = $this->impurity($labels);
        $best     = null;
        $best_gain = 0.0;

        foreach ($features as $feature) {
            $values = array();
            foreach ($rows as $row) {
                $values[] = $row[$feature];
            }
            sort($values, SORT_NUMERIC);
            $unique = array_values(array_unique($values));

            for ($index = 0; $index < count($unique) - 1; ++$index) {
                $threshold = ($unique[$index] + $unique[$index + 1]) / 2.0;
                $left_rows = array();
                $left_labels = array();
                $right_rows = array();
                $right_labels = array();

                foreach ($rows as $row_index => $row) {
                    if ($row[$feature] <= $threshold) {
                        $left_rows[]   = $row;
                        $left_labels[] = $labels[$row_index];
                    } else {
                        $right_rows[]   = $row;
                        $right_labels[] = $labels[$row_index];
                    }
                }

                if (count($left_rows) < $this->min_samples_leaf || count($right_rows) < $this->min_samples_leaf) {
                    continue;
                }

                $weighted = (count($left_rows) / $count) * $this->impurity($left_labels)
                    + (count($right_rows) / $count) * $this->impurity($right_labels);
                $gain = $parent - $weighted;

                if ($gain > $best_gain) {
                    $best_gain = $gain;
                    $best      = array(
                        'feature'       => $feature,
                        'threshold'     => $threshold,
                        'left_rows'     => $left_rows,
                        'left_labels'   => $left_labels,
                        'right_rows'    => $right_rows,
                        'right_labels'  => $right_labels,
                    );
                }
            }
        }

        if ($best === null || $best_gain <= 1.0e-12) {
            return $leaf;
        }

        $this->importances[$best['feature']] = ($this->importances[$best['feature']] ?? 0.0)
            + ($count * $best_gain);

        return array(
            'leaf'      => false,
            'feature'   => $best['feature'],
            'threshold' => $best['threshold'],
            'left'      => $this->build_node($best['left_rows'], $best['left_labels'], $depth + 1),
            'right'     => $this->build_node($best['right_rows'], $best['right_labels'], $depth + 1),
        );
    }

    /**
     * @param list<string> $labels Labels.
     *
     * @return array<string,mixed>
     */
    private function leaf(array $labels): array
    {
        $counts = $this->class_counts($labels);
        $total  = max(1, count($labels));
        $distribution = array();
        foreach ($counts as $label => $count) {
            $distribution[$label] = $count / $total;
        }

        arsort($counts);
        $label = (string) array_key_first($counts);

        return array(
            'leaf'         => true,
            'label'        => $label,
            'distribution' => $distribution,
        );
    }

    /**
     * @param list<string> $labels Labels.
     *
     * @return array<string,int>
     */
    private function class_counts(array $labels): array
    {
        $counts = array();
        foreach ($labels as $label) {
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * @param list<string> $labels Labels.
     */
    private function impurity(array $labels): float
    {
        $counts = $this->class_counts($labels);
        $total  = max(1, count($labels));
        $score  = 0.0;

        foreach ($counts as $count) {
            $probability = $count / $total;
            $score      += 'entropy' === $this->criterion
                ? -$probability * log($probability, 2.0)
                : $probability * $probability;
        }

        return 'entropy' === $this->criterion ? $score : 1.0 - $score;
    }

    /** @return list<string> */
    private function candidate_features(): array
    {
        $features = $this->feature_names;
        $count    = count($features);

        if ($this->max_features === null) {
            return $features;
        }

        $take = $this->max_features;
        if ('sqrt' === $take) {
            $take = (int) ceil(sqrt($count));
        } elseif ('log2' === $take) {
            $take = (int) ceil(log($count, 2.0));
        } elseif (is_numeric($take)) {
            $take = (int) $take;
        }

        $take = max(1, min($count, (int) $take));
        if ($take === $count) {
            return $features;
        }

        $random = new SeededRandom($this->seed);
        $picked = $random->shuffle($features);

        return array_slice($picked, 0, $take);
    }

    /**
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<array<string,float>>
     */
    private function numeric_rows(array $samples): array
    {
        $rows = array();
        foreach ($samples as $sample) {
            $rows[] = $this->numeric_row($sample);
        }

        return $rows;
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
                throw new InvalidTrainingDataException('DecisionTree requires numeric feature ' . $name . '.');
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
