<?php

/**
 * Tests for the store-backed confidence calibrator.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Provider\Confidence;

use Nvoos\Core\Application\Provider\Confidence\StoredConfidenceCalibrator;
use Nvoos\Core\Domain\Contract\ConfidenceCalibrationStoreInterface;
use Nvoos\Core\Domain\ValueObject\ConfidenceCalibration;
use Nvoos\Core\Domain\ValueObject\ResponseConfidence;
use PHPUnit\Framework\TestCase;

final class StoredConfidenceCalibratorTest extends TestCase
{
    private function record(string $model = 'gpt-tier1', string $method = ResponseConfidence::METHOD_MIN): ConfidenceCalibration
    {
        return ConfidenceCalibration::fromArray(
            array(
                'id'          => 'iso-test',
                'provider'    => 'openai',
                'model'       => $model,
                'method'      => $method,
                'sample_size' => 60,
                'points'      => array(
                    array( 'raw' => 0.5, 'calibrated' => 0.4 ),
                    array( 'raw' => 0.9, 'calibrated' => 0.8 ),
                ),
            )
        );
    }

    private function confidence(
        float $value,
        string $provider = 'openai',
        string $model = 'gpt-tier1',
        string $method = ResponseConfidence::METHOD_MIN
    ): ResponseConfidence {
        return new ResponseConfidence($value, ResponseConfidence::SOURCE_LOGPROB, $method, 5, '', $model, $provider);
    }

    /**
     * @param ConfidenceCalibration|null $record Record returned by the store.
     * @param int                        $calls  Receives the lookup count.
     */
    private function store(?ConfidenceCalibration $record, int &$calls): ConfidenceCalibrationStoreInterface
    {
        return new class ($record, $calls) implements ConfidenceCalibrationStoreInterface {
            private ?ConfidenceCalibration $record;

            private int $calls;

            public function __construct(?ConfidenceCalibration $record, int &$calls)
            {
                $this->record = $record;
                $this->calls  = &$calls;
            }

            public function find(string $provider, string $model, string $method): ?ConfidenceCalibration
            {
                $this->calls++;

                return $this->record;
            }
        };
    }

    public function test_applies_a_matching_calibration(): void
    {
        $calls       = 0;
        $calibrator  = new StoredConfidenceCalibrator($this->store($this->record(), $calls));
        $calibrated  = $calibrator->calibrate($this->confidence(0.7));

        $this->assertSame(1, $calls);
        $this->assertEqualsWithDelta(0.6, $calibrated->value(), 1.0e-9);
        $this->assertSame('iso-test', $calibrated->calibrationId());
        $this->assertTrue($calibrated->inBounds());
        $this->assertSame(ResponseConfidence::SOURCE_LOGPROB, $calibrated->source());
    }

    public function test_leaves_the_raw_signal_when_no_record_exists(): void
    {
        $calls      = 0;
        $calibrator = new StoredConfidenceCalibrator($this->store(null, $calls));
        $raw        = $this->confidence(0.7);
        $result     = $calibrator->calibrate($raw);

        $this->assertSame(1, $calls);
        $this->assertSame($raw->toArray(), $result->toArray());
        $this->assertSame('', $result->calibrationId());
    }

    public function test_ignores_a_record_for_a_different_key(): void
    {
        $calls      = 0;
        $calibrator = new StoredConfidenceCalibrator($this->store($this->record('gpt-other'), $calls));
        $raw        = $this->confidence(0.7);
        $result     = $calibrator->calibrate($raw);

        $this->assertSame(1, $calls);
        $this->assertSame($raw->toArray(), $result->toArray());
    }

    public function test_does_not_query_without_a_full_key(): void
    {
        $calls      = 0;
        $calibrator = new StoredConfidenceCalibrator($this->store($this->record(), $calls));
        $raw        = $this->confidence(0.7, 'openai', '');
        $result     = $calibrator->calibrate($raw);

        $this->assertSame(0, $calls);
        $this->assertSame($raw->toArray(), $result->toArray());
    }

    public function test_caches_the_lookup_per_key(): void
    {
        $calls      = 0;
        $calibrator = new StoredConfidenceCalibrator($this->store($this->record(), $calls));

        $calibrator->calibrate($this->confidence(0.6));
        $calibrator->calibrate($this->confidence(0.8));

        $this->assertSame(1, $calls);
    }

    public function test_leaves_unavailable_signals_untouched_without_looking_up(): void
    {
        $calls      = 0;
        $calibrator = new StoredConfidenceCalibrator($this->store($this->record(), $calls));
        $unavailable = ResponseConfidence::unavailable('openai', 'gpt-tier1', 'logprobs_missing');

        $result = $calibrator->calibrate($unavailable);

        $this->assertSame(0, $calls);
        $this->assertSame($unavailable->toArray(), $result->toArray());
    }
}
