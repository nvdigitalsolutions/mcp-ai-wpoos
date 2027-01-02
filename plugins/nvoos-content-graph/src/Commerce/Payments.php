<?php
declare(strict_types=1);

namespace NvoosContentGraph\Commerce;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook names are read from the prefixed Schema constants (nvoos_content_graph/*); WPCS cannot resolve class constants to their string values.

use NvoosContentGraph\Schema;

use function apply_filters;
use function home_url;
use function max;
use function rawurlencode;

/**
 * Purchase configuration (price, product, vendor endpoint).
 *
 * This plugin never handles Stripe API keys. All payment processing —
 * PaymentIntent creation, server-side verification, and signed download
 * URLs — is delegated to the vendor checkout API (operated by NV Digital
 * Solutions on behalf of NV Digital Unlocked LLC, the seller of record,
 * on its own server, where the Stripe secret key lives).
 *
 * The purchased artifact is the **NV oOS Complete** bundle (the full
 * NV oOS plugin: base + Pro, distributed as a separate WordPress plugin).
 *
 * The browser is never trusted with an amount: the price shown here is
 * for display only, and the vendor re-verifies everything server-side.
 *
 * @since 1.0.4
 */
final class Payments {

	/** @var int Default price in the smallest currency unit (USD cents). */
	public const DEFAULT_PRICE_CENTS = 3499;

	/**
	 * Bundle version pinned for the fallback download URL.
	 *
	 * Mirrors the base-plugin release (`nvdigital-open-operator-system-oos-complete-{version}.zip`)
	 * published on the monorepo GitHub releases. The vendor's `/verify`
	 * response is authoritative when it returns an `addon_version`.
	 *
	 * @var string
	 */
	public const DEFAULT_ADDON_VERSION = '1.1.74';

	/**
	 * Base plugin version pinned for the free-version download link.
	 *
	 * Mirrors the free base release
	 * (`nvdigital-open-operator-system-oos-{version}.zip`) published on the
	 * monorepo GitHub releases under the `nvdigital-oos-v*` tag. Bump in
	 * lockstep with new base releases.
	 *
	 * @var string
	 */
	public const DEFAULT_BASE_VERSION = '1.1.99';

	/**
	 * Base URL of the vendor checkout API.
	 *
	 * Defaults to the NV Digital Solutions checkout endpoint; override via
	 * the `nvoos_content_graph/payments/vendor_api_url` filter or change
	 * the default before release. See docs/commerce-vendor-api.md for the
	 * endpoint contract.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function vendorApiUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_VENDOR_API_URL,
			'https://nvdigitalsolutions.com/wp-json/nvoos-checkout/v1'
		);
	}

	/**
	 * Whether the vendor endpoint is configured.
	 *
	 * @return bool
	 */
	public static function isConfigured(): bool {
		return '' !== self::vendorApiUrl();
	}

	/**
	 * The addon price in the smallest currency unit (cents).
	 *
	 * Filterable so the price can be adjusted without touching this file.
	 * Display-only in this plugin; the vendor sets the authoritative amount.
	 *
	 * @since 1.0.4
	 *
	 * @return int Price in cents, always at least 50 (Stripe minimum).
	 */
	public static function priceCents(): int {
		$cents = (int) apply_filters( Schema::FILTER_PRICE_CENTS, self::DEFAULT_PRICE_CENTS );
		return max( 50, $cents );
	}

	/**
	 * The three-letter ISO currency code for the addon price.
	 *
	 * @return string
	 */
	public static function currency(): string {
		return 'usd';
	}

	/**
	 * Human-readable price label for the UI.
	 *
	 * @return string e.g. "$34.99".
	 */
	public static function priceLabel(): string {
		return '$' . number_format( self::priceCents() / 100, 2 );
	}

	/**
	 * The bundle version targeted by the installer.
	 *
	 * Bump this (or filter it) in lockstep with new NV oOS releases.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function addonVersion(): string {
		return (string) apply_filters( Schema::FILTER_ADDON_VERSION, self::DEFAULT_ADDON_VERSION );
	}

	/**
	 * Fallback download URL of the NV oOS Complete ZIP.
	 *
	 * Only used when the vendor does not return a signed `download_url`
	 * in the verify response. Defaults to the monorepo GitHub release
	 * asset built by `.github/workflows/release.yml`.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function zipUrl(): string {
		$version = self::addonVersion();
		$default = sprintf(
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases/download/nvdigital-oos-v%s/nvdigital-open-operator-system-oos-complete-%s.zip',
			rawurlencode( $version ),
			rawurlencode( $version )
		);
		return (string) apply_filters( Schema::FILTER_ADDON_ZIP_URL, $default );
	}

	/**
	 * Download URL of the free NV oOS base plugin (latest base release).
	 *
	 * Shown at the bottom of the purchase modal as the free alternative to
	 * the paid Complete bundle. Defaults to the monorepo GitHub release
	 * asset pinned by {@see DEFAULT_BASE_VERSION}; filterable via
	 * `nvoos_content_graph/payments/base_version_url`. An empty value hides
	 * the link in the modal.
	 *
	 * @since 1.0.9
	 *
	 * @return string
	 */
	public static function baseVersionUrl(): string {
		$version = self::DEFAULT_BASE_VERSION;
		$default = sprintf(
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases/download/nvdigital-oos-v%s/nvdigital-open-operator-system-oos-%s.zip',
			rawurlencode( $version ),
			rawurlencode( $version )
		);
		return (string) apply_filters( Schema::FILTER_BASE_VERSION_URL, $default );
	}

	/**
	 * Fallback product page URL.
	 *
	 * Shown (and redirected to) when the vendor checkout endpoint is not
	 * available, so users can still obtain the NV oOS Complete bundle.
	 * Defaults to the public GitHub releases page; point it at the vendor
	 * product page via the `nvoos_content_graph/payments/fallback_url`
	 * filter. An empty value disables the redirect fallback.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function fallbackProductUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_FALLBACK_URL,
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases'
		);
	}

	/**
	 * The Terms of Service URL linked from the purchase modal.
	 *
	 * The vendor's /session response is authoritative when it carries a
	 * terms URL; this client-side default is the fallback so the consent
	 * link is always present. Filterable via
	 * `nvoos_content_graph/payments/terms_url`.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function termsUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_TERMS_URL,
			'https://nvdigitalsolutions.com/terms-of-service'
		);
	}

	/**
	 * The Refund Policy URL linked from the purchase modal.
	 *
	 * Same fallback semantics as {@see termsUrl()}. Filterable via
	 * `nvoos_content_graph/payments/refund_policy_url`.
	 *
	 * @since 1.0.4
	 *
	 * @return string
	 */
	public static function refundPolicyUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_REFUND_POLICY_URL,
			'https://nvdigitalsolutions.com/refund-policy'
		);
	}

	/**
	 * The roadmap / feature-feedback URL shown in the purchase modal.
	 *
	 * The modal renders the "funded by owners" line only when this URL is
	 * non-empty — an empty value hides the promise entirely. Filterable via
	 * `nvoos_content_graph/payments/roadmap_url`.
	 *
	 * @since 1.0.7
	 *
	 * @return string
	 */
	public static function roadmapUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_ROADMAP_URL,
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/discussions'
		);
	}

	/**
	 * The changelog/releases URL shown on the purchase success screen.
	 *
	 * Filterable via `nvoos_content_graph/payments/changelog_url`.
	 *
	 * @since 1.0.7
	 *
	 * @return string
	 */
	public static function changelogUrl(): string {
		return (string) apply_filters(
			Schema::FILTER_CHANGELOG_URL,
			'https://github.com/nvdigitalsolutions/mcp-ai-wpoos/releases'
		);
	}

	/**
	 * The support email shown on the purchase success screen.
	 *
	 * Filterable via `nvoos_content_graph/payments/support_email`.
	 *
	 * @since 1.0.7
	 *
	 * @return string
	 */
	public static function supportEmail(): string {
		return (string) apply_filters(
			Schema::FILTER_SUPPORT_EMAIL,
			'support@nvdigitalsolutions.com'
		);
	}

	/**
	 * ISO 3166-1 alpha-2 codes for EU member states (EU-27).
	 *
	 * Buyers selecting one of these in the purchase modal are required to
	 * provide a billing address (VAT records for digital services); the
	 * code is forwarded to the vendor and stored on the license. Filterable
	 * via `nvoos_content_graph/payments/eu_countries`.
	 *
	 * @since 1.0.7
	 *
	 * @return array<int,string>
	 */
	public static function euCountryCodes(): array {
		$eu = array(
			'AT',
			'BE',
			'BG',
			'HR',
			'CY',
			'CZ',
			'DK',
			'EE',
			'FI',
			'FR',
			'DE',
			'GR',
			'HU',
			'IE',
			'IT',
			'LV',
			'LT',
			'LU',
			'MT',
			'NL',
			'PL',
			'PT',
			'RO',
			'SK',
			'SI',
			'ES',
			'SE',
		);

		$filtered = apply_filters( Schema::FILTER_EU_COUNTRIES, $eu );
		return array_values(
			array_filter(
				is_array( $filtered ) ? $filtered : $eu,
				static fn( $code ) => is_string( $code ) && 1 === preg_match( '/^[A-Z]{2}$/', $code )
			)
		);
	}

	/**
	 * Payload identifying this site and product to the vendor API.
	 *
	 * The vendor binds the payment to `site_url` so an intent created for
	 * another site cannot be replayed here.
	 *
	 * @return array<string,string>
	 */
	public static function purchasePayload(): array {
		return array(
			'product'       => Schema::PRODUCT_COMPLETE,
			'site_url'      => home_url( '' ),
			'addon_version' => self::addonVersion(),
		);
	}

	/** Private constructor — not instantiable. */
	private function __construct() {}
}
