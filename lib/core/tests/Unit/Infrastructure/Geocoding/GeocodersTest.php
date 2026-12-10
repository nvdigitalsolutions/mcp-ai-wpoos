<?php

/**
 * The two geocoders and the preference policy between them.
 *
 * What is pinned: Google still uses the legacy Geocoding endpoint (there is no
 * "New" variant), Nominatim identifies the application and honours the
 * one-request-per-second policy with a cache, and `auto` resolves to the first
 * configured geocoder rather than a hard-coded branch.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Geocoding;

use Nvoos\Core\Application\Places\Geocoders;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Infrastructure\Geocoding\NominatimGeocoder;
use Nvoos\Core\Infrastructure\Google\GoogleGeocoder;
use Nvoos\Core\Tests\Support\ArraySettingsStore;
use Nvoos\Core\Tests\Support\RecordingHttp;
use PHPUnit\Framework\TestCase;

final class GeocodersTest extends TestCase
{
    public function test_google_uses_the_legacy_geocode_endpoint(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(
                    200,
                    '{"status":"OK","results":[{"geometry":{"location":{"lat":18.36,"lng":-78.16}}}]}'
                ),
            )
        );

        $point = $this->google($http)->geocode('Rick\'s Cafe, Negril, Jamaica');

        $this->assertNotNull($point);
        $this->assertSame(18.36, $point->latitude);
        $this->assertSame(-78.16, $point->longitude);

        $request = $http->requests[0];

        $this->assertStringStartsWith('https://maps.googleapis.com/maps/api/geocode/json?', $request['url']);

        parse_str((string) parse_url($request['url'], PHP_URL_QUERY), $query);

        $this->assertSame('Rick\'s Cafe, Negril, Jamaica', $query['address']);
        $this->assertSame('test-key', $query['key']);
    }

    public function test_google_zero_results_is_an_unresolved_address_not_a_failure(): void
    {
        $http = new RecordingHttp(
            array(new HttpResponse(200, '{"status":"ZERO_RESULTS","results":[]}'))
        );

        $this->assertNull($this->google($http)->geocode('Nowhere at all'));
    }

    public function test_google_request_denied_is_a_failure(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(
                    200,
                    '{"status":"REQUEST_DENIED","error_message":"The provided API key is invalid."}'
                ),
            )
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('The provided API key is invalid.');

        $this->google($http)->geocode('Anywhere');
    }

    public function test_nominatim_identifies_the_application_and_caches(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(200, '[{"lat":"18.36","lon":"-78.16"}]'),
            )
        );

        $geocoder = $this->nominatim($http);

        $first  = $geocoder->geocode('Negril, Jamaica');
        $second = $geocoder->geocode('negril, jamaica');

        $this->assertNotNull($first);
        $this->assertSame($first->latitude, $second->latitude);
        $this->assertCount(1, $http->requests);

        $request = $http->requests[0];

        $this->assertSame(NominatimGeocoder::USER_AGENT, $request['headers']['User-Agent']);

        parse_str((string) parse_url($request['url'], PHP_URL_QUERY), $query);

        $this->assertSame('Negril, Jamaica', $query['q']);
        $this->assertSame('jsonv2', $query['format']);
        $this->assertSame('1', $query['limit']);
    }

    public function test_nominatim_spaces_requests_by_the_policy_interval(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(200, '[{"lat":"18.36","lon":"-78.16"}]'),
                new HttpResponse(200, '[{"lat":"18.40","lon":"-78.20"}]'),
            )
        );

        $slept = array();

        $geocoder = new NominatimGeocoder(
            new ArraySettingsStore(array()),
            $http,
            NominatimGeocoder::ENDPOINT,
            static function (float $seconds) use (&$slept): void {
                $slept[] = $seconds;
            }
        );

        $geocoder->geocode('Negril');
        $geocoder->geocode('Montego Bay');

        $this->assertCount(2, $http->requests);
        $this->assertCount(1, $slept);
        $this->assertGreaterThan(0.9, $slept[0]);
        $this->assertLessThanOrEqual(NominatimGeocoder::MIN_INTERVAL_SECONDS, $slept[0]);
    }

    public function test_nominatim_sends_the_configured_contact(): void
    {
        $http = new RecordingHttp(
            array(new HttpResponse(200, '[]'))
        );

        $geocoder = new NominatimGeocoder(
            new ArraySettingsStore(
                array(
                    'nominatim_user_agent' => 'Acme Directory/2 (+https://acme.example)',
                    'nominatim_email'       => 'ops@acme.example',
                )
            ),
            $http
        );

        $geocoder->geocode('Negril');

        $request = $http->requests[0];

        $this->assertSame('Acme Directory/2 (+https://acme.example)', $request['headers']['User-Agent']);

        parse_str((string) parse_url($request['url'], PHP_URL_QUERY), $query);

        $this->assertSame('ops@acme.example', $query['email']);
    }

    public function test_auto_prefers_a_configured_google(): void
    {
        $geocoders = new Geocoders(
            array(
                $this->google(new RecordingHttp(), 'test-key'),
                $this->nominatim(new RecordingHttp()),
            )
        );

        $this->assertSame('google', $geocoders->resolve(Geocoders::AUTO)->id());
        $this->assertSame('google', $geocoders->resolve('google')->id());
        $this->assertSame('nominatim', $geocoders->resolve('nominatim')->id());
    }

    public function test_auto_falls_back_to_nominatim_without_a_google_key(): void
    {
        $geocoders = new Geocoders(
            array(
                $this->google(new RecordingHttp(), ''),
                $this->nominatim(new RecordingHttp()),
            )
        );

        $this->assertSame('nominatim', $geocoders->resolve(Geocoders::AUTO)->id());
    }

    public function test_an_unknown_geocoder_is_a_caller_error(): void
    {
        $geocoders = new Geocoders(array($this->nominatim(new RecordingHttp())));

        $this->expectException(\InvalidArgumentException::class);

        $geocoders->resolve('bing');
    }

    private function google(RecordingHttp $http, string $key = 'test-key'): GoogleGeocoder
    {
        return new GoogleGeocoder(
            new ArraySettingsStore('' === $key ? array() : array('google_places_api_key' => $key)),
            $http
        );
    }

    private function nominatim(RecordingHttp $http): NominatimGeocoder
    {
        return new NominatimGeocoder(
            new ArraySettingsStore(array()),
            $http,
            NominatimGeocoder::ENDPOINT,
            static function (float $seconds): void {
            }
        );
    }
}
