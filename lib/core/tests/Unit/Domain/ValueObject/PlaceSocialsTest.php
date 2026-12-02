<?php

/**
 * Tests for the PlaceSocials value object.
 *
 * The known cases are a source that stores blank strings and the two aliases a
 * legacy directory uses (`x`, `uber_eats`).
 *
 * @package Nvoos\Core\Tests
 * @since   3.1.0
 * @license MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Domain\ValueObject;

use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use PHPUnit\Framework\TestCase;

final class PlaceSocialsTest extends TestCase
{
    public function test_only_populated_profiles_are_returned(): void
    {
        $socials = new PlaceSocials(
            facebook: 'https://facebook.com/example',
            instagram: null,
            twitter: 'https://x.com/example',
        );

        $this->assertSame(
            array(
                'facebook' => 'https://facebook.com/example',
                'twitter'  => 'https://x.com/example',
            ),
            $socials->nonEmpty()
        );
    }

    public function test_from_array_accepts_the_legacy_aliases(): void
    {
        $socials = PlaceSocials::fromArray(
            array(
                'x'         => 'https://x.com/example',
                'uber_eats' => 'https://www.ubereats.com/store/abc',
            )
        );

        $this->assertSame('https://x.com/example', $socials->twitter);
        $this->assertSame('https://www.ubereats.com/store/abc', $socials->ubereats);
    }

    public function test_blank_values_become_null(): void
    {
        $socials = new PlaceSocials(facebook: '  ', booking: '');

        $this->assertNull($socials->facebook);
        $this->assertNull($socials->booking);
        $this->assertSame(array(), $socials->nonEmpty());
    }

    public function test_it_serialises_every_network(): void
    {
        $this->assertCount(8, (new PlaceSocials())->toArray());
    }
}
