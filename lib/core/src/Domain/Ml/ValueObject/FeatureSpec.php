<?php

/**
 * Feature specification carried by a model artifact.
 *
 * Records the feature names and declared types so that prediction input can be
 * validated against the training shape.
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

final class FeatureSpec
{
    /** @var list<string> */
    private array $names;

    /** @var array<string,string> */
    private array $types;

    /** @var array<string,mixed> */
    private array $metadata;

    private ?string $time_key;

    private ?string $entity_key;

    private ?string $target_key;

    /** @var list<string> */
    private array $protected;

    /** @var array<string,list<string>> */
    private array $categories;

    /** @var list<string> */
    private array $nullable;

    private int $version;

    /**
     * @param list<string>               $names      Feature names in training order.
     * @param array<string,string>       $types      Feature name to `numeric` or `categorical`.
     * @param array<string,mixed>        $metadata   Free-form metadata.
     * @param list<string>               $protected  Feature names excluded from explanations.
     * @param array<string,list<string>> $categories Frozen one-hot vocabulary.
     * @param list<string>               $nullable   Feature names that may be missing.
     */
    public function __construct(
        array $names,
        array $types = array(),
        array $metadata = array(),
        ?string $time_key = null,
        ?string $entity_key = null,
        ?string $target_key = null,
        array $protected = array(),
        array $categories = array(),
        array $nullable = array(),
        int $version = 1
    ) {
        if ($names === array()) {
            throw new InvalidArgumentException('FeatureSpec requires at least one feature name.');
        }

        if (count($names) !== count(array_unique($names))) {
            throw new InvalidArgumentException('FeatureSpec feature names must be unique.');
        }

        foreach ($types as $type) {
            if (! in_array($type, array('numeric', 'categorical'), true)) {
                throw new InvalidArgumentException('FeatureSpec type must be numeric or categorical.');
            }
        }

        if ($target_key !== null && in_array($target_key, $names, true)) {
            throw new InvalidArgumentException('FeatureSpec target key must not be a feature.');
        }

        if ($version < 1) {
            throw new InvalidArgumentException('FeatureSpec version must be at least 1.');
        }

        $normalised_categories = array();
        foreach ($categories as $key => $values) {
            if (! is_array($values)) {
                continue;
            }

            $normalised_categories[(string) $key] = array_values(array_map('strval', $values));
        }

        $this->names       = array_values($names);
        $this->types       = $types;
        $this->metadata    = $metadata;
        $this->time_key    = $time_key;
        $this->entity_key  = $entity_key;
        $this->target_key  = $target_key;
        $this->protected   = array_values(array_unique(array_map('strval', $protected)));
        $this->categories  = $normalised_categories;
        $this->nullable    = array_values(array_unique(array_map('strval', $nullable)));
        $this->version     = $version;
    }

    /** @return list<string> */
    public function names(): array
    {
        return $this->names;
    }

    /** @return array<string,string> */
    public function types(): array
    {
        return $this->types;
    }

    /** @return array<string,mixed> */
    public function metadata(): array
    {
        return $this->metadata;
    }

    public function timeKey(): ?string
    {
        return $this->time_key;
    }

    public function entityKey(): ?string
    {
        return $this->entity_key;
    }

    public function targetKey(): ?string
    {
        return $this->target_key;
    }

    /** @return list<string> */
    public function protectedFeatures(): array
    {
        return $this->protected;
    }

    /** @return array<string,list<string>> */
    public function categories(): array
    {
        return $this->categories;
    }

    /** @return list<string> */
    public function nullableFeatures(): array
    {
        return $this->nullable;
    }

    public function version(): int
    {
        return $this->version;
    }

    /**
     * Whether a sample carries exactly the fitted feature keys.
     *
     * @param array<string,mixed> $sample Sample to validate.
     *
     * @return bool
     */
    public function matchesExactly(array $sample): bool
    {
        if (count($sample) !== count($this->names)) {
            return false;
        }

        foreach ($this->names as $name) {
            if (! array_key_exists($name, $sample)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Whether a sample carries every required (non-nullable) feature.
     *
     * Extra keys are tolerated here; use {@see self::matchesExactly()} when
     * the sample must match the fitted feature set exactly.
     *
     * @param array<string,float|int> $sample Sample to validate.
     *
     * @return bool
     */
    public function matches(array $sample): bool
    {
        foreach ($this->names as $name) {
            if (in_array($name, $this->nullable, true)) {
                continue;
            }

            if (! array_key_exists($name, $sample)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array{
     *     names:list<string>,
     *     types:array<string,string>,
     *     metadata:array<string,mixed>,
     *     time_key:string|null,
     *     entity_key:string|null,
     *     target_key:string|null,
     *     protected:list<string>,
     *     categories:array<string,list<string>>,
     *     nullable:list<string>,
     *     version:int
     * }
     */
    public function toArray(): array
    {
        return array(
            'names'      => $this->names,
            'types'      => $this->types,
            'metadata'   => $this->metadata,
            'time_key'   => $this->time_key,
            'entity_key' => $this->entity_key,
            'target_key' => $this->target_key,
            'protected'  => $this->protected,
            'categories' => $this->categories,
            'nullable'   => $this->nullable,
            'version'    => $this->version,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised form.
     *
     * @return self
     */
    public static function fromArray(array $data): self
    {
        $names = isset($data['names']) && is_array($data['names'])
            ? array_values(array_map('strval', $data['names']))
            : array();

        $types = array();
        if (isset($data['types']) && is_array($data['types'])) {
            foreach ($data['types'] as $name => $type) {
                $types[(string) $name] = (string) $type;
            }
        }

        $metadata = isset($data['metadata']) && is_array($data['metadata']) ? $data['metadata'] : array();

        $categories = array();
        if (isset($data['categories']) && is_array($data['categories'])) {
            foreach ($data['categories'] as $key => $values) {
                if (is_array($values)) {
                    $categories[(string) $key] = array_values(array_map('strval', $values));
                }
            }
        }

        return new self(
            $names,
            $types,
            $metadata,
            isset($data['time_key']) ? (string) $data['time_key'] : null,
            isset($data['entity_key']) ? (string) $data['entity_key'] : null,
            isset($data['target_key']) ? (string) $data['target_key'] : null,
            self::stringList($data['protected'] ?? array()),
            $categories,
            self::stringList($data['nullable'] ?? array()),
            isset($data['version']) ? (int) $data['version'] : 1
        );
    }

    /**
     * @param mixed $value Candidate list.
     *
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return array();
        }

        $result = array();
        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }
}
