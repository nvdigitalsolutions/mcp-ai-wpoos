<?php
/**
 * Tool: table availability for a reservation date.
 *
 * Returns only seatable times for the requested party size — never guest data
 * and never exact remaining covers.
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
 * Availability reader for the reservation engine.
 */
class WP_MCP_AI_Tool_Get_Table_Availability implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'get_table_availability';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Get Table Availability', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Returns the seatable reservation times for a date and party size, using the venue serving windows and per-slot covers capacity. Only available times are returned; no guest data is exposed.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Before creating a reservation: show the guest which times can still take their party.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Creating the booking; use create_reservation. Appointments (non-F&B); use get_available_slots.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'create_reservation', 'get_appointment_details', 'cancel_appointment' ),
			'notes'           => __( 'Times are venue-local; the response carries the timezone name. Capacity is covers per seating slot.', 'mcp-ai-wpoos-pro' ),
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
					'description' => __( 'Reservation date (YYYY-MM-DD).', 'mcp-ai-wpoos-pro' ),
					'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
				),
				'party_size' => array(
					'type'        => 'integer',
					'description' => __( 'Party size in covers. Default: 2.', 'mcp-ai-wpoos-pro' ),
					'default'     => 2,
					'minimum'     => 1,
					'maximum'     => 100,
				),
				'venue'      => array(
					'type'        => 'string',
					'description' => __( 'Optional venue label when one site runs several rooms.', 'mcp-ai-wpoos-pro' ),
					'default'     => '',
				),
			),
			'required'   => array( 'date' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'read';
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
			'risk_level'            => 'info',
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'pro',
			'read-only',
			'local-only',
			'requires-capability',
			'cacheable',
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
		$date       = isset( $arguments['date'] ) ? sanitize_text_field( $arguments['date'] ) : '';
		$party_size = isset( $arguments['party_size'] ) ? absint( $arguments['party_size'] ) : 2;
		$venue      = isset( $arguments['venue'] ) ? sanitize_text_field( $arguments['venue'] ) : '';

		$result = WP_MCP_AI_Reservation_Service::availability( $date, $party_size, $venue );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return array_merge(
			array( 'success' => true ),
			$result
		);
	}
}
