<?php

/**
 * Feature drift report.
 *
 * Compares a reference (training-time) distribution with a current window per
 * feature using the population stability index (PSI). Thresholds follow the
 * common credit-risk convention: PSI < 0.1 stable, < 0.25 moderate, otherwise
 * significant.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class DriftReport
{
    public const STATUS_STABLE      = 'stable';
    public const STATUS_MODERATE    = 'moderate';
    public const STATUS_SIGNIFICANT = 'significant';

    /**
     * @param string                                             $overallStatus Overall status.
     * @param float|null                                         $overallPsi    Highest per-feature PSI.
     * @param array<string,array<string,mixed>>                  $features      Per-feature drift records.
     * @param int                                                $referenceRows Reference row count.
     * @param int                                                $currentRows   Current row count.
     * @param list<string>                                       $warnings      Non-fatal warnings.
     */
    public function __construct(
        public readonly string $overallStatus,
        public readonly ?float $overallPsi,
        public readonly array $features = array(),
        public readonly int $referenceRows = 0,
        public readonly int $currentRows = 0,
        public readonly array $warnings = array()
    ) {
    }

    /** Map a PSI value to the conventional status band. */
    public static function statusFor(?float $psi): string
    {
        if ($psi === null) {
            return self::STATUS_STABLE;
        }

        if ($psi < 0.1) {
            return self::STATUS_STABLE;
        }

        if ($psi < 0.25) {
            return self::STATUS_MODERATE;
        }

        return self::STATUS_SIGNIFICANT;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'overall_status' => $this->overallStatus,
            'overall_psi'    => $this->overallPsi,
            'features'       => $this->features,
            'reference_rows' => $this->referenceRows,
            'current_rows'   => $this->currentRows,
            'warnings'       => $this->warnings,
        );
    }

    /** @param array<string,mixed> $data Serialised report. */
    public static function fromArray(array $data): self
    {
        $features = array();
        if (isset($data['features']) && is_array($data['features'])) {
            foreach ($data['features'] as $name => $record) {
                if (is_array($record)) {
                    $features[(string) $name] = $record;
                }
            }
        }

        return new self(
            isset($data['overall_status']) ? (string) $data['overall_status'] : self::STATUS_STABLE,
            isset($data['overall_psi']) && is_numeric($data['overall_psi']) ? (float) $data['overall_psi'] : null,
            $features,
            isset($data['reference_rows']) ? (int) $data['reference_rows'] : 0,
            isset($data['current_rows']) ? (int) $data['current_rows'] : 0,
            isset($data['warnings']) && is_array($data['warnings'])
                ? array_values(array_map('strval', $data['warnings']))
                : array()
        );
    }
}
