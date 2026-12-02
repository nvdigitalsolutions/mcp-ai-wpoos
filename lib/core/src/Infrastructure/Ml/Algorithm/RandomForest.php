<?php

/**
 * Random forest classifier.
 *
 * Bagged CART trees with per-split feature subsampling. The forest exposes
 * OOB accuracy and aggregated feature importance, and serialises as plain
 * arrays so the model store never needs object hydration.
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

final class RandomForest implements ClassifierInterface
{
    private int $n_estimators;

    private int $max_depth;

    private int $min_samples_split;

    private int $min_samples_leaf;

    private int|string|null $max_features;

    private bool $bootstrap;

    private ?int $seed;

    /** @var list<DecisionTree> */
    private array $trees = array();

    /** @var list<string> */
    private array $classes = array();

    /** @var list<string> */
    private array $feature_names = array();

    /** @var array<string,float> */
    private array $importances = array();

    private ?float $oob_score = null;

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->n_estimators      = isset($params['n_estimators']) ? max(1, (int) $params['n_estimators']) : 100;
        $this->max_depth         = isset($params['max_depth']) ? max(1, (int) $params['max_depth']) : 10;
        $this->min_samples_split = isset($params['min_samples_split']) ? max(2, (int) $params['min_samples_split']) : 2;
        $this->min_samples_leaf  = isset($params['min_samples_leaf']) ? max(1, (int) $params['min_samples_leaf']) : 1;
        $this->max_features      = isset($params['max_features']) ? $params['max_features'] : 'sqrt';
        $this->bootstrap         = isset($params['bootstrap']) ? (bool) $params['bootstrap'] : true;
        $this->seed              = isset($params['seed']) ? (int) $params['seed'] : null;
    }

    public function fit(array $samples, array $labels = array()): self
    {
        if ($samples === array() || count($samples) !== count($labels)) {
            throw new InvalidTrainingDataException('RandomForest requires samples and matching labels.');
        }

        $this->feature_names = array_keys($samples[0]);
        $this->classes       = array();
        foreach ($labels as $label) {
            if (! in_array((string) $label, $this->classes, true)) {
                $this->classes[] = (string) $label;
            }
        }

        $this->trees       = array();
        $this->importances = array_fill_keys($this->feature_names, 0.0);
        $oob_votes         = array();

        for ($tree_index = 0; $tree_index < $this->n_estimators; ++$tree_index) {
            $random = new SeededRandom($this->seed !== null ? $this->seed + $tree_index : null);
            $rows   = array();
            $row_labels = array();
            $in_bag = array();

            if ($this->bootstrap) {
                for ($draw = 0; $draw < count($samples); ++$draw) {
                    $index = $random->int(0, count($samples) - 1);
                    $rows[] = $samples[$index];
                    $row_labels[] = $labels[$index];
                    $in_bag[$index] = true;
                }
            } else {
                $rows       = $samples;
                $row_labels = $labels;
            }

            $tree = new DecisionTree(
                array(
                    'criterion'         => 'gini',
                    'max_depth'         => $this->max_depth,
                    'min_samples_split' => $this->min_samples_split,
                    'min_samples_leaf'  => $this->min_samples_leaf,
                    'max_features'      => $this->max_features,
                    'seed'              => $this->seed !== null ? $this->seed + $tree_index : null,
                )
            );
            $tree->fit($rows, $row_labels);
            $this->trees[] = $tree;

            foreach ($tree->feature_importances() as $name => $importance) {
                $this->importances[$name] += $importance;
            }

            if ($this->bootstrap) {
                foreach ($samples as $index => $sample) {
                    if (isset($in_bag[$index])) {
                        continue;
                    }
                    $probabilities = $tree->predict_proba(array($sample));
                    foreach ($probabilities[0] as $label => $probability) {
                        $oob_votes[$index][$label] = ($oob_votes[$index][$label] ?? 0.0) + $probability;
                    }
                }
            }
        }

        $total = array_sum($this->importances);
        if ($total > 0.0) {
            foreach ($this->importances as $name => $importance) {
                $this->importances[$name] = $importance / $total;
            }
        }

        $this->oob_score = $this->compute_oob_score($samples, $labels, $oob_votes);
        $this->fitted    = true;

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
            throw new EstimatorNotFittedException('RandomForest has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $sums = array_fill_keys($this->classes, 0.0);
            foreach ($this->trees as $tree) {
                $probabilities = $tree->predict_proba(array($sample));
                foreach ($probabilities[0] as $label => $probability) {
                    if (array_key_exists($label, $sums)) {
                        $sums[$label] += $probability;
                    }
                }
            }

            $count = max(1, count($this->trees));
            $row   = array();
            foreach ($sums as $label => $sum) {
                $row[$label] = $sum / $count;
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
            'n_estimators'      => $this->n_estimators,
            'max_depth'         => $this->max_depth,
            'min_samples_split' => $this->min_samples_split,
            'min_samples_leaf'  => $this->min_samples_leaf,
            'max_features'      => $this->max_features,
            'bootstrap'         => $this->bootstrap,
            'seed'              => $this->seed,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('n_estimators', $params)) {
            $this->n_estimators = max(1, (int) $params['n_estimators']);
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
        if (array_key_exists('bootstrap', $params)) {
            $this->bootstrap = (bool) $params['bootstrap'];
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

    public function oob_score(): ?float
    {
        return $this->oob_score;
    }

    /** @return array<string,float> */
    public function feature_importances(): array
    {
        return $this->importances;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        $trees = array();
        foreach ($this->trees as $tree) {
            $trees[] = $tree->export();
        }

        return array(
            'trees'          => $trees,
            'classes'        => $this->classes,
            'feature_names'  => $this->feature_names,
            'importances'    => $this->importances,
            'oob_score'      => $this->oob_score,
            'params'         => $this->get_params(),
        );
    }

    /**
     * @param array<string,mixed> $state Exported state.
     */
    public static function import(array $state): self
    {
        $forest = new self(isset($state['params']) && is_array($state['params']) ? $state['params'] : array());
        $forest->classes       = isset($state['classes']) && is_array($state['classes'])
            ? array_values(array_map('strval', $state['classes']))
            : array();
        $forest->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();

        $importances = array();
        if (isset($state['importances']) && is_array($state['importances'])) {
            foreach ($state['importances'] as $name => $value) {
                $importances[(string) $name] = (float) $value;
            }
        }
        $forest->importances = $importances;
        $forest->oob_score   = isset($state['oob_score']) ? (float) $state['oob_score'] : null;

        $trees = array();
        if (isset($state['trees']) && is_array($state['trees'])) {
            foreach ($state['trees'] as $tree_state) {
                if (is_array($tree_state)) {
                    $trees[] = DecisionTree::import($tree_state);
                }
            }
        }
        $forest->trees  = $trees;
        $forest->fitted = $trees !== array();

        return $forest;
    }

    /**
     * @param list<array<string,float|int>> $samples Samples.
     * @param list<int|float|string>        $labels  Labels.
     * @param array<int,array<string,float>> $votes  OOB probability sums.
     */
    private function compute_oob_score(array $samples, array $labels, array $votes): ?float
    {
        if ($votes === array()) {
            return null;
        }

        $correct = 0;
        $total   = 0;
        foreach ($votes as $index => $row) {
            $best_label = null;
            $best       = -1.0;
            foreach ($row as $label => $score) {
                if ($score > $best) {
                    $best       = $score;
                    $best_label = $label;
                }
            }

            ++$total;
            if ($best_label !== null && $best_label === (string) $labels[$index]) {
                ++$correct;
            }
        }

        return $correct / $total;
    }

    private function cast_label(string $label): int|float|string
    {
        if (is_numeric($label)) {
            return str_contains($label, '.') ? (float) $label : (int) $label;
        }

        return $label;
    }
}
