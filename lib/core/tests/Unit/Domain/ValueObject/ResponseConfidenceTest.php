<?php

/**
 * Tests for the ResponseConfidence value object.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use PHPUnit\Framework\TestCase;

final class ResponseConfidenceTest extends TestCase
{
    public function test_constructs_with_full_provenance(): void
    {
        $confidence = new ResponseConfidence(
            0.82,
            ResponseConfidence::SOURCE_LOGPROB,
            ResponseConfidence::METHOD_MIN,
            12,
            'cal-2026-12',
            'gpt-tier1',
            'openai',
            true
        );

        $this->assertSame(0.82, $confidence->value());
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $confidence->source());
        $this->assertSame(ResponseConfidence::METHOD_MIN, $confidence->method());
        $this->assertSame(12, $confidence->sampleSize());
        $this->assertSame('cal-2026-12', $confidence->calibrationId());
        $this->assertSame('gpt-tier1', $confidence->model());
        $this->assertSame('openai', $confidence->provider());
        $this->assertTrue($confidence->inBounds());
        $this->assertTrue($confidence->isAvailable());
    }

    public function test_rejects_negative_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(-0.1);
    }

    public function test_rejects_value_above_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(1.1);
    }

    public function test_rejects_non_finite_value(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(INF);
    }

    public function test_rejects_unknown_source(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(0.5, 'vibes');
    }

    public function test_rejects_unknown_method(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(0.5, ResponseConfidence::SOURCE_LOGPROB, 'median');
    }

    public function test_rejects_negative_sample_size(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new ResponseConfidence(0.5, ResponseConfidence::SOURCE_LOGPROB, ResponseConfidence::METHOD_MIN, -1);
    }

    public function test_unavailable_is_explicit_and_carries_no_signal(): void
    {
        $confidence = ResponseConfidence::unavailable('gemini', 'gemini-tier1', 'logprobs_missing');

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame(0.0, $confidence->value());
        $this->assertSame(ResponseConfidence::SOURCE_UNAVAILABLE, $confidence->source());
        $this->assertSame(ResponseConfidence::METHOD_NONE, $confidence->method());
        $this->assertSame('logprobs_missing', $confidence->reason());
        $this->assertFalse($confidence->inBounds());
    }

    public function test_with_calibration_preserves_source_and_provenance(): void
    {
        $raw = new ResponseConfidence(
            0.7,
            ResponseConfidence::SOURCE_LOGPROB,
            ResponseConfidence::METHOD_MIN,
            8,
            '',
            'gpt-tier1',
            'openai'
        );

        $calibrated = $raw->withCalibration(0.64, 'iso-abc123', true);

        $this->assertSame(0.64, $calibrated->value());
        $this->assertSame('iso-abc123', $calibrated->calibrationId());
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $calibrated->source());
        $this->assertSame(ResponseConfidence::METHOD_MIN, $calibrated->method());
        $this->assertSame(8, $calibrated->sampleSize());
        $this->assertSame('openai', $calibrated->provider());
    }

    public function test_serialises_and_hydrates_identically(): void
    {
        $confidence = new ResponseConfidence(
            0.42,
            ResponseConfidence::SOURCE_LOGPROB,
            ResponseConfidence::METHOD_GEOMETRIC_MEAN,
            3,
            'iso-xyz',
            'm',
            'p',
            false,
            'out_of_bounds'
        );

        $restored = ResponseConfidence::fromArray($confidence->toArray());

        $this->assertSame($confidence->toArray(), $restored->toArray());
        $this->assertSame(0.42, $restored->value());
        $this->assertFalse($restored->inBounds());
    }

    public function test_from_array_defaults_missing_fields_to_unavailable(): void
    {
        $confidence = ResponseConfidence::fromArray(array());

        $this->assertFalse($confidence->isAvailable());
        $this->assertSame(0.0, $confidence->value());
        $this->assertSame(ResponseConfidence::SOURCE_UNAVAILABLE, $confidence->source());
    }
}
