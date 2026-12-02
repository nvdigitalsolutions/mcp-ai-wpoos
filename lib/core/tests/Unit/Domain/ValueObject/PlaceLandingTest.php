<?php

/**
 * Tests for the PlaceLanding value object.
 *
 * A landing with zero places must be unrepresentable — the search-quality floor
 * lives in the policy, but "a page that lists nothing" is a type error.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\PlaceLanding;
use Nvoos\Core\Domain\ValueObject\PlaceLandingKind;
use PHPUnit\Framework\TestCase;

final class PlaceLandingTest extends TestCase
{
    public function test_it_holds_a_crawlable_landing(): void
    {
        $landing = new PlaceLanding(
            PlaceLandingKind::Category,
            'restaurant',
            'Restaurant',
            '/what-to-do/restaurant/',
            12,
        );

        $this->assertSame('category:restaurant', $landing->key());
        $this->assertSame(12, $landing->count);
        $this->assertSame('/what-to-do/restaurant/', $landing->path);
    }

    public function test_a_landing_with_no_places_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceLanding(PlaceLandingKind::Category, 'spa', 'Spa', '/what-to-do/spa/', 0);
    }

    public function test_a_relative_path_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceLanding(PlaceLandingKind::Location, 'negril', 'Negril', 'where-to-go/negril/', 8);
    }

    public function test_a_blank_slug_or_label_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlaceLanding(PlaceLandingKind::Category, ' ', 'Spa', '/what-to-do/spa/', 1);
    }

    public function test_it_serialises_for_a_sitemap_or_index(): void
    {
        $landing = new PlaceLanding(PlaceLandingKind::Location, 'negril', 'Negril', '/where-to-go/negril/', 8);

        $this->assertSame(
            array(
                'kind'  => 'location',
                'slug'  => 'negril',
                'label' => 'Negril',
                'path'  => '/where-to-go/negril/',
                'count' => 8,
            ),
            $landing->jsonSerialize()
        );
    }
}
