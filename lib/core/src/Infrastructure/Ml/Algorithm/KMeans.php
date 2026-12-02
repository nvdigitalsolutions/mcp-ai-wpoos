<?php

/**
 * k-means clustering with k-means++ seeding and multiple restarts.
 *
 * Returns assignments plus the diagnostics needed to judge the result:
 * centroids, inertia, and the seed used.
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
use Nvoos\Core\Domain\Contract\ClustererInterface;
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Infrastructure\Ml\Math\Distance;
use Nvoos\Core\Infrastructure\Ml\Math\SeededRandom;
use RuntimeException;

final class KMeans implements ClustererInterface
{
    private int $k;

    private string $init;

    private int $n_init;

    private int $max_iter;

    private float $tolerance;

    private ?int $seed;

    /** @var list<string> */
    private array $feature_names = array();

    /** @var list<array<string,float>> */
    private array $centroids = array();

    /** @var list<int> */
    private array $assignments = array();

    private float $inertia = 0.0;

    private bool $fitted = false;

    /**
     * @param array<string,mixed> $params Hyperparameters.
     */
    public function __construct(array $params = array())
    {
        $this->k         = isset($params['k']) ? (int) $params['k'] : 2;
        $this->init      = isset($params['init']) ? (string) $params['init'] : 'kmeans++';
        $this->n_init    = isset($params['n_init']) ? max(1, (int) $params['n_init']) : 10;
        $this->max_iter  = isset($params['max_iter']) ? max(1, (int) $params['max_iter']) : 300;
        $this->tolerance = isset($params['tolerance']) ? (float) $params['tolerance'] : 1.0e-4;
        $this->seed      = isset($params['seed']) ? (int) $params['seed'] : null;

        if (! in_array($this->init, array('kmeans++', 'random'), true)) {
            throw new InvalidArgumentException('KMeans init must be kmeans++ or random.');
        }
    }

    public function fit(array $samples, array $labels = array()): self
    {
        $count = count($samples);
        if ($count < 2) {
            throw new InvalidTrainingDataException('KMeans requires at least two samples.');
        }

        if ($this->k < 2 || $this->k > $count) {
            throw new InvalidTrainingDataException('KMeans requires 2 <= k <= sample count.');
        }

        $this->feature_names = array_keys($samples[0]);
        $points              = $this->points($samples);

        $best_inertia   = INF;
        $best_centroids = array();
        $best_assign    = array();

        for ($restart = 0; $restart < $this->n_init; ++$restart) {
            $random = new SeededRandom($this->seed !== null ? $this->seed + $restart : null);
            $centroids = 'kmeans++' === $this->init
                ? $this->seed_kmeans_plus_plus($points, $random)
                : $this->seed_random($points, $random);

            $assignments = array();
            $iterations  = 0;

            while ($iterations < $this->max_iter) {
                $new_assignments = $this->assign($points, $centroids);
                $shift           = $this->centroid_shift($centroids, $points, $new_assignments);
                $centroids       = $this->recompute_centroids($points, $new_assignments);
                $assignments     = $new_assignments;
                ++$iterations;

                if ($shift <= $this->tolerance) {
                    break;
                }
            }

            $inertia = $this->inertia($points, $centroids, $assignments);
            if ($inertia < $best_inertia) {
                $best_inertia   = $inertia;
                $best_centroids = $centroids;
                $best_assign    = $assignments;
            }
        }

        $this->centroids   = $best_centroids;
        $this->assignments = $best_assign;
        $this->inertia     = is_finite($best_inertia) ? $best_inertia : 0.0;
        $this->fitted      = true;

        return $this;
    }

    public function predict(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('KMeans has not been fitted.');
        }

        return $this->assign($this->points($samples), $this->centroids);
    }

    public function score(array $samples, array $labels): float
    {
        throw new RuntimeException('KMeans has no supervised score; use ClusteringMetrics.');
    }

    /** @return array<string,mixed> */
    public function get_params(): array
    {
        return array(
            'k'         => $this->k,
            'init'      => $this->init,
            'n_init'    => $this->n_init,
            'max_iter'  => $this->max_iter,
            'tolerance' => $this->tolerance,
            'seed'      => $this->seed,
        );
    }

    public function set_params(array $params): self
    {
        if (array_key_exists('k', $params)) {
            $this->k = (int) $params['k'];
        }
        if (array_key_exists('init', $params)) {
            $init = (string) $params['init'];
            if (! in_array($init, array('kmeans++', 'random'), true)) {
                throw new InvalidArgumentException('KMeans init must be kmeans++ or random.');
            }
            $this->init = $init;
        }
        if (array_key_exists('n_init', $params)) {
            $this->n_init = max(1, (int) $params['n_init']);
        }
        if (array_key_exists('max_iter', $params)) {
            $this->max_iter = max(1, (int) $params['max_iter']);
        }
        if (array_key_exists('tolerance', $params)) {
            $this->tolerance = (float) $params['tolerance'];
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

    /** @return list<array<string,float>> */
    public function get_centroids(): array
    {
        return $this->centroids;
    }

    /** @return list<int> */
    public function get_assignments(): array
    {
        return $this->assignments;
    }

    public function get_inertia(): float
    {
        return $this->inertia;
    }

    /** @return array<string,mixed> */
    public function export(): array
    {
        return array(
            'centroids'     => $this->centroids,
            'assignments'   => $this->assignments,
            'inertia'       => $this->inertia,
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

        $centroids = array();
        if (isset($state['centroids']) && is_array($state['centroids'])) {
            foreach ($state['centroids'] as $centroid) {
                if (! is_array($centroid)) {
                    continue;
                }
                $point = array();
                foreach ($centroid as $name => $value) {
                    $point[(string) $name] = (float) $value;
                }
                $centroids[] = $point;
            }
        }
        $model->centroids = $centroids;

        $assignments = array();
        if (isset($state['assignments']) && is_array($state['assignments'])) {
            foreach ($state['assignments'] as $value) {
                $assignments[] = (int) $value;
            }
        }
        $model->assignments = $assignments;
        $model->inertia     = isset($state['inertia']) ? (float) $state['inertia'] : 0.0;
        $model->feature_names = isset($state['feature_names']) && is_array($state['feature_names'])
            ? array_values(array_map('strval', $state['feature_names']))
            : array();
        $model->fitted = $centroids !== array();

        return $model;
    }

    /**
     * @param list<array<string,float|int>> $samples Samples.
     *
     * @return list<array<string,float>>
     */
    private function points(array $samples): array
    {
        $points = array();
        foreach ($samples as $sample) {
            $point = array();
            foreach ($this->feature_names as $name) {
                if (! array_key_exists($name, $sample) || ! is_numeric($sample[$name])) {
                    throw new InvalidTrainingDataException('KMeans requires numeric feature ' . $name . '.');
                }
                $point[$name] = (float) $sample[$name];
            }
            $points[] = $point;
        }

        return $points;
    }

    /**
     * @param list<array<string,float>> $points Points.
     *
     * @return list<array<string,float>>
     */
    private function seed_random(array $points, SeededRandom $random): array
    {
        $indices   = $random->sample_indices(count($points), $this->k);
        $centroids = array();
        foreach ($indices as $index) {
            $centroids[] = $points[$index];
        }

        return $centroids;
    }

    /**
     * @param list<array<string,float>> $points Points.
     *
     * @return list<array<string,float>>
     */
    private function seed_kmeans_plus_plus(array $points, SeededRandom $random): array
    {
        $centroids   = array();
        $centroids[] = $points[$random->int(0, count($points) - 1)];

        while (count($centroids) < $this->k) {
            $distances = array();
            $total     = 0.0;

            foreach ($points as $point) {
                $nearest = INF;
                foreach ($centroids as $centroid) {
                    $distance = Distance::squared_euclidean($point, $centroid);
                    if ($distance < $nearest) {
                        $nearest = $distance;
                    }
                }
                $distances[] = $nearest;
                $total      += $nearest;
            }

            if ($total <= 0.0) {
                $centroids[] = $points[$random->int(0, count($points) - 1)];
                continue;
            }

            $target   = $random->next_float() * $total;
            $running  = 0.0;
            $selected = count($points) - 1;
            foreach ($distances as $index => $distance) {
                $running += $distance;
                if ($running >= $target) {
                    $selected = $index;
                    break;
                }
            }

            $centroids[] = $points[$selected];
        }

        return $centroids;
    }

    /**
     * @param list<array<string,float>> $points    Points.
     * @param list<array<string,float>> $centroids Centroids.
     *
     * @return list<int>
     */
    private function assign(array $points, array $centroids): array
    {
        $assignments = array();
        foreach ($points as $point) {
            $nearest = 0;
            $minimum = INF;
            foreach ($centroids as $index => $centroid) {
                $distance = Distance::squared_euclidean($point, $centroid);
                if ($distance < $minimum) {
                    $minimum = $distance;
                    $nearest = $index;
                }
            }
            $assignments[] = $nearest;
        }

        return $assignments;
    }

    /**
     * @param list<array<string,float>> $points      Points.
     * @param list<int>                 $assignments Assignments.
     *
     * @return list<array<string,float>>
     */
    private function recompute_centroids(array $points, array $assignments): array
    {
        $sums   = array();
        $counts = array();

        foreach ($points as $index => $point) {
            $cluster = $assignments[$index];
            if (! isset($sums[$cluster])) {
                $sums[$cluster]   = array_fill_keys($this->feature_names, 0.0);
                $counts[$cluster] = 0;
            }

            foreach ($point as $name => $value) {
                $sums[$cluster][$name] += $value;
            }
            ++$counts[$cluster];
        }

        $centroids = array();
        for ($cluster = 0; $cluster < $this->k; ++$cluster) {
            if (! isset($sums[$cluster]) || 0 === $counts[$cluster]) {
                $centroids[] = $this->farthest_point($points, $assignments, $centroids);
                continue;
            }

            $centroid = array();
            foreach ($this->feature_names as $name) {
                $centroid[$name] = $sums[$cluster][$name] / $counts[$cluster];
            }
            $centroids[] = $centroid;
        }

        return $centroids;
    }

    /**
     * @param list<array<string,float>> $points      Points.
     * @param list<int>                 $assignments Assignments.
     * @param list<array<string,float>> $centroids   Existing centroids.
     *
     * @return array<string,float>
     */
    private function farthest_point(array $points, array $assignments, array $centroids): array
    {
        $farthest_index = 0;
        $farthest       = -1.0;

        foreach ($points as $index => $point) {
            $cluster = $assignments[$index] ?? 0;
            $anchor  = $centroids[$cluster] ?? $point;
            $distance = Distance::squared_euclidean($point, $anchor);
            if ($distance > $farthest) {
                $farthest       = $distance;
                $farthest_index = $index;
            }
        }

        return $points[$farthest_index];
    }

    /**
     * @param list<array<string,float>> $points      Points.
     * @param list<array<string,float>> $centroids   Centroids.
     * @param list<int>                 $assignments Assignments.
     */
    private function inertia(array $points, array $centroids, array $assignments): float
    {
        $sum = 0.0;
        foreach ($points as $index => $point) {
            $cluster = $assignments[$index];
            if (isset($centroids[$cluster])) {
                $sum += Distance::squared_euclidean($point, $centroids[$cluster]);
            }
        }

        return $sum;
    }

    /**
     * @param list<array<string,float>> $centroids   Previous centroids.
     * @param list<array<string,float>> $points      Points.
     * @param list<int>                 $assignments Assignments.
     */
    private function centroid_shift(array $centroids, array $points, array $assignments): float
    {
        $updated = $this->recompute_centroids($points, $assignments);
        $shift   = 0.0;

        foreach ($updated as $index => $centroid) {
            if (! isset($centroids[$index])) {
                continue;
            }
            $shift += Distance::euclidean($centroids[$index], $centroid);
        }

        return $shift;
    }
}
