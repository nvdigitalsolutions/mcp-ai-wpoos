<?php

/**
 * Identity confidence calibrator.
 *
 * The safe default when no calibration has been fitted: the raw signal is
 * returned unchanged and remains marked as uncalibrated.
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

final class IdentityConfidenceCalibrator implements ConfidenceCalibratorInterface
{
    public function calibrate(ResponseConfidence $confidence): ResponseConfidence
    {
        return $confidence;
    }
}
