<?php

/**
 * A place catalogue's facet counts.
 *
 * The four axes are the directory's browse surface: categories ("what to do"),
 * locations ("where to go"), tags and free-text types. Counts are computed by
 * the store over the WHOLE filtered selection — a facet that counted only the
 * current page would make page two's filter rail disagree with page one's.
 *
 * The lists are ordered by the store (count descending, then label). The
 * application never re-sorts them, so two hosts render the same rail.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;

final readonly class PlaceFacets implements \JsonSerializable
{
    /**
     * @param list<PlaceFacetBucket> $categories Category facet buckets.
     * @param list<PlaceFacetBucket> $locations  Location facet buckets.
     * @param list<PlaceFacetBucket> $tags       Tag facet buckets.
     * @param list<PlaceFacetBucket> $types      Free-text type buckets.
     *
     * @throws \InvalidArgumentException When a list contains a non-bucket value.
     */
    public function __construct(
        public array $categories = array(),
        public array $locations = array(),
        public array $tags = array(),
        public array $types = array(),
    ) {
        self::assertBuckets($categories, 'categories');
        self::assertBuckets($locations, 'locations');
        self::assertBuckets($tags, 'tags');
        self::assertBuckets($types, 'types');
    }

    public function isEmpty(): bool
    {
        return array() === $this->categories
            && array() === $this->locations
            && array() === $this->tags
            && array() === $this->types;
    }

    /**
     * The bucket for a value, or null when the facet does not carry it.
     *
     * @param list<PlaceFacetBucket> $buckets Buckets to search.
     */
    public static function bucket(array $buckets, string $value): ?PlaceFacetBucket
    {
        foreach ($buckets as $bucket) {
            if ($bucket->value === $value) {
                return $bucket;
            }
        }

        return null;
    }

    /**
     * @return array{categories: list<array<string, mixed>>, locations: list<array<string, mixed>>, tags: list<array<string, mixed>>, types: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return array(
            'categories' => array_map(static fn (PlaceFacetBucket $bucket): array => $bucket->toArray(), $this->categories),
            'locations'  => array_map(static fn (PlaceFacetBucket $bucket): array => $bucket->toArray(), $this->locations),
            'tags'       => array_map(static fn (PlaceFacetBucket $bucket): array => $bucket->toArray(), $this->tags),
            'types'      => array_map(static fn (PlaceFacetBucket $bucket): array => $bucket->toArray(), $this->types),
        );
    }

    /**
     * @return array{categories: list<array<string, mixed>>, locations: list<array<string, mixed>>, tags: list<array<string, mixed>>, types: list<array<string, mixed>>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<array-key, mixed> $buckets
     */
    private static function assertBuckets(array $buckets, string $field): void
    {
        foreach ($buckets as $bucket) {
            if (!$bucket instanceof PlaceFacetBucket) {
                throw new \InvalidArgumentException('Every entry in ' . $field . ' must be a PlaceFacetBucket.');
            }
        }
    }
}
