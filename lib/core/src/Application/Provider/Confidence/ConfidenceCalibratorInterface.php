<?php

/**
 * Confidence calibrator contract.
 *
 * A calibrator maps a raw confidence signal to an empirical correctness
 * estimate. It must preserve the signal's provenance and must not turn an
 * unavailable signal into an available one.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

use Nvoos\Core\Domain\ValueObject\ResponseConfidence;

interface ConfidenceCalibratorInterface
{
    public function calibrate(ResponseConfidence $confidence): ResponseConfidence;
}
