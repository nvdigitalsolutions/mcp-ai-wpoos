<?php

/**
 * Transformer contract used by the preprocessing pipeline.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service;

interface TransformerInterface
{
    /**
     * @param list<array<string,mixed>> $samples Samples.
     *
     * @return self
     */
    public function fit(array $samples): self;

    /**
     * @param list<array<string,mixed>> $samples Samples.
     *
     * @return list<array<string,mixed>>
     */
    public function transform(array $samples): array;

    /**
     * @param list<array<string,mixed>> $samples Samples.
     *
     * @return list<array<string,mixed>>
     */
    public function fit_transform(array $samples): array;

    public function is_fitted(): bool;
}
