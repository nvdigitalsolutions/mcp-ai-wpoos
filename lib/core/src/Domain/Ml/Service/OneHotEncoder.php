<?php

/**
 * One-hot encoder for categorical columns.
 *
 * Unknown categories at transform time map to all-zero indicators, which is
 * documented behaviour rather than an error.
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

final class OneHotEncoder implements TransformerInterface
{
    /** @var array<string,list<string>> */
    private array $categories = array();

    /** @var list<string> */
    private array $columns = array();

    private bool $fitted = false;

    /**
     * @param list<string> $columns Columns to encode; empty means all columns.
     */
    public function __construct(array $columns = array())
    {
        $this->columns = array_values($columns);
    }

    public function fit(array $samples): self
    {
        $this->categories = array();
        $this->fitted     = false;

        if ($samples === array()) {
            throw new InvalidTrainingDataException('OneHotEncoder requires at least one sample.');
        }

        $columns = $this->columns;
        if ($columns === array()) {
            foreach ($samples as $sample) {
                foreach (array_keys($sample) as $column) {
                    if (! in_array((string) $column, $columns, true)) {
                        $columns[] = (string) $column;
                    }
                }
            }
        }

        $this->columns = $columns;

        foreach ($columns as $column) {
            $values = array();
            foreach ($samples as $sample) {
                if (! array_key_exists($column, $sample)) {
                    throw new InvalidTrainingDataException('OneHotEncoder input is missing ' . $column . '.');
                }
                $values[(string) $sample[$column]] = true;
            }

            $categories = array_keys($values);
            sort($categories, SORT_STRING);
            $this->categories[$column] = array_values(array_map('strval', $categories));
        }

        $this->fitted = true;

        return $this;
    }

    public function transform(array $samples): array
    {
        if (! $this->fitted) {
            throw new EstimatorNotFittedException('OneHotEncoder has not been fitted.');
        }

        $result = array();
        foreach ($samples as $sample) {
            $row = array();
            foreach ($this->categories as $column => $categories) {
                $value = isset($sample[$column]) ? (string) $sample[$column] : '';
                foreach ($categories as $category) {
                    $row[$column . '__' . $category] = $value === $category ? 1.0 : 0.0;
                }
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

    /** @return array<string,list<string>> */
    public function categories(): array
    {
        return $this->categories;
    }
}
