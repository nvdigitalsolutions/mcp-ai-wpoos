<?php

/**
 * Min-max scaler.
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

final class MinMaxScaler implements TransformerInterface
{
    /** @var array<string,float> */
    private array $minimums = array();

    /** @var array<string,float> */
    private array $maximums = array();

    private bool $fitted = false;

    public function fit(array $samples): self
    {
        $this->minimums = array();
        $this->maximums = array();
        $this->fitted   = false;

        if ($samples === array()) {
            throw new InvalidTrainingDataException('MinMaxScaler requires at least one sample.');
        }

        $columns = array();
        foreach ($samples as $sample) {
            foreach (array_keys($sample) as $column) {
                $columns[(string) $column] = true;
            }
        }

        foreach (array_keys($columns) as $column) {
            $values = array();
            foreach ($samples as $sample) {
                if (! array_key_exists($column, $sample) || ! is_numeric($sample[$column])) {
                    throw new InvalidTrainingDataException('MinMaxScaler requires numeric values for ' . $column . '.');
                }
                $values[] = (float) $sample[$column];
            }

            $this->minimums[$column] = min($values);
            $this->maximums[$column] = max($values);
        }

        $this->fitted = true;

        return $this;
    }

    public function transform(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('MinMaxScaler has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row = array();
            foreach ($this->minimums as $column => $minimum) {
                if (! array_key_exists($column, $sample) || ! is_numeric($sample[$column])) {
                    throw new InvalidTrainingDataException('MinMaxScaler input is missing ' . $column . '.');
                }

                $range        = $this->maximums[$column] - $minimum;
                $row[$column] = $range > 0.0 ? (((float) $sample[$column] - $minimum) / $range) : 0.0;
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
}
