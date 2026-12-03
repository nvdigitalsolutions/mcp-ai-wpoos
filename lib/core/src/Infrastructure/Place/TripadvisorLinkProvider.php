<?php

/**
 * Tripadvisor link provider.
 *
 * The provider builds an outbound attribution link only. It never returns
 * review text, a rating, a photo or a price, because the Content API's terms
 * forbid persisting licensed content and require every display to be
 * non-indexable and kept away from a third-party booking function. `links()`
 * is therefore pure, synchronous and network-free; enrichment stays an
 * explicit, credential-gated operation in the host adapter.
 *
 * The `runtime` display mode marks the link with an attribution token. It does
 * not make this class render anything: a host that opts into runtime content
 * takes on the display rules itself.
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

final class TripadvisorLinkProvider implements PlaceProviderInterface
{
    public const ID = 'tripadvisor';

    public function __construct(private readonly PlaceProviderConfig $config)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function label(): string
    {
        return 'Tripadvisor';
    }

    /**
     * The Content API key, not the partner id, gates the provider: the id only
     * changes the link, the key decides whether enrichment is possible at all.
     */
    public function isConfigured(): bool
    {
        return $this->config->tripadvisorCredentialed;
    }

    /**
     * @return list<PlaceLink>
     */
    public function links(Place $place): array
    {
        $url = $place->socials->tripadvisor;

        if (null === $url || '' === trim($url)) {
            return array();
        }

        $partnerId   = trim($this->config->tripadvisorPartnerId);
        $trackingUrl = trim($this->config->tripadvisorTrackingUrl);
        $trackingUrl = LinkUrl::isAbsoluteHttp($trackingUrl) ? $trackingUrl : '';
        $affiliate   = '' !== $partnerId || '' !== $trackingUrl;

        if ('' !== $trackingUrl) {
            // A network deeplink (Impact and Tripadvisor's network partners) is a
            // tracking URL whose destination travels in `u`. It is monetised by
            // definition, so it must carry the sponsored rel and disclosure.
            $url = LinkUrl::addQuery($trackingUrl, array('u' => $url));
        } elseif ('' !== $partnerId) {
            $url = LinkUrl::addQuery($url, array('m' => $partnerId));
        }

        return array(
            new PlaceLink(
                self::ID,
                'Read reviews on Tripadvisor',
                $url,
                PlaceLinkKind::Reviews,
                $affiliate ? 'sponsored nofollow noopener' : 'nofollow noopener',
                $affiliate ? 'Partner link — we may earn a commission.' : null,
                $this->config->tripadvisorRuntime() ? 'tripadvisor' : null,
            ),
        );
    }

    public function sync(Place $place, string $value, bool $dryRun = false): Place
    {
        $value = trim($value);
        $id    = $this->parseLocationId($value);

        // A bare numeric id is an identifier, not a host: running it through
        // `absolute()` would persist `https://1234567` as the listing URL.
        // Booking and Uber Eats already return early for a bare id; this is
        // the Tripadvisor half of that rule.
        $url = ctype_digit($value) ? '' : $this->absolute($value);

        if ('' === $id && '' === $url) {
            throw new \InvalidArgumentException('Provide a Tripadvisor URL or location id.');
        }

        if ($dryRun) {
            return $place;
        }

        $synced = $place->withProviderIds('' !== $id ? $id : null);

        if ('' === $url) {
            return $synced;
        }

        $socials                = $synced->socials->toArray();
        $socials['tripadvisor'] = $url;

        return $synced->withSocials(PlaceSocials::fromArray($socials));
    }

    /**
     * Extract `-d1234567-` from a listing URL, or accept a bare numeric id.
     */
    public function parseLocationId(string $value): string
    {
        $value = trim($value);

        if ('' === $value) {
            return '';
        }

        if (ctype_digit($value)) {
            return $value;
        }

        if (1 === preg_match('/[-.]d(\d{3,})/', $value, $matches)) {
            return $matches[1];
        }

        return '';
    }

    /**
     * Normalise to absolute https, mirroring the host's URL cleaner.
     */
    public function absolute(string $value): string
    {
        $value = trim($value);

        if ('' === $value) {
            return '';
        }

        if (0 === strpos($value, '//')) {
            $value = 'https:' . $value;
        }

        if (1 !== preg_match('#^https?://#i', $value)) {
            $value = 'https://' . ltrim($value, '/');
        }

        return $value;
    }
}
