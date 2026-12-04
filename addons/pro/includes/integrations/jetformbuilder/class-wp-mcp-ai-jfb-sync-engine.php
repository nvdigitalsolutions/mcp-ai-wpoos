<?php
/**
 * JetFormBuilder Sync Engine
 *
 * Framework-independent seam between a JetFormBuilder submission and the
 * NV oOS surfaces that consume it: the CRM inbound lead pipeline and the
 * `wp_mcp_ai_jfb_submission` action that notification, analytics and the
 * (Proposal 182) site MCP surface can subscribe to.
 *
 * The JFB action class is a thin adapter over this engine so the behaviour
 * can be unit-tested without JetFormBuilder loaded.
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
 * Normalises a form submission and routes it to the configured NV oOS sinks.
 *
 * Design rules (Proposal 184 §4):
 * - Never block the form. CRM failures are reported on the result, not thrown.
 * - Crocoblock stays the system of record; this only mirrors leads into NV oOS.
 * - Every payload passes a filter before it reaches a sink.
 *
 * @since 2.4.0
 */
class WP_MCP_AI_JFB_Sync_Engine {

	/**
	 * Fires after a submission has been normalised and routed.
	 *
	 * @since 2.4.0
	 * @var string
	 */
	const HOOK = 'wp_mcp_ai_jfb_submission';

	/**
	 * Filters the canonical payload before any sink runs.
	 *
	 * @since 2.4.0
	 * @var string
	 */
	const PAYLOAD_FILTER = 'wp_mcp_ai_jfb_sync_payload';

	/**
	 * Default sink settings.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public static function defaults() {
		return array(
			'create_lead' => true,
			'fire_hook'   => true,
		);
	}

	/**
	 * Route one submission.
	 *
	 * @since 2.4.0
	 *
	 * @param array $input    Raw mapped values from the form action.
	 * @param array $settings Optional. Sink switches; see defaults().
	 * @return array {
	 *     @type bool   $success   Always true; a submission is never fatal.
	 *     @type int    $lead_id   Matched or created CRM lead ID, 0 when none.
	 *     @type bool   $is_new    Whether the lead was created by this call.
	 *     @type string $crm_error WP_Error code when the CRM sink failed.
	 *     @type array  $skipped   Sink identifiers that did not run, and why.
	 * }
	 */
	public static function sync( array $input, array $settings = array() ) {
		$settings = wp_parse_args( $settings, self::defaults() );
		$payload  = self::normalise( $input );

		/**
		 * Filters the canonical submission payload.
		 *
		 * @since 2.4.0
		 *
		 * @param array $payload  Normalised and sanitised payload.
		 * @param array $settings Sink settings.
		 */
		$payload = apply_filters( self::PAYLOAD_FILTER, $payload, $settings );

		$result = array(
			'success' => true,
			'lead_id' => 0,
			'is_new'  => false,
			'skipped' => array(),
		);

		$result = self::route_to_crm( $payload, $settings, $result );

		if ( ! empty( $settings['fire_hook'] ) ) {
			/**
			 * Fires after a JetFormBuilder submission has been routed.
			 *
			 * @since 2.4.0
			 *
			 * @param array $payload  Normalised payload.
			 * @param array $result   Routing result.
			 * @param array $settings Sink settings.
			 */
			do_action( self::HOOK, $payload, $result, $settings );
		} else {
			$result['skipped'][] = 'hook';
		}

		return $result;
	}

	/**
	 * Mirror the submission into the CRM inbound pipeline.
	 *
	 * @since 2.4.0
	 *
	 * @param array $payload  Normalised payload.
	 * @param array $settings Sink settings.
	 * @param array $result   Result accumulator.
	 * @return array
	 */
	private static function route_to_crm( array $payload, array $settings, array $result ) {
		if ( empty( $settings['create_lead'] ) ) {
			$result['skipped'][] = 'crm';
			return $result;
		}

		if ( '' === $payload['email'] && '' === $payload['phone'] ) {
			$result['skipped'][] = 'crm_no_identifier';
			return $result;
		}

		if ( ! class_exists( 'WP_MCP_AI_CRM_Web_Form_Listener' ) ) {
			$result['skipped'][] = 'crm_unavailable';
			return $result;
		}

		$crm = WP_MCP_AI_CRM_Web_Form_Listener::handle_jetformbuilder( $payload );

		if ( is_wp_error( $crm ) ) {
			// A CRM outage must never break a booking form.
			$result['crm_error'] = $crm->get_error_code();
			return $result;
		}

		if ( is_array( $crm ) ) {
			$result['lead_id'] = isset( $crm['contact_id'] ) ? absint( $crm['contact_id'] ) : 0;
			$result['is_new']  = ! empty( $crm['is_new'] );
		}

		return $result;
	}

	/**
	 * Sanitise and shape a submission into the canonical payload.
	 *
	 * @since 2.4.0
	 *
	 * @param array $input Raw values.
	 * @return array
	 */
	public static function normalise( array $input ) {
		$payload = array(
			// Lowercase before sanitising: email local parts and domains are
			// case-insensitive for matching, and a case-preserving value would
			// create a second lead for the same person.
			'email'         => sanitize_email( strtolower( self::text( $input, 'email' ) ) ),
			'first_name'    => self::text( $input, 'first_name' ),
			'last_name'     => self::text( $input, 'last_name' ),
			'phone'         => self::text( $input, 'phone' ),
			'subject'       => self::text( $input, 'subject' ),
			'message'       => isset( $input['message'] ) && is_scalar( $input['message'] )
				? sanitize_textarea_field( (string) $input['message'] )
				: '',
			'form_id'       => isset( $input['form_id'] ) ? absint( $input['form_id'] ) : 0,
			'form_title'    => self::text( $input, 'form_title' ),
			'submission_id' => self::text( $input, 'submission_id' ),
			'source_url'    => isset( $input['source_url'] ) && is_scalar( $input['source_url'] )
				? esc_url_raw( (string) $input['source_url'] )
				: '',
			'user_id'       => isset( $input['user_id'] ) ? absint( $input['user_id'] ) : 0,
			'created_at'    => self::text( $input, 'created_at' ),
		);

		if ( '' === $payload['created_at'] ) {
			$payload['created_at'] = gmdate( 'c' );
		}

		return $payload;
	}

	/**
	 * Read a scalar field as sanitised text.
	 *
	 * @since 2.4.0
	 *
	 * @param array  $input Input array.
	 * @param string $key   Field key.
	 * @return string
	 */
	private static function text( array $input, $key ) {
		if ( ! isset( $input[ $key ] ) || ! is_scalar( $input[ $key ] ) ) {
			return '';
		}

		return sanitize_text_field( (string) $input[ $key ] );
	}
}
