<?php

/**
 * Detector-agnostic drift signal.
 *
 * Every detector reports the same six facts: who decided, whether it fired,
 * the statistic and the threshold it was compared with, a severity band, and
 * the per-feature evidence. `severity` is detector-defined — PSI keeps its
 * three-band credit-risk vocabulary, while the statistical tests report
 * `significant` only when they fire — so a consumer that needs the legacy
 * `stable|moderate|significant` bands reads PSI.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\Service\Drift;

use InvalidArgumentException;

final class DriftSignal
{
    public const SEVERITY_STABLE      = 'stable';
    public const SEVERITY_MODERATE    = 'moderate';
    public const SEVERITY_SIGNIFICANT = 'significant';

    /** @var list<string> */
    public const SEVERITIES = array(
        self::SEVERITY_STABLE,
        self::SEVERITY_MODERATE,
        self::SEVERITY_SIGNIFICANT,
    );

    /**
     * @param string                            $detector  Detector name.
     * @param bool                              $detected  Whether the detector fired.
     * @param float|null                        $statistic Observed statistic.
     * @param float|null                        $threshold Comparison threshold.
     * @param string                            $severity  Severity band.
     * @param array<string,array<string,mixed>> $features  Per-feature evidence.
     * @param array<string,mixed>               $metadata  Detector diagnostics.
     */
    public function __construct(
        public readonly string $detector,
        public readonly bool $detected,
        public readonly ?float $statistic = null,
        public readonly ?float $threshold = null,
        public readonly string $severity = self::SEVERITY_STABLE,
        public readonly array $features = array(),
        public readonly array $metadata = array()
    ) {
        if (trim($detector) === '') {
            throw new InvalidArgumentException('DriftSignal detector must not be empty.');
        }

        if (! in_array($severity, self::SEVERITIES, true)) {
            throw new InvalidArgumentException('DriftSignal severity is not recognised.');
        }
    }

    /**
     * Build a signal for a detector that could not run.
     *
     * `no_signal` is a normal outcome, not an error: a detector that has no
     * input must say so explicitly rather than reporting stable, which would
     * be indistinguishable from a clean comparison.
     */
    public static function noSignal(string $detector, string $reason): self
    {
        return new self(
            $detector,
            false,
            null,
            null,
            self::SEVERITY_STABLE,
            array(),
            array('reason' => $reason)
        );
    }

    /**
     * Whether this signal should raise an alert.
     *
     * Detection and alerting are deliberately separate: a moderate PSI is
     * drift worth recording but not worth waking anyone for.
     */
    public function isAlert(): bool
    {
        return $this->detected && self::SEVERITY_SIGNIFICANT === $this->severity;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'detector'  => $this->detector,
            'detected'  => $this->detected,
            'statistic' => $this->statistic,
            'threshold' => $this->threshold,
            'severity'  => $this->severity,
            'features'  => $this->features,
            'metadata'  => $this->metadata,
        );
    }
}
