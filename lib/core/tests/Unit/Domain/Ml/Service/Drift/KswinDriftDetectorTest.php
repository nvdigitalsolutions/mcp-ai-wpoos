<?php

/**
 * KSWIN drift detector tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service\Drift;

use Nvoos\Core\Domain\Ml\Service\Drift\DriftRequest;
use Nvoos\Core\Domain\Ml\Service\Drift\DriftSignal;
use Nvoos\Core\Domain\Ml\Service\Drift\KswinDriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use PHPUnit\Framework\TestCase;

final class KswinDriftDetectorTest extends TestCase
{
    public function test_a_shifted_distribution_is_detected(): void
    {
        $signal = $this->detector()->detect($this->request(
            $this->grid(0.0),
            $this->grid(1.0)
        ));

        $this->assertTrue($signal->detected);
        $this->assertSame(DriftSignal::SEVERITY_SIGNIFICANT, $signal->severity);
        $this->assertNotNull($signal->statistic);
        $this->assertNotNull($signal->threshold);
        $this->assertGreaterThan((float) $signal->threshold, (float) $signal->statistic);
        $this->assertTrue($signal->features['x']['detected']);
        $this->assertSame(100, $signal->features['x']['reference_samples']);
    }

    public function test_the_stable_control_does_not_fire(): void
    {
        $signal = $this->detector()->detect($this->request(
            $this->grid(0.0),
            $this->grid(0.005)
        ));

        $this->assertFalse($signal->detected);
        $this->assertSame(DriftSignal::SEVERITY_STABLE, $signal->severity);
        $this->assertSame('x', $signal->metadata['max_feature']);
    }

    public function test_categorical_features_are_skipped_with_a_warning(): void
    {
        $spec = new FeatureSpec(array('x', 'colour'), array('x' => 'numeric', 'colour' => 'categorical'));

        $reference = array();
        $current   = array();
        for ($index = 0; $index < 60; ++$index) {
            $reference[] = array('x' => $index / 60, 'colour' => 0 === $index % 2 ? 'red' : 'blue');
            $current[]   = array('x' => 1.0 + ($index / 60), 'colour' => 0 === $index % 2 ? 'red' : 'blue');
        }

        $signal = $this->detector()->detect(new DriftRequest($spec, $reference, $current));

        $this->assertSame('categorical', $signal->features['colour']['type']);
        $this->assertFalse($signal->features['colour']['detected']);
        $this->assertContains('kswin_categorical_skipped:colour', $signal->metadata['warnings']);
        $this->assertTrue($signal->detected);
    }

    public function test_short_columns_are_reported_as_insufficient(): void
    {
        $rows = array();
        for ($index = 0; $index < 20; ++$index) {
            $rows[] = array('x' => (float) $index);
        }

        $signal = $this->detector()->detect($this->request($rows, $rows));

        $this->assertFalse($signal->detected);
        $this->assertContains('kswin_insufficient_samples:x', $signal->metadata['warnings']);
        $this->assertNull($signal->features['x']['statistic']);
    }

    public function test_non_numeric_values_in_a_numeric_feature_are_reported(): void
    {
        $rows = array();
        for ($index = 0; $index < 40; ++$index) {
            $rows[] = array('x' => 0 === $index ? 'not-a-number' : (float) $index);
        }

        $signal = $this->detector()->detect($this->request($rows, $rows));

        $this->assertContains('kswin_non_numeric_values:x', $signal->metadata['warnings']);
        $this->assertFalse($signal->detected);
    }

    public function test_the_window_is_clamped_to_the_supported_range(): void
    {
        $signal = $this->detector()->detect(
            new DriftRequest(
                $this->spec(),
                $this->grid(0.0),
                $this->grid(1.0),
                thresholds: array('window' => 5)
            )
        );

        $this->assertSame(KswinDriftDetector::MIN_WINDOW, $signal->metadata['window']);
    }

    public function test_a_categorical_only_spec_reports_no_numeric_features(): void
    {
        $spec = new FeatureSpec(array('colour'), array('colour' => 'categorical'));

        $rows = array();
        for ($index = 0; $index < 40; ++$index) {
            $rows[] = array('colour' => 'red');
        }

        $signal = $this->detector()->detect(new DriftRequest($spec, $rows, $rows));

        $this->assertFalse($signal->detected);
        $this->assertSame('no_numeric_features', $signal->metadata['reason']);
    }

    public function test_missing_rows_report_no_signal(): void
    {
        $signal = $this->detector()->detect(new DriftRequest($this->spec()));

        $this->assertSame('missing_rows', $signal->metadata['reason']);
    }

    public function test_a_smaller_alpha_produces_a_higher_threshold(): void
    {
        $loose = $this->detector()->detect(
            new DriftRequest($this->spec(), $this->grid(0.0), $this->grid(1.0), thresholds: array('alpha' => 0.1))
        );

        $strict = $this->detector()->detect(
            new DriftRequest($this->spec(), $this->grid(0.0), $this->grid(1.0), thresholds: array('alpha' => 0.001))
        );

        $this->assertGreaterThan((float) $loose->threshold, (float) $strict->threshold);
    }

    private function detector(): KswinDriftDetector
    {
        return new KswinDriftDetector();
    }

    private function spec(): FeatureSpec
    {
        return new FeatureSpec(array('x'), array('x' => 'numeric'));
    }

    /** @return list<array<string,mixed>> */
    private function grid(float $offset): array
    {
        $rows = array();
        for ($index = 0; $index < 100; ++$index) {
            $rows[] = array('x' => ($index / 100) + $offset);
        }

        return $rows;
    }

    /**
     * @param list<array<string,mixed>> $reference Reference rows.
     * @param list<array<string,mixed>> $current   Current rows.
     */
    private function request(array $reference, array $current): DriftRequest
    {
        return new DriftRequest($this->spec(), $reference, $current);
    }
}
