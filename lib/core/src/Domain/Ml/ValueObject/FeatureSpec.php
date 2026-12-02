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

    /**
     * @param list<string>        $names    Feature names in training order.
     * @param array<string,string> $types   Feature name to `numeric` or `categorical`.
     * @param array<string,mixed> $metadata Free-form metadata.
     */
    public function __construct(array $names, array $types = array(), array $metadata = array())
    {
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

        $this->names    = array_values($names);
        $this->types    = $types;
        $this->metadata = $metadata;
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

    /**
     * @param array<string,float|int> $sample Sample to validate.
     *
     * @return bool
     */
    public function matches(array $sample): bool
    {
        foreach ($this->names as $name) {
            if (! array_key_exists($name, $sample)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{names:list<string>,types:array<string,string>,metadata:array<string,mixed>} */
    public function to_array(): array
    {
        return array(
            'names'    => $this->names,
            'types'    => $this->types,
            'metadata' => $this->metadata,
        );
    }

    /**
     * @param array<string,mixed> $data Serialised form.
     *
     * @return self
     */
    public static function from_array(array $data): self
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

        return new self($names, $types, $metadata);
    }
}
