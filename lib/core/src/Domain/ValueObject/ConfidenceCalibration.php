<?php

/**
 * Confidence calibration record.
 *
 * A fitted, versioned map from raw response confidence to empirical
 * correctness, together with the metrics and provenance needed to audit it.
 *
 * Validation is deliberately strict: a malformed or undersized calibration
 * must be rejected at the boundary rather than silently applied. A record
 * needs at least {@see self::MIN_SAMPLES} labelled cases, at least two
 * points, strictly increasing raw values and a non-decreasing calibrated
 * curve, all inside [0,1].
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

use InvalidArgumentException;

final class ConfidenceCalibration
{
    /**
     * Minimum labelled cases before a calibration may be applied.
     *
     * Below this the estimate is too noisy to move an acceptance threshold.
     */
    public const MIN_SAMPLES = 50;

    private string $id;

    private string $provider;

    private string $model;

    private string $method;

    private int $sample_size;

    /** @var list<array{raw: float, calibrated: float}> */
    private array $points;

    private float $ece;

    private float $brier;

    private string $fitted_at;

    private string $metric_version;

    /**
     * @param array<int, mixed> $points Fitted points, each with numeric
     *                                  `raw` and `calibrated` members.
     */
    public function __construct(
        string $id,
        string $provider,
        string $model,
        string $method,
        int $sample_size,
        array $points,
        float $ece = 0.0,
        float $brier = 0.0,
        string $fitted_at = '',
        string $metric_version = ''
    ) {
        if ('' === trim($provider)) {
            throw new InvalidArgumentException('A confidence calibration needs a provider.');
        }

        if ('' === trim($model)) {
            throw new InvalidArgumentException('A confidence calibration needs a model.');
        }

        if (! in_array($method, ResponseConfidence::METHODS, true)) {
            throw new InvalidArgumentException('Confidence calibration method is not supported.');
        }

        if ($sample_size < self::MIN_SAMPLES) {
            throw new InvalidArgumentException(
                sprintf('A confidence calibration needs at least %d labelled cases.', self::MIN_SAMPLES)
            );
        }

        $normalised = $this->normalisePoints($points);

        if (count($normalised) < 2) {
            throw new InvalidArgumentException('A confidence calibration needs at least two points.');
        }

        if (! is_finite($ece) || $ece < 0.0 || $ece > 1.0) {
            throw new InvalidArgumentException('Confidence calibration ECE must be between 0 and 1.');
        }

        if (! is_finite($brier) || $brier < 0.0 || $brier > 1.0) {
            throw new InvalidArgumentException('Confidence calibration Brier score must be between 0 and 1.');
        }

        $this->id             = '' !== trim($id) ? trim($id) : $this->generateId($normalised);
        $this->provider       = trim($provider);
        $this->model          = trim($model);
        $this->method         = $method;
        $this->sample_size    = $sample_size;
        $this->points         = $normalised;
        $this->ece            = $ece;
        $this->brier          = $brier;
        $this->fitted_at      = $fitted_at;
        $this->metric_version = $metric_version;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function sampleSize(): int
    {
        return $this->sample_size;
    }

    /**
     * @return list<array{raw: float, calibrated: float}>
     */
    public function points(): array
    {
        return $this->points;
    }

    public function ece(): float
    {
        return $this->ece;
    }

    public function brier(): float
    {
        return $this->brier;
    }

    public function fittedAt(): string
    {
        return $this->fitted_at;
    }

    public function metricVersion(): string
    {
        return $this->metric_version;
    }

    /**
     * Whether this calibration was fitted for the given key.
     *
     * Provider slugs are compared case-insensitively; model ids and methods
     * are compared exactly, because they name a specific artefact.
     */
    public function matches(string $provider, string $model, string $method): bool
    {
        return strtolower($this->provider) === strtolower(trim($provider))
            && $this->model === trim($model)
            && $this->method === $method;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'id'             => $this->id,
            'provider'       => $this->provider,
            'model'          => $this->model,
            'method'         => $this->method,
            'sample_size'    => $this->sample_size,
            'points'         => $this->points,
            'ece'            => $this->ece,
            'brier'          => $this->brier,
            'fitted_at'      => $this->fitted_at,
            'metric_version' => $this->metric_version,
        );
    }

    /**
     * @param array<string, mixed> $data Serialised form.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isset($data['id']) ? (string) $data['id'] : '',
            isset($data['provider']) ? (string) $data['provider'] : '',
            isset($data['model']) ? (string) $data['model'] : '',
            isset($data['method']) ? (string) $data['method'] : '',
            isset($data['sample_size']) ? (int) $data['sample_size'] : 0,
            isset($data['points']) && is_array($data['points']) ? $data['points'] : array(),
            isset($data['ece']) && is_numeric($data['ece']) ? (float) $data['ece'] : 0.0,
            isset($data['brier']) && is_numeric($data['brier']) ? (float) $data['brier'] : 0.0,
            isset($data['fitted_at']) ? (string) $data['fitted_at'] : '',
            isset($data['metric_version']) ? (string) $data['metric_version'] : ''
        );
    }

    /**
     * @param array<int, mixed> $points Candidate points.
     *
     * @return list<array{raw: float, calibrated: float}>
     */
    private function normalisePoints(array $points): array
    {
        $normalised = array();
        $last_raw   = -1.0;
        $last_cal   = 0.0;

        foreach ($points as $point) {
            if (! is_array($point) || ! isset($point['raw'], $point['calibrated'])) {
                throw new InvalidArgumentException('A confidence calibration point is malformed.');
            }

            if (! is_numeric($point['raw']) || ! is_numeric($point['calibrated'])) {
                throw new InvalidArgumentException('A confidence calibration point must be numeric.');
            }

            $raw        = (float) $point['raw'];
            $calibrated = (float) $point['calibrated'];

            if (! is_finite($raw) || ! is_finite($calibrated) || $raw < 0.0 || $raw > 1.0 || $calibrated < 0.0 || $calibrated > 1.0) {
                throw new InvalidArgumentException('A confidence calibration point must be between 0 and 1.');
            }

            if ($raw <= $last_raw) {
                throw new InvalidArgumentException('Confidence calibration raw points must be strictly increasing.');
            }

            if ($calibrated < $last_cal) {
                throw new InvalidArgumentException('Confidence calibration must be monotonic.');
            }

            $normalised[] = array(
                'raw'        => $raw,
                'calibrated' => $calibrated,
            );

            $last_raw = $raw;
            $last_cal = $calibrated;
        }

        return $normalised;
    }

    /**
     * @param list<array{raw: float, calibrated: float}> $points Validated points.
     */
    private function generateId(array $points): string
    {
        return 'iso-' . substr(hash('sha256', (string) json_encode($points)), 0, 12);
    }
}
