<?php

/**
 * Confidence calibration store — domain port.
 *
 * The runtime asks for a calibration by the key the confidence signal
 * carries (provider, model, aggregation method). Returning `null` means
 * "no calibrated artefact for this key"; callers must then use the raw
 * signal rather than inventing a map.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Contract;

use Nvoos\Core\Domain\ValueObject\ConfidenceCalibration;

interface ConfidenceCalibrationStoreInterface
{
    /**
     * Find a fitted calibration for the given key.
     *
     * @param string $provider Provider slug (e.g. `openai`).
     * @param string $model    Model id (e.g. `gpt-5.6-terra`).
     * @param string $method   Aggregation method the calibration was fitted against.
     * @return ConfidenceCalibration|null
     */
    public function find(string $provider, string $model, string $method): ?ConfidenceCalibration;
}
