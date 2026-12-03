<?php
/**
 * Claim-policy profile provider — one loader for every enforcement plane.
 *
 * The REST gate and the database-tool guard must evaluate the same document with
 * the same validation and caching. Keeping the loader here means a profile that
 * parses for one plane cannot fail for the other, and the option names live in
 * one place.
 *
 * The document is read from `wp_mcp_ai_claim_policy_document` and passed through
 * `wp_mcp_ai_claim_policy_document`. Callers with a narrower filter (the REST
 * gate has `wp_mcp_ai_rest_policy_document`) apply it to {@see self::document()}
 * and then call {@see self::parse()}.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared profile loading.
 */
final class WP_MCP_AI_Policy_Profile_Provider {

	/**
	 * Master switch.
	 */
	const OPTION_ENABLED = 'wp_mcp_ai_enable_claim_policy';

	/**
	 * Profile slug (informational; the document is authoritative).
	 */
	const OPTION_PROFILE = 'wp_mcp_ai_claim_policy_profile';

	/**
	 * Policy document JSON.
	 */
	const OPTION_DOCUMENT = 'wp_mcp_ai_claim_policy_document';

	/**
	 * `closed` (default) or `open`.
	 */
	const OPTION_FAIL_MODE = 'wp_mcp_ai_claim_policy_fail_mode';

	/**
	 * Parsed profile cache, keyed by document hash.
	 *
	 * @var array<string,object>
	 */
	private static $profiles = array();

	/**
	 * Whether the policy plane is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) apply_filters(
			'wp_mcp_ai_claim_policy_enabled',
			(bool) get_option( self::OPTION_ENABLED, false )
		);
	}

	/**
	 * Fail mode: `closed` (default) or `open`.
	 *
	 * @return string
	 */
	public static function fail_mode() {
		$mode = (string) apply_filters(
			'wp_mcp_ai_claim_policy_fail_mode',
			(string) get_option( self::OPTION_FAIL_MODE, 'closed' )
		);

		return 'open' === $mode ? 'open' : 'closed';
	}

	/**
	 * The configured document.
	 *
	 * @return string
	 */
	public static function document() {
		$document = (string) get_option( self::OPTION_DOCUMENT, '' );

		/**
		 * Filter the claim-policy document before parsing.
		 *
		 * @since 1.2.29
		 *
		 * @param string $document JSON document.
		 */
		$filtered = apply_filters( 'wp_mcp_ai_claim_policy_document', $document );

		return is_string( $filtered ) ? $filtered : $document;
	}

	/**
	 * Load the configured profile.
	 *
	 * @return object|WP_Error `PolicyProfile` on success.
	 */
	public static function load() {
		return self::parse( self::document() );
	}

	/**
	 * Parse a document, with a hash-keyed cache.
	 *
	 * @param string $document JSON document.
	 * @return object|WP_Error `PolicyProfile` on success.
	 */
	public static function parse( $document ) {
		if ( ! class_exists( 'Nvoos\\Core\\Domain\\Service\\Policy\\PolicyProfileLoader' ) ) {
			return new WP_Error(
				'wp_mcp_ai_policy_core_missing',
				__( 'The policy core is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		if ( ! is_string( $document ) || '' === trim( $document ) ) {
			return new WP_Error(
				'wp_mcp_ai_policy_not_configured',
				__( 'No policy document is configured.', 'mcp-ai-wpoos' )
			);
		}

		$key = md5( $document );

		if ( isset( self::$profiles[ $key ] ) ) {
			return self::$profiles[ $key ];
		}

		try {
			$profile = \Nvoos\Core\Domain\Service\Policy\PolicyProfileLoader::fromJson( $document );
		} catch ( \Nvoos\Core\Domain\Error\ValidationException $exception ) {
			return new WP_Error(
				'wp_mcp_ai_policy_invalid',
				$exception->getMessage(),
				array( 'errors' => $exception->errors )
			);
		} catch ( \Throwable $exception ) {
			return new WP_Error(
				'wp_mcp_ai_policy_invalid',
				$exception->getMessage()
			);
		}

		self::$profiles[ $key ] = $profile;

		return $profile;
	}

	/**
	 * Clear the parse cache. Test helper.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$profiles = array();
	}
}
