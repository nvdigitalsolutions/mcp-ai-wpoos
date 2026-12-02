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
    public const SCHEMA_VERSION = 1;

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

    /**
     * @param array<string,mixed>          $params        Hyperparameters.
     * @param array<string,float|int|null> $metrics       Evaluation metrics.
     * @param array<string,mixed>          $payload       Estimator state.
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
        int $schema_version = self::SCHEMA_VERSION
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

        $this->id             = $id;
        $this->algorithm      = $algorithm;
        $this->version        = $version;
        $this->params         = $params;
        $this->seed           = $seed;
        $this->feature_spec   = $feature_spec;
        $this->metrics        = $metrics;
        $this->payload        = $payload;
        $this->created_at     = $created_at;
        $this->schema_version = $schema_version;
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

    public function feature_spec(): FeatureSpec
    {
        return $this->feature_spec;
    }

    /** @return array<string,float|int|null> */
    public function metrics(): array
    {
        return $this->metrics;
    }

    public function schema_version(): int
    {
        return $this->schema_version;
    }

    /** @return array<string,mixed> */
    public function payload(): array
    {
        return $this->payload;
    }

    public function created_at(): string
    {
        return $this->created_at;
    }

    public function with_id(string $id): self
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
            $this->schema_version
        );
    }

    /** @return array<string,mixed> */
    public function to_array(): array
    {
        return array(
            'id'             => $this->id,
            'algorithm'      => $this->algorithm,
            'version'        => $this->version,
            'params'         => $this->params,
            'seed'           => $this->seed,
            'feature_spec'   => $this->feature_spec->to_array(),
            'metrics'        => $this->metrics,
            'schema_version' => $this->schema_version,
            'payload'        => $this->payload,
            'created_at'     => $this->created_at,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised form.
     *
     * @return self
     */
    public static function from_array(array $data): self
    {
        $feature_spec = isset($data['feature_spec']) && is_array($data['feature_spec'])
            ? FeatureSpec::from_array($data['feature_spec'])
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
            isset($data['schema_version']) ? (int) $data['schema_version'] : self::SCHEMA_VERSION
        );
    }
}
