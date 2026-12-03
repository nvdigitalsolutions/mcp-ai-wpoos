<?php

/**
 * Uber Eats link provider.
 *
 * Uber Eats exposes no consumer-ordering API: the Marketplace APIs are
 * merchant-side and approval-gated. The provider therefore builds the store
 * deep link (web `/store/<slug>/<uuid>`, or a constructed `/store/<uuid>`) and
 * appends a tracking id only when the operator configured **both** the id and
 * the market-dependent parameter name — the parameter differs by market, so
 * guessing it would send traffic that is never attributed.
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

final class UberEatsLinkProvider implements PlaceProviderInterface
{
    public const ID = 'ubereats';

    public function __construct(private readonly PlaceProviderConfig $config)
    {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function label(): string
    {
        return 'Uber Eats';
    }

    public function isConfigured(): bool
    {
        return '' !== $this->config->ubereatsAffiliateId
            || LinkUrl::isAbsoluteHttp(trim($this->config->ubereatsTrackingUrl));
    }

    /**
     * @return list<PlaceLink>
     */
    public function links(Place $place): array
    {
        $url = (string) ($place->socials->ubereats ?? '');
        $id  = (string) ($place->ubereatsStoreId ?? '');

        if ('' === $url && '' !== $id) {
            $url = 'https://www.ubereats.com/store/' . rawurlencode($id);
        }

        if ('' === $url) {
            return array();
        }

        $tracked     = $this->config->ubereatsAffiliateId;
        $trackingUrl = trim($this->config->ubereatsTrackingUrl);
        $trackingUrl = LinkUrl::isAbsoluteHttp($trackingUrl) ? $trackingUrl : '';

        if ('' !== $trackingUrl) {
            // Impact-style network deeplink: the tracking URL owns attribution and
            // the destination URL travels in `u`. Never append a guessed parameter
            // on top of a network link.
            $url = LinkUrl::addQuery($trackingUrl, array('u' => $url));
        } elseif ('' !== $tracked && '' !== $this->config->ubereatsAffiliateParam) {
            $url = LinkUrl::addQuery($url, array($this->config->ubereatsAffiliateParam => $tracked));
        }

        // A bare id/param pair is analytics-only: the network does not attribute
        // it as a commissionable click, so only a network deeplink is monetised.
        $affiliate = '' !== $trackingUrl;

        return array(
            new PlaceLink(
                self::ID,
                'Order on Uber Eats',
                $url,
                PlaceLinkKind::Ordering,
                $affiliate ? 'sponsored nofollow noopener' : 'nofollow noopener',
                $affiliate ? 'Partner link — we may earn a commission.' : null,
            ),
        );
    }

    public function sync(Place $place, string $value, bool $dryRun = false): Place
    {
        $parsed = $this->parse($value);

        if ('' === $parsed['url'] && '' === $parsed['store_id']) {
            throw new \InvalidArgumentException('Provide an Uber Eats store URL or UUID.');
        }

        if ($dryRun) {
            return $place;
        }

        $synced = $place->withProviderIds(null, null, '' !== $parsed['store_id'] ? $parsed['store_id'] : null);

        if ('' === $parsed['url']) {
            return $synced;
        }

        $socials              = $synced->socials->toArray();
        $socials['ubereats'] = $parsed['url'];

        return $synced->withSocials(PlaceSocials::fromArray($socials));
    }

    /**
     * Parse a store URL, a UUID, or a scheme-less URL.
     *
     * @return array{url: string, store_id: string}
     */
    public function parse(string $value): array
    {
        $value = trim($value);
        $out   = array(
            'url'      => '',
            'store_id' => '',
        );

        if ('' === $value) {
            return $out;
        }

        if (1 === preg_match('/^[0-9a-f-]{16,}$/i', $value) || ctype_digit($value)) {
            $out['store_id'] = $value;

            return $out;
        }

        $url        = $this->absolute($value);
        $out['url'] = $url;

        if (1 === preg_match('~/store/(?:[^/?#]+/)?([0-9a-f-]{16,}|[0-9]{4,})(?:[/?#]|$)~i', $url, $matches)) {
            $out['store_id'] = $matches[1];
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
