<?php

/**
 * Shared ML service tests.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Ml;

use Nvoos\Core\Application\Ml\MlService;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Exception\ModelNotFoundException;
use Nvoos\Core\Domain\Ml\Exception\ResourceLimitException;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationRequest;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\MlBudget;
use Nvoos\Core\Domain\Ml\ValueObject\PredictionRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\InMemoryCache;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\InMemoryModelStore;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\InMemoryQueue;
use Nvoos\Core\Tests\Unit\Application\Ml\Support\RecordingMetricSink;
use PHPUnit\Framework\TestCase;

final class MlServiceTest extends TestCase
{
    public function test_train_predict_evaluate_and_promote_round_trip(): void
    {
        $store   = new InMemoryModelStore();
        $sink    = new RecordingMetricSink();
        $queue   = new InMemoryQueue();
        $service = new MlService($store, null, $sink, null, $queue);

        $result = $service->train($this->regressionRequest());

        $this->assertSame('linear_regression', $result->model->algorithm());
        $this->assertStringStartsWith('model-', $result->model->id());
        $this->assertNotNull($result->model->contentHash());
        $this->assertNotNull($result->model->trainingDataHash());
        $this->assertNotNull($result->model->modelCard());
        $this->assertNotNull($result->evaluation);
        $this->assertArrayHasKey('r2', $result->metrics);
        $this->assertGreaterThan(0.99, (float) $result->metrics['r2']);
        $this->assertContains('holdout_evaluation', $result->warnings);
        $this->assertNotEmpty($sink->records);
        $this->assertSame('ml.train.completed', $sink->records[0]['metric']);

        $prediction = $service->predict(new PredictionRequest(
            $result->model->id(),
            array(array('x' => 5.0))
        ));
        $this->assertCount(1, $prediction->predictions);
        $this->assertEqualsWithDelta(13.0, (float) $prediction->predictions[0], 0.01);

        $report = $service->evaluate(new EvaluationRequest(
            $result->model->id(),
            $this->regressionRows(),
            'y'
        ));
        $this->assertGreaterThan(0.99, (float) $report->metrics()['r2']);

        $this->assertCount(1, $service->listModels());

        $promoted = $service->promote($result->model->id(), 'champion');
        $this->assertSame($result->model->id(), $promoted->id());
        $this->assertSame($result->model->id(), $store->resolveAlias('champion'));

        $alias_prediction = $service->predict(new PredictionRequest(
            'champion',
            array(array('x' => 6.0))
        ));
        $this->assertEqualsWithDelta(15.0, (float) $alias_prediction->predictions[0], 0.01);

        $job_id = $service->enqueueTraining($this->regressionRequest());
        $this->assertSame('job-1', $job_id);
        $this->assertSame('queued', $service->jobStatus($job_id)->status);
        $this->assertSame(MlService::TRAIN_HANDLER, $queue->enqueued[0]['handler']);
        $this->assertArrayHasKey('request', $queue->enqueued[0]['payload']);

        $service->enqueueTraining($this->regressionRequest(), 'high');
        $this->assertSame('high', $queue->enqueued[1]['options']['priority']);
    }

    public function test_temporal_data_forces_a_temporal_holdout(): void
    {
        $service = new MlService(new InMemoryModelStore());
        $rows    = $this->timestampedRows(25);

        $result = $service->train(new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            rows: $rows,
            target: 'y',
            featureKeys: array('x'),
            timeKey: 'created_at',
            splitPolicy: TrainingRequest::SPLIT_RANDOM,
            testSize: 0.2,
            seed: 42
        ));

        $this->assertContains('temporal_split_forced', $result->warnings);
        $this->assertNotNull($result->evaluation);
        $this->assertSame('temporal', $result->evaluation->split()['policy']);

        $card = $result->model->modelCard();
        $this->assertNotNull($card);
        $this->assertSame('2026-01-01', $card->trainingWindow['from'] ?? null);
        $this->assertSame('2026-01-25', $card->trainingWindow['to'] ?? null);
    }

    public function test_budget_refusal_happens_before_fitting(): void
    {
        $service = new MlService(new InMemoryModelStore());

        $this->expectException(ResourceLimitException::class);

        $service->train(new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            rows: $this->regressionRows(),
            target: 'y',
            featureKeys: array('x'),
            budget: new MlBudget(maxRows: 10)
        ));
    }

    public function test_missing_model_raises_not_found(): void
    {
        $service = new MlService(new InMemoryModelStore());

        $this->expectException(ModelNotFoundException::class);

        $service->predict(new PredictionRequest('missing', array(array('x' => 1.0))));
    }

    public function test_prediction_rejects_extra_feature_keys(): void
    {
        $store   = new InMemoryModelStore();
        $service = new MlService($store);
        $result  = $service->train($this->regressionRequest());

        $this->expectException(InvalidTrainingDataException::class);

        $service->predict(new PredictionRequest(
            $result->model->id(),
            array(array('x' => 1.0, 'extra' => 2.0))
        ));
    }

    public function test_classifier_training_fits_a_probability_calibrator(): void
    {
        $service = new MlService(new InMemoryModelStore());
        $result  = $service->train($this->classificationRequest('sigmoid'));

        $calibration = $result->model->calibration();
        $this->assertNotNull($calibration);
        $this->assertSame('sigmoid', $calibration['method'] ?? null);
        $this->assertContains('calibration_fitted:sigmoid', $result->warnings);

        $evaluation = $result->evaluation;
        $this->assertNotNull($evaluation);
        $this->assertNotNull($evaluation->calibration());
        $this->assertSame('sigmoid', $evaluation->calibration()->method);
        $this->assertNotSame(array(), $evaluation->ci95());
        $this->assertSame(60, $evaluation->dataset()['rows'] ?? null);

        $card = $result->model->modelCard();
        $this->assertNotNull($card);
        $this->assertNotSame(array(), $card->calibration);

        $prediction = $service->predict(new PredictionRequest(
            $result->model->id(),
            array(array('x' => 1.5))
        ));
        $this->assertNotEmpty($prediction->probabilities);
        $this->assertCount(2, $prediction->probabilities[0]);
        $this->assertEqualsWithDelta(1.0, array_sum($prediction->probabilities[0]), 1.0e-9);
    }

    public function test_explain_returns_a_native_explanation(): void
    {
        $service = new MlService(new InMemoryModelStore());
        $result  = $service->train($this->classificationRequest('none'));

        $prediction = $service->predict(new PredictionRequest(
            $result->model->id(),
            array(array('x' => 1.5)),
            true
        ));

        $this->assertNotSame(array(), $prediction->explanations);
        $this->assertSame('logistic_coefficients', $prediction->explanations['method'] ?? null);
        $this->assertNotSame(array(), $prediction->explanations['features'] ?? array());
        $this->assertNotContains('explain_pending', $prediction->warnings);
    }

    public function test_evaluate_with_calibration_returns_a_report(): void
    {
        $service = new MlService(new InMemoryModelStore());
        $result  = $service->train($this->classificationRequest('none'));

        $report = $service->evaluate(new EvaluationRequest(
            $result->model->id(),
            $this->classificationRows(),
            'y',
            array(),
            true
        ));

        $this->assertNotNull($report->calibration());
        $this->assertSame('none', $report->calibration()->method);
        $this->assertNotSame(array(), $report->calibration()->bins);
        $this->assertNotSame(array(), $report->ci95());
    }

    public function test_training_rejects_a_copied_target(): void
    {
        $rows = array();
        for ($index = 0; $index < 30; $index++) {
            $rows[] = array('x' => (float) ($index % 2), 'y' => (float) ($index % 2));
        }

        $service = new MlService(new InMemoryModelStore());

        $this->expectException(InvalidTrainingDataException::class);

        $service->train(new TrainingRequest(
            algorithm: EstimatorFactory::LOGISTIC_REGRESSION,
            rows: $rows,
            target: 'y',
            featureKeys: array('x'),
            calibration: 'none'
        ));
    }

    public function test_promote_invalidates_the_model_cache(): void
    {
        $store   = new InMemoryModelStore();
        $cache   = new InMemoryCache();
        $service = new MlService($store, null, null, $cache);
        $result  = $service->train($this->regressionRequest());

        $service->predict(new PredictionRequest(
            $result->model->id(),
            array(array('x' => 5.0))
        ));
        $this->assertNotNull($cache->getValue('ml:model:' . $result->model->id()));

        $service->promote($result->model->id(), 'champion');

        $this->assertNull($cache->getValue('ml:model:' . $result->model->id()));
        $this->assertContains('ml:model:' . $result->model->id(), $cache->deleted);
        $this->assertContains('ml:model:champion', $cache->deleted);
    }

    public function test_model_card_redacts_pii_features(): void
    {
        $service = new MlService(new InMemoryModelStore());

        $rows = array();
        for ($index = 1; $index <= 30; $index++) {
            $rows[] = array(
                'x'             => (float) $index,
                'customer_name' => (float) ( $index % 7 ),
                'zip_code'      => (float) ( ( $index * 37 % 17 ) + 10 ),
                'y'             => 2.0 * $index + 1.0,
            );
        }

        $spec = new FeatureSpec(
            array('x', 'customer_name', 'zip_code'),
            array('x' => 'numeric', 'customer_name' => 'numeric', 'zip_code' => 'numeric'),
            array(),
            null,
            null,
            'y'
        );

        $result = $service->train(new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            rows: $rows,
            target: 'y',
            featureSpec: $spec,
            seed: 5
        ));

        $card = $result->model->modelCard();
        $this->assertNotNull($card);
        $this->assertSame(array('x'), $card->factors['features']);
        $this->assertSame(2, $card->factors['redacted_features']);
        $this->assertContains('customer_name', $card->piiFlags);
        $this->assertContains('zip_code', $card->piiFlags);
        $this->assertContains('pii_features_redacted', $card->caveats);
    }

    /** @return list<array<string,mixed>> */
    private function classificationRows(): array
    {
        $rows = array();
        for ($index = 0; $index < 60; $index++) {
            $x      = ($index - 30) / 10.0;
            $rows[] = array(
                'x' => $x,
                'y' => $x > 0.0 ? 1 : 0,
            );
        }

        return $rows;
    }

    private function classificationRequest(string $calibration): TrainingRequest
    {
        return new TrainingRequest(
            algorithm: EstimatorFactory::LOGISTIC_REGRESSION,
            name: 'churn',
            rows: $this->classificationRows(),
            target: 'y',
            featureKeys: array('x'),
            testSize: 0.25,
            seed: 42,
            calibration: $calibration
        );
    }

    /** @return list<array<string,mixed>> */
    private function regressionRows(): array
    {
        $rows = array();
        for ($index = 1; $index <= 40; ++$index) {
            $rows[] = array(
                'x' => (float) $index,
                'y' => 2.0 * $index + 3.0,
            );
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    private function timestampedRows(int $count): array
    {
        $rows = array();
        for ($index = 1; $index <= $count; ++$index) {
            $rows[] = array(
                'created_at' => sprintf('2026-01-%02d', $index),
                'x'          => (float) $index,
                'y'          => 2.0 * $index,
            );
        }

        return $rows;
    }

    private function regressionRequest(): TrainingRequest
    {
        return new TrainingRequest(
            algorithm: EstimatorFactory::LINEAR_REGRESSION,
            name: 'revenue',
            rows: $this->regressionRows(),
            target: 'y',
            featureKeys: array('x'),
            testSize: 0.2,
            seed: 42
        );
    }
}
