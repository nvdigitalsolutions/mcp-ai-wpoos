<?php

/**
 * Tests for the PlacesPaths value object.
 *
 * The cases are the shapes operators actually type: `places`, `/places/`,
 * `  /places  `. They must all produce one URL, because the redirect map and the
 * routes have to agree.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Places;

use Nvoos\Core\Application\Places\PlacesPaths;
use PHPUnit\Framework\TestCase;

final class PlacesPathsTest extends TestCase
{
    public function test_prefixes_are_normalised(): void
    {
        $paths = new PlacesPaths('places', '/eat//', '  /island  ');

        $this->assertSame('/places', $paths->basePath);
        $this->assertSame('/eat', $paths->categoryBasePath);
        $this->assertSame('/island', $paths->locationBasePath);
    }

    public function test_it_builds_absolute_paths_with_one_trailing_slash(): void
    {
        $paths = new PlacesPaths();

        $this->assertSame('/places/ricks-cafe/', $paths->placePath('ricks-cafe'));
        $this->assertSame('/what-to-do/restaurant/', $paths->categoryPath('restaurant'));
        $this->assertSame('/where-to-go/negril/', $paths->locationPath('negril'));
    }

    public function test_a_slug_is_stripped_of_surrounding_slashes(): void
    {
        $this->assertSame('/places/ricks-cafe/', (new PlacesPaths())->placePath('/ricks-cafe/'));
    }

    public function test_a_blank_slug_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new PlacesPaths())->placePath('/');
    }

    public function test_an_empty_prefix_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlacesPaths('/');
    }

    public function test_locations_can_be_hidden_at_the_path_level(): void
    {
        $this->assertTrue((new PlacesPaths(hideLocations: true))->hideLocations);
        $this->assertFalse((new PlacesPaths())->hideLocations);
    }
}
