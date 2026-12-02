<?php

/**
 * A place's outbound profiles.
 *
 * One object because every surface that shows "find them online" needs the same
 * set, and because a partner URL is a fact about the place, not a provider
 * setting. The partner **ids** live on the `Place` entity; these are the URLs a
 * visitor may be sent to.
 *
 * `tripadvisor`, `booking` and `ubereats` are provider surfaces, not social
 * accounts, but they belong here for the same reason: they are the place's
 * presence elsewhere, distinct from the provider client that may enrich them.
 *
 * Blank strings become null in the constructor, so a caller never has to
 * distinguish "absent" from "empty".
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceSocials implements \JsonSerializable
{
    public ?string $facebook;
    public ?string $instagram;
    public ?string $twitter;
    public ?string $youtube;
    public ?string $tripadvisor;
    public ?string $google;
    public ?string $booking;
    public ?string $ubereats;

    /**
     * @param string|null $facebook   Facebook profile or page URL.
     * @param string|null $instagram  Instagram profile URL.
     * @param string|null $twitter    X/Twitter profile URL.
     * @param string|null $youtube    YouTube channel URL.
     * @param string|null $tripadvisor Tripadvisor listing URL.
     * @param string|null $google     Google Maps / business profile URL.
     * @param string|null $booking    Booking.com property URL.
     * @param string|null $ubereats   Uber Eats store URL.
     *
     * Blank strings become null here, not only in `fromArray()`, so a directly
     * constructed instance obeys the same invariant.
     */
    public function __construct(
        ?string $facebook = null,
        ?string $instagram = null,
        ?string $twitter = null,
        ?string $youtube = null,
        ?string $tripadvisor = null,
        ?string $google = null,
        ?string $booking = null,
        ?string $ubereats = null,
    ) {
        $this->facebook    = self::url($facebook);
        $this->instagram   = self::url($instagram);
        $this->twitter     = self::url($twitter);
        $this->youtube     = self::url($youtube);
        $this->tripadvisor = self::url($tripadvisor);
        $this->google      = self::url($google);
        $this->booking     = self::url($booking);
        $this->ubereats    = self::url($ubereats);
    }

    /**
     * Build from a source array, normalising each known key.
     *
     * @param array<string, mixed> $value Source array.
     */
    public static function fromArray(array $value): self
    {
        return new self(
            self::url($value['facebook'] ?? null),
            self::url($value['instagram'] ?? null),
            self::url($value['twitter'] ?? $value['x'] ?? null),
            self::url($value['youtube'] ?? null),
            self::url($value['tripadvisor'] ?? null),
            self::url($value['google'] ?? $value['google_maps'] ?? null),
            self::url($value['booking'] ?? null),
            self::url($value['ubereats'] ?? $value['uber_eats'] ?? null),
        );
    }

    /**
     * The profiles that are actually present, keyed by network.
     *
     * @return array<string, string>
     */
    public function nonEmpty(): array
    {
        return array_filter(
            $this->toArray(),
            static fn (?string $url): bool => null !== $url,
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return array(
            'facebook'    => $this->facebook,
            'instagram'   => $this->instagram,
            'twitter'     => $this->twitter,
            'youtube'     => $this->youtube,
            'tripadvisor' => $this->tripadvisor,
            'google'      => $this->google,
            'booking'     => $this->booking,
            'ubereats'    => $this->ubereats,
        );
    }

    /**
     * @return array<string, string|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function url(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return '' === $trimmed ? null : $trimmed;
    }
}
