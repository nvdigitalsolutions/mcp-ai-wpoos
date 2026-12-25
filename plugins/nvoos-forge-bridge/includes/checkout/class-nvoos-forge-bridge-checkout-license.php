<?php
/**
 * NV oOS Docs Hub — Checkout License Store
 *
 * Local license/purchase record storage. Mirrors the Content Graph
 * license store (plugins/nvoos-content-graph/src/Commerce/License.php)
 * with docs-hub naming.
 *
 * @package NV_oOS_Forge_Bridge
 * @since   0.5.2
 */

namespace NvoosForgeBridge\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local license/purchase record.
 *
 * A single, autoload-free option holds the record of the most recent
 * successful purchase for this site: the license key, Stripe identifiers,
 * price paid, and purchaser. No card or secret-key data is ever stored.
 *
 * @since 0.5.2
 */
class Checkout_License {

	/**
	 * Persist a purchase record.
	 *
	 * @since 0.5.2
	 *
	 * @param array<string,mixed> $record Purchase record.
	 * @return bool True on success.
	 */
	public static function save( $record ) {
		return (bool) update_option( Checkout::OPTION_LICENSE, $record, false );
	}

	/**
	 * Retrieve the purchase record.
	 *
	 * @since 0.5.2
	 *
	 * @return array<string,mixed> Empty array when no purchase exists.
	 */
	public static function get() {
		$record = get_option( Checkout::OPTION_LICENSE, array() );
		return is_array( $record ) ? $record : array();
	}

	/**
	 * Whether a valid purchase record exists.
	 *
	 * @since 0.5.2
	 *
	 * @return bool
	 */
	public static function is_licensed() { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- wporg-ok: purchase receipt presence, not a feature gate.
		$key = self::license_key(); // wporg-ok: purchase receipt field, not a feature gate.
		return '' !== $key;
	}

	/**
	 * The stored license key (empty when unlicensed).
	 *
	 * @since 0.5.2
	 *
	 * @return string
	 */
	public static function license_key() { // phpcs:ignore Squiz.Functions.MultiLineFunctionDeclaration.ContentAfterBrace -- wporg-ok: purchase receipt field, not a feature gate.
		$record = self::get();
		return (string) ( isset( $record['license_key'] ) ? $record['license_key'] : '' ); // wporg-ok: purchase receipt field.
	}

	/**
	 * Private constructor — static utility, not instantiable.
	 */
	private function __construct() {}
}
