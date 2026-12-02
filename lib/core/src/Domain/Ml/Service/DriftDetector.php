<?php

/**
 * Feature drift detection using the population stability index (PSI).
 *
 * Numeric features are binned on reference quantiles; categorical features are
 * compared category-by-category. Missing values are treated as their own
 * bucket so a change in null rate registers as drift.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

final class DriftDetector
{
    private const EPSILON = 1.0e-6;

    /**
     * Compare a current window against the training-time reference window.
     *
     * @param FeatureSpec                 $spec          Fitted feature specification.
     * @param list<array<string,mixed>>   $referenceRows Training-time rows.
     * @param list<array<string,mixed>>   $currentRows   Current rows.
     * @param int                         $bins          Numeric bin count.
     */
    public function compare(
        FeatureSpec $spec,
        array $referenceRows,
        array $currentRows,
        int $bins = 10
    ): DriftReport {
        $bins    = max(2, min(50, $bins));
        $types   = $spec->types();
        $records = array();
        $warnings = array();
        $overall = null;

        foreach ($spec->names() as $name) {
            $reference = self::column($referenceRows, $name);
            $current   = self::column($currentRows, $name);

            if ($reference === array() || $current === array() || self::allNull($reference) || self::allNull($current)) {
                $warnings[] = 'drift_feature_missing:' . $name;
                $records[$name] = array(
                    'type'   => $types[$name] ?? 'unknown',
                    'psi'    => null,
                    'status' => DriftReport::STATUS_STABLE,
                );
                continue;
            }

            $declared = $types[$name] ?? '';
            $numeric  = $declared === 'numeric' || ($declared === '' && self::isNumericColumn($reference));

            $record = $numeric
                ? $this->numericDrift($reference, $current, $bins)
                : $this->categoricalDrift($reference, $current);

            $record['type']   = $numeric ? 'numeric' : 'categorical';
            $record['status'] = DriftReport::statusFor($record['psi']);
            $records[$name]   = $record;

            if ($record['psi'] !== null && ($overall === null || $record['psi'] > $overall)) {
                $overall = $record['psi'];
            }
        }

        return new DriftReport(
            DriftReport::statusFor($overall),
            $overall,
            $records,
            count($referenceRows),
            count($currentRows),
            $warnings
        );
    }

    /**
     * @param list<mixed> $reference Reference values.
     * @param list<mixed> $current   Current values.
     *
     * @return array<string,mixed>
     */
    private function numericDrift(array $reference, array $current, int $bins): array
    {
        $reference_values = self::numericValues($reference);
        $current_values   = self::numericValues($current);

        if ($reference_values === array() || $current_values === array()) {
            return array('psi' => null, 'bins' => array());
        }

        $edges = self::quantileEdges($reference_values, $bins);
        if ($edges === array()) {
            return $this->categoricalDrift($reference, $current);
        }

        $reference_counts = array_fill(0, count($edges) + 1, 0);
        $current_counts   = array_fill(0, count($edges) + 1, 0);

        foreach ($reference_values as $value) {
            $reference_counts[self::bucket($value, $edges)]++;
        }

        foreach ($current_values as $value) {
            $current_counts[self::bucket($value, $edges)]++;
        }

        $psi  = self::psi($reference_counts, $current_counts);
        $rows = array();
        foreach ($reference_counts as $index => $count) {
            $rows[] = array(
                'lower'     => $index === 0 ? null : $edges[$index - 1],
                'upper'     => $index === count($edges) ? null : $edges[$index],
                'reference' => $count / max(1, count($reference_values)),
                'current'   => $current_counts[$index] / max(1, count($current_values)),
            );
        }

        return array('psi' => $psi, 'bins' => $rows);
    }

    /**
     * @param list<mixed> $reference Reference values.
     * @param list<mixed> $current   Current values.
     *
     * @return array<string,mixed>
     */
    private function categoricalDrift(array $reference, array $current): array
    {
        $reference_counts = array();
        $current_counts   = array();

        foreach (self::stringValues($reference) as $value) {
            $reference_counts[$value] = ($reference_counts[$value] ?? 0) + 1;
        }

        foreach (self::stringValues($current) as $value) {
            $current_counts[$value] = ($current_counts[$value] ?? 0) + 1;
        }

        $categories = array_keys($reference_counts + $current_counts);
        sort($categories, SORT_STRING);

        $reference_total = array_sum($reference_counts);
        $current_total   = array_sum($current_counts);
        $psi             = 0.0;
        $rows            = array();

        foreach ($categories as $category) {
            $reference_share = ($reference_counts[$category] ?? 0) / max(1, $reference_total);
            $current_share   = ($current_counts[$category] ?? 0) / max(1, $current_total);
            $psi            += self::term($reference_share, $current_share);
            $rows[]          = array(
                'category'  => $category,
                'reference' => $reference_share,
                'current'   => $current_share,
            );
        }

        return array('psi' => $psi, 'bins' => $rows);
    }

    /**
     * @param list<int> $reference_counts Reference bucket counts.
     * @param list<int> $current_counts   Current bucket counts.
     */
    private static function psi(array $reference_counts, array $current_counts): float
    {
        $reference_total = max(1, array_sum($reference_counts));
        $current_total   = max(1, array_sum($current_counts));
        $psi             = 0.0;

        foreach ($reference_counts as $index => $count) {
            $psi += self::term(
                $count / $reference_total,
                $current_counts[$index] / $current_total
            );
        }

        return $psi;
    }

    private static function term(float $reference, float $current): float
    {
        $reference = max(self::EPSILON, $reference);
        $current   = max(self::EPSILON, $current);

        return ($current - $reference) * log($current / $reference);
    }

    /**
     * Unique quantile edges; empty when the reference has fewer than two
     * distinct values (the categorical fallback handles that case).
     *
     * @param list<float> $values Sorted numeric values.
     *
     * @return list<float>
     */
    private static function quantileEdges(array $values, int $bins): array
    {
        sort($values, SORT_NUMERIC);
        $total = count($values);
        if ($total < 2 || $values[0] === $values[$total - 1]) {
            return array();
        }

        $edges = array();
        for ($index = 1; $index < $bins; $index++) {
            $position = (int) floor($index * $total / $bins);
            $position = max(0, min($total - 1, $position));
            $edge     = $values[$position];
            if ($edges === array() || $edge > $edges[count($edges) - 1]) {
                $edges[] = $edge;
            }
        }

        return $edges;
    }

    /**
     * @param float       $value Value to place.
     * @param list<float> $edges Sorted quantile edges.
     */
    private static function bucket(float $value, array $edges): int
    {
        $bucket = 0;
        foreach ($edges as $edge) {
            if ($value < $edge) {
                break;
            }
            $bucket++;
        }

        return min($bucket, count($edges));
    }

    /** @param list<mixed> $values Raw column values. */
    private static function allNull(array $values): bool
    {
        foreach ($values as $value) {
            if ($value !== null) {
                return false;
            }
        }

        return true;
    }

    /** @param list<mixed> $values Raw column values. */
    private static function isNumericColumn(array $values): bool
    {
        foreach ($values as $value) {
            if ($value === null) {
                continue;
            }

            if (! is_numeric($value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param list<mixed> $values Raw column values.
     *
     * @return list<float>
     */
    private static function numericValues(array $values): array
    {
        $numeric = array();
        foreach ($values as $value) {
            if (is_numeric($value)) {
                $numeric[] = (float) $value;
            }
        }

        return $numeric;
    }

    /**
     * @param list<mixed> $values Raw column values.
     *
     * @return list<string>
     */
    private static function stringValues(array $values): array
    {
        $strings = array();
        foreach ($values as $value) {
            if ($value === null) {
                $strings[] = '__null__';
            } elseif (is_bool($value)) {
                $strings[] = $value ? 'true' : 'false';
            } else {
                $strings[] = (string) $value;
            }
        }

        return $strings;
    }

    /**
     * @param list<array<string,mixed>> $rows Rows to read.
     *
     * @return list<mixed>
     */
    private static function column(array $rows, string $name): array
    {
        $values = array();
        foreach ($rows as $row) {
            if (is_array($row) && array_key_exists($name, $row)) {
                $values[] = $row[$name];
            } else {
                $values[] = null;
            }
        }

        return $values;
    }
}
