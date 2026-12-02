<?php

/**
 * Configurable missing-value imputer.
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
use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;

final class SimpleImputer implements TransformerInterface
{
    private string $strategy;

    private float $constant;

    /** @var array<string,float|string> */
    private array $fill = array();

    /** @var list<string> */
    private array $columns = array();

    private bool $fitted = false;

    public function __construct(string $strategy = 'mean', float $constant = 0.0)
    {
        if (! in_array($strategy, array('mean', 'median', 'most_frequent', 'constant'), true)) {
            throw new InvalidArgumentException('Unsupported imputation strategy.');
        }

        $this->strategy = $strategy;
        $this->constant = $constant;
    }

    public function fit(array $samples): self
    {
        $this->fill    = array();
        $this->columns = array();
        $this->fitted  = false;

        foreach ($samples as $sample) {
            foreach (array_keys($sample) as $column) {
                if (! in_array((string) $column, $this->columns, true)) {
                    $this->columns[] = (string) $column;
                }
            }
        }

        foreach ($this->columns as $column) {
            $values = array();
            foreach ($samples as $sample) {
                $value = $sample[$column] ?? null;
                if ($value !== null && $value !== '') {
                    $values[] = $value;
                }
            }

            $this->fill[$column] = $this->compute_fill($values);
        }

        $this->fitted = true;

        return $this;
    }

    public function transform(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('SimpleImputer has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row = array();
            foreach ($this->columns as $column) {
                $value = $sample[$column] ?? null;
                $row[$column] = ($value === null || $value === '') ? $this->fill[$column] : $value;
            }
            $result[] = $row;
        }

        return $result;
    }

    public function fit_transform(array $samples): array
    {
        $this->fit($samples);

        return $this->transform($samples);
    }

    public function is_fitted(): bool
    {
        return $this->fitted;
    }

    /**
     * @param list<mixed> $values Non-null values.
     *
     * @return float|string
     */
    private function compute_fill(array $values)
    {
        if ($values === array()) {
            return $this->constant;
        }

        if ('constant' === $this->strategy) {
            return $this->constant;
        }

        if ('most_frequent' === $this->strategy) {
            $counts = array();
            foreach ($values as $value) {
                $key          = is_scalar($value) ? (string) $value : '';
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            arsort($counts);

            return (string) array_key_first($counts);
        }

        $numeric = array();
        foreach ($values as $value) {
            if (is_numeric($value)) {
                $numeric[] = (float) $value;
            }
        }

        if ($numeric === array()) {
            return $this->constant;
        }

        sort($numeric, SORT_NUMERIC);

        if ('median' === $this->strategy) {
            $count  = count($numeric);
            $middle = intdiv($count, 2);

            return $count % 2 === 0
                ? ($numeric[$middle - 1] + $numeric[$middle]) / 2.0
                : $numeric[$middle];
        }

        return array_sum($numeric) / count($numeric);
    }
}
