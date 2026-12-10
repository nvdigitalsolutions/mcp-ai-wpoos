<?php

/**
 * One attribution touch.
 *
 * A contact keeps two of these: the first touch (immutable) and the last touch
 * (replaceable). The shape mirrors the public fields GoHighLevel exposes on a
 * contact, but the validation is ours: only http(s) URLs, bounded strings, no
 * raw IP or user agent by default.
 *
 * @package Nvoos\Core
 * @since   3.2.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\Crm;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

final class AttributionTouch
{
    public const TOUCH_FIRST = 'first';
    public const TOUCH_LAST  = 'last';

    public const TOUCHES = array( self::TOUCH_FIRST, self::TOUCH_LAST );

    private const MAX_URL      = 500;
    private const MAX_VALUE    = 100;
    private const MAX_ID_VALUE = 200;

    public function __construct(
        public readonly string $touch,
        public readonly DateTimeImmutable $capturedAt,
        public readonly ?string $landingUrl = null,
        public readonly ?string $referrer = null,
        public readonly ?string $utmSource = null,
        public readonly ?string $utmMedium = null,
        public readonly ?string $utmCampaign = null,
        public readonly ?string $utmContent = null,
        public readonly ?string $utmTerm = null,
        public readonly ?string $gclid = null,
        public readonly ?string $fbclid = null,
        public readonly ?string $msclkid = null,
        public readonly ?string $dclid = null,
        public readonly ?string $fbc = null,
        public readonly ?string $fbp = null,
        public readonly ?string $campaignId = null,
        public readonly ?string $source = null,
        public readonly ?string $medium = null,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $touch = strtolower( trim( (string) ( $row['touch'] ?? self::TOUCH_FIRST ) ) );

        return new self(
            touch: in_array( $touch, self::TOUCHES, true ) ? $touch : self::TOUCH_FIRST,
            capturedAt: self::date( $row['captured_at'] ?? null ),
            landingUrl: self::url( $row['landing_url'] ?? null ),
            referrer: self::url( $row['referrer'] ?? null ),
            utmSource: self::text( $row['utm_source'] ?? null, self::MAX_VALUE ),
            utmMedium: self::text( $row['utm_medium'] ?? null, self::MAX_VALUE ),
            utmCampaign: self::text( $row['utm_campaign'] ?? null, self::MAX_VALUE ),
            utmContent: self::text( $row['utm_content'] ?? null, self::MAX_VALUE ),
            utmTerm: self::text( $row['utm_term'] ?? null, self::MAX_VALUE ),
            gclid: self::text( $row['gclid'] ?? null, self::MAX_ID_VALUE ),
            fbclid: self::text( $row['fbclid'] ?? null, self::MAX_ID_VALUE ),
            msclkid: self::text( $row['msclkid'] ?? null, self::MAX_ID_VALUE ),
            dclid: self::text( $row['dclid'] ?? null, self::MAX_ID_VALUE ),
            fbc: self::text( $row['fbc'] ?? null, self::MAX_ID_VALUE ),
            fbp: self::text( $row['fbp'] ?? null, self::MAX_ID_VALUE ),
            campaignId: self::text( $row['campaign_id'] ?? null, self::MAX_VALUE ),
            source: self::text( $row['source'] ?? null, self::MAX_VALUE ),
            medium: self::text( $row['medium'] ?? null, self::MAX_VALUE ),
        );
    }

    /**
     * Whether the touch carries any evidence worth storing.
     */
    public function hasEvidence(): bool
    {
        foreach (
            array(
                $this->landingUrl,
                $this->referrer,
                $this->utmSource,
                $this->utmCampaign,
                $this->gclid,
                $this->fbclid,
                $this->msclkid,
                $this->dclid,
                $this->fbc,
                $this->fbp,
                $this->source,
            ) as $value
        ) {
            if (null !== $value && '' !== $value) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array(
            'touch'        => $this->touch,
            'captured_at'  => $this->capturedAt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d\TH:i:s\Z' ),
            'landing_url'  => $this->landingUrl,
            'referrer'     => $this->referrer,
            'utm_source'   => $this->utmSource,
            'utm_medium'   => $this->utmMedium,
            'utm_campaign' => $this->utmCampaign,
            'utm_content'  => $this->utmContent,
            'utm_term'     => $this->utmTerm,
            'gclid'        => $this->gclid,
            'fbclid'       => $this->fbclid,
            'msclkid'      => $this->msclkid,
            'dclid'        => $this->dclid,
            'fbc'          => $this->fbc,
            'fbp'          => $this->fbp,
            'campaign_id'  => $this->campaignId,
            'source'       => $this->source,
            'medium'       => $this->medium,
        );
    }

    private static function text(mixed $value, int $max): ?string
    {
        if (! is_scalar( $value )) {
            return null;
        }

        $text = trim( (string) $value );

        if ('' === $text) {
            return null;
        }

        return strlen( $text ) > $max ? substr( $text, 0, $max ) : $text;
    }

    private static function url(mixed $value): ?string
    {
        $text = self::text( $value, self::MAX_URL );

        if (null === $text) {
            return null;
        }

        $parts = parse_url( $text );

        if (! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] )) {
            return null;
        }

        $scheme = strtolower( (string) $parts['scheme'] );

        if (! in_array( $scheme, array( 'http', 'https' ), true )) {
            return null;
        }

        $rebuilt = $scheme . '://' . $parts['host'];

        if (! empty( $parts['port'] )) {
            $rebuilt .= ':' . (int) $parts['port'];
        }

        $rebuilt .= isset( $parts['path'] ) && '' !== $parts['path'] ? $parts['path'] : '/';

        if (isset( $parts['query'] ) && '' !== $parts['query']) {
            $rebuilt .= '?' . $parts['query'];
        }

        return strlen( $rebuilt ) > self::MAX_URL ? substr( $rebuilt, 0, self::MAX_URL ) : $rebuilt;
    }

    private static function date(mixed $value): DateTimeImmutable
    {
        if ($value instanceof DateTimeImmutable) {
            return $value;
        }

        if (is_string( $value ) && '' !== trim( $value )) {
            try {
                return new DateTimeImmutable( $value );
            } catch (Exception) {
                // Fall through to now.
            }
        }

        return new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
    }
}
