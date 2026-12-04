<?php
/**
 * JetFormBuilder action helpers — field mapping, settings and request context.
 *
 * Shared by the NV oOS JetFormBuilder actions so each action file only
 * declares its slug, labels and execute path.
 *
 * @package   WP_MCP_AI_Pro
 * @subpackage Integrations\JetFormBuilder
 * @since     2.4.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Helpers shared by the NV oOS JetFormBuilder actions.
 *
 * @since 2.4.0
 */
trait WP_MCP_AI_JFB_Action_Helpers {

	/**
	 * Resolve a mapped form field to a scalar string.
	 *
	 * @since 2.4.0
	 *
	 * @param string $key     Mapping key declared in action_attributes().
	 * @param array  $request Submitted values.
	 * @return string
	 */
	protected function mapped_value( $key, array $request ) {
		$map      = isset( $this->settings['fields_map'] ) ? (array) $this->settings['fields_map'] : array();
		$field_id = isset( $map[ $key ] ) ? (string) $map[ $key ] : '';

		if ( '' === $field_id ) {
			return '';
		}

		$value = isset( $request[ $field_id ] ) ? $request[ $field_id ] : '';

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Resolve a mapped field to a boolean (checkbox, toggle, radio).
	 *
	 * @since 2.4.0
	 *
	 * @param string $key     Mapping key.
	 * @param array  $request Submitted values.
	 * @return bool
	 */
	protected function mapped_truthy( $key, array $request ) {
		$value = strtolower( trim( $this->mapped_value( $key, $request ) ) );

		return in_array( $value, array( '1', 'true', 'yes', 'on', 'checked', 'accepted' ), true );
	}

	/**
	 * Read a boolean setting, honouring the declared default.
	 *
	 * A freshly added action has no saved settings yet, so array_key_exists()
	 * (not empty()) decides whether the user has expressed a preference.
	 *
	 * @since 2.4.0
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	protected function setting_enabled( $key ) {
		$settings = is_array( $this->settings ) ? $this->settings : array();

		if ( array_key_exists( $key, $settings ) ) {
			return (bool) $settings[ $key ];
		}

		$attributes = $this->action_attributes();
		$default    = isset( $attributes[ $key ]['default'] ) ? $attributes[ $key ]['default'] : false;

		return (bool) $default;
	}

	/**
	 * Resolve the form post ID from the JFB context when available.
	 *
	 * @since 2.4.0
	 * @return int
	 */
	protected static function current_form_id() {
		if ( ! function_exists( 'jet_fb_context' ) ) {
			return 0;
		}

		$context = jet_fb_context();

		if ( is_object( $context ) && method_exists( $context, 'get_form_id' ) ) {
			return absint( $context->get_form_id() );
		}

		return 0;
	}

	/**
	 * Best-effort source URL for the submission.
	 *
	 * @since 2.4.0
	 * @return string
	 */
	protected static function current_url() {
		$request_uri = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';

		return '' !== $request_uri ? home_url( $request_uri ) : '';
	}

	/**
	 * Hash the submitter IP (no raw address is stored).
	 *
	 * Mirrors WP_MCP_AI_Booking_REST_Controller::ip_hash() so the ledger's
	 * per-IP cap sees one bucket across the REST and form paths.
	 *
	 * @since 2.4.0
	 * @return string
	 */
	protected static function ip_hash() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';

		return '' === $ip ? '' : hash( 'sha256', $ip . wp_salt( 'auth' ) );
	}
}
