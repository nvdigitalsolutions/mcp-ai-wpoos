<?php

/**
 * Nominatim (OpenStreetMap) geocoding, inside the usage policy.
 *
 * The Nominatim Usage Policy is not advisory, and a client that ignores it gets
 * its whole application blocked:
 *
 *  - **an absolute maximum of one request per second**, summed over all users
 *    of the application — this class spaces its own calls and is bound as a
 *    singleton, so one process honours it; a multi-process host must back the
 *    spacing with its cache or queue;
 *  - **a User-Agent identifying the application** — library defaults are
 *    rejected, so the default is a product string and an operator may set
 *    `nominatim_user_agent` to name their own deployment;
 *  - **results must be cached** — an address that resolved is not asked again
 *    for the lifetime of the instance;
 *  - **no bulk geocoding** — a directory operator with thousands of listings
 *    should configure Google, not hammer a volunteer service. The tool batches
 *    at most 50 per call, and the operator chooses the provider.
 *
 * Attribution is required by the ODbL licence; a surface rendering these
 * coordinates must credit OpenStreetMap contributors. This class performs the
 * lookup and cannot enforce a credit, so the requirement is recorded here and
 * in the readiness manifest.
 *
 * @package Nvoos\Core
 * @since   3.3.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Geocoding;

use Nvoos\Core\Domain\Contract\GeocoderInterface;
use Nvoos\Core\Domain\Contract\HttpClientInterface;
use Nvoos\Core\Domain\Contract\SettingsStoreInterface;
use Nvoos\Core\Domain\ValueObject\GeoPoint;

final class NominatimGeocoder implements GeocoderInterface
{
    public const ENDPOINT = 'https://nominatim.openstreetmap.org/search';

    /** The policy's ceiling: one request per second, for the whole application. */
    public const MIN_INTERVAL_SECONDS = 1.0;

    /** A product string that names the application, as the policy requires. */
    public const USER_AGENT = 'NVoOS-Places/3.3 (+https://nvoos.pro; places toolkit)';

    /** @var array<string, GeoPoint|null> */
    private array $cache = array();

    private ?float $lastRequestAt = null;

    /**
     * @param \Closure(float): void|null $sleep Test seam; defaults to `usleep()`.
     */
    public function __construct(
        private readonly SettingsStoreInterface $settings,
        private readonly HttpClientInterface $http,
        private readonly string $endpoint = self::ENDPOINT,
        private readonly ?\Closure $sleep = null,
    ) {
    }

    public function id(): string
    {
        return 'nominatim';
    }

    public function label(): string
    {
        return 'OpenStreetMap (Nominatim)';
    }

    public function isConfigured(): bool
    {
        // No credential: the policy asks for an identifying contact, not a key.
        return true;
    }

    public function geocode(string $address): ?GeoPoint
    {
        $address = trim($address);

        if ('' === $address) {
            return null;
        }

        $key = strtolower($address);

        if (array_key_exists($key, $this->cache)) {
            return $this->cache[ $key ];
        }

        $this->throttle();

        $params = array(
            'q'      => $address,
            'format' => 'jsonv2',
            'limit'  => 1,
        );

        $email = $this->setting('nominatim_email');

        if ('' !== $email) {
            // The policy asks for a contact address when an application sends a
            // larger number of requests; sending one is never wrong.
            $params['email'] = $email;
        }

        $response = $this->http->send(
            'GET',
            $this->endpoint . '?' . http_build_query($params),
            array(
                'User-Agent'      => $this->userAgent(),
                'Accept'          => 'application/json',
                'Accept-Language' => 'en',
            )
        );

        if ($response->statusCode >= 400) {
            throw new \RuntimeException('Nominatim returned HTTP ' . $response->statusCode . '.');
        }

        $decoded = json_decode($response->body, true);

        if (! is_array($decoded)) {
            throw new \RuntimeException('Nominatim returned a non-JSON response.');
        }

        $first = $decoded[0] ?? null;

        if (! is_array($first) || ! is_numeric($first['lat'] ?? null) || ! is_numeric($first['lon'] ?? null)) {
            return $this->cache[ $key ] = null;
        }

        try {
            return $this->cache[ $key ] = new GeoPoint((float) $first['lat'], (float) $first['lon']);
        } catch (\InvalidArgumentException) {
            return $this->cache[ $key ] = null;
        }
    }

    /**
     * Space this call from the previous one by the policy interval.
     */
    private function throttle(): void
    {
        $now = microtime(true);

        if (null !== $this->lastRequestAt) {
            $wait = self::MIN_INTERVAL_SECONDS - ( $now - $this->lastRequestAt );

            if ($wait > 0) {
                $sleep = $this->sleep;

                if (null === $sleep) {
                    usleep((int) ceil($wait * 1000000));
                } else {
                    $sleep($wait);
                }
            }
        }

        $this->lastRequestAt = microtime(true);
    }

    private function userAgent(): string
    {
        $configured = $this->setting('nominatim_user_agent');

        return '' !== $configured ? $configured : self::USER_AGENT;
    }

    private function setting(string $key): string
    {
        $value = $this->settings->get($key, '');

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
