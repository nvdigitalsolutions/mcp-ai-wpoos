<?php

/**
 * Tests for the landing-page search-quality floor.
 *
 * The default is five, from the 2026 scaled-content-abuse guidance; a small
 * directory can lower it deliberately, and a floor below one is a bug.
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Places;

use Nvoos\Core\Application\Places\PlacesLandingPolicy;
use PHPUnit\Framework\TestCase;

final class PlacesLandingPolicyTest extends TestCase
{
    public function test_the_default_floor_is_five(): void
    {
        $this->assertSame(5, (new PlacesLandingPolicy())->minPlaces);
    }

    public function test_the_floor_admits_and_refuses_by_count(): void
    {
        $policy = new PlacesLandingPolicy();

        $this->assertTrue($policy->admits(5));
        $this->assertTrue($policy->admits(12));
        $this->assertFalse($policy->admits(4));
        $this->assertFalse($policy->admits(0));
    }

    public function test_a_small_directory_can_lower_the_floor(): void
    {
        $this->assertTrue((new PlacesLandingPolicy(2))->admits(2));
        $this->assertFalse((new PlacesLandingPolicy(2))->admits(1));
    }

    public function test_a_floor_below_one_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new PlacesLandingPolicy(0);
    }
}
