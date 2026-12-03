<?php

/**
 * One facet value and how many places carry it.
 *
 * A bucket is always derived from the records themselves — never from a
 * taxonomy's own count, which drifts the moment a post is unpublished and still
 * counts drafts on some hosts. The label travels with the value because a
 * renderer must not be able to print a slug (`negril`) where a name (`Negril`)
 * belongs.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceFacetBucket implements \JsonSerializable
{
    /**
     * @param string $value Filter value (a term slug).
     * @param string $label Display label (a term name).
     * @param int    $count Number of places carrying the value.
     *
     * @throws \InvalidArgumentException When the value/label is blank or the count is negative.
     */
    public function __construct(
        public string $value,
        public string $label,
        public int $count,
    ) {
        if ('' === trim($value)) {
            throw new \InvalidArgumentException('A facet value cannot be blank.');
        }

        if ('' === trim($label)) {
            throw new \InvalidArgumentException('A facet label cannot be blank.');
        }

        if ($count < 0) {
            throw new \InvalidArgumentException('A facet count cannot be negative.');
        }
    }

    /**
     * @return array{value: string, label: string, count: int}
     */
    public function toArray(): array
    {
        return array(
            'value' => $this->value,
            'label' => $this->label,
            'count' => $this->count,
        );
    }

    /**
     * @return array{value: string, label: string, count: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
