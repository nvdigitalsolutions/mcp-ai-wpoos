<?php

/**
 * Tests for the frozen Place tool catalogue.
 *
 * This file is the migration's contract oracle: the WordPress adapter's parity
 * test and any future host are asserted against these slugs and capabilities.
 * Changing a slug or loosening a capability must fail here first.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Places;

use Nvoos\Core\Application\Places\PlaceToolCatalog;
use PHPUnit\Framework\TestCase;

final class PlaceToolCatalogTest extends TestCase
{
    public function test_the_catalogue_freezes_thirteen_slugs(): void
    {
        $slugs = PlaceToolCatalog::slugs();

        $this->assertCount(13, $slugs);
        $this->assertContains('create_place', $slugs);
        $this->assertContains('place_providers', $slugs);
        $this->assertContains('find_bookable_places', $slugs);
        $this->assertSame($slugs, array_values(array_unique($slugs)));
    }

    public function test_find_bookable_places_is_the_only_read_tool(): void
    {
        $this->assertSame(PlaceToolCatalog::READ, PlaceToolCatalog::capabilityFor('find_bookable_places'));

        foreach (PlaceToolCatalog::slugs() as $slug) {
            if ('find_bookable_places' === $slug) {
                continue;
            }

            $this->assertSame(
                PlaceToolCatalog::EDIT_POSTS,
                PlaceToolCatalog::capabilityFor($slug),
                $slug . ' must require edit_posts'
            );
        }
    }

    public function test_an_unknown_slug_is_not_a_place_tool(): void
    {
        $this->assertNull(PlaceToolCatalog::capabilityFor('create_product'));
        $this->assertFalse(PlaceToolCatalog::isPlaceTool('create_product'));
        $this->assertTrue(PlaceToolCatalog::isPlaceTool('create_place'));
    }
}
