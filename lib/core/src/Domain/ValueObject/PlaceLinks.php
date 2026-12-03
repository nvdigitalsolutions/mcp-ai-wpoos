<?php

/**
 * A place's outbound partner links, grouped by what they are for.
 *
 * The grouping is data, not presentation. Tripadvisor's terms forbid placing
 * its content beside a non-Tripadvisor booking function, so the three lists
 * exist separately and a renderer cannot accidentally concatenate them into one
 * call-to-action row without reaching for `all()` — which the documentation
 * marks as wrong for Tripadvisor reviews.
 *
 * The constructor validates that each list only contains links of its own kind.
 * A `booking` link in `reviews` is not a cosmetic mistake: it is the exact
 * arrangement the partner terms prohibit.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceLinks implements \JsonSerializable
{
    /**
     * @var list<PlaceLink>
     */
    public array $reviews;

    /**
     * @var list<PlaceLink>
     */
    public array $booking;

    /**
     * @var list<PlaceLink>
     */
    public array $ordering;

    /**
     * @param list<PlaceLink> $reviews  Editorial attribution links.
     * @param list<PlaceLink> $booking  Bookable-stay links.
     * @param list<PlaceLink> $ordering Food-ordering links.
     *
     * @throws \InvalidArgumentException When a list contains a link of another kind.
     */
    public function __construct(
        array $reviews = array(),
        array $booking = array(),
        array $ordering = array(),
    ) {
        self::assertKind($reviews, PlaceLinkKind::Reviews, 'reviews');
        self::assertKind($booking, PlaceLinkKind::Booking, 'booking');
        self::assertKind($ordering, PlaceLinkKind::Ordering, 'ordering');

        $this->reviews  = array_values($reviews);
        $this->booking  = array_values($booking);
        $this->ordering = array_values($ordering);
    }

    /**
     * Every link, for a machine-readable index.
     *
     * Do NOT use this to render one CTA row: Tripadvisor reviews must stay away
     * from the commercial links.
     *
     * @return list<PlaceLink>
     */
    public function all(): array
    {
        return array_merge($this->reviews, $this->booking, $this->ordering);
    }

    public function isEmpty(): bool
    {
        return 0 === $this->count();
    }

    public function count(): int
    {
        return count($this->reviews) + count($this->booking) + count($this->ordering);
    }

    /**
     * Whether any link earns a commission.
     */
    public function hasCommercial(): bool
    {
        return array() !== $this->booking || array() !== $this->ordering;
    }

    /**
     * Whether Tripadvisor attribution must be displayed alongside its links.
     */
    public function needsTripadvisorAttribution(): bool
    {
        foreach ($this->reviews as $link) {
            if (null !== $link->attribution && '' !== $link->attribution) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{reviews: list<array<string, mixed>>, booking: list<array<string, mixed>>, ordering: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return array(
            'reviews'  => array_map(static fn (PlaceLink $link): array => $link->toArray(), $this->reviews),
            'booking'  => array_map(static fn (PlaceLink $link): array => $link->toArray(), $this->booking),
            'ordering' => array_map(static fn (PlaceLink $link): array => $link->toArray(), $this->ordering),
        );
    }

    /**
     * @return array{reviews: list<array<string, mixed>>, booking: list<array<string, mixed>>, ordering: list<array<string, mixed>>}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param array<array-key, mixed> $links
     */
    private static function assertKind(array $links, PlaceLinkKind $kind, string $list): void
    {
        foreach ($links as $link) {
            if (!$link instanceof PlaceLink) {
                throw new \InvalidArgumentException('The ' . $list . ' list may only contain PlaceLink values.');
            }

            if ($link->kind !== $kind) {
                throw new \InvalidArgumentException(
                    'The ' . $list . ' list cannot hold a ' . $link->kind->value . ' link.'
                );
            }
        }
    }
}
