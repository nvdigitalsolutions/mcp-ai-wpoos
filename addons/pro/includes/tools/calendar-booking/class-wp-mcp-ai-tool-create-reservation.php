<?php
/**
 * Tool: create a pending F&B reservation request.
 *
 * Request-first: the record is stored as PENDING and the operator confirms in
 * WordPress. Guest data is validated and capped by the service; the tool is
 * the operator/assistant path, so it requires `edit_posts`.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Calendar_Booking_Toolkit
 * @since 1.0.0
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
 * Reservation creator for the F&B reservation engine.
 */
class WP_MCP_AI_Tool_Create_Reservation implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'create_reservation';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Create Reservation', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Creates a pending restaurant reservation request (date, seating time, party size, guest details, occasion, notes). The venue confirms it in WordPress. Obtain the date\'s available times first with get_table_availability.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Recording a guest reservation request for a table/venue after checking get_table_availability.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Creating a service appointment with a provider; use create_appointment. Confirming a request; edit the appointment status in WordPress.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'get_table_availability', 'get_appointment_details', 'cancel_appointment' ),
			'notes'           => __( 'Status starts at pending. The response includes a signed cancellation token the guest can use.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'date'       => array(
					'type'        => 'string',
					'description' => __( 'Reservation date (YYYY-MM-DD), within the next 90 days.', 'mcp-ai-wpoos-pro' ),
					'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
				),
				'slot'       => array(
					'type'        => 'string',
					'description' => __( 'Seating time (HH:MM, venue-local) from get_table_availability.', 'mcp-ai-wpoos-pro' ),
					'pattern'     => '^([01]\\d|2[0-3]):[0-5]\\d$',
				),
				'party_size' => array(
					'type'        => 'integer',
					'description' => __( 'Party size in covers.', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 1,
					'maximum'     => 100,
				),
				'name'       => array(
					'type'        => 'string',
					'description' => __( 'Guest name.', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 120,
				),
				'email'      => array(
					'type'        => 'string',
					'description' => __( 'Guest email (confirmation + cancellation link).', 'mcp-ai-wpoos-pro' ),
					'format'      => 'email',
				),
				'phone'      => array(
					'type'        => 'string',
					'description' => __( 'Guest phone (optional).', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 40,
				),
				'occasion'   => array(
					'type'        => 'string',
					'description' => __( 'Occasion (optional), e.g. birthday, anniversary.', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 60,
				),
				'notes'      => array(
					'type'        => 'string',
					'description' => __( 'Accessibility, allergies or seating preference (optional).', 'mcp-ai-wpoos-pro' ),
					'maxLength'   => 500,
				),
				'venue'      => array(
					'type'        => 'string',
					'description' => __( 'Optional venue label when one site runs several rooms.', 'mcp-ai-wpoos-pro' ),
					'default'     => '',
				),
				'consent'    => array(
					'type'        => 'boolean',
					'description' => __( 'True when the guest agreed to the reservation and privacy terms.', 'mcp-ai-wpoos-pro' ),
					'default'     => true,
				),
			),
			'required'   => array( 'date', 'slot', 'party_size', 'name', 'email' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * {@inheritdoc}
	 */
	public function requires_base_pro() {
		return true;
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_definition() {
		return array(
			'name'                  => $this->get_name(),
			'description'           => $this->get_description(),
			'toolkit'               => 'calendar_booking',
			'post_type'             => 'mcp_appointment',
			'pattern_compatibility' => array( 'orchestrator', 'sequential' ),
			'profession_tags'       => array( 'administrator', 'coordinator', 'receptionist' ),
			'risk_level'            => 'write',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'pro',
			'write',
			'local-only',
			'requires-capability',
			'idempotent',
		);
	}

	/**
	 * Availability check used by the registry.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_calendar_booking_toolkit'] );
	}

	/**
	 * Reason shown when the tool is gated off.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'Calendar Booking toolkit is not enabled. Please enable it in plugin settings.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$input = array(
			'date'            => isset( $arguments['date'] ) ? sanitize_text_field( $arguments['date'] ) : '',
			'slot'            => isset( $arguments['slot'] ) ? sanitize_text_field( $arguments['slot'] ) : '',
			'party_size'      => isset( $arguments['party_size'] ) ? absint( $arguments['party_size'] ) : 0,
			'name'            => isset( $arguments['name'] ) ? sanitize_text_field( $arguments['name'] ) : '',
			'email'           => isset( $arguments['email'] ) ? sanitize_email( $arguments['email'] ) : '',
			'phone'           => isset( $arguments['phone'] ) ? sanitize_text_field( $arguments['phone'] ) : '',
			'notes'           => isset( $arguments['notes'] ) ? sanitize_textarea_field( $arguments['notes'] ) : '',
			'occasion'        => isset( $arguments['occasion'] ) ? sanitize_text_field( $arguments['occasion'] ) : '',
			'venue'           => isset( $arguments['venue'] ) ? sanitize_text_field( $arguments['venue'] ) : '',
			'consent'         => ! isset( $arguments['consent'] ) || (bool) $arguments['consent'],
			'source'          => 'assistant',
			'idempotency_key' => isset( $arguments['idempotency_key'] ) ? sanitize_text_field( $arguments['idempotency_key'] ) : '',
		);

		$result = WP_MCP_AI_Reservation_Service::create( $input );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array(
			'success'     => true,
			'reservation' => $result,
		);
	}
}
