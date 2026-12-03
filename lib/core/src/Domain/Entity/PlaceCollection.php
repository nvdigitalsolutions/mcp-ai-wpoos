<?php

/**
 * One page of places plus the size of the whole selection.
 *
 * `total` is every matching place, not the size of the page: a catalogue that
 * counts only what it loaded cannot paginate, and a landing that says "123
 * places" while showing 24 is wrong. The store computes it over the filtered
 * selection, before the page is taken.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Entity;

final readonly class PlaceCollection implements \JsonSerializable
{
    /**
     * @param list<Place> $items   The page's places, in the requested order.
     * @param int         $total   Matching places across every page.
     * @param int         $page    1-based page number.
     * @param int         $perPage Page size the store applied.
     *
     * @throws \InvalidArgumentException When the counts or the page shape are inconsistent.
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page = 1,
        public int $perPage = 20,
    ) {
        if ($total < 0) {
            throw new \InvalidArgumentException('A total cannot be negative.');
        }

        if ($page < 1 || $perPage < 1) {
            throw new \InvalidArgumentException('Page and page size start at 1.');
        }

        if (count($items) > $perPage) {
            throw new \InvalidArgumentException('A page cannot hold more places than its page size.');
        }

        foreach ($items as $item) {
            if (!$item instanceof Place) {
                throw new \InvalidArgumentException('A place collection may only contain Place values.');
            }
        }
    }

    /**
     * The number of pages in the full selection.
     */
    public function pages(): int
    {
        return $this->total > 0 ? (int) ceil($this->total / $this->perPage) : 0;
    }

    public function isEmpty(): bool
    {
        return array() === $this->items;
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pages: int}
     */
    public function toArray(): array
    {
        return array(
            'items'   => array_map(static fn (Place $place): array => $place->toArray(), $this->items),
            'total'   => $this->total,
            'page'    => $this->page,
            'perPage' => $this->perPage,
            'pages'   => $this->pages(),
        );
    }

    /**
     * @return array{items: list<array<string, mixed>>, total: int, page: int, perPage: int, pages: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
