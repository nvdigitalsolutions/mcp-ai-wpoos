<?php

/**
 * A semantic ruler — a measured direction for an abstract concept.
 *
 * An embedding space has no axes labelled "urgent" or "risk". A ruler supplies
 * one: a vector built from paired positive and negative anchors, plus the
 * quantile bounds that turn a dot product into a calibrated 0–1 score.
 *
 * The object is deliberately explicit about its provenance. A score is only
 * comparable with another score when the embedding model and version match, so
 * both are carried here and checked by the scorer. The anchor hash names the
 * inputs that produced the direction, which is what lets an operator answer
 * "where did this ruler come from?" without re-running the builder.
 *
 * The vector is a **direction**, not a unit vector. The builder returns the
 * mean of normalised per-block directions, so its norm is below 1 when the
 * blocks disagree. That is a feature: disagreement shows up as a smaller raw
 * score, which the quantile calibration then places against the anchor spread.
 *
 * @package Nvoos\Core
 * @since   3.8.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Ml\ValueObject;

use InvalidArgumentException;

final class ConceptRuler
{
    public const SCHEMA_VERSION = 1;

    /** @var list<int> */
    public const SUPPORTED_SCHEMA_VERSIONS = array(1);

    private string $id;

    private string $concept;

    /** @var list<float> */
    private array $vector;

    private string $embedding_model;

    private string $embedding_version;

    private float $q05;

    private float $q95;

    private string $anchor_hash;

    private string $created_at;

    private int $version;

    private int $schema_version;

    /**
     * @param list<float|int> $vector Anchor-derived direction.
     */
    public function __construct(
        string $id,
        string $concept,
        array $vector,
        string $embedding_model,
        string $embedding_version,
        float $q05,
        float $q95,
        string $anchor_hash,
        string $created_at,
        int $version = 1,
        int $schema_version = self::SCHEMA_VERSION
    ) {
        $id                = trim($id);
        $concept           = trim($concept);
        $embedding_model   = trim($embedding_model);
        $embedding_version = trim($embedding_version);
        $anchor_hash       = trim($anchor_hash);
        $created_at        = trim($created_at);

        if ('' === $id) {
            throw new InvalidArgumentException('ConceptRuler id must not be empty.');
        }

        if ('' === $concept) {
            throw new InvalidArgumentException('ConceptRuler concept must not be empty.');
        }

        if ('' === $embedding_model) {
            throw new InvalidArgumentException('ConceptRuler embedding model must not be empty.');
        }

        if ('' === $embedding_version) {
            throw new InvalidArgumentException('ConceptRuler embedding version must not be empty.');
        }

        if ('' === $anchor_hash) {
            throw new InvalidArgumentException('ConceptRuler anchor hash must not be empty.');
        }

        if ('' === $created_at) {
            throw new InvalidArgumentException('ConceptRuler created_at must not be empty.');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('ConceptRuler version must be >= 1.');
        }

        if (! in_array($schema_version, self::SUPPORTED_SCHEMA_VERSIONS, true)) {
            throw new InvalidArgumentException('ConceptRuler schema version is not supported.');
        }

        if (array() === $vector) {
            throw new InvalidArgumentException('ConceptRuler vector must not be empty.');
        }

        $normalised = array();

        foreach (array_values($vector) as $index => $value) {
            if (! is_int($value) && ! is_float($value)) {
                throw new InvalidArgumentException(
                    sprintf('ConceptRuler vector value at %d is not numeric.', $index)
                );
            }

            $value = (float) $value;

            if (! is_finite($value)) {
                throw new InvalidArgumentException(
                    sprintf('ConceptRuler vector value at %d is not finite.', $index)
                );
            }

            $normalised[] = $value;
        }

        if (! is_finite($q05) || ! is_finite($q95)) {
            throw new InvalidArgumentException('ConceptRuler quantile bounds must be finite.');
        }

        if ($q05 > $q95) {
            throw new InvalidArgumentException('ConceptRuler q05 must be <= q95.');
        }

        $this->id                = $id;
        $this->concept           = $concept;
        $this->vector            = $normalised;
        $this->embedding_model   = $embedding_model;
        $this->embedding_version = $embedding_version;
        $this->q05               = $q05;
        $this->q95               = $q95;
        $this->anchor_hash       = $anchor_hash;
        $this->created_at        = $created_at;
        $this->version           = $version;
        $this->schema_version    = $schema_version;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function concept(): string
    {
        return $this->concept;
    }

    /** @return list<float> */
    public function vector(): array
    {
        return $this->vector;
    }

    public function dimensions(): int
    {
        return count($this->vector);
    }

    public function embeddingModel(): string
    {
        return $this->embedding_model;
    }

    public function embeddingVersion(): string
    {
        return $this->embedding_version;
    }

    public function q05(): float
    {
        return $this->q05;
    }

    public function q95(): float
    {
        return $this->q95;
    }

    public function anchorHash(): string
    {
        return $this->anchor_hash;
    }

    public function createdAt(): string
    {
        return $this->created_at;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function schemaVersion(): int
    {
        return $this->schema_version;
    }

    public function sameEmbedding(string $model, string $version): bool
    {
        return $this->embedding_model === trim($model) && $this->embedding_version === trim($version);
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return array(
            'id'                => $this->id,
            'concept'           => $this->concept,
            'vector'            => $this->vector,
            'embedding_model'   => $this->embedding_model,
            'embedding_version' => $this->embedding_version,
            'q05'               => $this->q05,
            'q95'               => $this->q95,
            'anchor_hash'       => $this->anchor_hash,
            'created_at'        => $this->created_at,
            'version'           => $this->version,
            'schema_version'    => $this->schema_version,
        );
    }

    /**
     * Hydrate a stored ruler.
     *
     * Missing required fields are refused rather than defaulted: a stored ruler
     * with no model or hash cannot be audited, and quietly inventing one would
     * make the score look more trustworthy than the record allows.
     *
     * @param array<string,mixed> $data Serialised form.
     */
    public static function fromArray(array $data): self
    {
        $vector = array();

        if (isset($data['vector']) && is_array($data['vector'])) {
            foreach ($data['vector'] as $value) {
                if (is_int($value) || is_float($value)) {
                    $vector[] = $value;
                }
            }

            if (count($vector) !== count($data['vector'])) {
                throw new InvalidArgumentException('ConceptRuler vector contains non-numeric values.');
            }
        }

        return new self(
            isset($data['id']) ? (string) $data['id'] : '',
            isset($data['concept']) ? (string) $data['concept'] : '',
            $vector,
            isset($data['embedding_model']) ? (string) $data['embedding_model'] : '',
            isset($data['embedding_version']) ? (string) $data['embedding_version'] : '',
            isset($data['q05']) && is_numeric($data['q05']) ? (float) $data['q05'] : NAN,
            isset($data['q95']) && is_numeric($data['q95']) ? (float) $data['q95'] : NAN,
            isset($data['anchor_hash']) ? (string) $data['anchor_hash'] : '',
            isset($data['created_at']) ? (string) $data['created_at'] : '',
            isset($data['version']) ? (int) $data['version'] : 1,
            isset($data['schema_version']) ? (int) $data['schema_version'] : self::SCHEMA_VERSION
        );
    }
}
