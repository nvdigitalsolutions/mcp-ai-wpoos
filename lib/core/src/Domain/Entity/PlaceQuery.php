<?php

/**
 * A directory query — the filter contract every place list shares.
 *
 * The same shape serves the catalogue page, a category landing, a location
 * landing, search and the REST collection params, because a second query type
 * would let two of those drift. The rules mirror `OrderQuery`:
 *
 * - Each array is an OR within itself and an AND across fields. Asking for
 *   `types: [restaurant, cafe]` and `locations: [negril]` returns places that
 *   are a restaurant OR a cafe, in Negril.
 * - The page is taken **after** every filter is applied. A filter applied to a
 *   page is a page-size change, not a filter.
 * - `orderBy` is a closed vocabulary. An unknown value throws rather than
 *   silently falling back to relevance, because "sorted by rating" that is not
 *   sorted is a lie a directory cannot afford.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class PlaceQuery
{
    public const ORDER_FEATURED = 'featured';
    public const ORDER_RATING   = 'rating';
    public const ORDER_VIEWS    = 'views';
    public const ORDER_REVIEWS  = 'reviews';
    public const ORDER_LATEST   = 'latest';
    public const ORDER_NAME     = 'name';

    public const ORDERS = array(
        self::ORDER_FEATURED,
        self::ORDER_RATING,
        self::ORDER_VIEWS,
        self::ORDER_REVIEWS,
        self::ORDER_LATEST,
        self::ORDER_NAME,
    );

    public const MAX_PER_PAGE = 200;

    /**
     * @param string        $search       Free-text query over title, summary, address and terms.
     * @param list<string>  $types        Category slugs (OR within).
     * @param list<string>  $locations    Location slugs (OR within).
     * @param list<string>  $tags         Tag slugs (OR within).
     * @param bool          $featuredOnly Only editorially featured places.
     * @param float|null    $minRating    Minimum star rating, 0 … 5.
     * @param int           $page         1-based page number.
     * @param int           $perPage      Page size, 1 … 200.
     * @param string        $orderBy      One of `self::ORDERS`.
     *
     * @throws \InvalidArgumentException When a bound or the order vocabulary is violated.
     */
    public function __construct(
        public string $search = '',
        public array $types = array(),
        public array $locations = array(),
        public array $tags = array(),
        public bool $featuredOnly = false,
        public ?float $minRating = null,
        public int $page = 1,
        public int $perPage = 20,
        public string $orderBy = self::ORDER_FEATURED,
    ) {
        if ($page < 1) {
            throw new \InvalidArgumentException('A page number starts at 1.');
        }

        if ($perPage < 1 || $perPage > self::MAX_PER_PAGE) {
            throw new \InvalidArgumentException('A page size must be between 1 and ' . self::MAX_PER_PAGE . '.');
        }

        if (null !== $minRating && ($minRating < 0.0 || $minRating > 5.0)) {
            throw new \InvalidArgumentException('A minimum rating must be between 0 and 5.');
        }

        if (!in_array($orderBy, self::ORDERS, true)) {
            throw new \InvalidArgumentException('Unknown place ordering: ' . $orderBy . '.');
        }

        self::assertStringList($types, 'types');
        self::assertStringList($locations, 'locations');
        self::assertStringList($tags, 'tags');
    }

    /**
     * The 0-based offset the store applies after filtering.
     */
    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }

    /**
     * Whether any filter is set (a plain "everything" query).
     */
    public function isUnfiltered(): bool
    {
        return '' === trim($this->search)
            && array() === $this->types
            && array() === $this->locations
            && array() === $this->tags
            && !$this->featuredOnly
            && null === $this->minRating;
    }

    /**
     * @param array<array-key, mixed> $values
     */
    private static function assertStringList(array $values, string $field): void
    {
        foreach ($values as $value) {
            if (!is_string($value) || '' === trim($value)) {
                throw new \InvalidArgumentException('Every entry in ' . $field . ' must be a non-empty string.');
            }
        }
    }
}
