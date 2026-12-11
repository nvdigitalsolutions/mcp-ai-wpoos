<?php

/**
 * Drift detection request.
 *
 * One request shape for every detector, because the detectors disagree about
 * what they need: PSI compares row windows, KSWIN compares numeric columns,
 * and Page-Hinkley consumes an ordered error signal. A detector reads the
 * fields it understands and reports `no_signal` (with a reason) when they are
 * absent, rather than the caller having to know which shape each detector
 * wants.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

final class DriftRequest
{
    /**
     * @param FeatureSpec|null          $featureSpec     Fitted feature spec.
     * @param list<array<string,mixed>> $referenceRows   Reference window rows.
     * @param list<array<string,mixed>> $currentRows     Current window rows.
     * @param list<int|float>           $referenceSignal Reference performance signal.
     * @param list<int|float>           $currentSignal   Ordered performance signal.
     * @param list<int|float|string>    $referenceLabels Reference labels.
     * @param list<int|float|string>    $currentLabels   Current labels.
     * @param list<int|float|string>    $predictions     Predictions aligned to the current window.
     * @param int                       $bins            Numeric bin count (clamped by the detector).
     * @param array<string,mixed>       $thresholds      Detector-specific overrides.
     */
    public function __construct(
        public readonly ?FeatureSpec $featureSpec = null,
        public readonly array $referenceRows = array(),
        public readonly array $currentRows = array(),
        public readonly array $referenceSignal = array(),
        public readonly array $currentSignal = array(),
        public readonly array $referenceLabels = array(),
        public readonly array $currentLabels = array(),
        public readonly array $predictions = array(),
        public readonly int $bins = 10,
        public readonly array $thresholds = array(),
        public readonly ?int $seed = null
    ) {
    }

    public function hasRows(): bool
    {
        return $this->referenceRows !== array() && $this->currentRows !== array();
    }

    public function hasSignal(): bool
    {
        return $this->currentSignal !== array();
    }

    public function hasLabels(): bool
    {
        return $this->currentLabels !== array();
    }

    /**
     * Binary bin count, clamped exactly as the PSI detector clamps it.
     *
     * The clamp lives here as well as in {@see \Nvoos\Core\Domain\Ml\Service\DriftDetector}
     * so a wrapper can report the effective value without duplicating the rule.
     */
    public function effectiveBins(): int
    {
        return max(2, min(50, $this->bins));
    }

    /**
     * Read a detector-specific threshold override.
     *
     * @param string $key     Threshold name.
     * @param mixed  $default Fallback.
     */
    public function threshold(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->thresholds) ? $this->thresholds[$key] : $default;
    }

    /**
     * Read a numeric threshold override.
     *
     * A non-numeric override is ignored rather than cast: a caller that passes
     * a string has a bug, and silently turning it into 0.0 would change a
     * detection threshold without saying so.
     *
     * @param string $key     Threshold name.
     * @param float  $default Fallback.
     */
    public function floatThreshold(string $key, float $default): float
    {
        $value = $this->threshold($key);

        return is_numeric($value) ? (float) $value : $default;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'feature_spec'     => $this->featureSpec?->toArray(),
            'reference_rows'   => $this->referenceRows,
            'current_rows'     => $this->currentRows,
            'reference_signal' => $this->referenceSignal,
            'current_signal'   => $this->currentSignal,
            'reference_labels' => $this->referenceLabels,
            'current_labels'   => $this->currentLabels,
            'predictions'      => $this->predictions,
            'bins'             => $this->bins,
            'thresholds'       => $this->thresholds,
            'seed'             => $this->seed,
        );
    }
}
