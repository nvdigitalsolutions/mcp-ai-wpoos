<?php

/**
 * Response confidence value object.
 *
 * Carries a calibrated (or raw) confidence signal for a provider response,
 * together with the provenance needed to audit it: where the signal came
 * from, how it was aggregated, which calibration produced it, and whether
 * the value sits inside the calibration bounds.
 *
 * A missing logprob signal is represented explicitly as
 * {@see self::SOURCE_UNAVAILABLE}; it is never replaced with a guessed
 * number.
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

final class ResponseConfidence
{
    public const SOURCE_LOGPROB = 'logprob';

    public const SOURCE_VALIDATOR = 'validator';

    public const SOURCE_SELF_REPORT = 'self_report';

    public const SOURCE_UNAVAILABLE = 'unavailable';

    public const METHOD_MIN = 'min';

    public const METHOD_GEOMETRIC_MEAN = 'geometric_mean';

    public const METHOD_P10 = 'p10';

    public const METHOD_NONE = '';

    /** @var list<string> */
    public const SOURCES = array(
        self::SOURCE_LOGPROB,
        self::SOURCE_VALIDATOR,
        self::SOURCE_SELF_REPORT,
        self::SOURCE_UNAVAILABLE,
    );

    /** @var list<string> */
    public const METHODS = array(
        self::METHOD_MIN,
        self::METHOD_GEOMETRIC_MEAN,
        self::METHOD_P10,
    );

    private float $value;

    private string $source;

    private string $method;

    private int $sample_size;

    private string $calibration_id;

    private string $model;

    private string $provider;

    private bool $in_bounds;

    private string $reason;

    public function __construct(
        float $value,
        string $source = self::SOURCE_UNAVAILABLE,
        string $method = self::METHOD_NONE,
        int $sample_size = 0,
        string $calibration_id = '',
        string $model = '',
        string $provider = '',
        bool $in_bounds = true,
        string $reason = ''
    ) {
        if (! is_finite($value) || $value < 0.0 || $value > 1.0) {
            throw new InvalidArgumentException('ResponseConfidence value must be between 0 and 1.');
        }

        if (! in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException('ResponseConfidence source is not supported.');
        }

        if (self::METHOD_NONE !== $method && ! in_array($method, self::METHODS, true)) {
            throw new InvalidArgumentException('ResponseConfidence method is not supported.');
        }

        if ($sample_size < 0) {
            throw new InvalidArgumentException('ResponseConfidence sample size must not be negative.');
        }

        $this->value          = $value;
        $this->source         = $source;
        $this->method         = $method;
        $this->sample_size    = $sample_size;
        $this->calibration_id = $calibration_id;
        $this->model          = $model;
        $this->provider       = $provider;
        $this->in_bounds      = $in_bounds;
        $this->reason         = $reason;
    }

    public static function unavailable(
        string $provider = '',
        string $model = '',
        string $reason = 'not_available'
    ): self {
        return new self(
            0.0,
            self::SOURCE_UNAVAILABLE,
            self::METHOD_NONE,
            0,
            '',
            $model,
            $provider,
            false,
            $reason
        );
    }

    public function value(): float
    {
        return $this->value;
    }

    public function source(): string
    {
        return $this->source;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function sampleSize(): int
    {
        return $this->sample_size;
    }

    public function calibrationId(): string
    {
        return $this->calibration_id;
    }

    public function model(): string
    {
        return $this->model;
    }

    public function provider(): string
    {
        return $this->provider;
    }

    public function inBounds(): bool
    {
        return $this->in_bounds;
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function isAvailable(): bool
    {
        return self::SOURCE_UNAVAILABLE !== $this->source;
    }

    public function withCalibration(float $value, string $calibration_id, bool $in_bounds): self
    {
        return new self(
            $value,
            $this->source,
            $this->method,
            $this->sample_size,
            $calibration_id,
            $this->model,
            $this->provider,
            $in_bounds,
            $this->reason
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'value'          => $this->value,
            'source'         => $this->source,
            'method'         => $this->method,
            'sample_size'    => $this->sample_size,
            'calibration_id' => $this->calibration_id,
            'model'          => $this->model,
            'provider'       => $this->provider,
            'in_bounds'      => $this->in_bounds,
            'reason'         => $this->reason,
        );
    }

    /**
     * @param array<string, mixed> $data Serialised form.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isset($data['value']) && is_numeric($data['value']) ? (float) $data['value'] : 0.0,
            isset($data['source']) ? (string) $data['source'] : self::SOURCE_UNAVAILABLE,
            isset($data['method']) ? (string) $data['method'] : self::METHOD_NONE,
            isset($data['sample_size']) ? (int) $data['sample_size'] : 0,
            isset($data['calibration_id']) ? (string) $data['calibration_id'] : '',
            isset($data['model']) ? (string) $data['model'] : '',
            isset($data['provider']) ? (string) $data['provider'] : '',
            ! empty($data['in_bounds']),
            isset($data['reason']) ? (string) $data['reason'] : ''
        );
    }
}
