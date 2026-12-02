<?php

/**
 * Tests for the PlaceQuery value object.
 *
 * The contract that matters is the one a store implements: filters apply before
 * the page, and an unknown ordering is a bug rather than a silent fallback.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Entity;

use Nvoos\Core\Domain\Entity\PlaceQuery;
use PHPUnit\Framework\TestCase;

final class PlaceQueryTest extends TestCase
{
    public function test_it_computes_a_zero_based_offset(): void
    {
        $this->assertSame(0, (new PlaceQuery(page: 1, perPage: 24))->offset());
        $this->assertSame(48, (new PlaceQuery(page: 3, perPage: 24))->offset());
    }

    public function test_page_and_size_are_bounded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceQuery(page: 0);
    }

    public function test_a_page_size_above_the_cap_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceQuery(perPage: PlaceQuery::MAX_PER_PAGE + 1);
    }

    public function test_an_unknown_ordering_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceQuery(orderBy: 'popularity');
    }

    public function test_a_minimum_rating_is_bounded(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceQuery(minRating: 6.0);
    }

    public function test_filter_values_must_be_non_empty_strings(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceQuery(types: array(''));
    }

    public function test_an_empty_query_is_recognised(): void
    {
        $this->assertTrue((new PlaceQuery())->isUnfiltered());
        $this->assertFalse((new PlaceQuery(search: 'negril'))->isUnfiltered());
        $this->assertFalse((new PlaceQuery(featuredOnly: true))->isUnfiltered());
    }

    public function test_every_ordering_is_accepted(): void
    {
        foreach (PlaceQuery::ORDERS as $order) {
            $this->assertSame($order, (new PlaceQuery(orderBy: $order))->orderBy);
        }
    }
}
