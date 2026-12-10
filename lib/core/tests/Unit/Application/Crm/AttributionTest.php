<?php

/**
 * First/last-touch attribution.
 *
 * @package Nvoos\Core\Tests
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Application\Crm;

use Nvoos\Core\Application\Crm\AttributionMerger;
use Nvoos\Core\Application\Crm\AttributionNormalizer;
use Nvoos\Core\Domain\Crm\AttributionTouch;
use PHPUnit\Framework\TestCase;

final class AttributionTest extends TestCase
{
    public function test_it_keeps_the_tracking_parameters(): void
    {
        $touch = ( new AttributionNormalizer() )->normalize(
            array(
                'touch'        => 'first',
                'captured_at'  => '2026-12-10T10:00:00Z',
                'landing_url'  => 'https://acme.test/pricing?utm_source=linkedin#top',
                'referrer'     => 'https://www.linkedin.com/feed/',
                'utm_source'   => 'LinkedIn',
                'utm_medium'   => 'social',
                'utm_campaign' => 'q1',
                'gclid'        => 'abc123',
            )
        );

        $this->assertInstanceOf( AttributionTouch::class, $touch );
        $this->assertSame( 'first', $touch->touch );
        $this->assertSame( 'https://acme.test/pricing?utm_source=linkedin', $touch->landingUrl );
        $this->assertSame( 'https://www.linkedin.com/feed/', $touch->referrer );
        $this->assertSame( 'LinkedIn', $touch->utmSource );
        $this->assertSame( 'q1', $touch->utmCampaign );
        $this->assertSame( 'abc123', $touch->gclid );
    }

    public function test_it_rejects_a_non_http_url(): void
    {
        $touch = ( new AttributionNormalizer() )->normalize(
            array(
                'landing_url' => 'javascript:alert(1)',
                'utm_source'  => 'linkedin',
            )
        );

        $this->assertInstanceOf( AttributionTouch::class, $touch );
        $this->assertNull( $touch->landingUrl );
        $this->assertSame( 'linkedin', $touch->utmSource );
    }

    public function test_it_returns_null_without_evidence(): void
    {
        $normalizer = new AttributionNormalizer();

        $this->assertNull( $normalizer->normalize( array() ) );
        $this->assertNull( $normalizer->normalize( array( 'utm_source' => '' ) ) );
        $this->assertNull( $normalizer->normalize( array( 'landing_url' => 'not a url' ) ) );
    }

    public function test_it_normalises_a_query_and_referrer(): void
    {
        $touch = ( new AttributionNormalizer() )->normalizeQuery(
            array(
                'utm_source'   => 'google',
                'utm_campaign' => 'brand',
                'gclid'        => 'xyz',
                'ignored'      => 'value',
            ),
            'https://www.google.com/',
            'last'
        );

        $this->assertInstanceOf( AttributionTouch::class, $touch );
        $this->assertSame( 'last', $touch->touch );
        $this->assertSame( 'google', $touch->utmSource );
        $this->assertSame( 'brand', $touch->utmCampaign );
        $this->assertSame( 'xyz', $touch->gclid );
        $this->assertSame( 'https://www.google.com/', $touch->referrer );
    }

    public function test_the_first_touch_is_immutable(): void
    {
        $merger = new AttributionMerger();

        $first = AttributionTouch::fromArray(
            array(
                'touch'       => 'first',
                'captured_at' => '2026-12-01T10:00:00Z',
                'utm_source'  => 'linkedin',
            )
        );

        $later = AttributionTouch::fromArray(
            array(
                'touch'       => 'first',
                'captured_at' => '2026-12-05T10:00:00Z',
                'utm_source'  => 'google',
            )
        );

        $merged = $merger->merge( $first, null, $later );

        $this->assertSame( $first, $merged['first'] );
        $this->assertSame( 'linkedin', $merged['first']->utmSource );
    }

    public function test_the_last_touch_is_replaced_only_by_a_newer_touch(): void
    {
        $merger = new AttributionMerger();

        $last = AttributionTouch::fromArray(
            array(
                'touch'       => 'last',
                'captured_at' => '2026-12-10T10:00:00Z',
                'utm_source'  => 'linkedin',
            )
        );

        $older = AttributionTouch::fromArray(
            array(
                'touch'       => 'last',
                'captured_at' => '2026-12-09T10:00:00Z',
                'utm_source'  => 'google',
            )
        );

        $newer = AttributionTouch::fromArray(
            array(
                'touch'       => 'last',
                'captured_at' => '2026-12-11T10:00:00Z',
                'utm_source'  => 'google',
            )
        );

        $this->assertSame( $last, $merger->merge( null, $last, $older )['last'] );
        $this->assertSame( $newer, $merger->merge( null, $last, $newer )['last'] );
    }

    public function test_it_serialises_to_iso_8601(): void
    {
        $touch = AttributionTouch::fromArray(
            array(
                'captured_at' => '2026-12-10T10:00:00Z',
                'utm_source'  => 'linkedin',
            )
        );

        $array = $touch->toArray();

        $this->assertSame( '2026-12-10T10:00:00Z', $array['captured_at'] );
        $this->assertSame( 'linkedin', $array['utm_source'] );
        $this->assertArrayHasKey( 'landing_url', $array );
        $this->assertArrayHasKey( 'fbclid', $array );
    }

    public function test_it_caps_a_long_value(): void
    {
        $touch = AttributionTouch::fromArray(
            array(
                'utm_source' => str_repeat( 'a', 200 ),
            )
        );

        $this->assertSame( 100, strlen( (string) $touch->utmSource ) );
    }
}
