<?php

/**
 * Shared machine-learning orchestrator.
 *
 * This service is the single place that combines the framework-agnostic engine
 * with a model store, optional training-data source, metric sink, cache, and
 * queue. It imports no WordPress or Laravel symbol: adapters map typed
 * exceptions to their host error envelope.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Application\Ml;

use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\CacheStoreInterface;
use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Domain\Contract\ClustererInterface;
use Nvoos\Core\Domain\Contract\EstimatorInterface;
use Nvoos\Core\Domain\Contract\MetricSinkInterface;
use Nvoos\Core\Domain\Contract\ModelAliasResolverInterface;
use Nvoos\Core\Domain\Contract\ModelStoreInterface;
use Nvoos\Core\Domain\Contract\QueueClientInterface;
use Nvoos\Core\Domain\Contract\RegressorInterface;
use Nvoos\Core\Domain\Contract\TrainingDataProviderInterface;
use Nvoos\Core\Domain\Entity\JobStatus;
use Nvoos\Core\Domain\Ml\Exception\InvalidTrainingDataException;
use Nvoos\Core\Domain\Ml\Exception\ModelNotFoundException;
use Nvoos\Core\Domain\Ml\Service\BaselinePolicy;
use Nvoos\Core\Domain\Ml\Service\BatchPredictor;
use Nvoos\Core\Domain\Ml\Service\CanonicalJson;
use Nvoos\Core\Domain\Ml\Service\ClassificationMetrics;
use Nvoos\Core\Domain\Ml\Service\ClusteringMetrics;
use Nvoos\Core\Domain\Ml\Service\DegradationSuite;
use Nvoos\Core\Domain\Ml\Service\IsotonicCalibrator;
use Nvoos\Core\Domain\Ml\Service\LeakageDetector;
use Nvoos\Core\Domain\Ml\Service\MetricDirection;
use Nvoos\Core\Domain\Ml\Service\PlattCalibrator;
use Nvoos\Core\Domain\Ml\Service\RegressionMetrics;
use Nvoos\Core\Domain\Ml\Service\ResourceGuard;
use Nvoos\Core\Domain\Ml\Service\SplitPolicy;
use Nvoos\Core\Domain\Ml\ValueObject\CalibrationReport;
use Nvoos\Core\Domain\Ml\ValueObject\DatasetContract;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationReport;
use Nvoos\Core\Domain\Ml\ValueObject\EvaluationRequest;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;
use Nvoos\Core\Domain\Ml\ValueObject\ModelCard;
use Nvoos\Core\Domain\Ml\ValueObject\PredictionRequest;
use Nvoos\Core\Domain\Ml\ValueObject\PredictionResult;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingRequest;
use Nvoos\Core\Domain\Ml\ValueObject\TrainingResult;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;
use Nvoos\Core\Infrastructure\Ml\Explain\Explainer;
use RuntimeException;
use Throwable;

final class MlService
{
    public const CODE_VERSION  = '3.1.0';
    public const TRAIN_HANDLER = 'nvoos.ml.train';

    public function __construct(
        private readonly ModelStoreInterface $store,
        private readonly ?TrainingDataProviderInterface $data = null,
        private readonly ?MetricSinkInterface $metrics = null,
        private readonly ?CacheStoreInterface $cache = null,
        private readonly ?QueueClientInterface $queue = null
    ) {
    }

    public function train(TrainingRequest $request): TrainingResult
    {
        $started_at = (int) hrtime(true);

        if (! EstimatorFactory::isSupported($request->algorithm)) {
            throw new InvalidArgumentException('Unsupported ML algorithm: ' . $request->algorithm);
        }

        $rows = $this->resolveRows($request);
        if ($rows === array()) {
            throw new InvalidTrainingDataException('No training rows were supplied.');
        }

        $dataset_contract = $request->datasetContract;
        if ($dataset_contract !== null) {
            $verdict = $dataset_contract->validate($rows);
            if (! $verdict['valid']) {
                throw new InvalidTrainingDataException(
                    'Dataset contract violation: ' . implode('; ', $verdict['errors'])
                );
            }

            if ($dataset_contract->contentHash() === null) {
                $dataset_contract = $dataset_contract->withContentHash($dataset_contract->hash($rows));
            }
        }

        $target   = $request->target !== ''
            ? $request->target
            : ($request->featureSpec?->targetKey() ?? '');
        $features = $this->resolveFeatures($request, $rows, $target);

        if ($features === array()) {
            throw new InvalidTrainingDataException('At least one numeric feature is required.');
        }

        $feature_spec  = $this->buildFeatureSpec($request, $features, $target);
        $leakage       = (new LeakageDetector())->inspect($feature_spec, $rows);
        if (! $leakage->isClean()) {
            throw new InvalidTrainingDataException('Data leakage detected: ' . implode(', ', $leakage->errors));
        }

        $probe         = EstimatorFactory::create($request->algorithm, $request->params);
        $is_classifier = $probe instanceof ClassifierInterface;
        $is_clusterer  = $probe instanceof ClustererInterface;

        if (! $is_clusterer && $target === '') {
            throw new InvalidTrainingDataException('A target column is required for supervised training.');
        }

        $extracted = $this->extractRows($rows, $features, $target, ! $is_clusterer);
        if (count($extracted['samples']) < 2) {
            throw new InvalidTrainingDataException('At least two complete rows are required.');
        }

        $budget = $request->effectiveBudget();
        (new ResourceGuard())->assertTraining($extracted['samples'], count($features), $request->params, $budget);

        /** @var list<string> $warnings */
        $warnings = array();
        foreach ($leakage->warnings as $warning) {
            $warnings[] = $warning;
        }
        $seed     = $request->seed ?? (isset($request->params['seed']) ? (int) $request->params['seed'] : null);
        if ($seed === null && ($this->isRandomised($request->algorithm) || count($extracted['samples']) >= 20)) {
            $seed       = random_int(1, 2147483647);
            $warnings[] = 'seed_generated';
        }

        $params = $request->params;
        if ($seed !== null) {
            $params['seed'] = $seed;
        }

        $estimator  = EstimatorFactory::create($request->algorithm, $params);
        $decision   = array();
        $metrics    = array();
        $confusion  = array();
        $baseline   = array();
        $evaluation = null;
        $calibration_model  = null;
        $calibration_report = null;
        $train_rows         = array();
        $test_rows          = array();
        $fit_ms             = 0;
        $evaluate_ms        = 0;
        $calibration_requested = $is_classifier
            && ! in_array(strtolower($request->calibration), array('', 'none', 'off'), true);

        if (! $is_clusterer) {
            $decision = SplitPolicy::decide($request, $extracted['rows'], $extracted['labels'], $is_classifier, $seed);
            foreach ($decision['warnings'] as $warning) {
                $warnings[] = $warning;
            }

            if (count($extracted['samples']) >= 20) {
                try {
                    list($train_rows, $test_rows) = SplitPolicy::split($extracted['rows'], $decision);
                    $train = $this->extractRows($train_rows, $features, $target, true);
                    $test  = $this->extractRows($test_rows, $features, $target, true);

                    $fit_started = (int) hrtime(true);
                    $estimator->fit($train['samples'], $train['labels']);
                    $fit_ms = max(0, intdiv((int) hrtime(true) - $fit_started, 1000000));

                    $evaluate_started = (int) hrtime(true);
                    $holdout = $this->metrics($estimator, $test['samples'], $test['labels']);
                    $evaluate_ms = max(0, intdiv((int) hrtime(true) - $evaluate_started, 1000000));

                    $metrics   = $holdout['metrics'];
                    $confusion = $holdout['confusion'];
                    $baseline  = $holdout['baseline'];
                    foreach ($holdout['warnings'] as $warning) {
                        $warnings[] = $warning;
                    }
                    $warnings[] = 'holdout_evaluation';

                    $calibration = $this->calibrate(
                        $estimator,
                        $test['samples'],
                        $test['labels'],
                        $request->calibration
                    );
                    $calibration_model  = $calibration['model'];
                    $calibration_report = $calibration['report'];
                    foreach ($calibration['warnings'] as $warning) {
                        $warnings[] = $warning;
                    }
                } catch (Throwable $exception) {
                    $warnings[] = 'holdout_failed';
                }
            }
        }

        $final_fit_started = (int) hrtime(true);
        $estimator->fit($extracted['samples'], $extracted['labels']);
        $fit_ms = max(0, intdiv((int) hrtime(true) - $final_fit_started, 1000000));

        if ($metrics === array()) {
            $all_metrics = $this->metrics($estimator, $extracted['samples'], $extracted['labels']);
            $metrics     = $all_metrics['metrics'];
            $confusion   = $all_metrics['confusion'];
            $baseline    = $all_metrics['baseline'];
            foreach ($all_metrics['warnings'] as $warning) {
                $warnings[] = $warning;
            }

            if (! $is_clusterer) {
                $warnings[] = 'training_metrics_only';
            }
        }

        if ($is_clusterer && $estimator instanceof ClustererInterface) {
            $assignments = $estimator->predict($extracted['samples']);
            $silhouette  = ClusteringMetrics::silhouette($extracted['samples'], $assignments);
            if ($silhouette !== null) {
                $metrics['silhouette'] = $silhouette;
            }

            $decision = array(
                'policy'     => 'none',
                'target'     => '',
                'time_key'   => $feature_spec->timeKey(),
                'entity_key' => $feature_spec->entityKey(),
                'test_size'  => 0.0,
                'gap'        => 0,
                'seed'       => $seed,
                'overridden' => false,
                'warnings'   => array(),
            );
        }

        $warnings = array_values(array_unique($warnings));
        if (
            $calibration_requested
            && $calibration_report === null
            && ! in_array('calibration_failed', $warnings, true)
        ) {
            $warnings[] = 'calibration_requires_holdout';
        }

        // The baseline model must not inherit the candidate's hyperparameters
        // (`n_estimators`, `max_depth`, …), which mean nothing to a logistic
        // or linear regression. Only the seed carries over.
        $baseline_params = $seed !== null ? array('seed' => $seed) : array();

        $model_baseline = array();
        if ($train_rows !== array() && $test_rows !== array()) {
            $model_baseline = (new BaselinePolicy())->run(
                $metrics,
                function (string $algorithm) use ($train_rows, $test_rows, $features, $target, $baseline_params): array {
                    $train = $this->extractRows($train_rows, $features, $target, true);
                    $test  = $this->extractRows($test_rows, $features, $target, true);

                    $estimator = EstimatorFactory::create($algorithm, $baseline_params);
                    $estimator->fit($train['samples'], $train['labels']);

                    $result = $this->metrics($estimator, $test['samples'], $test['labels']);

                    return $result['metrics'];
                },
                $is_classifier
            );
        }

        $degradation = array();
        if (
            TrainingRequest::DEGRADATION_STANDARD === $request->degradation
            && ! $is_clusterer
            && $train_rows !== array()
            && $test_rows !== array()
        ) {
            $degradation = (new DegradationSuite())->run(
                function (array $condition_train, array $condition_test) use ($request, $features, $target, $params): array {
                    $train = $this->extractRows($condition_train, $features, $target, true);
                    $test  = $this->extractRows($condition_test, $features, $target, true);

                    $estimator = EstimatorFactory::create($request->algorithm, $params);
                    $estimator->fit($train['samples'], $train['labels']);

                    $result = $this->metrics($estimator, $test['samples'], $test['labels']);

                    return $result['metrics'];
                },
                $train_rows,
                $test_rows,
                $features,
                $target,
                $is_classifier,
                $seed
            );
        }

        $runtime_ms = max(0, intdiv((int) hrtime(true) - $started_at, 1000000));
        $timings    = array(
            'fit_ms'      => $fit_ms,
            'evaluate_ms' => $evaluate_ms,
            'total_ms'    => $runtime_ms,
        );

        $model_card = $this->buildModelCard(
            $request,
            $feature_spec,
            $target,
            $metrics,
            $baseline,
            $decision,
            $warnings,
            count($extracted['samples']),
            $extracted['rows'],
            $calibration_report,
            $dataset_contract,
            $model_baseline,
            $degradation,
            $runtime_ms,
            $timings
        );

        $payload    = EstimatorFactory::export($estimator);
        $size_bytes = strlen(CanonicalJson::encode($payload));

        $artifact = new ModelArtifact(
            'pending-' . bin2hex(random_bytes(8)),
            $request->algorithm,
            1,
            $params,
            $seed,
            $feature_spec,
            $metrics,
            $payload,
            gmdate('c'),
            ModelArtifact::SCHEMA_VERSION,
            null,
            null,
            self::CODE_VERSION,
            null,
            $model_card,
            $size_bytes,
            $request->createdBy,
            $calibration_model,
            $dataset_contract
        );

        $artifact = $artifact->withIntegrity(
            CanonicalJson::hash($payload),
            CanonicalJson::hash($extracted['rows']),
            $size_bytes,
            $model_card
        );

        $saved = $this->store->save($artifact);
        $this->record('ml.train.completed', 1.0, array(
            'algorithm' => $request->algorithm,
            'rows'      => count($extracted['samples']),
            'features'  => count($features),
            'model_id'  => $saved->id(),
        ));

        $evaluation = new EvaluationReport(
            $request->algorithm,
            $decision,
            $metrics,
            $confusion,
            $baseline,
            $warnings,
            $this->confidenceIntervals($metrics, count($extracted['labels']), $is_classifier),
            $this->datasetSummary($extracted, $target, $is_classifier),
            $calibration_report,
            $runtime_ms,
            $this->metricComparison($metrics, $request->metricBaseline),
            $degradation,
            $model_baseline,
            $timings
        );

        return new TrainingResult($saved, $metrics, $warnings, $evaluation);
    }

    public function predict(PredictionRequest $request): PredictionResult
    {
        $artifact = $this->resolveModel($request->modelId);
        $spec     = $artifact->featureSpec();
        $samples  = $this->predictionSamples($request->rows, $spec);

        (new ResourceGuard())->assertPrediction(count($samples), count($spec->names()), $request->effectiveBudget());

        $estimator = EstimatorFactory::import($artifact->algorithm(), $artifact->payload());
        $batch     = (new BatchPredictor())->predict($estimator, $samples);

        if ($batch['error'] !== null) {
            throw $batch['error'];
        }

        $warnings     = array();
        $probabilities = $batch['probabilities'];
        $calibration  = $artifact->calibration();
        if ($probabilities !== array() && $calibration !== null) {
            $probabilities = $this->applyCalibration($probabilities, $calibration, $warnings);
        }

        $explanations = array();
        if ($request->explain) {
            $report = (new Explainer())->explain($estimator, $spec);
            $explanations = $report->toArray();
            foreach ($report->warnings as $warning) {
                $warnings[] = $warning;
            }
        }

        $this->record('ml.predict', 1.0, array(
            'model_id'  => $artifact->id(),
            'rows'      => count($samples),
            'algorithm' => $artifact->algorithm(),
        ));

        return new PredictionResult(
            $artifact,
            $batch['predictions'],
            $probabilities,
            $explanations,
            array_values(array_unique($warnings))
        );
    }

    public function evaluate(EvaluationRequest $request): EvaluationReport
    {
        $artifact  = $this->resolveModel($request->modelId);
        $spec      = $artifact->featureSpec();
        $extracted = $this->extractRows($request->rows, $spec->names(), $request->target, true);

        (new ResourceGuard())->assertPrediction(
            count($extracted['samples']),
            count($spec->names()),
            $request->effectiveBudget()
        );

        $estimator = EstimatorFactory::import($artifact->algorithm(), $artifact->payload());
        $result    = $this->metrics($estimator, $extracted['samples'], $extracted['labels']);

        $warnings           = $result['warnings'];
        $calibration_report = null;
        $is_classifier      = $estimator instanceof ClassifierInterface;

        if ($request->calibration && $is_classifier) {
            try {
                $raw     = $estimator->predictProba($extracted['samples']);
                $maps    = $raw;
                $method  = 'none';
                $stored  = $artifact->calibration();
                if ($stored !== null) {
                    $maps   = $this->applyCalibration($raw, $stored, $warnings);
                    $method = isset($stored['method']) ? (string) $stored['method'] : 'none';
                }

                list($positive, $positive_key, $keys) = $this->positiveProbabilities($maps);
                if (count($keys) === 2 && $positive_key !== '') {
                    $calibration_report = CalibrationReport::fromBinary(
                        $positive,
                        $this->binaryLabels($extracted['labels'], $positive_key),
                        $method
                    );
                } else {
                    $warnings[] = 'calibration_requires_binary';
                }
            } catch (Throwable $exception) {
                $warnings[] = 'calibration_report_failed';
            }
        }

        $decision = array(
            'policy'     => 'evaluation',
            'target'     => $request->target,
            'time_key'   => $spec->timeKey(),
            'entity_key' => $spec->entityKey(),
            'test_size'  => 0.0,
            'gap'        => 0,
            'seed'       => $artifact->seed(),
            'overridden' => false,
            'warnings'   => array(),
        );

        $this->record('ml.evaluate.completed', 1.0, array(
            'model_id' => $artifact->id(),
            'rows'     => count($extracted['samples']),
        ));

        return new EvaluationReport(
            $artifact->algorithm(),
            $decision,
            $result['metrics'],
            $result['confusion'],
            $result['baseline'],
            array_values(array_unique($warnings)),
            $this->confidenceIntervals($result['metrics'], count($extracted['labels']), $is_classifier),
            $this->datasetSummary($extracted, $request->target, $is_classifier),
            $calibration_report
        );
    }

    /**
     * @return list<ModelArtifact>
     */
    public function listModels(string $algorithm = '', int $limit = 50): array
    {
        return $this->store->list($algorithm, max(1, min(200, $limit)));
    }

    public function promote(string $id, string $alias): ModelArtifact
    {
        $artifact = $this->store->promote($id, $alias);

        $this->forgetModel($id);
        $this->forgetModel($artifact->id());
        $this->forgetModel($alias);

        return $artifact;
    }

    public function enqueueTraining(TrainingRequest $request, string $priority = 'normal'): string
    {
        if ($this->queue === null) {
            throw new RuntimeException('An ML queue client is not configured.');
        }

        $priority = in_array($priority, array('low', 'normal', 'high'), true) ? $priority : 'normal';
        $options  = array('priority' => $priority);
        if ($request->idempotencyKey !== null && $request->idempotencyKey !== '') {
            $options['unique'] = $request->idempotencyKey;
        }

        return $this->queue->enqueue(self::TRAIN_HANDLER, array('request' => $request->toArray()), $options);
    }

    public function jobStatus(string $jobId): JobStatus
    {
        if ($this->queue === null) {
            throw new RuntimeException('An ML queue client is not configured.');
        }

        return $this->queue->getStatus($jobId);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function resolveRows(TrainingRequest $request): array
    {
        if ($request->rows !== array()) {
            return array_values($request->rows);
        }

        if ($this->data === null) {
            throw new InvalidTrainingDataException(
                'No training rows were supplied and no training-data provider is configured.'
            );
        }

        return array_values($this->data->getRows($request->effectiveBudget()->maxRows));
    }

    /**
     * @param list<array<string,mixed>> $rows
     *
     * @return list<string>
     */
    private function resolveFeatures(TrainingRequest $request, array $rows, string $target): array
    {
        if ($request->featureSpec !== null) {
            if (
                $request->featureKeys !== array()
                && array_values($request->featureKeys) !== $request->featureSpec->names()
            ) {
                throw new InvalidTrainingDataException(
                    'TrainingRequest feature keys do not match the supplied feature spec.'
                );
            }

            return $request->featureSpec->names();
        }

        if ($request->featureKeys !== array()) {
            return array_values($request->featureKeys);
        }

        $first = $rows[0] ?? null;
        if (! is_array($first)) {
            throw new InvalidTrainingDataException('Training rows must be associative arrays.');
        }

        $features = array();
        foreach (array_keys($first) as $key) {
            $key = (string) $key;
            if ($key === $target || $key === $request->timeKey || $key === $request->entityKey) {
                continue;
            }

            if (isset($first[$key]) && is_numeric($first[$key])) {
                $features[] = $key;
            }
        }

        return $features;
    }

    /**
     * @param list<string> $features
     */
    private function buildFeatureSpec(TrainingRequest $request, array $features, string $target): FeatureSpec
    {
        if ($request->featureSpec !== null) {
            $spec_target = $request->featureSpec->targetKey();
            if ($target !== '' && $spec_target !== null && $spec_target !== $target) {
                throw new InvalidTrainingDataException(
                    'TrainingRequest target does not match the supplied feature spec.'
                );
            }

            return $request->featureSpec;
        }

        return new FeatureSpec(
            $features,
            array_fill_keys($features, 'numeric'),
            array(),
            $request->timeKey,
            $request->entityKey,
            $target !== '' ? $target : null
        );
    }

    /**
     * @param list<array<string,mixed>> $rows
     * @param list<string>              $features
     *
     * @return array{
     *     samples:list<array<string,float>>,
     *     labels:list<int|float|string>,
     *     rows:list<array<string,mixed>>,
     *     skipped:int
     * }
     */
    private function extractRows(array $rows, array $features, string $target, bool $require_target): array
    {
        $samples  = array();
        $labels   = array();
        $complete = array();
        $skipped  = 0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                ++$skipped;
                continue;
            }

            if ($require_target && (! array_key_exists($target, $row) || $row[$target] === null)) {
                ++$skipped;
                continue;
            }

            $sample = array();
            $valid  = true;
            foreach ($features as $feature) {
                if (! array_key_exists($feature, $row) || ! is_numeric($row[$feature])) {
                    $valid = false;
                    break;
                }

                $sample[$feature] = (float) $row[$feature];
            }

            if (! $valid) {
                ++$skipped;
                continue;
            }

            $samples[]  = $sample;
            $complete[] = $row;

            if ($require_target) {
                $label    = $row[$target];
                $labels[] = is_int($label) || is_float($label) || is_string($label)
                    ? $label
                    : (string) $label;
            }
        }

        if ($samples === array()) {
            throw new InvalidTrainingDataException('No rows contained every feature and the target.');
        }

        return array(
            'samples' => $samples,
            'labels'  => $labels,
            'rows'    => $complete,
            'skipped' => $skipped,
        );
    }

    /**
     * @param list<array<string,mixed>> $rows
     *
     * @return list<array<string,float>>
     */
    private function predictionSamples(array $rows, FeatureSpec $spec): array
    {
        $samples = array();
        foreach ($rows as $row) {
            if (! is_array($row) || ! $spec->matchesExactly($row)) {
                throw new InvalidTrainingDataException(
                    'Prediction rows must contain exactly the fitted feature keys.'
                );
            }

            $sample = array();
            foreach ($spec->names() as $name) {
                if (! is_numeric($row[$name])) {
                    throw new InvalidTrainingDataException('Prediction feature ' . $name . ' must be numeric.');
                }

                $sample[$name] = (float) $row[$name];
            }

            $samples[] = $sample;
        }

        if ($samples === array()) {
            throw new InvalidTrainingDataException('No prediction rows were supplied.');
        }

        return $samples;
    }

    /**
     * @param list<array<string,float>> $samples
     * @param list<int|float|string>    $labels
     *
     * @return array{
     *     metrics:array<string,float|int|null>,
     *     confusion:array<string,int>,
     *     baseline:array<string,float|int|null>,
     *     warnings:list<string>
     * }
     */
    private function metrics(EstimatorInterface $estimator, array $samples, array $labels): array
    {
        $metrics   = array();
        $confusion = array();
        $baseline  = array();
        $warnings  = array();

        if ($estimator instanceof ClassifierInterface) {
            $predictions         = $estimator->predict($samples);
            $metrics['accuracy'] = ClassificationMetrics::accuracy($labels, $predictions);

            $classes = array_values(array_unique($labels));
            if (count($classes) === 2) {
                $positive = $classes[1];

                $metrics['precision'] = ClassificationMetrics::precision($labels, $predictions, $positive);
                $metrics['recall']    = ClassificationMetrics::recall($labels, $predictions, $positive);
                $metrics['f1']        = ClassificationMetrics::f1($labels, $predictions, $positive);

                $confusion = ClassificationMetrics::confusionMatrix($labels, $predictions, $positive);
                foreach ($confusion as $key => $value) {
                    $metrics[$key] = $value;
                }

                $probabilities = $estimator->predictProba($samples);
                $scores        = array();
                foreach ($probabilities as $row) {
                    $scores[] = $row[(string) $positive] ?? 0.0;
                }
                $metrics['roc_auc'] = ClassificationMetrics::rocAuc($labels, $scores, $positive);
            }

            $counts = array();
            foreach ($labels as $label) {
                $key          = (string) $label;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
            $baseline['accuracy'] = max($counts) / count($labels);

            if (min($counts) / count($labels) < 0.2) {
                $warnings[] = 'class_imbalance';
            }
        } elseif ($estimator instanceof RegressorInterface) {
            $numeric_labels = array();
            foreach ($labels as $label) {
                if (! is_int($label) && ! is_float($label)) {
                    throw new InvalidTrainingDataException('Regression labels must be numeric.');
                }
                $numeric_labels[] = $label;
            }

            $predictions     = $estimator->predict($samples);
            $metrics['r2']   = RegressionMetrics::r2($numeric_labels, $predictions);
            $metrics['rmse'] = RegressionMetrics::rmse($numeric_labels, $predictions);
            $metrics['mae']  = RegressionMetrics::mae($numeric_labels, $predictions);

            $mean           = array_sum($numeric_labels) / count($numeric_labels);
            $flat           = array_fill(0, count($numeric_labels), $mean);
            $baseline['r2'] = RegressionMetrics::r2($numeric_labels, $flat);
        } elseif ($estimator instanceof ClustererInterface) {
            $metrics['inertia'] = $estimator->getInertia();
            $assignments        = $estimator->predict($samples);
            $silhouette         = ClusteringMetrics::silhouette($samples, $assignments);
            if ($silhouette !== null) {
                $metrics['silhouette'] = $silhouette;
            }
        }

        if (count($labels) > 0 && count($labels) < 200) {
            $warnings[] = 'small_sample';
        }

        return array(
            'metrics'   => $metrics,
            'confusion' => $confusion,
            'baseline'  => $baseline,
            'warnings'  => array_values(array_unique($warnings)),
        );
    }

    private function isRandomised(string $algorithm): bool
    {
        return in_array(
            $algorithm,
            array(
                EstimatorFactory::RANDOM_FOREST,
                EstimatorFactory::DECISION_TREE,
                EstimatorFactory::SUPPORT_VECTOR_MACHINE,
                EstimatorFactory::K_MEANS,
            ),
            true
        );
    }

    /**
     * @param array<string,float|int|null> $metrics
     * @param array<string,float|int|null> $baseline
     * @param array<string,mixed>          $decision
     * @param list<string>                 $warnings
     * @param list<array<string,mixed>>    $rows
     * @param array<string,mixed>          $model_baseline Baseline policy result.
     * @param array<string,mixed>          $degradation    Degradation suite result.
     * @param array<string,mixed>          $timings        Fit/evaluate timings.
     */
    private function buildModelCard(
        TrainingRequest $request,
        FeatureSpec $feature_spec,
        string $target,
        array $metrics,
        array $baseline,
        array $decision,
        array $warnings,
        int $row_count,
        array $rows,
        ?CalibrationReport $calibration = null,
        ?DatasetContract $dataset_contract = null,
        array $model_baseline = array(),
        array $degradation = array(),
        int $runtime_ms = 0,
        array $timings = array()
    ): ModelCard {
        $window   = array();
        $time_key = $feature_spec->timeKey();

        if ($time_key !== null && $time_key !== '') {
            $values = array();
            foreach ($rows as $row) {
                if (isset($row[$time_key])) {
                    $values[] = (string) $row[$time_key];
                }
            }

            if ($values !== array()) {
                sort($values, SORT_STRING);
                $window = array(
                    'from' => $values[0],
                    'to'   => $values[count($values) - 1],
                );
            }
        }

        // Redact identity-bearing feature names from the card. Protected
        // features are declared by the caller; the heuristic catches common
        // PII columns that were not explicitly declared.
        $pii_flags = $feature_spec->protectedFeatures();
        foreach ($feature_spec->names() as $name) {
            if (preg_match('/(^|_)(email|phone|mobile|first_name|last_name|full_name|name|address|street|city|postcode|zip|ssn|dob|birth|passport|iban|card)(_|$)/i', $name)) {
                $pii_flags[] = $name;
            }
        }

        $pii_flags        = array_values(array_unique($pii_flags));
        $visible_features = array_values(array_diff($feature_spec->names(), $pii_flags));
        $caveats          = $warnings;
        if ($pii_flags !== array()) {
            $caveats[] = 'pii_features_redacted';
        }

        return new ModelCard(
            $request->name !== ''
                ? 'Predict ' . $request->name
                : 'Predict ' . ($target !== '' ? $target : 'model output'),
            'Use only for the intended business decision; review the evaluation report and caveats before promotion.',
            array(
                'algorithm'          => $request->algorithm,
                'features'           => $visible_features,
                'redacted_features'  => count($pii_flags),
            ),
            $window,
            $row_count,
            count($feature_spec->names()),
            $target,
            $metrics,
            $baseline,
            $calibration?->toArray() ?? array(),
            array(
                'split'            => $decision,
                'dataset_contract' => $dataset_contract?->toArray(),
                'model_baseline'   => $model_baseline,
                'degradation'      => $degradation,
                'runtime_ms'       => $runtime_ms,
                'timings'          => $timings,
            ),
            $caveats,
            $pii_flags,
            array(),
            '',
            '',
            gmdate('c')
        );
    }

    /**
     * Compare the measured metrics with a configured baseline.
     *
     * A delta is expressed as an **adverse** change: positive means the model
     * got worse for that metric. Direction defaults to "lower is better" for
     * error-shaped metric names and "higher is better" otherwise; a caller can
     * override any metric explicitly.
     *
     * Tolerance is opt-in per metric. Without a tolerance the metric still
     * contributes a delta and can be the worst mover, but it cannot mark the
     * run as breached — the code does not invent a threshold on the caller's
     * behalf.
     *
     * @param array<string,float|int|null> $metrics Measured metrics.
     * @param array<string,mixed>          $config  Degradation configuration.
     *
     * @return array<string,mixed>
     */
    private function metricComparison(array $metrics, array $config): array
    {
        if ($config === array()) {
            return array();
        }

        $baseline  = isset($config['baseline']) && is_array($config['baseline']) ? $config['baseline'] : array();
        $tolerance = isset($config['tolerance']) && is_array($config['tolerance']) ? $config['tolerance'] : array();
        $direction = isset($config['direction']) && is_array($config['direction']) ? $config['direction'] : array();

        $deltas     = array();
        $worst      = null;
        $worst_size = 0.0;
        $breached   = array();

        foreach ($baseline as $metric => $reference) {
            $metric = (string) $metric;
            if (! is_int($reference) && ! is_float($reference)) {
                continue;
            }

            if (! array_key_exists($metric, $metrics)) {
                continue;
            }

            $current = $metrics[$metric];
            if (! is_int($current) && ! is_float($current)) {
                continue;
            }

            $delta = isset($direction[$metric])
                ? ((string) $direction[$metric] === MetricDirection::LOWER_IS_BETTER
                    ? (float) $current - (float) $reference
                    : (float) $reference - (float) $current)
                : MetricDirection::adverseDelta($metric, (float) $reference, (float) $current);

            $deltas[$metric] = round($delta, 12);

            if ($delta > $worst_size) {
                $worst_size = $delta;
                $worst      = $metric;
            }

            if (array_key_exists($metric, $tolerance) && is_numeric($tolerance[$metric])) {
                if ($delta > (float) $tolerance[$metric]) {
                    $breached[] = $metric;
                }
            }
        }

        return array(
            'baseline'    => $baseline,
            'tolerance'   => $tolerance,
            'direction'   => $direction,
            'deltas'      => $deltas,
            'worst'       => $worst,
            'worst_delta' => round($worst_size, 12),
            'breached'    => $breached,
        );
    }

    /**
     * Fit a probability calibrator on holdout scores.
     *
     * @param list<array<string,float>> $samples Holdout samples.
     * @param list<int|float|string>    $labels  Holdout labels.
     *
     * @return array{
     *     model:array<string,mixed>|null,
     *     report:CalibrationReport|null,
     *     warnings:list<string>
     * }
     */
    private function calibrate(EstimatorInterface $estimator, array $samples, array $labels, string $method): array
    {
        $method = strtolower(trim($method));
        if (in_array($method, array('', 'none', 'off'), true)) {
            return array('model' => null, 'report' => null, 'warnings' => array());
        }

        if ($method === 'auto') {
            $method = 'sigmoid';
        }

        if (! in_array($method, array('sigmoid', 'isotonic'), true)) {
            return array(
                'model'    => null,
                'report'   => null,
                'warnings' => array('calibration_method_invalid:' . $method),
            );
        }

        if (! $estimator instanceof ClassifierInterface) {
            return array(
                'model'    => null,
                'report'   => null,
                'warnings' => array('calibration_requires_classifier'),
            );
        }

        try {
            list($positive, $positive_key, $keys) = $this->positiveProbabilities($estimator->predictProba($samples));
            if (count($keys) !== 2 || $positive_key === '') {
                return array(
                    'model'    => null,
                    'report'   => null,
                    'warnings' => array('calibration_requires_binary'),
                );
            }

            $binary = $this->binaryLabels($labels, $positive_key);
            $fitter = $method === 'isotonic' ? new IsotonicCalibrator() : new PlattCalibrator();
            $fitter->fit($positive, $binary);

            return array(
                'model'    => $fitter->toArray(),
                'report'   => CalibrationReport::fromBinary($fitter->transform($positive), $binary, $method),
                'warnings' => array('calibration_fitted:' . $method),
            );
        } catch (Throwable $exception) {
            return array('model' => null, 'report' => null, 'warnings' => array('calibration_failed'));
        }
    }

    /**
     * Split a probability map into positive-class values and key order.
     *
     * @param list<array<string,float>> $probabilities Class probability maps.
     *
     * @return array{0:list<float>,1:string,2:list<string>}
     */
    private function positiveProbabilities(array $probabilities): array
    {
        if ($probabilities === array()) {
            return array(array(), '', array());
        }

        $keys         = array_map('strval', array_keys($probabilities[0]));
        $positive_key = count($keys) >= 2 ? $keys[count($keys) - 1] : '';
        $positive     = array();

        foreach ($probabilities as $row) {
            if ($positive_key !== '' && isset($row[$positive_key])) {
                $positive[] = (float) $row[$positive_key];
                continue;
            }

            $values     = array_values($row);
            $positive[] = (float) ($values[0] ?? 0.0);
        }

        return array($positive, $positive_key, $keys);
    }

    /**
     * @param list<int|float|string> $labels       Observed labels.
     * @param string                 $positive_key Positive class key.
     *
     * @return list<int>
     */
    private function binaryLabels(array $labels, string $positive_key): array
    {
        $binary = array();
        foreach ($labels as $label) {
            $binary[] = (string) $label === $positive_key ? 1 : 0;
        }

        return $binary;
    }

    /**
     * Apply a stored calibrator to binary probability maps.
     *
     * @param list<array<string,float>> $probabilities Class probability maps.
     * @param array<string,mixed>       $model         Serialised calibrator.
     * @param list<string>              $warnings      Warning sink.
     *
     * @return list<array<string,float>>
     */
    private function applyCalibration(array $probabilities, array $model, array &$warnings): array
    {
        $method = isset($model['method']) ? (string) $model['method'] : '';

        try {
            if ($method === 'sigmoid') {
                $calibrator = PlattCalibrator::fromArray($model);
            } elseif ($method === 'isotonic') {
                $calibrator = IsotonicCalibrator::fromArray($model);
            } else {
                $warnings[] = 'calibration_unknown_method';

                return $probabilities;
            }
        } catch (Throwable $exception) {
            $warnings[] = 'calibration_invalid';

            return $probabilities;
        }

        list($positive, $positive_key, $keys) = $this->positiveProbabilities($probabilities);
        if (count($keys) !== 2 || $positive_key === '') {
            $warnings[] = 'calibration_requires_binary';

            return $probabilities;
        }

        $calibrated = $calibrator->transform($positive);
        $negative   = $keys[0];
        $result     = array();
        foreach ($probabilities as $index => $row) {
            $probability = $calibrated[$index];
            $result[]    = array(
                $negative     => 1.0 - $probability,
                $positive_key => $probability,
            );
        }

        return $result;
    }

    /**
     * @param array{
     *     samples:list<array<string,float>>,
     *     labels:list<int|float|string>,
     *     rows:list<array<string,mixed>>,
     *     skipped:int
     * } $extracted Extracted rows.
     *
     * @return array<string,mixed>
     */
    private function datasetSummary(array $extracted, string $target, bool $classifier): array
    {
        $samples = $extracted['samples'];
        $summary = array(
            'rows'         => count($samples),
            'features'     => $samples === array() ? 0 : count($samples[0]),
            'dropped_rows' => $extracted['skipped'],
            'target'       => $target,
        );

        if ($classifier && $extracted['labels'] !== array()) {
            $counts = array();
            foreach ($extracted['labels'] as $label) {
                $key          = (string) $label;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }

            $total                    = max(1, array_sum($counts));
            $summary['class_balance'] = $counts;
            $summary['minority_ratio'] = min($counts) / $total;
        }

        return $summary;
    }

    /**
     * Wald 95% intervals for proportion metrics.
     *
     * @param array<string,float|int|null> $metrics      Metric results.
     * @param int                          $sample_count Scored rows.
     *
     * @return array<string,array{lower:float,upper:float}>
     */
    private function confidenceIntervals(array $metrics, int $sample_count, bool $classifier): array
    {
        if (! $classifier || $sample_count < 2) {
            return array();
        }

        $intervals = array();
        foreach (array('accuracy', 'precision', 'recall', 'f1', 'roc_auc') as $name) {
            $value = $metrics[$name] ?? null;
            if (! is_numeric($value)) {
                continue;
            }

            $proportion = max(0.0, min(1.0, (float) $value));
            $error      = sqrt($proportion * (1.0 - $proportion) / $sample_count);
            $intervals[$name] = array(
                'lower' => max(0.0, $proportion - 1.96 * $error),
                'upper' => min(1.0, $proportion + 1.96 * $error),
            );
        }

        return $intervals;
    }

    private function forgetModel(string $id): void
    {
        $this->cache?->deleteValue('ml:model:' . $id);
    }

    private function resolveModel(string $model_id): ModelArtifact
    {
        $resolved = $model_id;
        if ($this->store instanceof ModelAliasResolverInterface) {
            $alias = $this->store->resolveAlias($model_id);
            if (is_string($alias) && $alias !== '') {
                $resolved = $alias;
            }
        }

        $cache_key = 'ml:model:' . $resolved;
        if ($this->cache !== null) {
            $cached = $this->cache->getValue($cache_key);
            if ($cached instanceof ModelArtifact) {
                return $cached;
            }
        }

        $artifact = $this->store->load($resolved);
        if (! $artifact instanceof ModelArtifact) {
            throw new ModelNotFoundException($model_id);
        }

        if ($this->cache !== null) {
            $this->cache->setValue($cache_key, $artifact, 3600);
        }

        return $artifact;
    }

    /**
     * @param array<string,mixed> $context Metric context.
     */
    private function record(string $metric_id, float $value, array $context = array()): void
    {
        $this->metrics?->record($metric_id, $value, $context);
    }
}
