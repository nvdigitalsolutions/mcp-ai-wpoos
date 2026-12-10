<?php

/**
 * Google Places API (New) over the core HTTP contract.
 *
 * Port of the search/details half of `WP_MCP_AI_Google_Maps_Client` as the
 * Places toolkit used it (Proposal 164 §164.192).
 *
 * ## Corrections against the reference
 *
 * 1. **Places API (New), not the legacy maps.googleapis.com surface.** The
 *    legacy endpoints answer HTTP 200 with a `status` in the body and are
 *    superseded; New uses `places:searchText`, `places:searchNearby` and
 *    `places/{id}`, authenticates with `X-Goog-Api-Key`, and requires an
 *    explicit `X-Goog-FieldMask`.
 * 2. **The field mask is the bill.** New prices a call by the highest-SKU field
 *    in the mask (`addressComponents` is Pro; `rating` and `priceLevel` are
 *    Enterprise). Only the fields the caller asked for are requested, and `*`
 *    is never sent.
 * 3. **`pageSize` is current; `maxResultCount` is deprecated** on Text Search
 *    and is kept only where Nearby Search still documents it.
 * 4. **`priceLevel` is an enum string**, not an integer: `PRICE_LEVEL_MODERATE`
 *    becomes 2. `PRICE_LEVEL_FREE` and `PRICE_LEVEL_UNSPECIFIED` become null
 *    because the aggregate's 1–4 scale cannot represent them — mapping free to
 *    1 would make a free listing look like the cheapest paid one.
 * 5. **Errors are HTTP errors now.** A `PERMISSION_DENIED` arrives as 403 with
 *    `error.status`, so it is classified rather than parsed out of a 200 body.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Google;

use Nvoos\Core\Domain\Contract\GooglePlacesClientInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\Entity\HttpResponse;
use Nvoos\Core\Domain\Error\GooglePlacesApiException;
use Nvoos\Core\Domain\ValueObject\GeoPoint;

final class GooglePlacesClient implements GooglePlacesClientInterface
{
    public const API_BASE = 'https://places.googleapis.com/v1';

    /** The settings key the operator configures. */
    public const SETTINGS_KEY = 'google_places_api_key';

    /** The provider whose shared key is the fallback. */
    public const PROVIDER_KEY = 'google';

    /** Results per page, which the API caps at 20 on both search endpoints. */
    public const MAX_LIMIT = 20;

    /** The largest radius either endpoint accepts, in metres. */
    public const MAX_RADIUS = 50000;

    /**
     * The mask a search row needs.
     *
     * `places.id` alone is the Essentials ID-only SKU; the rest is Pro
     * (`addressComponents`, `location`, `types`, `displayName`) plus Enterprise
     * (`rating`, `priceLevel`, `userRatingCount`). The toolkit stores all of
     * them, so the call bills at Enterprise by design rather than by accident.
     */
    public const SEARCH_MASK = 'places.id,places.displayName,places.formattedAddress,places.addressComponents,places.location,places.types,places.rating,places.priceLevel,places.userRatingCount';

    /**
     * Toolkit field → API field mask.
     *
     * A closed map is the enforcement: a caller asks for `phone`, never for
     * `internationalPhoneNumber` or `reviews`, so the mask cannot widen.
     *
     * @var array<string, string>
     */
    public const DETAIL_FIELDS = array(
        'place_id'    => 'id',
        'rating'      => 'rating,userRatingCount',
        'phone'       => 'nationalPhoneNumber',
        'website'     => 'websiteUri',
        'price_level' => 'priceLevel',
    );

    /**
     * The API's price enum → the aggregate's 1–4 scale.
     *
     * @var array<string, int>
     */
    public const PRICE_LEVELS = array(
        'PRICE_LEVEL_INEXPENSIVE'    => 1,
        'PRICE_LEVEL_MODERATE'       => 2,
        'PRICE_LEVEL_EXPENSIVE'      => 3,
        'PRICE_LEVEL_VERY_EXPENSIVE' => 4,
    );

    /**
     * HTTP status and Google `error.status` → core code and default message.
     *
     * @var array<int|string, array{0: string, 1: string}>
     */
    public const ERRORS = array(
        '400'                          => array('google_places_invalid_request', 'Google Places rejected the request.'),
        '400 INVALID_ARGUMENT'         => array('google_places_invalid_request', 'Google Places rejected the request as invalid.'),
        '401'                          => array('google_places_auth_failed', 'Google Places did not accept the API key.'),
        '401 UNAUTHENTICATED'          => array('google_places_auth_failed', 'Google Places did not accept the API key.'),
        '403'                          => array('google_places_auth_failed', 'Google Places refused the API key.'),
        '403 PERMISSION_DENIED'        => array('google_places_auth_failed', 'The API key is not enabled for Places API (New).'),
        '404'                          => array('google_places_not_found', 'That Google place no longer exists.'),
        '404 NOT_FOUND'                => array('google_places_not_found', 'That Google place no longer exists.'),
        '429'                          => array('google_places_rate_limited', 'Google Places rate limit exceeded.'),
        '429 RESOURCE_EXHAUSTED'       => array('google_places_rate_limited', 'The Google Places quota is exhausted.'),
        '500'                          => array('google_places_unavailable', 'Google Places is temporarily unavailable.'),
        '503'                          => array('google_places_unavailable', 'Google Places is temporarily unavailable.'),
        '503 UNAVAILABLE'              => array('google_places_unavailable', 'Google Places is temporarily unavailable.'),
    );

    public function __construct(
        private readonly SettingsStoreInterface $settings,
        private readonly HttpClientInterface $http,
        private readonly string $baseUrl = self::API_BASE,
    ) {
    }

    public function isConfigured(): bool
    {
        return '' !== $this->apiKey();
    }

    public function searchText(
        string $query,
        ?GeoPoint $bias = null,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array {
        $body = array(
            'textQuery'    => $query,
            'pageSize'     => $this->limit($limit),
            'languageCode' => $this->language($language),
        );

        if (null !== $bias) {
            $body['locationBias'] = $this->circle($bias->latitude, $bias->longitude, $radiusMetres);
        }

        $type = null === $type ? '' : trim($type);

        if ('' !== $type) {
            // `includedType` biases by default; the operator asked for a filter,
            // so the request asks for the filter the reference meant.
            $body['includedType']       = $type;
            $body['strictTypeFiltering'] = true;
        }

        return $this->rows($this->request('POST', '/places:searchText', self::SEARCH_MASK, $body));
    }

    public function searchNearby(
        float $latitude,
        float $longitude,
        int $radiusMetres = 1500,
        ?string $type = null,
        int $limit = 20,
        string $language = 'en',
    ): array {
        $body = array(
            'maxResultCount'      => $this->limit($limit),
            'locationRestriction' => $this->circle($latitude, $longitude, $radiusMetres),
            'languageCode'        => $this->language($language),
        );

        $type = null === $type ? '' : trim($type);

        if ('' !== $type) {
            $body['includedTypes'] = array($type);
        }

        return $this->rows($this->request('POST', '/places:searchNearby', self::SEARCH_MASK, $body));
    }

    public function details(string $placeId, array $fields, string $language = 'en'): ?array
    {
        $mask = array();

        foreach ($fields as $field) {
            $field = is_string($field) ? strtolower(trim($field)) : '';

            if (isset(self::DETAIL_FIELDS[ $field ])) {
                $mask[] = self::DETAIL_FIELDS[ $field ];
            }
        }

        if (array() === $mask) {
            // Nothing was asked for, so nothing is fetched. Sending an empty
            // mask would be an error, and sending `*` would bill for the lot.
            return null;
        }

        $id = preg_replace('#^places/#', '', trim($placeId)) ?? trim($placeId);

        try {
            $body = $this->request(
                'GET',
                '/places/' . rawurlencode($id),
                implode(',', $mask),
                array('languageCode' => $this->language($language))
            );
        } catch (GooglePlacesApiException $error) {
            // A place that Google no longer holds is a normal answer for a
            // batch run over stale ids, not a failure of the run.
            if ('google_places_not_found' === $error->errorCode) {
                return null;
            }

            throw $error;
        }

        return array() === $body ? null : $this->row($body);
    }

    /**
     * Send one authenticated request and return the decoded body.
     *
     * @param array<string, mixed> $body Query parameters (GET) or JSON body (POST).
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, string $mask, array $body): array
    {
        $key = $this->apiKey();

        if ('' === $key) {
            // Refuse before the socket: a request with an empty key would come
            // back as an opaque 403 and read like a permissions problem.
            throw new GooglePlacesApiException(
                'Google Places API key not configured.',
                'google_places_missing_key'
            );
        }

        $url = rtrim($this->baseUrl, '/') . $path;

        $headers = array(
            'X-Goog-Api-Key'    => $key,
            'X-Goog-FieldMask'  => $mask,
            'Accept'            => 'application/json',
        );

        $payload = null;

        if ('GET' === $method) {
            $url .= '?' . http_build_query($body);
        } else {
            $headers['Content-Type'] = 'application/json';
            $encoded                 = json_encode($body);

            if (false === $encoded) {
                throw new GooglePlacesApiException(
                    'The Google Places request could not be encoded.',
                    'google_places_invalid_request'
                );
            }

            $payload = $encoded;
        }

        try {
            $response = $this->http->send($method, $url, $headers, $payload);
        } catch (\Throwable $error) {
            throw new GooglePlacesApiException(
                'Google Places request failed: ' . $error->getMessage(),
                'google_places_request_failed',
                0,
                '',
                0,
                array(),
                $error
            );
        }

        $decoded = $this->decode($response);

        if ($response->statusCode >= 400) {
            $this->raise($response, $decoded);
        }

        return $decoded;
    }

    /**
     * The `places[]` rows of a search response, normalised.
     *
     * @param array<string, mixed> $decoded Response body.
     *
     * @return list<array<string, mixed>>
     */
    private function rows(array $decoded): array
    {
        $places = $decoded['places'] ?? array();

        if (! is_array($places)) {
            return array();
        }

        $rows = array();

        foreach ($places as $place) {
            if (is_array($place)) {
                $rows[] = $this->row($place);
            }
        }

        return $rows;
    }

    /**
     * Normalise one API `Place` into the contract's row.
     *
     * Absent fields are omitted rather than nulled, so a caller can tell "was
     * not requested" from "Google has no value" — which matters when deciding
     * whether to ask for the details lookup at all.
     *
     * @param array<string, mixed> $place API place object.
     *
     * @return array<string, mixed>
     */
    private function row(array $place): array
    {
        $row = array();

        $id = $this->text($place, 'id');

        if ('' !== $id) {
            $row['googlePlaceId'] = $id;
        }

        $name = is_array($place['displayName'] ?? null) ? $this->text($place['displayName'], 'text') : '';

        if ('' !== $name) {
            $row['name'] = $name;
        }

        $formatted = $this->text($place, 'formattedAddress');

        if ('' !== $formatted) {
            $row['formattedAddress'] = $formatted;
        }

        $address = $this->address($place['addressComponents'] ?? null);

        if (null !== $address) {
            $row['address'] = $address;
        }

        $coordinates = $this->coordinates($place['location'] ?? null);

        if (null !== $coordinates) {
            $row['coordinates'] = $coordinates->toArray();
        }

        if (isset($place['rating']) && is_numeric($place['rating'])) {
            $row['rating'] = (float) $place['rating'];
        }

        if (isset($place['userRatingCount']) && is_numeric($place['userRatingCount'])) {
            $row['reviewsCount'] = max(0, (int) $place['userRatingCount']);
        }

        if (isset($place['priceLevel']) && is_string($place['priceLevel'])) {
            $row['priceLevel'] = self::PRICE_LEVELS[ $place['priceLevel'] ] ?? null;

            if (null === $row['priceLevel']) {
                unset($row['priceLevel']);
            }
        }

        if (isset($place['types']) && is_array($place['types'])) {
            $row['types'] = array_values(array_map('strval', array_filter($place['types'], 'is_scalar')));
        }

        $phone = $this->text($place, 'nationalPhoneNumber');

        if ('' !== $phone) {
            $row['phone'] = $phone;
        }

        $website = $this->text($place, 'websiteUri');

        if ('' !== $website) {
            $row['website'] = $website;
        }

        return $row;
    }

    /**
     * The postal parts of the API's `addressComponents`.
     *
     * Google returns components in a flat list keyed by type, in no useful
     * order. The street line is assembled as `street_number route`, which is
     * the order a reader expects and the order the aggregate's `formatted()`
     * renders.
     *
     * @param mixed $components Raw `addressComponents`.
     *
     * @return array{street: string|null, city: string|null, state: string|null, postalCode: string|null, country: string|null}|null
     */
    private function address(mixed $components): ?array
    {
        if (! is_array($components)) {
            return null;
        }

        $parts = array();

        foreach ($components as $component) {
            if (! is_array($component) || ! is_array($component['types'] ?? null)) {
                continue;
            }

            $long  = $this->text($component, 'longText');
            $short = $this->text($component, 'shortText');
            $value = '' !== $long ? $long : $short;

            if ('' === $value) {
                continue;
            }

            foreach ($component['types'] as $type) {
                if (is_string($type) && ! isset($parts[ $type ])) {
                    $parts[ $type ] = '' !== $short ? $short : $value;
                }
            }
        }

        $number = $parts['street_number'] ?? '';
        $route  = $parts['route'] ?? '';

        $street = trim($number . ' ' . $route);

        $city = $parts['locality']
            ?? $parts['postal_town']
            ?? $parts['administrative_area_level_3']
            ?? '';

        $address = array(
            'street'     => '' !== $street ? $street : null,
            'city'       => '' !== $city ? $city : null,
            'state'      => $parts['administrative_area_level_1'] ?? null,
            'postalCode' => $parts['postal_code'] ?? null,
            'country'    => $parts['country'] ?? null,
        );

        foreach ($address as $value) {
            if (null !== $value) {
                return $address;
            }
        }

        return null;
    }

    /**
     * A `location` object as a point, or null when it is absent or invalid.
     *
     * @param mixed $location Raw `location`.
     */
    private function coordinates(mixed $location): ?GeoPoint
    {
        if (! is_array($location)) {
            return null;
        }

        $latitude  = $location['latitude'] ?? null;
        $longitude = $location['longitude'] ?? null;

        if (! is_numeric($latitude) || ! is_numeric($longitude)) {
            return null;
        }

        try {
            return new GeoPoint((float) $latitude, (float) $longitude);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * A circle for `locationBias` / `locationRestriction`.
     *
     * @return array{circle: array{center: array{latitude: float, longitude: float}, radius: float}}
     */
    private function circle(float $latitude, float $longitude, int $radiusMetres): array
    {
        return array(
            'circle' => array(
                'center' => array(
                    'latitude'  => $latitude,
                    'longitude' => $longitude,
                ),
                'radius' => (float) max(1, min(self::MAX_RADIUS, $radiusMetres)),
            ),
        );
    }

    /**
     * Decode a response body, refusing a non-JSON payload.
     *
     * @return array<string, mixed>
     */
    private function decode(HttpResponse $response): array
    {
        $body    = trim($response->body);
        $decoded = '' === $body ? array() : json_decode($body, true);

        if (! is_array($decoded)) {
            throw new GooglePlacesApiException(
                'Google Places returned a non-JSON response.',
                'google_places_bad_response',
                $response->statusCode
            );
        }

        return $decoded;
    }

    /**
     * Throw the classified exception for an error response.
     *
     * @param array<string, mixed> $decoded Decoded body.
     */
    private function raise(HttpResponse $response, array $decoded): never
    {
        $error  = is_array($decoded['error'] ?? null) ? $decoded['error'] : array();
        $status = is_scalar($error['status'] ?? null) ? (string) $error['status'] : '';
        $code   = $response->statusCode;

        [ $errorCode, $text ] = self::ERRORS[ $code . ' ' . $status ]
            ?? self::ERRORS[ (string) $code ]
            ?? array('google_places_api_error', 'Google Places returned an error.');

        $detail = is_scalar($error['message'] ?? null) ? trim((string) $error['message']) : '';

        throw new GooglePlacesApiException(
            '' !== $detail ? $detail : $text,
            $errorCode,
            $code,
            $status,
            $this->retryAfter($response),
            $decoded
        );
    }

    /**
     * The seconds the server asked the caller to wait.
     */
    private function retryAfter(HttpResponse $response): int
    {
        foreach ($response->headers as $key => $value) {
            if (is_string($key) && 'retry-after' === strtolower($key)) {
                $retry = is_array($value) ? (string) reset($value) : (string) $value;

                return is_numeric(trim($retry)) ? max(0, (int) trim($retry)) : 0;
            }
        }

        return 0;
    }

    /**
     * The configured key: the Places key first, the shared Google key second.
     */
    private function apiKey(): string
    {
        $key = $this->settings->get(self::SETTINGS_KEY, '');

        if (is_scalar($key) && '' !== trim((string) $key)) {
            return trim((string) $key);
        }

        $shared = $this->settings->getApiKey(self::PROVIDER_KEY);

        return null === $shared ? '' : trim($shared);
    }

    private function limit(int $limit): int
    {
        return max(1, min(self::MAX_LIMIT, $limit));
    }

    private function language(string $language): string
    {
        $language = strtolower(trim($language));

        return '' === $language ? 'en' : $language;
    }

    /**
     * One scalar member as a trimmed string.
     *
     * @param array<string, mixed> $row Raw object.
     */
    private function text(array $row, string $key): string
    {
        return isset($row[ $key ]) && is_scalar($row[ $key ]) ? trim((string) $row[ $key ]) : '';
    }
}
