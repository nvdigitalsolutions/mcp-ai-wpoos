<?php

/**
 * Partner link providers.
 *
 * These pin the rules a template must not have to remember: an affiliate id
 * is disclosed, a Tripadvisor link carries its attribution token only in
 * runtime mode, and an Uber Eats tracking parameter is only appended when the
 * market's parameter name is configured.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Place;

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceProviderConfig;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Infrastructure\Place\BookingLinkProvider;
use Nvoos\Core\Infrastructure\Place\LinkUrl;
use Nvoos\Core\Infrastructure\Place\TripadvisorLinkProvider;
use Nvoos\Core\Infrastructure\Place\UberEatsLinkProvider;
use PHPUnit\Framework\TestCase;

final class LinkProviderTest extends TestCase
{
    private function place(?PlaceSocials $socials = null, ?int $id = null): Place
    {
        return new Place($id, 'Rick\'s Cafe', socials: $socials ?? new PlaceSocials());
    }

    public function test_tripadvisor_builds_a_disclosed_attribution_link(): void
    {
        $provider = new TripadvisorLinkProvider(
            new PlaceProviderConfig(tripadvisorPartnerId: 'partner-1')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567'))
        );

        $this->assertCount(1, $links);
        $this->assertSame('https://www.tripadvisor.com/Restaurant_Review-d1234567?m=partner-1', $links[0]->url);
        $this->assertSame('reviews', $links[0]->kind->value);
        $this->assertSame('sponsored nofollow noopener', $links[0]->rel);
        $this->assertNotNull($links[0]->disclosure);
        $this->assertNull($links[0]->attribution);
    }

    public function test_tripadvisor_runtime_mode_marks_the_attribution_token(): void
    {
        $provider = new TripadvisorLinkProvider(
            new PlaceProviderConfig(tripadvisorDisplayMode: PlaceProviderConfig::DISPLAY_RUNTIME)
        );

        $links = $provider->links($this->place(new PlaceSocials(tripadvisor: 'https://ta.example/d1')));

        $this->assertSame('tripadvisor', $links[0]->attribution);
    }

    public function test_tripadvisor_returns_no_link_without_a_listing(): void
    {
        $provider = new TripadvisorLinkProvider(new PlaceProviderConfig());

        $this->assertSame(array(), $provider->links($this->place()));
    }

    public function test_tripadvisor_network_deeplink_carries_the_destination_in_u(): void
    {
        $provider = new TripadvisorLinkProvider(
            new PlaceProviderConfig(tripadvisorTrackingUrl: 'https://track.example.com/c/1/2/3')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567'))
        );

        $this->assertStringStartsWith('https://track.example.com/c/1/2/3?u=', $links[0]->url);
        $this->assertStringContainsString(
            rawurlencode('https://www.tripadvisor.com/Restaurant_Review-d1234567'),
            $links[0]->url
        );
        $this->assertSame('sponsored nofollow noopener', $links[0]->rel);
        $this->assertNotNull($links[0]->disclosure);
    }

    public function test_ubereats_network_deeplink_carries_the_destination_in_u(): void
    {
        $provider = new UberEatsLinkProvider(
            new PlaceProviderConfig(ubereatsTrackingUrl: 'https://ubereats.sjv.io/c/1/2/3')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(ubereats: 'https://www.ubereats.com/store/x/abc123def4567890'))
        );

        $this->assertStringStartsWith('https://ubereats.sjv.io/c/1/2/3?u=', $links[0]->url);
        $this->assertStringContainsString(
            rawurlencode('https://www.ubereats.com/store/x/abc123def4567890'),
            $links[0]->url
        );
        $this->assertSame('sponsored nofollow noopener', $links[0]->rel);
        $this->assertNotNull($links[0]->disclosure);
    }

    public function test_tripadvisor_ignores_a_malformed_tracking_url(): void
    {
        $provider = new TripadvisorLinkProvider(
            new PlaceProviderConfig(tripadvisorTrackingUrl: 'not a url')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(tripadvisor: 'https://www.tripadvisor.com/Restaurant_Review-d1234567'))
        );

        $this->assertSame('https://www.tripadvisor.com/Restaurant_Review-d1234567', $links[0]->url);
        $this->assertSame('nofollow noopener', $links[0]->rel);
        $this->assertNull($links[0]->disclosure);
    }

    public function test_ubereats_ignores_a_malformed_tracking_url(): void
    {
        $provider = new UberEatsLinkProvider(
            new PlaceProviderConfig(ubereatsTrackingUrl: 'not a url')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(ubereats: 'https://www.ubereats.com/store/x/abc123def4567890'))
        );

        $this->assertSame('https://www.ubereats.com/store/x/abc123def4567890', $links[0]->url);
        $this->assertSame('nofollow noopener', $links[0]->rel);
        $this->assertNull($links[0]->disclosure);
    }

    public function test_booking_merges_affiliate_parameters_into_an_existing_query(): void
    {
        $provider = new BookingLinkProvider(
            new PlaceProviderConfig(
                bookingAffiliateId: '123456',
                bookingLabelPrefix: 'jm',
                bookingCurrency: 'jmd',
                bookingLanguage: 'en-gb',
            )
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(booking: 'https://www.booking.com/hotel/jm/ricks.html?foo=bar'), 42)
        );

        $this->assertCount(1, $links);
        $this->assertStringContainsString('foo=bar', $links[0]->url);
        $this->assertStringContainsString('aid=123456', $links[0]->url);
        $this->assertStringContainsString('label=jm-place-42', $links[0]->url);
        $this->assertStringContainsString('selected_currency=JMD', $links[0]->url);
        $this->assertStringContainsString('lang=en-gb', $links[0]->url);
        $this->assertSame('booking', $links[0]->kind->value);
        $this->assertSame('sponsored nofollow noopener', $links[0]->rel);
    }

    public function test_booking_builds_a_search_link_from_a_bare_id(): void
    {
        $provider = new BookingLinkProvider(new PlaceProviderConfig());

        $place = new Place(null, 'Hotel', bookingHotelId: 'ricks-hotel');
        $links = $provider->links($place);

        $this->assertSame(
            'https://www.booking.com/searchresults.html?ss=ricks-hotel',
            $links[0]->url
        );
        $this->assertSame('nofollow noopener', $links[0]->rel);
    }

    public function test_ubereats_appends_tracking_only_when_both_are_configured(): void
    {
        $tracked = new UberEatsLinkProvider(
            new PlaceProviderConfig(ubereatsAffiliateId: 'aff-9', ubereatsAffiliateParam: 'utm_source')
        );
        $untracked = new UberEatsLinkProvider(
            new PlaceProviderConfig(ubereatsAffiliateId: 'aff-9')
        );

        $place = $this->place(new PlaceSocials(ubereats: 'https://www.ubereats.com/store/x/abc123def4567890'));

        $this->assertStringContainsString('utm_source=aff-9', $tracked->links($place)[0]->url);
        $this->assertStringNotContainsString('utm_source', $untracked->links($place)[0]->url);
    }

    public function test_ubereats_id_and_param_without_a_network_link_stays_editorial(): void
    {
        $provider = new UberEatsLinkProvider(
            new PlaceProviderConfig(ubereatsAffiliateId: 'aff-9', ubereatsAffiliateParam: 'utm_source')
        );

        $links = $provider->links(
            $this->place(new PlaceSocials(ubereats: 'https://www.ubereats.com/store/x/abc123def4567890'))
        );

        $this->assertStringContainsString('utm_source=aff-9', $links[0]->url);
        $this->assertSame('nofollow noopener', $links[0]->rel);
        $this->assertNull($links[0]->disclosure);
    }

    public function test_ubereats_builds_a_store_url_from_a_uuid(): void
    {
        $provider = new UberEatsLinkProvider(new PlaceProviderConfig());

        $links = $provider->links(new Place(null, 'Food', ubereatsStoreId: 'abc123def4567890'));

        $this->assertSame('https://www.ubereats.com/store/abc123def4567890', $links[0]->url);
        $this->assertSame('ordering', $links[0]->kind->value);
    }

    public function test_sync_returns_an_enriched_copy_and_a_dry_run_does_not(): void
    {
        $provider = new BookingLinkProvider(new PlaceProviderConfig());
        $place    = $this->place();

        $synced = $provider->sync($place, 'https://www.booking.com/hotel/jm/ricks.html');

        $this->assertSame('ricks', $synced->bookingHotelId);
        $this->assertSame('https://www.booking.com/hotel/jm/ricks.html', $synced->socials->booking);
        $this->assertNull($place->bookingHotelId);

        $this->assertSame($place, $provider->sync($place, 'ricks', true));
    }

    public function test_a_bare_tripadvisor_id_does_not_become_a_url(): void
    {
        $provider = new TripadvisorLinkProvider(new PlaceProviderConfig());

        $synced = $provider->sync($this->place(), '1234567');

        $this->assertSame('1234567', $synced->tripadvisorLocationId);
        $this->assertNull($synced->socials->tripadvisor);
    }

    public function test_sync_rejects_an_empty_value(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new UberEatsLinkProvider(new PlaceProviderConfig()))->sync($this->place(), '   ');
    }

    public function test_link_url_merges_parameters_and_preserves_the_fragment(): void
    {
        $url = LinkUrl::addQuery(
            'https://example.com/a?keep=1#reviews',
            array('aid' => '42', 'empty' => '')
        );

        $this->assertSame('https://example.com/a?keep=1&aid=42#reviews', $url);
    }
}
