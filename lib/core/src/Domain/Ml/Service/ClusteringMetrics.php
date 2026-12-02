<?php

/**
 * Clustering metrics.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use InvalidArgumentException;
use Nvoos\Core\Infrastructure\Ml\Math\Distance;

final class ClusteringMetrics
{
    /**
     * @param list<array<string,float|int>> $samples     Samples.
     * @param list<array<string,float|int>> $centroids   Centroids.
     * @param list<int>                     $assignments Cluster assignments.
     */
    public static function inertia(array $samples, array $centroids, array $assignments): float
    {
        if (count($samples) !== count($assignments)) {
            throw new InvalidArgumentException('Samples and assignments must be equal length.');
        }

        $sum = 0.0;
        foreach ($samples as $index => $sample) {
            $cluster = $assignments[$index];
            if (! isset($centroids[$cluster])) {
                throw new InvalidArgumentException('Assignment references an unknown centroid.');
            }
            $sum += Distance::squared_euclidean($sample, $centroids[$cluster]);
        }

        return $sum;
    }

    /**
     * Mean silhouette coefficient; null when k < 2, k >= n, or n is too large
     * for the O(n²) computation.
     *
     * @param list<array<string,float|int>> $samples     Samples.
     * @param list<int>                     $assignments Cluster assignments.
     */
    public static function silhouette(array $samples, array $assignments, int $max_samples = 2000): ?float
    {
        $count = count($samples);
        if ($count !== count($assignments) || $count < 2 || $count > $max_samples) {
            return null;
        }

        $clusters = array();
        foreach ($assignments as $index => $cluster) {
            $clusters[$cluster][] = $index;
        }

        if (count($clusters) < 2 || count($clusters) >= $count) {
            return null;
        }

        $scores = array();
        foreach ($samples as $index => $sample) {
            $own_cluster = $assignments[$index];
            $own_indices = $clusters[$own_cluster];

            if (count($own_indices) <= 1) {
                $scores[] = 0.0;
                continue;
            }

            $a = self::mean_distance_to($sample, $own_indices, $index, $samples);
            $b = INF;

            foreach ($clusters as $cluster => $indices) {
                if ($cluster === $own_cluster) {
                    continue;
                }
                $distance = self::mean_distance_to($sample, $indices, -1, $samples);
                if ($distance < $b) {
                    $b = $distance;
                }
            }

            $denominator = max($a, $b);
            $scores[]    = $denominator > 0.0 ? (($b - $a) / $denominator) : 0.0;
        }

        return array_sum($scores) / count($scores);
    }

    /**
     * @param array<string,float|int>       $sample  Sample.
     * @param list<int>                     $indices Neighbour indices.
     * @param list<array<string,float|int>> $samples Samples.
     */
    private static function mean_distance_to(array $sample, array $indices, int $exclude, array $samples): float
    {
        $sum   = 0.0;
        $count = 0;

        foreach ($indices as $index) {
            if ($index === $exclude) {
                continue;
            }
            $sum += Distance::euclidean($sample, $samples[$index]);
            ++$count;
        }

        return $count > 0 ? $sum / $count : 0.0;
    }
}
