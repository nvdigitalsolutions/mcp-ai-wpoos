<?php

/**
 * Calibration quality report for probabilistic classifiers.
 *
 * Reports how closely predicted probabilities match observed frequencies:
 * Brier score, log loss, expected calibration error, and the reliability bins
 * the ECE was computed from.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class CalibrationReport
{
    /**
     * @param string                       $method      Calibration method (`none`, `sigmoid`, `isotonic`).
     * @param int                          $sampleCount Number of scored rows.
     * @param float|null                   $brier       Brier score (lower is better).
     * @param float|null                   $logLoss     Binary log loss (lower is better).
     * @param float|null                   $ece         Expected calibration error.
     * @param list<array<string,mixed>>    $bins        Reliability bins.
     * @param list<string>                 $warnings    Non-fatal warnings.
     */
    public function __construct(
        public readonly string $method,
        public readonly int $sampleCount,
        public readonly ?float $brier = null,
        public readonly ?float $logLoss = null,
        public readonly ?float $ece = null,
        public readonly array $bins = array(),
        public readonly array $warnings = array()
    ) {
    }

    /**
     * Build a binary calibration report from positive-class probabilities.
     *
     * @param list<float>        $probabilities Positive-class probabilities.
     * @param list<int|float|string> $labels     Binary labels; truthy means positive.
     * @param string             $method        Calibration method label.
     * @param int                $bins          Number of equal-width reliability bins.
     */
    public static function fromBinary(
        array $probabilities,
        array $labels,
        string $method = 'none',
        int $bins = 10
    ): self {
        $count = min(count($probabilities), count($labels));
        if ($count === 0) {
            throw new InvalidArgumentException('CalibrationReport requires at least one scored row.');
        }

        $bins   = max(2, min(50, $bins));
        $eps    = 1.0e-12;
        $brier  = 0.0;
        $logloss = 0.0;
        $bucket = array();

        for ($index = 0; $index < $bins; $index++) {
            $bucket[$index] = array('count' => 0, 'p' => 0.0, 'y' => 0.0);
        }

        for ($index = 0; $index < $count; $index++) {
            $probability = self::clamp((float) $probabilities[$index], $eps);
            $outcome     = self::truthy($labels[$index]) ? 1.0 : 0.0;

            $brier  += ($probability - $outcome) ** 2;
            $logloss += -($outcome * log($probability) + (1.0 - $outcome) * log(1.0 - $probability));

            $bin_index = min($bins - 1, (int) floor($probability * $bins));
            $bucket[$bin_index]['count']++;
            $bucket[$bin_index]['p'] += $probability;
            $bucket[$bin_index]['y'] += $outcome;
        }

        $ece             = 0.0;
        $reliability     = array();
        foreach ($bucket as $index => $cell) {
            if ($cell['count'] === 0) {
                $reliability[] = array(
                    'lower'              => $index / $bins,
                    'upper'              => ($index + 1) / $bins,
                    'count'              => 0,
                    'mean_probability'   => null,
                    'fraction_positive'  => null,
                );
                continue;
            }

            $mean_probability  = $cell['p'] / $cell['count'];
            $fraction_positive = $cell['y'] / $cell['count'];
            $ece              += ($cell['count'] / $count) * abs($mean_probability - $fraction_positive);

            $reliability[] = array(
                'lower'              => $index / $bins,
                'upper'              => ($index + 1) / $bins,
                'count'              => $cell['count'],
                'mean_probability'   => $mean_probability,
                'fraction_positive'  => $fraction_positive,
            );
        }

        return new self(
            $method,
            $count,
            $brier / $count,
            $logloss / $count,
            $ece,
            $reliability
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'method'       => $this->method,
            'sample_count' => $this->sampleCount,
            'brier'        => $this->brier,
            'log_loss'     => $this->logLoss,
            'ece'          => $this->ece,
            'bins'         => $this->bins,
            'warnings'     => $this->warnings,
        );
    }

    /** @param array<string,mixed> $data Serialised report. */
    public static function fromArray(array $data): self
    {
        $bins = array();
        if (isset($data['bins']) && is_array($data['bins'])) {
            foreach ($data['bins'] as $bin) {
                if (is_array($bin)) {
                    $bins[] = $bin;
                }
            }
        }

        return new self(
            isset($data['method']) ? (string) $data['method'] : 'none',
            isset($data['sample_count']) ? (int) $data['sample_count'] : 0,
            isset($data['brier']) && is_numeric($data['brier']) ? (float) $data['brier'] : null,
            isset($data['log_loss']) && is_numeric($data['log_loss']) ? (float) $data['log_loss'] : null,
            isset($data['ece']) && is_numeric($data['ece']) ? (float) $data['ece'] : null,
            $bins,
            isset($data['warnings']) && is_array($data['warnings'])
                ? array_values(array_map('strval', $data['warnings']))
                : array()
        );
    }

    private static function clamp(float $value, float $epsilon): float
    {
        return max($epsilon, min(1.0 - $epsilon, $value));
    }

    private static function truthy(mixed $label): bool
    {
        if (is_string($label)) {
            return ! in_array(strtolower($label), array('', '0', 'false', 'no', 'negative'), true);
        }

        return (bool) $label;
    }
}
