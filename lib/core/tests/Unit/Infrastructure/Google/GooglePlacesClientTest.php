<?php

/**
 * The Places API (New) client.
 *
 * What is pinned: the endpoint, the authentication header, an explicit field
 * mask (never `*`), the current `pageSize` parameter, the enum-to-integer
 * price translation, the address-component mapping, and the error
 * classification that the legacy API hid inside a 200 body.
 *
 * @package Nvoos\Core\Tests
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Tests\Unit\Infrastructure\Google;

use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Error\GooglePlacesApiException;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Infrastructure\Google\GooglePlacesClient;
use Nvoos\Core\Tests\Support\ArraySettingsStore;
use Nvoos\Core\Tests\Support\RecordingHttp;
use PHPUnit\Framework\TestCase;

final class GooglePlacesClientTest extends TestCase
{
    private const PLACE = array(
        'id'               => 'ChIJ1',
        'displayName'      => array('text' => 'Rick\'s Cafe', 'languageCode' => 'en'),
        'formattedAddress' => '123 West End Rd, Negril, Jamaica',
        'addressComponents' => array(
            array('longText' => '123', 'shortText' => '123', 'types' => array('street_number')),
            array('longText' => 'West End Road', 'shortText' => 'West End Rd', 'types' => array('route')),
            array('longText' => 'Negril', 'shortText' => 'Negril', 'types' => array('locality', 'political')),
            array('longText' => 'Westmoreland Parish', 'shortText' => 'Westmoreland', 'types' => array('administrative_area_level_1')),
            array('longText' => 'Jamaica', 'shortText' => 'JM', 'types' => array('country', 'political')),
            array('longText' => '1234', 'shortText' => '1234', 'types' => array('postal_code')),
        ),
        'location'          => array('latitude' => 18.36, 'longitude' => -78.16),
        'rating'            => 4.5,
        'userRatingCount'   => 1200,
        'priceLevel'        => 'PRICE_LEVEL_MODERATE',
        'types'             => array('restaurant', 'food'),
        'nationalPhoneNumber' => '+1 876-000-0000',
        'websiteUri'        => 'https://ricks.example/',
    );

    public function test_search_text_uses_the_new_endpoint_with_an_explicit_mask(): void
    {
        $http   = new RecordingHttp( array( $this->json( array( 'places' => array( self::PLACE ) ) ) ) );
        $client = $this->client( $http );

        $client->searchText(
            'restaurants in Negril',
            new GeoPoint( 18.3, -78.3 ),
            1200,
            'restaurant',
            99
        );

        $request = $http->requests[0];

        $this->assertSame( 'POST', $request['method'] );
        $this->assertSame( 'https://places.googleapis.com/v1/places:searchText', $request['url'] );
        $this->assertSame( 'test-key', $request['headers']['X-Goog-Api-Key'] );
        $this->assertSame( GooglePlacesClient::SEARCH_MASK, $request['headers']['X-Goog-FieldMask'] );
        $this->assertStringNotContainsString( '*', $request['headers']['X-Goog-FieldMask'] );

        $body = json_decode( (string) $request['body'], true );

        $this->assertSame( 'restaurants in Negril', $body['textQuery'] );
        $this->assertSame( 20, $body['pageSize'] );
        $this->assertSame( 1200.0, (float) $body['locationBias']['circle']['radius'] );
        $this->assertSame( 18.3, $body['locationBias']['circle']['center']['latitude'] );
        $this->assertSame( 'restaurant', $body['includedType'] );
        $this->assertTrue( $body['strictTypeFiltering'] );
        $this->assertArrayNotHasKey( 'maxResultCount', $body );
    }

    public function test_search_clamps_the_radius_to_the_api_ceiling(): void
    {
        $http   = new RecordingHttp( array( $this->json( array() ) ) );
        $client = $this->client( $http );

        $client->searchText( 'cafes', new GeoPoint( 1.0, 2.0 ), 999999 );

        $body = json_decode( (string) $http->requests[0]['body'], true );

        $this->assertSame( 50000.0, (float) $body['locationBias']['circle']['radius'] );
    }

    public function test_search_normalises_every_row(): void
    {
        $http   = new RecordingHttp( array( $this->json( array( 'places' => array( self::PLACE ) ) ) ) );
        $client = $this->client( $http );

        $rows = $client->searchText( 'ricks' );

        $this->assertCount( 1, $rows );

        $row = $rows[0];

        $this->assertSame( 'ChIJ1', $row['googlePlaceId'] );
        $this->assertSame( 'Rick\'s Cafe', $row['name'] );
        $this->assertSame( '123 West End Rd, Negril, Jamaica', $row['formattedAddress'] );
        $this->assertSame( '123 West End Rd', $row['address']['street'] );
        $this->assertSame( 'Negril', $row['address']['city'] );
        $this->assertSame( 'Westmoreland', $row['address']['state'] );
        $this->assertSame( 'JM', $row['address']['country'] );
        $this->assertSame( 18.36, $row['coordinates']['latitude'] );
        $this->assertSame( 4.5, $row['rating'] );
        $this->assertSame( 1200, $row['reviewsCount'] );
        $this->assertSame( 2, $row['priceLevel'] );
        $this->assertSame( array( 'restaurant', 'food' ), $row['types'] );
        $this->assertSame( '+1 876-000-0000', $row['phone'] );
        $this->assertSame( 'https://ricks.example/', $row['website'] );
    }

    public function test_an_unrepresentable_price_level_is_omitted_not_zeroed(): void
    {
        $place              = self::PLACE;
        $place['priceLevel'] = 'PRICE_LEVEL_FREE';

        $http   = new RecordingHttp( array( $this->json( array( 'places' => array( $place ) ) ) ) );
        $client = $this->client( $http );

        $rows = $client->searchText( 'parks' );

        $this->assertArrayNotHasKey( 'priceLevel', $rows[0] );
    }

    public function test_search_nearby_restricts_rather_than_biases(): void
    {
        $http   = new RecordingHttp( array( $this->json( array() ) ) );
        $client = $this->client( $http );

        $client->searchNearby( 18.3, -78.3, 800, 'cafe', 5 );

        $request = $http->requests[0];

        $this->assertSame( 'https://places.googleapis.com/v1/places:searchNearby', $request['url'] );

        $body = json_decode( (string) $request['body'], true );

        $this->assertSame( 5, $body['maxResultCount'] );
        $this->assertArrayNotHasKey( 'pageSize', $body );
        $this->assertSame( 800.0, (float) $body['locationRestriction']['circle']['radius'] );
        $this->assertSame( array( 'cafe' ), $body['includedTypes'] );
    }

    public function test_details_maps_the_toolkit_fields_to_the_mask(): void
    {
        $http = new RecordingHttp(
            array(
                $this->json(
                    array(
                        'id'                  => 'ChIJ1',
                        'nationalPhoneNumber' => '+1 876-000-0000',
                        'websiteUri'          => 'https://ricks.example/',
                        'rating'              => 4.2,
                        'userRatingCount'     => 9,
                    )
                ),
            )
        );

        $client = $this->client( $http );

        $row = $client->details( 'places/ChIJ1', array( 'phone', 'website', 'rating', 'reviews' ) );

        $request = $http->requests[0];

        $this->assertSame( 'GET', $request['method'] );
        $this->assertSame( 'https://places.googleapis.com/v1/places/ChIJ1?languageCode=en', $request['url'] );
        $this->assertSame( 'nationalPhoneNumber,websiteUri,rating,userRatingCount', $request['headers']['X-Goog-FieldMask'] );

        $this->assertSame( '+1 876-000-0000', $row['phone'] );
        $this->assertSame( 'https://ricks.example/', $row['website'] );
        $this->assertSame( 4.2, $row['rating'] );
        $this->assertSame( 9, $row['reviewsCount'] );
    }

    public function test_details_fetches_nothing_when_no_supported_field_was_asked_for(): void
    {
        $http   = new RecordingHttp();
        $client = $this->client( $http );

        $this->assertNull( $client->details( 'ChIJ1', array( 'reviews', 'generativeSummary' ) ) );
        $this->assertSame( array(), $http->requests );
    }

    public function test_details_returns_null_when_the_place_is_gone(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(
                    404,
                    '{"error":{"code":404,"message":"Place not found.","status":"NOT_FOUND"}}'
                ),
            )
        );

        $client = $this->client( $http );

        $this->assertNull( $client->details( 'ChIJgone', array( 'phone' ) ) );
    }

    public function test_a_permission_denied_is_classified(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(
                    403,
                    '{"error":{"code":403,"message":"Places API (New) is not enabled","status":"PERMISSION_DENIED"}}'
                ),
            )
        );

        $client = $this->client( $http );

        try {
            $client->searchText( 'anything' );
            $this->fail( 'A permission failure must throw.' );
        } catch ( GooglePlacesApiException $error ) {
            $this->assertSame( 'google_places_auth_failed', $error->errorCode );
            $this->assertSame( 'PERMISSION_DENIED', $error->apiCode );
            $this->assertSame( 403, $error->statusCode );
            $this->assertSame( 'Places API (New) is not enabled', $error->getMessage() );
            $this->assertFalse( $error->isTransient() );
        }
    }

    public function test_a_rate_limit_keeps_its_retry_after(): void
    {
        $http = new RecordingHttp(
            array(
                new HttpResponse(
                    429,
                    '{"error":{"code":429,"status":"RESOURCE_EXHAUSTED"}}',
                    array( 'Retry-After' => '30' )
                ),
            )
        );

        $client = $this->client( $http );

        try {
            $client->searchText( 'anything' );
            $this->fail( 'A rate limit must throw.' );
        } catch ( GooglePlacesApiException $error ) {
            $this->assertSame( 'google_places_rate_limited', $error->errorCode );
            $this->assertSame( 30, $error->retryAfter );
            $this->assertTrue( $error->isTransient() );
        }
    }

    public function test_a_missing_key_refuses_before_the_socket(): void
    {
        $http   = new RecordingHttp();
        $client = new GooglePlacesClient( new ArraySettingsStore( array() ), $http );

        $this->assertFalse( $client->isConfigured() );
        $this->assertSame( array(), $http->requests );

        try {
            $client->searchText( 'anything' );
            $this->fail( 'A missing key must throw.' );
        } catch ( GooglePlacesApiException $error ) {
            $this->assertSame( 'google_places_missing_key', $error->errorCode );
            $this->assertSame( array(), $http->requests );
        }
    }

    public function test_the_shared_google_key_is_the_fallback(): void
    {
        $http   = new RecordingHttp( array( $this->json( array() ) ) );
        $client = new GooglePlacesClient(
            new ArraySettingsStore( array( 'google' => 'shared-key' ) ),
            $http
        );

        $this->assertTrue( $client->isConfigured() );

        $client->searchText( 'anything' );

        $this->assertSame( 'shared-key', $http->requests[0]['headers']['X-Goog-Api-Key'] );
    }

    private function client(RecordingHttp $http): GooglePlacesClient
    {
        return new GooglePlacesClient(
            new ArraySettingsStore( array( 'google_places_api_key' => 'test-key' ) ),
            $http
        );
    }

    private function json(array $body): HttpResponse
    {
        return new HttpResponse( 200, (string) json_encode( $body ) );
    }
}
