<?php

/**
 * Versioned model artifact.
 *
 * The payload is the estimator's serialisable state; everything else is
 * provenance needed to reproduce, compare, and promote the model.
 *
 * @package Nvoos\Core
 * @since   3.0.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class ModelArtifact
{
    public const SCHEMA_VERSION = 3;

    /** @var list<int> */
    public const SUPPORTED_SCHEMA_VERSIONS = array(1, 2, 3);

    private string $id;

    private string $algorithm;

    private int $version;

    /** @var array<string,mixed> */
    private array $params;

    private ?int $seed;

    private FeatureSpec $feature_spec;

    /** @var array<string,float|int|null> */
    private array $metrics;

    private int $schema_version;

    /** @var array<string,mixed> */
    private array $payload;

    private string $created_at;

    private ?string $content_hash;

    private ?string $training_data_hash;

    private ?string $code_version;

    private ?int $parent_version;

    private ?ModelCard $model_card;

    /** @var array<string,mixed>|null */
    private ?array $calibration;

    private ?int $size_bytes;

    private int|string|null $created_by;

    private ?DatasetContract $dataset_contract;

    private ?EvalEvidence $evaluation_evidence;

    /**
     * @param array<string,mixed>          $params        Hyperparameters.
     * @param array<string,float|int|null> $metrics       Evaluation metrics.
     * @param array<string,mixed>          $payload       Estimator state.
     * @param array<string,mixed>|null     $calibration   Serialised probability calibrator.
     */
    public function __construct(
        string $id,
        string $algorithm,
        int $version,
        array $params,
        ?int $seed,
        FeatureSpec $feature_spec,
        array $metrics,
        array $payload,
        string $created_at,
        int $schema_version = self::SCHEMA_VERSION,
        ?string $content_hash = null,
        ?string $training_data_hash = null,
        ?string $code_version = null,
        ?int $parent_version = null,
        ?ModelCard $model_card = null,
        ?int $size_bytes = null,
        int|string|null $created_by = null,
        ?array $calibration = null,
        ?DatasetContract $dataset_contract = null,
        ?EvalEvidence $evaluation_evidence = null
    ) {
        if ($id === '') {
            throw new InvalidArgumentException('ModelArtifact id must not be empty.');
        }

        if ($algorithm === '') {
            throw new InvalidArgumentException('ModelArtifact algorithm must not be empty.');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('ModelArtifact version must be >= 1.');
        }

        if (! in_array($schema_version, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw new InvalidArgumentException('ModelArtifact schema version is not supported.');
        }

        $this->id                 = $id;
        $this->algorithm          = $algorithm;
        $this->version            = $version;
        $this->params             = $params;
        $this->seed               = $seed;
        $this->feature_spec       = $feature_spec;
        $this->metrics            = $metrics;
        $this->payload            = $payload;
        $this->created_at         = $created_at;
        $this->schema_version     = $schema_version;
        $this->content_hash       = $content_hash;
        $this->training_data_hash = $training_data_hash;
        $this->code_version       = $code_version;
        $this->parent_version     = $parent_version;
        $this->model_card         = $model_card;
        $this->size_bytes         = $size_bytes;
        $this->created_by         = $created_by;
        $this->calibration        = $calibration;
        $this->dataset_contract   = $dataset_contract;
        $this->evaluation_evidence = $evaluation_evidence;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function algorithm(): string
    {
        return $this->algorithm;
    }

    public function version(): int
    {
        return $this->version;
    }

    /** @return array<string,mixed> */
    public function params(): array
    {
        return $this->params;
    }

    public function seed(): ?int
    {
        return $this->seed;
    }

    public function featureSpec(): FeatureSpec
    {
        return $this->feature_spec;
    }

    /** @return array<string,float|int|null> */
    public function metrics(): array
    {
        return $this->metrics;
    }

    public function schemaVersion(): int
    {
        return $this->schema_version;
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->payload;
    }

    public function createdAt(): string
    {
        return $this->created_at;
    }

    public function contentHash(): ?string
    {
        return $this->content_hash;
    }

    public function trainingDataHash(): ?string
    {
        return $this->training_data_hash;
    }

    public function codeVersion(): ?string
    {
        return $this->code_version;
    }

    public function parentVersion(): ?int
    {
        return $this->parent_version;
    }

    public function modelCard(): ?ModelCard
    {
        return $this->model_card;
    }

    public function sizeBytes(): ?int
    {
        return $this->size_bytes;
    }

    public function createdBy(): int|string|null
    {
        return $this->created_by;
    }

    /** @return array<string,mixed>|null */
    public function calibration(): ?array
    {
        return $this->calibration;
    }

    public function datasetContract(): ?DatasetContract
    {
        return $this->dataset_contract;
    }

    public function evaluationEvidence(): ?EvalEvidence
    {
        return $this->evaluation_evidence;
    }

    public function withId(string $id): self
    {
        return new self(
            $id,
            $this->algorithm,
            $this->version,
            $this->params,
            $this->seed,
            $this->feature_spec,
            $this->metrics,
            $this->payload,
            $this->created_at,
            $this->schema_version,
            $this->content_hash,
            $this->training_data_hash,
            $this->code_version,
            $this->parent_version,
            $this->model_card,
            $this->size_bytes,
            $this->created_by,
            $this->calibration,
            $this->dataset_contract,
            $this->evaluation_evidence
        );
    }

    public function withIntegrity(
        string $content_hash,
        string $training_data_hash,
        int $size_bytes,
        ?ModelCard $model_card = null
    ): self {
        return new self(
            $this->id,
            $this->algorithm,
            $this->version,
            $this->params,
            $this->seed,
            $this->feature_spec,
            $this->metrics,
            $this->payload,
            $this->created_at,
            $this->schema_version,
            $content_hash,
            $training_data_hash,
            $this->code_version,
            $this->parent_version,
            $model_card ?? $this->model_card,
            $size_bytes,
            $this->created_by,
            $this->calibration,
            $this->dataset_contract,
            $this->evaluation_evidence
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'id'                 => $this->id,
            'algorithm'          => $this->algorithm,
            'version'            => $this->version,
            'params'             => $this->params,
            'seed'               => $this->seed,
            'feature_spec'       => $this->feature_spec->toArray(),
            'metrics'            => $this->metrics,
            'schema_version'     => $this->schema_version,
            'payload'            => $this->payload,
            'created_at'         => $this->created_at,
            'content_hash'       => $this->content_hash,
            'training_data_hash' => $this->training_data_hash,
            'code_version'       => $this->code_version,
            'parent_version'     => $this->parent_version,
            'model_card'         => $this->model_card?->toArray(),
            'size_bytes'         => $this->size_bytes,
            'created_by'         => $this->created_by,
            'calibration'        => $this->calibration,
            'dataset_contract'   => $this->dataset_contract?->toArray(),
            'evaluation_evidence' => $this->evaluation_evidence?->toArray(),
        );
    }

    /**
     * @param array<string,mixed> $data Serialised form.
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $feature_spec = isset($data['feature_spec']) && is_array($data['feature_spec'])
            ? FeatureSpec::fromArray($data['feature_spec'])
            : new FeatureSpec(array('value'));

        $params = isset($data['params']) && is_array($data['params']) ? $data['params'] : array();
        $metrics = array();
        if (isset($data['metrics']) && is_array($data['metrics'])) {
            foreach ($data['metrics'] as $name => $value) {
                if ($value === null || is_float($value) || is_int($value)) {
                    $metrics[(string) $name] = $value;
                }
            }
        }

        $payload = isset($data['payload']) && is_array($data['payload']) ? $data['payload'] : array();

        $model_card = null;
        if (isset($data['model_card']) && is_array($data['model_card'])) {
            $model_card = ModelCard::fromArray($data['model_card']);
        }

        $created_by = null;
        if (isset($data['created_by']) && (is_int($data['created_by']) || is_string($data['created_by']))) {
            $created_by = $data['created_by'];
        }

        $dataset_contract = null;
        if (isset($data['dataset_contract']) && is_array($data['dataset_contract'])) {
            $dataset_contract = DatasetContract::fromArray($data['dataset_contract']);
        }

        $evaluation_evidence = null;
        if (isset($data['evaluation_evidence']) && is_array($data['evaluation_evidence'])) {
            $evaluation_evidence = EvalEvidence::fromArray($data['evaluation_evidence']);
        }

        return new self(
            isset($data['id']) ? (string) $data['id'] : '',
            isset($data['algorithm']) ? (string) $data['algorithm'] : '',
            isset($data['version']) ? (int) $data['version'] : 1,
            $params,
            isset($data['seed']) ? (int) $data['seed'] : null,
            $feature_spec,
            $metrics,
            $payload,
            isset($data['created_at']) ? (string) $data['created_at'] : gmdate('c'),
            isset($data['schema_version']) ? (int) $data['schema_version'] : self::SCHEMA_VERSION,
            isset($data['content_hash']) ? (string) $data['content_hash'] : null,
            isset($data['training_data_hash']) ? (string) $data['training_data_hash'] : null,
            isset($data['code_version']) ? (string) $data['code_version'] : null,
            isset($data['parent_version']) ? (int) $data['parent_version'] : null,
            $model_card,
            isset($data['size_bytes']) ? (int) $data['size_bytes'] : null,
            $created_by,
            isset($data['calibration']) && is_array($data['calibration']) ? $data['calibration'] : null,
            $dataset_contract,
            $evaluation_evidence
        );
    }
}
