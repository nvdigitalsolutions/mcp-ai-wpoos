<?php

/**
 * Z-score scaler.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Exception\EstimatorNotFittedException;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;

final class StandardScaler implements TransformerInterface
{
    /** @var array<string,float> */
    private array $means = array();

    /** @var array<string,float> */
    private array $stddevs = array();

    private bool $fitted = false;

    public function fit(array $samples): self
    {
        $this->means   = array();
        $this->stddevs = array();
        $this->fitted  = false;

        if ($samples === array()) {
            throw new InvalidTrainingDataException('StandardScaler requires at least one sample.');
        }

        $columns = $this->columns($samples);

        foreach ($columns as $column) {
            $values = array();
            foreach ($samples as $sample) {
                if (! array_key_exists($column, $sample) || ! is_numeric($sample[$column])) {
                    throw new InvalidTrainingDataException('StandardScaler requires numeric values for ' . $column . '.');
                }
                $values[] = (float) $sample[$column];
            }

            $count = count($values);
            $sum   = array_sum($values);
            $mean  = $sum / $count;

            $variance = 0.0;
            foreach ($values as $value) {
                $delta     = $value - $mean;
                $variance += $delta * $delta;
            }
            $variance /= max(1, $count - 1);

            $this->means[$column]   = $mean;
            $this->stddevs[$column] = sqrt($variance);
        }

        $this->fitted = true;

        return $this;
    }

    public function transform(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('StandardScaler has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row = array();
            foreach ($this->means as $column => $mean) {
                if (! array_key_exists($column, $sample) || ! is_numeric($sample[$column])) {
                    throw new InvalidTrainingDataException('StandardScaler input is missing ' . $column . '.');
                }

                $stddev      = $this->stddevs[$column];
                $row[$column] = $stddev > 0.0 ? (((float) $sample[$column] - $mean) / $stddev) : 0.0;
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

    /** @return array<string,float> */
    public function means(): array
    {
        return $this->means;
    }

    /** @return array<string,float> */
    public function stddevs(): array
    {
        return $this->stddevs;
    }

    /**
     * @param list<array<string,mixed>> $samples Samples.
     *
     * @return list<string>
     */
    private function columns(array $samples): array
    {
        $columns = array();
        foreach ($samples as $sample) {
            foreach (array_keys($sample) as $column) {
                if (! in_array($column, $columns, true)) {
                    $columns[] = (string) $column;
                }
            }
        }

        return $columns;
    }
}
