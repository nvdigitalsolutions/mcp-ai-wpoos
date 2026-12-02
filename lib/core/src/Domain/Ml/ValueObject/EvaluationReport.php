<?php

/**
 * Immutable evaluation report.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

final class EvaluationReport
{
    private string $algorithm;

    /** @var array<string,mixed> */
    private array $split;

    /** @var array<string,float|int|null> */
    private array $metrics;

    /** @var array<string,int> */
    private array $confusion;

    /** @var array<string,float|int|null> */
    private array $baseline;

    /** @var list<string> */
    private array $warnings;

    /** @var array<string,array{lower:float|null,upper:float|null}> */
    private array $ci95;

    /** @var array<string,mixed> */
    private array $dataset;

    private ?CalibrationReport $calibration;

    /**
     * @param array<string,mixed>          $split       Split policy record.
     * @param array<string,float|int|null> $metrics     Metric results.
     * @param array<string,int>            $confusion   Confusion matrix counts.
     * @param array<string,float|int|null> $baseline    Baseline metrics.
     * @param list<string>                 $warnings    Non-fatal warnings.
     * @param array<string,array{lower:float|null,upper:float|null}> $ci95 95% intervals.
     * @param array<string,mixed>          $dataset     Dataset provenance.
     */
    public function __construct(
        string $algorithm,
        array $split,
        array $metrics,
        array $confusion = array(),
        array $baseline = array(),
        array $warnings = array(),
        array $ci95 = array(),
        array $dataset = array(),
        ?CalibrationReport $calibration = null
    ) {
        $this->algorithm   = $algorithm;
        $this->split       = $split;
        $this->metrics     = $metrics;
        $this->confusion   = $confusion;
        $this->baseline    = $baseline;
        $this->warnings    = array_values($warnings);
        $this->ci95        = $ci95;
        $this->dataset     = $dataset;
        $this->calibration = $calibration;
    }

    public function algorithm(): string
    {
        return $this->algorithm;
    }

    /** @return array<string,mixed> */
    public function split(): array
    {
        return $this->split;
    }

    /** @return array<string,float|int|null> */
    public function metrics(): array
    {
        return $this->metrics;
    }

    /** @return array<string,int> */
    public function confusion(): array
    {
        return $this->confusion;
    }

    /** @return array<string,float|int|null> */
    public function baseline(): array
    {
        return $this->baseline;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string,array{lower:float|null,upper:float|null}> */
    public function ci95(): array
    {
        return $this->ci95;
    }

    /** @return array<string,mixed> */
    public function dataset(): array
    {
        return $this->dataset;
    }

    public function calibration(): ?CalibrationReport
    {
        return $this->calibration;
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'algorithm' => $this->algorithm,
            'split'     => $this->split,
            'metrics'   => $this->metrics,
            'confusion' => $this->confusion,
            'baseline'  => $this->baseline,
            'warnings'  => $this->warnings,
            'ci95'      => $this->ci95,
            'dataset'   => $this->dataset,
            'calibration' => $this->calibration?->toArray(),
        );
    }
}
