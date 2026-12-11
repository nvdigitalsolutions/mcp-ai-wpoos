<?php

/**
 * Model baseline policy tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Ml\Service;

use Nvoos\Core\Domain\Ml\Service\BaselinePolicy;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BaselinePolicyTest extends TestCase
{
    public function test_classification_uses_logistic_regression(): void
    {
        $seen  = null;
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.9),
            static function (string $algorithm) use (&$seen): array {
                $seen = $algorithm;

                return array('accuracy' => 0.8);
            },
            true
        );

        $this->assertSame('logistic_regression', $seen);
        $this->assertSame('logistic_regression', $result['algorithm']);
        $this->assertSame(array('accuracy' => 0.8), $result['baseline_metrics']);
    }

    public function test_regression_uses_linear_regression(): void
    {
        $seen = null;

        (new BaselinePolicy())->run(
            array('r2' => 0.9),
            static function (string $algorithm) use (&$seen): array {
                $seen = $algorithm;

                return array('r2' => 0.95);
            },
            false
        );

        $this->assertSame('linear_regression', $seen);
    }

    public function test_the_candidate_delta_is_direction_aware(): void
    {
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.9, 'rmse' => 1.5),
            static fn(string $algorithm): array => array('accuracy' => 0.8, 'rmse' => 2.0),
            true
        );

        // Higher is better: 0.8 -> 0.9 is a gain of +0.1.
        $this->assertEqualsWithDelta(0.1, $result['candidate_delta']['accuracy'], 1.0e-9);

        // Lower is better: 2.0 -> 1.5 is a gain of +0.5.
        $this->assertEqualsWithDelta(0.5, $result['candidate_delta']['rmse'], 1.0e-9);
    }

    public function test_a_worse_candidate_has_a_negative_delta(): void
    {
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.7),
            static fn(string $algorithm): array => array('accuracy' => 0.9),
            true
        );

        $this->assertEqualsWithDelta(-0.2, $result['candidate_delta']['accuracy'], 1.0e-9);
        $this->assertEqualsWithDelta(-0.2, $result['gain'], 1.0e-9);
    }

    public function test_a_failing_baseline_is_recorded_not_thrown(): void
    {
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.9),
            static function (string $algorithm): array {
                throw new RuntimeException('singular');
            },
            true
        );

        $this->assertSame('baseline_failed', $result['error']);
        $this->assertSame(array(), $result['baseline_metrics']);
        $this->assertNull($result['gain']);
    }

    public function test_the_primary_metric_prefers_accuracy(): void
    {
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.9, 'f1' => 0.8),
            static fn(string $algorithm): array => array('accuracy' => 0.85, 'f1' => 0.8),
            true
        );

        $this->assertSame('accuracy', $result['primary_metric']);
        $this->assertEqualsWithDelta(0.05, $result['gain'], 1.0e-9);
    }

    public function test_an_explicit_primary_metric_wins(): void
    {
        $result = (new BaselinePolicy())->run(
            array('accuracy' => 0.9, 'f1' => 0.8),
            static fn(string $algorithm): array => array('accuracy' => 0.85, 'f1' => 0.9),
            true,
            'f1'
        );

        $this->assertSame('f1', $result['primary_metric']);
        $this->assertEqualsWithDelta(-0.1, $result['gain'], 1.0e-9);
    }
}
