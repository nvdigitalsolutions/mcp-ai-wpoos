<?php

/**
 * Tests for the ConfidenceCalibration value object.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use InvalidArgumentException;
use Nvoos\Core\Domain\ValueObject\ConfidenceCalibration;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use PHPUnit\Framework\TestCase;

final class ConfidenceCalibrationTest extends TestCase
{
    /**
     * @return list<array{raw: float, calibrated: float}>
     */
    private function points(): array
    {
        return array(
            array( 'raw' => 0.5, 'calibrated' => 0.4 ),
            array( 'raw' => 0.7, 'calibrated' => 0.6 ),
            array( 'raw' => 0.9, 'calibrated' => 0.8 ),
        );
    }

    /**
     * @param array<string, mixed> $overrides Field overrides.
     */
    private function make(array $overrides = array()): ConfidenceCalibration
    {
        $data = array_merge(
            array(
                'provider'       => 'openai',
                'model'          => 'gpt-tier1',
                'method'         => ResponseConfidence::METHOD_MIN,
                'sample_size'    => 60,
                'points'         => $this->points(),
                'ece'            => 0.04,
                'brier'          => 0.11,
                'fitted_at'      => '2026-12-11T10:00:00+00:00',
                'metric_version' => '2026-12-1',
            ),
            $overrides
        );

        return ConfidenceCalibration::fromArray($data);
    }

    public function test_constructs_with_full_provenance(): void
    {
        $record = $this->make(array( 'id' => 'iso-test' ));

        $this->assertSame('iso-test', $record->id());
        $this->assertSame('openai', $record->provider());
        $this->assertSame('gpt-tier1', $record->model());
        $this->assertSame(ResponseConfidence::METHOD_MIN, $record->method());
        $this->assertSame(60, $record->sampleSize());
        $this->assertCount(3, $record->points());
        $this->assertSame(0.04, $record->ece());
        $this->assertSame(0.11, $record->brier());
        $this->assertSame('2026-12-1', $record->metricVersion());
    }

    public function test_generates_a_stable_id_when_none_is_supplied(): void
    {
        $first  = $this->make();
        $second = $this->make();

        $this->assertStringStartsWith('iso-', $first->id());
        $this->assertSame($first->id(), $second->id());
        $this->assertNotSame('iso-', $first->id());
    }

    public function test_rejects_fewer_than_the_minimum_samples(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'sample_size' => ConfidenceCalibration::MIN_SAMPLES - 1 ));
    }

    public function test_rejects_an_unknown_method(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'method' => 'median' ));
    }

    public function test_rejects_a_missing_model(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'model' => '' ));
    }

    public function test_rejects_malformed_points(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'points' => array( array( 'raw' => 0.5 ) ) ));
    }

    public function test_rejects_non_increasing_raw_points(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(
            array(
                'points' => array(
                    array( 'raw' => 0.5, 'calibrated' => 0.4 ),
                    array( 'raw' => 0.5, 'calibrated' => 0.5 ),
                ),
            )
        );
    }

    public function test_rejects_non_monotonic_calibrated_points(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(
            array(
                'points' => array(
                    array( 'raw' => 0.5, 'calibrated' => 0.7 ),
                    array( 'raw' => 0.7, 'calibrated' => 0.6 ),
                ),
            )
        );
    }

    public function test_rejects_points_outside_the_unit_interval(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(
            array(
                'points' => array(
                    array( 'raw' => 0.5, 'calibrated' => 0.4 ),
                    array( 'raw' => 1.2, 'calibrated' => 0.8 ),
                ),
            )
        );
    }

    public function test_rejects_one_point(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'points' => array( array( 'raw' => 0.5, 'calibrated' => 0.5 ) ) ));
    }

    public function test_rejects_invalid_metrics(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(array( 'ece' => 1.1 ));
    }

    public function test_matches_provider_case_insensitively_and_model_exactly(): void
    {
        $record = $this->make();

        $this->assertTrue($record->matches('OpenAI', 'gpt-tier1', ResponseConfidence::METHOD_MIN));
        $this->assertFalse($record->matches('openai', 'gpt-other', ResponseConfidence::METHOD_MIN));
        $this->assertFalse($record->matches('openai', 'gpt-tier1', ResponseConfidence::METHOD_GEOMETRIC_MEAN));
        $this->assertFalse($record->matches('gemini', 'gpt-tier1', ResponseConfidence::METHOD_MIN));
    }

    public function test_round_trips_through_array(): void
    {
        $record   = $this->make(array( 'id' => 'iso-roundtrip' ));
        $restored = ConfidenceCalibration::fromArray($record->toArray());

        $this->assertSame($record->toArray(), $restored->toArray());
    }
}
