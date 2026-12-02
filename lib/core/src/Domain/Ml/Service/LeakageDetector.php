<?php

/**
 * Deterministic data-leakage inspection.
 *
 * Catches the leakage classes that can be detected without model fitting:
 * the target copied into a feature, constant or all-null columns, duplicate
 * columns, and time/entity keys used as features. Statistical leakage (for
 * example, a feature derived from the future) still requires domain review.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\LeakageReport;

final class LeakageDetector
{
    /**
     * @param FeatureSpec               $spec Fitted feature specification.
     * @param list<array<string,mixed>> $rows Rows used for training.
     */
    public function inspect(FeatureSpec $spec, array $rows): LeakageReport
    {
        $errors   = array();
        $warnings = array();
        $names    = $spec->names();
        $target   = $spec->targetKey();

        if ($target !== null && $target !== '' && in_array($target, $names, true)) {
            $errors[] = 'target_leakage:' . $target;
        }

        $time_key = $spec->timeKey();
        if ($time_key !== null && $time_key !== '' && in_array($time_key, $names, true)) {
            $warnings[] = 'time_key_used_as_feature:' . $time_key;
        }

        $entity_key = $spec->entityKey();
        if ($entity_key !== null && $entity_key !== '' && in_array($entity_key, $names, true)) {
            $warnings[] = 'entity_key_used_as_feature:' . $entity_key;
        }

        $signatures = array();
        foreach ($names as $name) {
            $column = self::column($rows, $name);
            $values = array_values(array_filter($column, static fn ($value): bool => $value !== null));

            if ($values === array()) {
                $warnings[] = 'feature_all_null:' . $name;
                continue;
            }

            if (count(array_unique(array_map('strval', $values))) === 1) {
                $warnings[] = 'constant_feature:' . $name;
            }

            if ($target !== null && $target !== '' && $target !== $name) {
                $target_column = self::column($rows, $target);
                if (self::identicalColumns($column, $target_column)) {
                    $errors[] = 'target_copied_by:' . $name;
                }
            }

            $signature = md5((string) json_encode($column));
            if (isset($signatures[$signature])) {
                $warnings[] = 'duplicate_feature:' . $signatures[$signature] . '=' . $name;
            } else {
                $signatures[$signature] = $name;
            }
        }

        return new LeakageReport($errors, $warnings);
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
            $values[] = is_array($row) && array_key_exists($name, $row) ? $row[$name] : null;
        }

        return $values;
    }

    /**
     * @param list<mixed> $left  First column.
     * @param list<mixed> $right Second column.
     */
    private static function identicalColumns(array $left, array $right): bool
    {
        $count = min(count($left), count($right));
        if ($count < 2) {
            return false;
        }

        $compared = 0;
        for ($index = 0; $index < $count; $index++) {
            if ($left[$index] === null || $right[$index] === null) {
                continue;
            }

            $compared++;
            if ((string) $left[$index] !== (string) $right[$index]) {
                return false;
            }
        }

        return $compared >= 2;
    }
}
