<?php

/**
 * Tests for the PlaceRating value object.
 *
 * Structured data may only emit an `aggregateRating` when a rating is backed by
 * a review count; the value object answers that question instead of leaving it
 * to each renderer.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\PlaceRating;
use PHPUnit\Framework\TestCase;

final class PlaceRatingTest extends TestCase
{
    public function test_it_holds_a_value_and_count(): void
    {
        $rating = new PlaceRating(4.25, 18);

        $this->assertSame(4.25, $rating->value);
        $this->assertSame(18, $rating->reviewsCount);
        $this->assertTrue($rating->hasReviews());
        $this->assertTrue($rating->isEligibleForAggregateRating());
    }

    public function test_it_refuses_a_value_outside_five_stars(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceRating(5.5, 1);
    }

    public function test_it_refuses_a_negative_count(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceRating(4.0, -1);
    }

    public function test_a_rating_with_no_reviews_is_not_eligible_for_structured_data(): void
    {
        $this->assertFalse((new PlaceRating(4.5, 0))->isEligibleForAggregateRating());
        $this->assertFalse((new PlaceRating(0.0, 10))->isEligibleForAggregateRating());
    }
}
