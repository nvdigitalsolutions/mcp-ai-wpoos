<?php

/**
 * Frozen evidence record binding metrics to a model and a dataset.
 *
 * Evidence answers the question a metric alone cannot: *which* artifact, over
 * *which* rows, measured by *which* metric definition, produced this number.
 * The record is mutable until it is frozen; after `frozen_at` is set, no field
 * may change, so a promotion decision can cite it.
 *
 * @package Nvoos\Core
 * @since   3.5.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;
use LogicException;

final class EvalEvidence
{
    public const EVIDENCE_VERSION = 1;

    private string $run_id;

    private string $model_id;

    private ?string $model_content_hash;

    private ?string $dataset_hash;

    private ?string $contract_hash;

    private string $metric_version;

    private int $evidence_version;

    /** @var array<string,float|int|null> */
    private array $metrics;

    /** @var array<string,float|int|null> */
    private array $baseline;

    /** @var array<string,mixed> */
    private array $degradation;

    private int $runtime_ms;

    private string $code_version;

    private string $recorded_at;

    private ?string $frozen_at;

    /**
     * @param array<string,float|int|null> $metrics     Measured metrics.
     * @param array<string,float|int|null> $baseline    Reference metrics.
     * @param array<string,mixed>          $degradation Degradation verdict.
     */
    public function __construct(
        string $run_id,
        string $model_id,
        ?string $model_content_hash,
        ?string $dataset_hash,
        ?string $contract_hash,
        string $metric_version,
        array $metrics,
        array $baseline = array(),
        array $degradation = array(),
        int $runtime_ms = 0,
        string $code_version = '',
        string $recorded_at = '',
        ?string $frozen_at = null,
        int $evidence_version = self::EVIDENCE_VERSION
    ) {
        if (trim($run_id) === '') {
            throw new InvalidArgumentException('EvalEvidence run id must not be empty.');
        }

        if (trim($model_id) === '') {
            throw new InvalidArgumentException('EvalEvidence model id must not be empty.');
        }

        if (trim($metric_version) === '') {
            throw new InvalidArgumentException('EvalEvidence metric version must not be empty.');
        }

        if (trim($code_version) === '') {
            throw new InvalidArgumentException('EvalEvidence code version must not be empty.');
        }

        if ($evidence_version < 1) {
            throw new InvalidArgumentException('EvalEvidence version must be >= 1.');
        }

        if ($runtime_ms < 0) {
            throw new InvalidArgumentException('EvalEvidence runtime must not be negative.');
        }

        $this->run_id             = $run_id;
        $this->model_id           = $model_id;
        $this->model_content_hash = self::nullableString($model_content_hash);
        $this->dataset_hash       = self::nullableString($dataset_hash);
        $this->contract_hash      = self::nullableString($contract_hash);
        $this->metric_version     = $metric_version;
        $this->evidence_version   = $evidence_version;
        $this->metrics            = self::numericMap($metrics);
        $this->baseline           = self::numericMap($baseline);
        $this->degradation        = $degradation;
        $this->runtime_ms         = $runtime_ms;
        $this->code_version       = $code_version;
        $this->recorded_at        = $recorded_at !== '' ? $recorded_at : gmdate('c');
        $this->frozen_at          = self::nullableString($frozen_at);
    }

    public function runId(): string
    {
        return $this->run_id;
    }

    public function modelId(): string
    {
        return $this->model_id;
    }

    public function modelContentHash(): ?string
    {
        return $this->model_content_hash;
    }

    public function datasetHash(): ?string
    {
        return $this->dataset_hash;
    }

    public function contractHash(): ?string
    {
        return $this->contract_hash;
    }

    public function metricVersion(): string
    {
        return $this->metric_version;
    }

    public function evidenceVersion(): int
    {
        return $this->evidence_version;
    }

    /** @return array<string,float|int|null> */
    public function metrics(): array
    {
        return $this->metrics;
    }

    /** @return array<string,float|int|null> */
    public function baseline(): array
    {
        return $this->baseline;
    }

    /** @return array<string,mixed> */
    public function degradation(): array
    {
        return $this->degradation;
    }

    public function runtimeMs(): int
    {
        return $this->runtime_ms;
    }

    public function codeVersion(): string
    {
        return $this->code_version;
    }

    public function recordedAt(): string
    {
        return $this->recorded_at;
    }

    public function frozenAt(): ?string
    {
        return $this->frozen_at;
    }

    public function isFrozen(): bool
    {
        return $this->frozen_at !== null;
    }

    /**
     * Freeze the record.
     *
     * Freezing twice is a programming error, not a no-op: a caller that
     * re-freezes has probably rebuilt the record and lost the original
     * timestamp, which is exactly what freezing exists to prevent.
     *
     * @throws LogicException When the record is already frozen.
     */
    public function freeze(?string $at = null): self
    {
        if ($this->isFrozen()) {
            throw new LogicException('EvalEvidence is already frozen.');
        }

        return new self(
            $this->run_id,
            $this->model_id,
            $this->model_content_hash,
            $this->dataset_hash,
            $this->contract_hash,
            $this->metric_version,
            $this->metrics,
            $this->baseline,
            $this->degradation,
            $this->runtime_ms,
            $this->code_version,
            $this->recorded_at,
            $at !== null && $at !== '' ? $at : gmdate('c'),
            $this->evidence_version
        );
    }

    /**
     * Verify the evidence against an artifact.
     *
     * The record must be frozen, and every hash it carries must match the
     * artifact it claims to describe. A contract on the artifact must be
     * hashed and matched; an artifact without one must not be described by
     * evidence that claims a contract.
     *
     * @return array{valid:bool, errors:list<string>}
     */
    public function verify(ModelArtifact $artifact): array
    {
        $errors = array();

        if (! $this->isFrozen()) {
            $errors[] = 'evidence_not_frozen';
        }

        if ($this->model_id !== $artifact->id()) {
            $errors[] = sprintf(
                'model_id_mismatch:evidence=%s,artifact=%s',
                $this->model_id,
                $artifact->id()
            );
        }

        $content_hash = $artifact->contentHash();
        if ($content_hash === null || $content_hash === '') {
            $errors[] = 'artifact_not_hashed';
        } elseif ($this->model_content_hash !== $content_hash) {
            $errors[] = 'model_content_hash_mismatch';
        }

        $dataset_hash = $artifact->trainingDataHash();
        if ($dataset_hash === null || $dataset_hash === '') {
            $errors[] = 'artifact_dataset_not_hashed';
        } elseif ($this->dataset_hash !== $dataset_hash) {
            $errors[] = 'dataset_hash_mismatch';
        }

        $contract = $artifact->datasetContract();
        if ($contract === null) {
            if ($this->contract_hash !== null) {
                $errors[] = 'contract_missing_on_artifact';
            }
        } elseif ($this->contract_hash === null) {
            $errors[] = 'contract_hash_missing';
        } else {
            $contract_hash = $contract->contentHash();
            if ($contract_hash === null || $contract_hash === '') {
                $errors[] = 'contract_not_hashed';
            } elseif ($this->contract_hash !== $contract_hash) {
                $errors[] = 'contract_hash_mismatch';
            }
        }

        return array(
            'valid'  => $errors === array(),
            'errors' => $errors,
        );
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'run_id'             => $this->run_id,
            'model_id'           => $this->model_id,
            'model_content_hash' => $this->model_content_hash,
            'dataset_hash'       => $this->dataset_hash,
            'contract_hash'      => $this->contract_hash,
            'metric_version'     => $this->metric_version,
            'evidence_version'   => $this->evidence_version,
            'metrics'            => $this->metrics,
            'baseline'           => $this->baseline,
            'degradation'        => $this->degradation,
            'runtime_ms'         => $this->runtime_ms,
            'code_version'       => $this->code_version,
            'recorded_at'        => $this->recorded_at,
            'frozen_at'          => $this->frozen_at,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised evidence.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            isset($data['run_id']) ? (string) $data['run_id'] : '',
            isset($data['model_id']) ? (string) $data['model_id'] : '',
            isset($data['model_content_hash']) ? (string) $data['model_content_hash'] : null,
            isset($data['dataset_hash']) ? (string) $data['dataset_hash'] : null,
            isset($data['contract_hash']) ? (string) $data['contract_hash'] : null,
            isset($data['metric_version']) ? (string) $data['metric_version'] : '',
            isset($data['metrics']) && is_array($data['metrics']) ? $data['metrics'] : array(),
            isset($data['baseline']) && is_array($data['baseline']) ? $data['baseline'] : array(),
            isset($data['degradation']) && is_array($data['degradation']) ? $data['degradation'] : array(),
            isset($data['runtime_ms']) ? (int) $data['runtime_ms'] : 0,
            isset($data['code_version']) ? (string) $data['code_version'] : '',
            isset($data['recorded_at']) ? (string) $data['recorded_at'] : '',
            isset($data['frozen_at']) ? (string) $data['frozen_at'] : null,
            isset($data['evidence_version']) ? (int) $data['evidence_version'] : self::EVIDENCE_VERSION
        );
    }

    private static function nullableString(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param array<mixed> $values Candidate metric map.
     *
     * @return array<string,float|int|null>
     */
    private static function numericMap(array $values): array
    {
        $result = array();
        foreach ($values as $key => $value) {
            if (! is_string($key)) {
                continue;
            }

            if ($value === null || is_int($value) || is_float($value)) {
                $result[$key] = $value;
            }
        }

        return $result;
    }
}
