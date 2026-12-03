<?php

/**
 * Tests for the PlaceCollection read model.
 *
 * `total` is the whole selection, not the page — the distinction a landing page's
 * "127 places" depends on.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\Entity;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use PHPUnit\Framework\TestCase;

final class PlaceCollectionTest extends TestCase
{
    public function test_pages_are_derived_from_the_total(): void
    {
        $page = new PlaceCollection(array(new Place(null, 'One')), 127, 1, 24);

        $this->assertSame(6, $page->pages());
        $this->assertFalse($page->isEmpty());
    }

    public function test_an_empty_selection_has_no_pages(): void
    {
        $page = new PlaceCollection(array(), 0, 1, 24);

        $this->assertSame(0, $page->pages());
        $this->assertTrue($page->isEmpty());
    }

    public function test_a_page_cannot_hold_more_than_its_size(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceCollection(
            array(new Place(null, 'One'), new Place(null, 'Two')),
            2,
            1,
            1,
        );
    }

    public function test_only_places_are_accepted(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceCollection(array('not a place'), 1, 1, 20);
    }

    public function test_it_serialises_items_and_pagination(): void
    {
        $page = new PlaceCollection(array(new Place(null, 'One')), 127, 2, 24);
        $array = $page->toArray();

        $this->assertCount(1, $array['items']);
        $this->assertSame(127, $array['total']);
        $this->assertSame(2, $array['page']);
        $this->assertSame(24, $array['perPage']);
        $this->assertSame(6, $array['pages']);
    }
}
