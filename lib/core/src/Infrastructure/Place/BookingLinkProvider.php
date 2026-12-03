<?php

/**
 * Booking.com link provider.
 *
 * Booking.com has no public property-content API; the partner surface is an
 * affiliate deep link. The provider therefore builds (`aid`, `label`,
 * `selected_currency`, `lang`) onto the stored property URL, or a search URL
 * when only the hotel id is known.
 *
 * The Demand API is not reachable from here. Availability is a separate,
 * credential-gated call in the host adapter, and a link builder that fetched
 * would issue one request per card in a grid.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Infrastructure\Place;

use Nvoos\Core\Domain\Contract\PlaceProviderInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\PlaceLink;
use Nvoos\Core\Domain\ValueObject\PlaceLinkKind;
use Nvoos\Core\Domain\ValueObject\PlaceProviderConfig;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;

final class BookingLinkProvider implements PlaceProviderInterface
{
    public const ID = 'booking';

    public function __construct(private readonly PlaceProviderConfig $config)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function label(): string
    {
        return 'Booking.com';
    }

    public function isConfigured(): bool
    {
        return '' !== $this->config->bookingAffiliateId;
    }

    /**
     * @return list<PlaceLink>
     */
    public function links(Place $place): array
    {
        $url = (string) ($place->socials->booking ?? '');
        $id  = (string) ($place->bookingHotelId ?? '');

        if ('' === $url && '' !== $id) {
            $url = 1 === preg_match('#^https?://#i', $id)
                ? $id
                : 'https://www.booking.com/searchresults.html?ss=' . rawurlencode($id);
        }

        if ('' === $url) {
            return array();
        }

        $label  = null === $place->id ? '' : 'place-' . $place->id;
        $params = array();

        if ('' !== $this->config->bookingAffiliateId) {
            $params['aid'] = $this->config->bookingAffiliateId;
        }

        if ('' !== $label) {
            $params['label'] = '' !== $this->config->bookingLabelPrefix
                ? $this->config->bookingLabelPrefix . '-' . $label
                : $label;
        }

        if ('' !== $this->config->bookingCurrency) {
            $params['selected_currency'] = $this->config->bookingCurrency;
        }

        if ('' !== $this->config->bookingLanguage) {
            $params['lang'] = $this->config->bookingLanguage;
        }

        $affiliate = '' !== $this->config->bookingAffiliateId;

        return array(
            new PlaceLink(
                self::ID,
                'Check availability on Booking.com',
                LinkUrl::addQuery($url, $params),
                PlaceLinkKind::Booking,
                $affiliate ? 'sponsored nofollow noopener' : 'nofollow noopener',
                $affiliate ? 'Partner link — we may earn a commission.' : null,
            ),
        );
    }

    public function sync(Place $place, string $value, bool $dryRun = false): Place
    {
        $parsed = $this->parse($value);

        if ('' === $parsed['url'] && '' === $parsed['hotel_id']) {
            throw new \InvalidArgumentException('Provide a Booking.com property URL.');
        }

        if ($dryRun) {
            return $place;
        }

        $synced = $place->withProviderIds(null, '' !== $parsed['hotel_id'] ? $parsed['hotel_id'] : null);

        if ('' === $parsed['url']) {
            return $synced;
        }

        $socials             = $synced->socials->toArray();
        $socials['booking'] = $parsed['url'];

        return $synced->withSocials(PlaceSocials::fromArray($socials));
    }

    /**
     * Parse a property URL, a bare hotel id, or a scheme-less URL.
     *
     * @return array{url: string, hotel_id: string}
     */
    public function parse(string $value): array
    {
        $value = trim($value);
        $out   = array(
            'url'      => '',
            'hotel_id' => '',
        );

        if ('' === $value) {
            return $out;
        }

        if (ctype_digit($value)) {
            $out['hotel_id'] = $value;

            return $out;
        }

        $url         = $this->absolute($value);
        $out['url']  = $url;

        if (1 === preg_match('~/hotel/[^/?#]+/([^/?#]+)\.html~i', $url, $matches)) {
            $out['hotel_id'] = $matches[1];
        }

        return $out;
    }

    /**
     * Normalise to absolute https, mirroring the host's URL cleaner.
     */
    private function absolute(string $value): string
    {
        if (0 === strpos($value, '//')) {
            $value = 'https:' . $value;
        }

        if (1 !== preg_match('#^https?://#i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        return $value;
    }
}
