<?php

/**
 * Training set value object.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class TrainingSet
{
    /** @var list<array<string,float|int>> */
    private array $samples;

    /** @var list<int|float|string> */
    private array $labels;

    private FeatureSpec $feature_spec;

    /**
     * @param list<array<string,float|int>> $samples Samples.
     * @param list<int|float|string>        $labels  Labels.
     */
    public function __construct(array $samples, array $labels, FeatureSpec $feature_spec)
    {
        if ($samples === array()) {
            throw new InvalidArgumentException('TrainingSet requires at least one sample.');
        }

        if ($labels !== array() && count($labels) !== count($samples)) {
            throw new InvalidArgumentException('TrainingSet labels must match the sample count.');
        }

        $this->samples      = array_values($samples);
        $this->labels       = array_values($labels);
        $this->feature_spec = $feature_spec;
    }

    /** @return list<array<string,float|int>> */
    public function samples(): array
    {
        return $this->samples;
    }

    /** @return list<int|float|string> */
    public function labels(): array
    {
        return $this->labels;
    }

    public function feature_spec(): FeatureSpec
    {
        return $this->feature_spec;
    }

    public function count(): int
    {
        return count($this->samples);
    }
}
