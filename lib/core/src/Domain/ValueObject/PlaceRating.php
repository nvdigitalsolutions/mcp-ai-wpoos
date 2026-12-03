<?php

/**
 * A place's own star rating and review count.
 *
 * The pair travels together because either alone is misleading: `4.8` from two
 * reviews is not a better place than `4.5` from four hundred, and a rating with
 * no count cannot satisfy structured data (`aggregateRating` requires
 * `reviewCount` or `ratingCount`).
 *
 * The rating is never blended with a partner's. Tripadvisor's terms forbid
 * aggregating its ratings with anyone else's, and a directory that averages
 * them produces a number no source can defend — so this value object holds the
 * SITE's rating only, and partner links stay links.
 *
 * A 0–100 legacy score is not a star rating; the adapter converts it before
 * constructing this object. Rounding here would hide a source that reports
 * out-of-range data.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceRating implements \JsonSerializable
{
    /**
     * @param float $value        Stars, 0 … 5.
     * @param int   $reviewsCount Number of reviews behind the value.
     *
     * @throws \InvalidArgumentException When the value or count is out of range.
     */
    public function __construct(
        public float $value,
        public int $reviewsCount = 0,
    ) {
        if (!is_finite($value) || $value < 0.0 || $value > 5.0) {
            throw new \InvalidArgumentException('A place rating must be between 0 and 5.');
        }

        if ($reviewsCount < 0) {
            throw new \InvalidArgumentException('A review count cannot be negative.');
        }
    }

    /**
     * Whether the rating is backed by at least one review.
     */
    public function hasReviews(): bool
    {
        return $this->reviewsCount > 0;
    }

    /**
     * Whether structured data may emit an `aggregateRating` for it.
     */
    public function isEligibleForAggregateRating(): bool
    {
        return $this->hasReviews() && $this->value > 0.0;
    }

    /**
     * @return array{value: float, reviewsCount: int}
     */
    public function toArray(): array
    {
        return array(
            'value'        => $this->value,
            'reviewsCount' => $this->reviewsCount,
        );
    }

    /**
     * @return array{value: float, reviewsCount: int}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
