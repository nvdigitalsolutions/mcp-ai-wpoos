<?php

/**
 * Tests for the scanning filter fallback.
 *
 * The rules the fallback must keep are the contract's: the filter applies to
 * the whole selection before the page is taken, `total` describes that
 * selection, and a centre re-orders by distance before paging. The page-size
 * case deliberately seeds more places than one scan page, so a fallback that
 * filtered one page at a time would return the wrong second page and fail.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Place;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use Nvoos\Core\Infrastructure\Place\ScanningPlaceFilterStore;
use Nvoos\Core\Tests\Support\InMemoryPlaceStore;
use PHPUnit\Framework\TestCase;

final class ScanningPlaceFilterStoreTest extends TestCase
{
    public function test_an_empty_filter_delegates_to_the_store(): void
    {
        $store = new InMemoryPlaceStore(array($this->place(1, 'Bravo'), $this->place(2, 'Alpha')));
        $query = new PlaceQuery(perPage: 1, page: 2);

        $expected = $store->query($query);
        $actual   = (new ScanningPlaceFilterStore($store))->queryWithFilter($query, new PlaceFilter());

        $this->assertSame(
            array_map(static fn (Place $place): ?int => $place->id, $expected->items),
            array_map(static fn (Place $place): ?int => $place->id, $actual->items)
        );
        $this->assertSame($expected->total, $actual->total);
    }

    public function test_the_filter_applies_before_the_page_and_total_covers_the_selection(): void
    {
        $places = array();

        for ($id = 1; $id <= 201; ++$id) {
            $places[] = new Place(
                id: $id,
                title: sprintf('Place %03d', $id),
                priceLevel: 0 === $id % 2 ? 2 : 1,
            );
        }

        $store    = new InMemoryPlaceStore($places);
        $scanner  = new ScanningPlaceFilterStore($store);
        $collection = $scanner->queryWithFilter(
            new PlaceQuery(perPage: 10, page: 2, orderBy: PlaceQuery::ORDER_LATEST),
            new PlaceFilter(priceLevel: 2)
        );

        $this->assertSame(100, $collection->total);
        $this->assertCount(10, $collection->items);
        $this->assertSame(22, $collection->items[0]->id);
        $this->assertSame(40, $collection->items[9]->id);
        $this->assertSame(10, $collection->pages());
    }

    public function test_a_centre_orders_by_distance_before_the_page(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Alpha Far', new GeoPoint(18.43, -77.9)),
            $this->place(2, 'Bravo Near', new GeoPoint(18.41, -77.9)),
            $this->place(3, 'Charlie Mid', new GeoPoint(18.42, -77.9)),
            $this->place(4, 'Delta Unplaced'),
        ));

        $filter = new PlaceFilter(near: new GeoPoint(18.4, -77.9));
        $first  = (new ScanningPlaceFilterStore($store))->queryWithFilter(
            new PlaceQuery(perPage: 2, page: 1, orderBy: PlaceQuery::ORDER_LATEST),
            $filter
        );
        $second = (new ScanningPlaceFilterStore($store))->queryWithFilter(
            new PlaceQuery(perPage: 2, page: 2, orderBy: PlaceQuery::ORDER_LATEST),
            $filter
        );

        $this->assertSame(3, $first->total);
        $this->assertSame(array('Bravo Near', 'Charlie Mid'), array_map(
            static fn (Place $place): string => $place->title,
            $first->items
        ));
        $this->assertSame(array('Alpha Far'), array_map(
            static fn (Place $place): string => $place->title,
            $second->items
        ));
    }

    public function test_unknown_hours_are_kept_when_closed_places_are_hidden(): void
    {
        $store = new InMemoryPlaceStore(array(
            $this->place(1, 'Closed', null, array(OpeningHours::closed(DayOfWeek::Monday))),
            $this->place(2, 'Unknown'),
        ));

        $filter = new PlaceFilter(
            excludeClosed: true,
            at: new \DateTimeImmutable('2026-12-14 12:00:00')
        );

        $collection = (new ScanningPlaceFilterStore($store))->queryWithFilter(
            new PlaceQuery(orderBy: PlaceQuery::ORDER_LATEST),
            $filter
        );

        $this->assertSame(1, $collection->total);
        $this->assertSame('Unknown', $collection->items[0]->title);
    }

    /**
     * @param list<OpeningHours> $hours Opening hours.
     */
    private function place(
        int $id,
        string $title,
        ?GeoPoint $coordinates = null,
        array $hours = array(),
    ): Place {
        return new Place(
            id: $id,
            title: $title,
            coordinates: $coordinates,
            hours: $hours,
        );
    }
}
