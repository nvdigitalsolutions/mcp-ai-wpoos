<?php

/**
 * Tests for the PlaceFacets read model.
 *
 * A facet bucket is always derived from records, and the lists are ordered by
 * the store — the model only has to hold them and refuse anything that is not a
 * bucket.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Entity;

use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;
use PHPUnit\Framework\TestCase;

final class PlaceFacetsTest extends TestCase
{
    public function test_an_empty_set_is_empty(): void
    {
        $this->assertTrue((new PlaceFacets())->isEmpty());
    }

    public function test_a_populated_set_is_not_empty(): void
    {
        $facets = new PlaceFacets(
            categories: array(new PlaceFacetBucket('restaurant', 'Restaurant', 12)),
            locations: array(new PlaceFacetBucket('negril', 'Negril', 8)),
        );

        $this->assertFalse($facets->isEmpty());
        $this->assertCount(1, $facets->categories);
        $this->assertCount(1, $facets->locations);
    }

    public function test_a_bucket_lookup_returns_the_match(): void
    {
        $buckets = array(
            new PlaceFacetBucket('restaurant', 'Restaurant', 12),
            new PlaceFacetBucket('spa', 'Spa', 3),
        );

        $this->assertSame(12, PlaceFacets::bucket($buckets, 'restaurant')->count);
        $this->assertNull(PlaceFacets::bucket($buckets, 'hotel'));
    }

    public function test_only_buckets_are_accepted(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceFacets(categories: array('restaurant'));
    }

    public function test_it_serialises_every_axis(): void
    {
        $facets = new PlaceFacets(
            categories: array(new PlaceFacetBucket('restaurant', 'Restaurant', 12)),
            locations: array(new PlaceFacetBucket('negril', 'Negril', 8)),
            tags: array(new PlaceFacetBucket('live-music', 'Live Music', 4)),
            types: array(new PlaceFacetBucket('bar', 'bar', 6)),
        );

        $array = $facets->toArray();

        $this->assertSame('restaurant', $array['categories'][0]['value']);
        $this->assertSame(8, $array['locations'][0]['count']);
        $this->assertSame('Live Music', $array['tags'][0]['label']);
        $this->assertSame('bar', $array['types'][0]['value']);
    }
}
