<?php

/**
 * Store-backed confidence calibrator.
 *
 * The router knows the serving provider and model only at extraction time,
 * so a single injected calibrator must dispatch per signal. This class looks
 * the artefact up by the confidence's own key (provider, model, method),
 * builds an {@see IsotonicConfidenceCalibrator} for it, and caches the result
 * for the request.
 *
 * A missing, mismatched or invalid artefact leaves the raw signal untouched;
 * it is never replaced with a guessed map. The confidence's empty
 * `calibration_id` remains the honest marker of an uncalibrated value.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Provider\Confidence;

use Nvoos\Core\Domain\Contract\ConfidenceCalibrationStoreInterface;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;

final class StoredConfidenceCalibrator implements ConfidenceCalibratorInterface
{
    /** @var array<string, IsotonicConfidenceCalibrator|null> */
    private array $cache = array();

    public function __construct(private readonly ConfidenceCalibrationStoreInterface $store)
    {
    }

    public function calibrate(ResponseConfidence $confidence): ResponseConfidence
    {
        if (! $confidence->isAvailable()) {
            return $confidence;
        }

        $provider = $confidence->provider();
        $model    = $confidence->model();
        $method   = $confidence->method();

        // A full key is required to match an artefact. Without one, raw stays
        // raw rather than borrowing another model's map.
        if ('' === $provider || '' === $model || '' === $method) {
            return $confidence;
        }

        $key = strtolower($provider) . ':' . $model . ':' . $method;

        if (! array_key_exists($key, $this->cache)) {
            $record = $this->store->find($provider, $model, $method);

            $this->cache[ $key ] = (null !== $record && $record->matches($provider, $model, $method))
                ? new IsotonicConfidenceCalibrator($record->points(), $record->id())
                : null;
        }

        $calibrator = $this->cache[ $key ];

        return null === $calibrator ? $confidence : $calibrator->calibrate($confidence);
    }
}
