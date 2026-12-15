<?php

/**
 * Tests for the review-distribution value object.
 *
 * The cases are the contract: five star keys in one direction, a list refused,
 * unknown stars and bad counts dropped, and an all-zero map treated as absent
 * because it describes no reviews.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\ReviewDistribution;
use PHPUnit\Framework\TestCase;

final class ReviewDistributionTest extends TestCase
{
    public function test_it_normalises_a_partial_map_to_five_keys(): void
    {
        $distribution = ReviewDistribution::fromArray(array(5 => 10, '4' => '2'));

        $this->assertNotNull($distribution);
        $this->assertSame(array(1 => 0, 2 => 0, 3 => 0, 4 => 2, 5 => 10), $distribution->toArray());
        $this->assertSame(12, $distribution->total());
    }

    public function test_it_drops_unknown_stars_and_invalid_counts(): void
    {
        $distribution = ReviewDistribution::fromArray(
            array(0 => 5, 6 => 5, 3 => 'n/a', 4 => -2, 5 => 1)
        );

        $this->assertNotNull($distribution);
        $this->assertSame(array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 1), $distribution->toArray());
    }

    public function test_an_all_zero_map_is_not_a_distribution(): void
    {
        $this->assertNull(ReviewDistribution::fromArray(array(5 => 0)));
        $this->assertNull(ReviewDistribution::fromArray(array()));
    }

    public function test_a_list_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        ReviewDistribution::fromArray(array(3, 1, 0, 0, 5));
    }

    public function test_from_value_accepts_the_json_object_a_feed_carries(): void
    {
        $distribution = ReviewDistribution::fromValue('{"5":3,"4":1}');

        $this->assertNotNull($distribution);
        $this->assertSame(4, $distribution->total());
        $this->assertSame(3, $distribution->counts[5]);
    }

    public function test_from_value_returns_null_for_a_non_object(): void
    {
        $this->assertNull(ReviewDistribution::fromValue('three'));
        $this->assertNull(ReviewDistribution::fromValue(5));
        $this->assertNull(ReviewDistribution::fromValue(null));
        $this->assertNull(ReviewDistribution::fromValue('{"5":0}'));
    }

    public function test_it_serialises_as_the_same_map(): void
    {
        $distribution = ReviewDistribution::fromArray(array(5 => 2));

        $this->assertNotNull($distribution);
        $this->assertSame(array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 2), $distribution->jsonSerialize());
    }
}
