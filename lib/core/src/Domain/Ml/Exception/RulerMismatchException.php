<?php

/**
 * Refusal: the embedding does not belong to the ruler's measured space.
 *
 * A ruler is calibrated against one embedding model at one version. Scoring a
 * vector from another model is not approximate; the axes are different, so the
 * dot product is meaningless. The scorer refuses with this exception rather
 * than returning a number that would look comparable.
 *
 * @package Nvoos\Core
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Exception;

use InvalidArgumentException;

final class RulerMismatchException extends InvalidArgumentException
{
    public function __construct(
        private readonly string $expected_model,
        private readonly string $expected_version,
        private readonly string $actual_model,
        private readonly string $actual_version
    ) {
        parent::__construct(
            sprintf(
                'Embedding model mismatch: the ruler was built with %s@%s, the embedding is %s@%s.',
                $expected_model,
                $expected_version,
                $actual_model,
                $actual_version
            )
        );
    }

    public function expectedModel(): string
    {
        return $this->expected_model;
    }

    public function expectedVersion(): string
    {
        return $this->expected_version;
    }

    public function actualModel(): string
    {
        return $this->actual_model;
    }

    public function actualVersion(): string
    {
        return $this->actual_version;
    }
}
