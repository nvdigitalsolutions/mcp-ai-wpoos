<?php

/**
 * MlService degradation suite, baseline, and timing tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.5.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml;

use InvalidArgumentException;
use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\Service\DegradationSuite;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingResult;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\InMemoryModelStore;
use PHPUnit\Framework\TestCase;

final class MlServiceDegradationTest extends TestCase
{
    public function test_standard_degradation_runs_every_condition(): void
    {
        $result = $this->train(TrainingRequest::DEGRADATION_STANDARD);
        $suite  = $result->evaluation->degradation();

        $this->assertCount(7, $suite['conditions']);
        $this->assertCount(7, $suite['metrics_by_condition']);
        $this->assertSame(DegradationSuite::CONDITIONS, $suite['conditions_run']);
        $this->assertSame(42, $suite['seed']);
        $this->assertNotNull($suite['worst_case']);
        $this->assertGreaterThan(0.0, (float) $suite['worst_delta']);
        $this->assertArrayHasKey(DegradationSuite::CLEAN, $suite['metrics_by_condition']);
    }

    public function test_the_same_seed_produces_identical_degradation(): void
    {
        $first  = $this->train(TrainingRequest::DEGRADATION_STANDARD)->evaluation->degradation();
        $second = $this->train(TrainingRequest::DEGRADATION_STANDARD)->evaluation->degradation();

        $this->assertSame($first['metrics_by_condition'], $second['metrics_by_condition']);
        $this->assertSame($first['delta_vs_clean'], $second['delta_vs_clean']);
        $this->assertSame($first['worst_case'], $second['worst_case']);
    }

    public function test_none_skips_the_suite(): void
    {
        $result = $this->train(TrainingRequest::DEGRADATION_NONE);

        $this->assertSame(array(), $result->evaluation->degradation());
    }

    public function test_the_model_baseline_is_present(): void
    {
        $baseline = $this->train(TrainingRequest::DEGRADATION_NONE)->evaluation->modelBaseline();

        $this->assertSame('linear_regression', $baseline['algorithm']);
        $this->assertNull($baseline['error']);
        $this->assertArrayHasKey('r2', $baseline['baseline_metrics']);
        $this->assertArrayHasKey('r2', $baseline['candidate_delta']);
        $this->assertSame('r2', $baseline['primary_metric']);
        $this->assertIsFloat($baseline['gain']);
    }

    public function test_runtime_and_timings_are_recorded(): void
    {
        $report  = $this->train(TrainingRequest::DEGRADATION_NONE)->evaluation;
        $timings = $report->timings();

        $this->assertGreaterThanOrEqual(0, $report->runtimeMs());
        $this->assertArrayHasKey('fit_ms', $timings);
        $this->assertArrayHasKey('evaluate_ms', $timings);
        $this->assertArrayHasKey('total_ms', $timings);
        $this->assertGreaterThanOrEqual(0, $timings['fit_ms']);
        $this->assertGreaterThanOrEqual(0, $timings['evaluate_ms']);
        $this->assertSame($report->runtimeMs(), $timings['total_ms']);
    }

    public function test_the_card_carries_the_baseline_and_suite(): void
    {
        $result = $this->train(TrainingRequest::DEGRADATION_STANDARD);
        $card   = $result->model->modelCard();

        $this->assertNotNull($card);

        $data = $card->toArray()['evaluation_data'];

        $this->assertArrayHasKey('model_baseline', $data);
        $this->assertArrayHasKey('degradation', $data);
        $this->assertArrayHasKey('runtime_ms', $data);
        $this->assertArrayHasKey('timings', $data);
        $this->assertArrayHasKey('r2', $data['model_baseline']['baseline_metrics']);
    }

    public function test_an_unknown_degradation_mode_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            rows: $this->rows(),
            target: 'y',
            featureKeys: array('x'),
            degradation: 'extreme'
        );
    }

    private function train(string $degradation): TrainingResult
    {
        return (new MlService(new InMemoryModelStore()))->train(
            new TrainingRequest(
                algorithm: EstimatorFactory::LINEAR_REGRESSION,
                rows: $this->rows(),
                target: 'y',
                featureKeys: array('x'),
                testSize: 0.25,
                seed: 42,
                degradation: $degradation
            )
        );
    }

    /** @return list<array<string,mixed>> */
    private function rows(): array
    {
        $rows = array();
        for ($index = 1; $index <= 60; ++$index) {
            $rows[] = array(
                'x' => (float) $index,
                'y' => (2.0 * $index) + 3.0,
            );
        }

        return $rows;
    }
}
