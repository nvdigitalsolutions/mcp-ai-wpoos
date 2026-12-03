<?php

/**
 * Link-building settings for the three partner surfaces.
 *
 * A value object rather than a WordPress option read, because the providers
 * that consume it live in the framework-agnostic kernel and must not know what
 * an option is. The host adapter maps its own storage into this shape once.
 *
 * Only facts that change a URL live here. Credentials that gate an API call
 * (the Tripadvisor Content API key) collapse to a boolean: the kernel builds
 * links, it does not authenticate, and a secret in a value object that may be
 * serialised is a leak waiting to happen.
 *
 * @package Nvoos\Core
 * @since   3.1.0
 * @license MIT
 *
 * SPDX-License-Identifier: MIT
 */

declare(strict_types=1);

namespace Nvoos\Core\Domain\ValueObject;

final readonly class PlaceProviderConfig implements \JsonSerializable
{
    public const DISPLAY_LINK_ONLY = 'link_only';
    public const DISPLAY_RUNTIME   = 'runtime';

    /**
     * ISO 4217 code, upper-cased on construction.
     */
    public string $bookingCurrency;

    /**
     * @param string $tripadvisorPartnerId    Affiliate partner id (`m` parameter).
     * @param string $tripadvisorDisplayMode  `link_only` or `runtime`; anything else is link-only.
     * @param string $tripadvisorLanguage     Content API language.
     * @param bool   $tripadvisorCredentialed Whether a Content API key is configured.
     * @param string $bookingAffiliateId      Booking.com affiliate id (`aid`).
     * @param string $bookingLabelPrefix      Placement prefix prepended to the click label.
     * @param string $bookingCurrency         ISO 4217 code → `selected_currency`.
     * @param string $bookingLanguage         → `lang`.
     * @param string $ubereatsAffiliateId     Tracking id.
     * @param string $ubereatsAffiliateParam  Market-dependent query parameter carrying the id.
     * @param string $tripadvisorTrackingUrl  Network-issued deeplink base (the destination travels in `u`).
     * @param string $ubereatsTrackingUrl     Network-issued deeplink base (Impact-style; destination in `u`).
     */
    public function __construct(
        public string $tripadvisorPartnerId = '',
        public string $tripadvisorDisplayMode = self::DISPLAY_LINK_ONLY,
        public string $tripadvisorLanguage = 'en',
        public bool $tripadvisorCredentialed = false,
        public string $bookingAffiliateId = '',
        public string $bookingLabelPrefix = '',
        string $bookingCurrency = '',
        public string $bookingLanguage = '',
        public string $ubereatsAffiliateId = '',
        public string $ubereatsAffiliateParam = '',
        public string $tripadvisorTrackingUrl = '',
        public string $ubereatsTrackingUrl = '',
    ) {
        // A three-letter currency is a code, and Booking.com only honours the
        // upper-case form; normalising here keeps both a host setting and a
        // direct construction on the same URL.
        $this->bookingCurrency = strtoupper(trim($bookingCurrency));
    }

    /**
     * Build from a host settings array.
     *
     * The keys are the ones the WordPress option already uses, so the adapter
     * is a pass-through rather than a translation table that can drift.
     *
     * @param array<string, mixed> $value Settings.
     */
    public static function fromArray(array $value): self
    {
        $display = self::text($value['tripadvisor_display_mode'] ?? self::DISPLAY_LINK_ONLY);

        return new self(
            self::text($value['tripadvisor_partner_id'] ?? ''),
            self::DISPLAY_RUNTIME === $display ? self::DISPLAY_RUNTIME : self::DISPLAY_LINK_ONLY,
            self::text($value['tripadvisor_language'] ?? 'en'),
            '' !== self::text($value['tripadvisor_api_key'] ?? ''),
            self::text($value['booking_affiliate_id'] ?? ''),
            self::text($value['booking_label'] ?? ''),
            self::text($value['booking_currency'] ?? ''),
            self::text($value['booking_language'] ?? ''),
            self::text($value['ubereats_affiliate_id'] ?? ''),
            self::text($value['ubereats_affiliate_param'] ?? ''),
            self::text($value['tripadvisor_tracking_url'] ?? ''),
            self::text($value['ubereats_tracking_url'] ?? ''),
        );
    }

    /**
     * Whether a runtime (licensed-content) display was explicitly selected.
     */
    public function tripadvisorRuntime(): bool
    {
        return self::DISPLAY_RUNTIME === $this->tripadvisorDisplayMode;
    }

    /**
     * @return array<string, string|bool>
     */
    public function toArray(): array
    {
        return array(
            'tripadvisorPartnerId'    => $this->tripadvisorPartnerId,
            'tripadvisorDisplayMode'  => $this->tripadvisorDisplayMode,
            'tripadvisorLanguage'     => $this->tripadvisorLanguage,
            'tripadvisorCredentialed' => $this->tripadvisorCredentialed,
            'bookingAffiliateId'      => $this->bookingAffiliateId,
            'bookingLabelPrefix'      => $this->bookingLabelPrefix,
            'bookingCurrency'         => $this->bookingCurrency,
            'bookingLanguage'         => $this->bookingLanguage,
            'ubereatsAffiliateId'     => $this->ubereatsAffiliateId,
            'ubereatsAffiliateParam'  => $this->ubereatsAffiliateParam,
            'tripadvisorTrackingUrl'  => $this->tripadvisorTrackingUrl,
            'ubereatsTrackingUrl'     => $this->ubereatsTrackingUrl,
        );
    }

    /**
     * @return array<string, string|bool>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function text(mixed $value): string
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            return '';
        }

        return trim((string) $value);
    }
}
