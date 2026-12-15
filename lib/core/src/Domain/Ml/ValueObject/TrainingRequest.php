<?php

/**
 * Training request for the shared ML service.
 *
 * Rows may be supplied directly (WordPress tools) or resolved from a
 * TrainingDataProviderInterface by identifier (Laravel callers).
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class TrainingRequest
{
    public const SPLIT_AUTO       = 'auto';
    public const SPLIT_RANDOM     = 'random';
    public const SPLIT_STRATIFIED = 'stratified';
    public const SPLIT_TEMPORAL   = 'temporal';
    public const SPLIT_GROUP      = 'group';

    public const DEGRADATION_NONE     = 'none';
    public const DEGRADATION_STANDARD = 'standard';

    /** @var list<string> */
    public const DEGRADATION_MODES = array(
        self::DEGRADATION_NONE,
        self::DEGRADATION_STANDARD,
    );

    /** @var list<string> */
    public const SPLIT_POLICIES = array(
        self::SPLIT_AUTO,
        self::SPLIT_RANDOM,
        self::SPLIT_STRATIFIED,
        self::SPLIT_TEMPORAL,
        self::SPLIT_GROUP,
    );

    /**
     * @param list<array<string,mixed>> $rows        Row maps.
     * @param list<string>              $featureKeys Explicit feature columns.
     * @param array<string,mixed>       $params      Hyperparameters.
     * @param array<string,mixed>       $metricBaseline Comparison against a supplied metric map.
     * @param string                    $degradation    Robustness suite mode (`none` or `standard`).
     */
    public function __construct(
        public readonly string $algorithm,
        public readonly string $name = '',
        public readonly array $rows = array(),
        public readonly string $target = '',
        public readonly array $featureKeys = array(),
        public readonly array $params = array(),
        public readonly ?FeatureSpec $featureSpec = null,
        public readonly string $source = '',
        public readonly string $splitPolicy = self::SPLIT_AUTO,
        public readonly ?string $timeKey = null,
        public readonly ?string $entityKey = null,
        public readonly float $testSize = 0.2,
        public readonly int $gap = 0,
        public readonly ?int $seed = null,
        public readonly bool $allowRandomSplit = false,
        public readonly string $calibration = 'auto',
        public readonly bool $async = false,
        public readonly ?string $idempotencyKey = null,
        public readonly ?MlBudget $budget = null,
        public readonly int|string|null $createdBy = null,
        public readonly ?DatasetContract $datasetContract = null,
        public readonly array $metricBaseline = array(),
        public readonly string $degradation = self::DEGRADATION_NONE
    ) {
        if (trim($this->algorithm) === '') {
            throw new InvalidArgumentException('TrainingRequest algorithm must not be empty.');
        }

        if (! in_array($this->splitPolicy, self::SPLIT_POLICIES, true)) {
            throw new InvalidArgumentException('TrainingRequest split policy is not supported.');
        }

        if ($this->testSize <= 0.0 || $this->testSize >= 1.0) {
            throw new InvalidArgumentException('TrainingRequest test size must be between 0 and 1.');
        }

        if ($this->gap < 0) {
            throw new InvalidArgumentException('TrainingRequest gap must not be negative.');
        }

        if ($this->splitPolicy === self::SPLIT_TEMPORAL && ($this->timeKey === null || $this->timeKey === '')) {
            throw new InvalidArgumentException('TrainingRequest temporal split requires a time key.');
        }

        if ($this->splitPolicy === self::SPLIT_GROUP && ($this->entityKey === null || $this->entityKey === '')) {
            throw new InvalidArgumentException('TrainingRequest group split requires an entity key.');
        }

        if ($this->metricBaseline !== array()) {
            $direction = $this->metricBaseline['direction'] ?? array();
            if (! is_array($direction)) {
                throw new InvalidArgumentException('TrainingRequest metric baseline direction must be a map.');
            }

            foreach ($direction as $metric => $value) {
                if (! in_array($value, array('higher', 'lower'), true)) {
                    throw new InvalidArgumentException(
                        'TrainingRequest metric baseline direction for ' . (string) $metric . ' must be higher or lower.'
                    );
                }
            }

            $baseline = $this->metricBaseline['baseline'] ?? array();
            if (! is_array($baseline)) {
                throw new InvalidArgumentException('TrainingRequest metric baseline must be a map.');
            }

            $tolerance = $this->metricBaseline['tolerance'] ?? array();
            if (! is_array($tolerance)) {
                throw new InvalidArgumentException('TrainingRequest metric baseline tolerance must be a map.');
            }
        }

        if (! in_array($this->degradation, self::DEGRADATION_MODES, true)) {
            throw new InvalidArgumentException('TrainingRequest degradation mode is not supported.');
        }
    }

    public function effectiveBudget(): MlBudget
    {
        return $this->budget ?? new MlBudget();
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'algorithm'           => $this->algorithm,
            'name'                => $this->name,
            'rows'                => $this->rows,
            'target'              => $this->target,
            'feature_keys'        => $this->featureKeys,
            'params'              => $this->params,
            'feature_spec'        => $this->featureSpec?->toArray(),
            'source'              => $this->source,
            'split_policy'        => $this->splitPolicy,
            'time_key'            => $this->timeKey,
            'entity_key'          => $this->entityKey,
            'test_size'           => $this->testSize,
            'gap'                 => $this->gap,
            'seed'                => $this->seed,
            'allow_random_split'  => $this->allowRandomSplit,
            'calibration'         => $this->calibration,
            'async'               => $this->async,
            'idempotency_key'     => $this->idempotencyKey,
            'budget'              => $this->budget?->toArray(),
            'created_by'          => $this->createdBy,
            'dataset_contract'    => $this->datasetContract?->toArray(),
            'metric_baseline'     => $this->metricBaseline,
            'degradation'         => $this->degradation,
        );
    }

    /** @param array<string,mixed> $data Serialised request. */
    public static function fromArray(array $data): self
    {
        $rows = array();
        if (isset($data['rows']) && is_array($data['rows'])) {
            foreach ($data['rows'] as $row) {
                if (is_array($row)) {
                    $rows[] = $row;
                }
            }
        }

        $featureKeys = array();
        if (isset($data['feature_keys']) && is_array($data['feature_keys'])) {
            foreach ($data['feature_keys'] as $key) {
                $featureKeys[] = (string) $key;
            }
        }

        $params = isset($data['params']) && is_array($data['params']) ? $data['params'] : array();

        $featureSpec = null;
        if (isset($data['feature_spec']) && is_array($data['feature_spec'])) {
            $featureSpec = FeatureSpec::fromArray($data['feature_spec']);
        }

        $budget = isset($data['budget']) && is_array($data['budget'])
            ? MlBudget::fromArray($data['budget'])
            : null;

        $created_by = null;
        if (isset($data['created_by']) && (is_int($data['created_by']) || is_string($data['created_by']))) {
            $created_by = $data['created_by'];
        }

        $dataset_contract = null;
        if (isset($data['dataset_contract']) && is_array($data['dataset_contract'])) {
            $dataset_contract = DatasetContract::fromArray($data['dataset_contract']);
        }

        $metric_baseline = isset($data['metric_baseline']) && is_array($data['metric_baseline'])
            ? $data['metric_baseline']
            : array();

        $degradation = isset($data['degradation']) && is_string($data['degradation'])
            ? (string) $data['degradation']
            : self::DEGRADATION_NONE;

        return new self(
            isset($data['algorithm']) ? (string) $data['algorithm'] : '',
            isset($data['name']) ? (string) $data['name'] : '',
            $rows,
            isset($data['target']) ? (string) $data['target'] : '',
            $featureKeys,
            $params,
            $featureSpec,
            isset($data['source']) ? (string) $data['source'] : '',
            isset($data['split_policy']) ? (string) $data['split_policy'] : self::SPLIT_AUTO,
            isset($data['time_key']) ? (string) $data['time_key'] : null,
            isset($data['entity_key']) ? (string) $data['entity_key'] : null,
            isset($data['test_size']) ? (float) $data['test_size'] : 0.2,
            isset($data['gap']) ? (int) $data['gap'] : 0,
            isset($data['seed']) ? (int) $data['seed'] : null,
            ! empty($data['allow_random_split']),
            isset($data['calibration']) ? (string) $data['calibration'] : 'auto',
            ! empty($data['async']),
            isset($data['idempotency_key']) ? (string) $data['idempotency_key'] : null,
            $budget,
            $created_by,
            $dataset_contract,
            $metric_baseline,
            $degradation
        );
    }
}
