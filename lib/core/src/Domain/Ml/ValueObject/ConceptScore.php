<?php

/**
 * One concept measurement — the calibrated value and the evidence behind it.
 *
 * `value` is the actionable number: the raw dot product mapped through the
 * ruler's anchor quantiles and clipped to [0, 1]. `raw` is kept beside it
 * because calibration is not reversible at the call site, and because an
 * out-of-bounds result is only explainable when the raw score is visible.
 *
 * `in_bounds` is the honesty flag. A raw score below q05 or above q95 means
 * the input sits outside the anchor distribution the ruler was measured on.
 * The value is still clipped into range so a caller cannot read a negative
 * salience, but a caller that re-ranks must check this flag first: an
 * out-of-bounds score is logged and leaves the ranking unchanged.
 *
 * @package Nvoos\Core
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class ConceptScore
{
    private string $concept;

    private float $value;

    private float $raw;

    private bool $calibrated;

    private bool $in_bounds;

    private string $ruler_id;

    private int $ruler_version;

    private string $model;

    private string $model_version;

    public function __construct(
        string $concept,
        float $value,
        float $raw,
        bool $calibrated,
        bool $in_bounds,
        string $ruler_id,
        int $ruler_version,
        string $model,
        string $model_version
    ) {
        $concept       = trim($concept);
        $ruler_id      = trim($ruler_id);
        $model         = trim($model);
        $model_version = trim($model_version);

        if ('' === $concept) {
            throw new InvalidArgumentException('ConceptScore concept must not be empty.');
        }

        if ('' === $ruler_id) {
            throw new InvalidArgumentException('ConceptScore ruler id must not be empty.');
        }

        if ('' === $model) {
            throw new InvalidArgumentException('ConceptScore model must not be empty.');
        }

        if ('' === $model_version) {
            throw new InvalidArgumentException('ConceptScore model version must not be empty.');
        }

        if ($ruler_version < 1) {
            throw new InvalidArgumentException('ConceptScore ruler version must be >= 1.');
        }

        if (! is_finite($value) || $value < 0.0 || $value > 1.0) {
            throw new InvalidArgumentException('ConceptScore value must be a finite number in [0, 1].');
        }

        if (! is_finite($raw)) {
            throw new InvalidArgumentException('ConceptScore raw must be finite.');
        }

        $this->concept       = $concept;
        $this->value         = $value;
        $this->raw           = $raw;
        $this->calibrated    = $calibrated;
        $this->in_bounds     = $in_bounds;
        $this->ruler_id      = $ruler_id;
        $this->ruler_version = $ruler_version;
        $this->model         = $model;
        $this->model_version = $model_version;
    }

    public function concept(): string
    {
        return $this->concept;
    }

    public function value(): float
    {
        return $this->value;
    }

    public function raw(): float
    {
        return $this->raw;
    }

    public function calibrated(): bool
    {
        return $this->calibrated;
    }

    public function inBounds(): bool
    {
        return $this->in_bounds;
    }

    public function rulerId(): string
    {
        return $this->ruler_id;
    }

    public function rulerVersion(): int
    {
        return $this->ruler_version;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function modelVersion(): string
    {
        return $this->model_version;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'concept'       => $this->concept,
            'value'         => $this->value,
            'raw'           => $this->raw,
            'calibrated'    => $this->calibrated,
            'in_bounds'     => $this->in_bounds,
            'ruler_id'      => $this->ruler_id,
            'ruler_version' => $this->ruler_version,
            'model'         => $this->model,
            'model_version' => $this->model_version,
        );
    }
}
