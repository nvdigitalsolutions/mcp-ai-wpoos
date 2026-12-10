<?php

/**
 * Google Maps Geocoding.
 *
 * Geocoding has no "New" variant: `maps.googleapis.com/maps/api/geocode/json`
 * is still the documented surface, unlike Places. The response is the legacy
 * envelope — HTTP 200 with a `status` of `OK`, `ZERO_RESULTS` or an error code
 * — so the status is classified here rather than left to each caller.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Google;

use Nvoos\Core\Domain\Contract\GeocoderInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\ValueObject\GeoPoint;

final class GoogleGeocoder implements GeocoderInterface
{
    public const ENDPOINT = 'https://maps.googleapis.com/maps/api/geocode/json';

    /**
     * Statuses that mean "no result", not "the service failed".
     *
     * `ZERO_RESULTS` is a fact about the address; `OVER_QUERY_LIMIT` and
     * `REQUEST_DENIED` are facts about the run.
     */
    public const EMPTY_STATUSES = array('ZERO_RESULTS');

    public function __construct(
        private readonly SettingsStoreInterface $settings,
        private readonly HttpClientInterface $http,
        private readonly string $endpoint = self::ENDPOINT,
    ) {
    }

    public function id(): string
    {
        return 'google';
    }

    public function label(): string
    {
        return 'Google Maps';
    }

    public function isConfigured(): bool
    {
        return '' !== $this->apiKey();
    }

    public function geocode(string $address): ?GeoPoint
    {
        $address = trim($address);
        $key     = $this->apiKey();

        if ('' === $address || '' === $key) {
            return null;
        }

        $url = $this->endpoint . '?' . http_build_query(
            array(
                'address' => $address,
                'key'     => $key,
            )
        );

        $response = $this->http->send(
            'GET',
            $url,
            array('Accept' => 'application/json')
        );

        if ($response->statusCode >= 400) {
            throw new \RuntimeException('Google Geocoding returned HTTP ' . $response->statusCode . '.');
        }

        $decoded = json_decode($response->body, true);

        if (! is_array($decoded)) {
            throw new \RuntimeException('Google Geocoding returned a non-JSON response.');
        }

        $status = isset($decoded['status']) && is_scalar($decoded['status']) ? (string) $decoded['status'] : '';

        if (in_array($status, self::EMPTY_STATUSES, true)) {
            return null;
        }

        if ('OK' !== $status) {
            $message = isset($decoded['error_message']) && is_scalar($decoded['error_message'])
                ? trim((string) $decoded['error_message'])
                : 'Google Geocoding refused the request (' . $status . ').';

            throw new \RuntimeException($message);
        }

        $location = $decoded['results'][0]['geometry']['location'] ?? null;

        if (! is_array($location) || ! is_numeric($location['lat'] ?? null) || ! is_numeric($location['lng'] ?? null)) {
            return null;
        }

        try {
            return new GeoPoint((float) $location['lat'], (float) $location['lng']);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * The Google key: the Places key first, the shared key second.
     */
    private function apiKey(): string
    {
        $key = $this->settings->get(GooglePlacesClient::SETTINGS_KEY, '');

        if (is_scalar($key) && '' !== trim((string) $key)) {
            return trim((string) $key);
        }

        $shared = $this->settings->getApiKey(GooglePlacesClient::PROVIDER_KEY);

        return null === $shared ? '' : trim($shared);
    }
}
