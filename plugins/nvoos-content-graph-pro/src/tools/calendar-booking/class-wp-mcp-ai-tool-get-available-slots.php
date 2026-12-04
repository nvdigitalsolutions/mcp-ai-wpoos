<?php
/**
 * Calendar appointment/slot tool (ecosystem port — Wave F2, calendar extras batch).
 *
 * Ported from the base Pro addon's `addons/pro/includes/tools/calendar-booking/class-wp-mcp-ai-tool-get-available-slots.php` for the standalone
 * `nvoos-content-graph-pro` addon. Kept byte-identical. The base Pro
 * addon owns the class in monolith installs — the addon's autoloader
 * skips its copy when `NVOOS_CONTENT_GRAPH_PRO_PATH` is defined (see the plugin
 * entry).
 *
 * Tree-only: the base tree ships this file but the monolith's inline
 * tool map never registers it — the standalone filter/ecosystem
 * registrations below are the standalone registrations (CRM CC-extras
 * precedent).
 *
 * Documented deviations: `declare(strict_types=1)` added; text domain
 * `nvoos-content-graph-pro`; no path constants — no path swaps.
 *
 * @package NvoosContentGraphPro
 * @since 1.1.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_MCP_AI_Tool_Get_Available_Slots tool.
 */
class WP_MCP_AI_Tool_Get_Available_Slots implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	/**
	 * Check if tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false; }
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_calendar_booking_toolkit'] );
	}
	/**
	 * Get unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		return __( 'Calendar Booking toolkit is not enabled.', 'nvoos-content-graph-pro' );
	}
		/**
		 * Get the tool slug.
		 *
		 * @return string
		 */
	public function get_slug() {
		return 'get_available_slots'; }
	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Get Available Slots', 'nvoos-content-graph-pro' ); }
	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Get list of available time slots for booking appointments.', 'nvoos-content-graph-pro' );
	}
	/**
	 * Get usage guidance for this tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Listing every open time window for a date so a client can pick one.', 'nvoos-content-graph-pro' ),
			'when_not_to_use' => __( 'Checking a single specific window; use check_availability for one-slot verification.', 'nvoos-content-graph-pro' ),
			'related_tools'   => array( 'check_availability', 'create_appointment', 'generate_booking_link' ),
			'notes'           => __( 'Slots derive from configured business hours; pass provider_id/service_id or instance_id to include external systems.', 'nvoos-content-graph-pro' ),
		);
	}
		/**
		 * Get the parameters schema.
		 *
		 * @return array
		 */
	public function get_parameters_schema() {
		return array(
			'type'       => 'object',
			'properties' => array(
				'date'             => array(
					'type'        => 'string',
					'description' => __( 'Date to check (Y-m-d format)', 'nvoos-content-graph-pro' ),
				),
				'duration_minutes' => array(
					'type'        => 'integer',
					'description' => __( 'Required duration', 'nvoos-content-graph-pro' ),
					'default'     => 60,
				),
				'provider_id'      => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Optional JetAppointment provider ID (the configured provider CPT).', 'nvoos-content-graph-pro' ),
				),
				'service_id'       => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Optional JetAppointment service ID (the configured service CPT).', 'nvoos-content-graph-pro' ),
				),
				'instance_id'      => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Optional JetBooking instance ID (units/rooms).', 'nvoos-content-graph-pro' ),
				),
				'check_external_systems' => array(
					'type'        => 'boolean',
					'default'     => true,
					'description' => __( 'Include JetAppointment/JetBooking availability in the result.', 'nvoos-content-graph-pro' ),
				),
			),
			'required'   => array( 'date' ),
		);
	}
		/**
		 * Get capability flags for this tool.
		 *
		 * @return array
		 */
	public function get_capability_flags() {
		return array( 'pro', 'database-read', 'phase-2.6' ); }
	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'toolkit_not_available', self::get_unavailable_reason() );
		}
		$date = ! empty( $arguments['date'] ) ? sanitize_text_field( $arguments['date'] ) : '';
		if ( empty( $date ) || ! strtotime( $date ) ) {
			return new WP_Error( 'invalid_date', __( 'Valid date is required.', 'nvoos-content-graph-pro' ) );
		}
		$duration = ! empty( $arguments['duration_minutes'] ) ? absint( $arguments['duration_minutes'] ) : 60;
		$slots    = $this->calculate_available_slots( $date, $duration );

		// Tag native slots with source.
		foreach ( $slots as &$slot ) {
			$slot['source'] = 'nvoos';
		}
		unset( $slot );

		// Merge external system slots (v1.5.0).
		$check_external = ! isset( $arguments['check_external_systems'] ) || ! empty( $arguments['check_external_systems'] );
		if ( $check_external && class_exists( 'WP_MCP_AI_Booking_Adapter_Factory' ) ) {
			// JetAppointment slots.
			if ( WP_MCP_AI_Booking_Adapter_Factory::has_jetappointment() ) {
				$ja_context = array();
				if ( ! empty( $arguments['provider_id'] ) ) {
					$ja_context['provider_id'] = absint( $arguments['provider_id'] );
				}
				if ( ! empty( $arguments['service_id'] ) ) {
					$ja_context['service_id'] = absint( $arguments['service_id'] );
				}
				$ja_adapter = WP_MCP_AI_Booking_Adapter_Factory::get_jetappointment();
				$ja_result  = $ja_adapter->get_available_slots( $date, $duration, $ja_context );
				if ( ! is_wp_error( $ja_result ) && ! empty( $ja_result['slots'] ) ) {
					$slots = array_merge( $slots, $ja_result['slots'] );
				}
			}

			// JetBooking slots.
			if ( WP_MCP_AI_Booking_Adapter_Factory::has_jetbooking() && ! empty( $arguments['instance_id'] ) ) {
				$jb_context = array( 'instance_id' => absint( $arguments['instance_id'] ) );
				$jb_adapter = WP_MCP_AI_Booking_Adapter_Factory::get_jetbooking();
				$jb_result  = $jb_adapter->get_available_slots( $date, $duration, $jb_context );
				if ( ! is_wp_error( $jb_result ) && ! empty( $jb_result['slots'] ) ) {
					$slots = array_merge( $slots, $jb_result['slots'] );
				}
			}
		}

		return array(
			'success'          => true,
			'date'             => $date,
			'duration_minutes' => $duration,
			'available_slots'  => $slots,
			'total_slots'      => count( $slots ),
		);
	}
	/**
	 * Calculate_available_slots.
	 *
	 * @param mixed $date Parameter.
	 * @param mixed $duration Parameter.
	 * @return array|WP_Error Result.
	 */
	private function calculate_available_slots( $date, $duration ) {
		$day_of_week    = strtolower( gmdate( 'l', strtotime( $date ) ) );
		$business_hours = get_option( 'wp_mcp_ai_business_hours', array() );
		if ( empty( $business_hours[ $day_of_week ] ) || empty( $business_hours[ $day_of_week ]['enabled'] ) ) {
			return array();
		}
		$slots         = array();
		$start         = $business_hours[ $day_of_week ]['start_time'];
		$end           = $business_hours[ $day_of_week ]['end_time'];
		$slot_duration = ! empty( $business_hours[ $day_of_week ]['slot_duration'] ) ? $business_hours[ $day_of_week ]['slot_duration'] : 60;
		$current_time  = strtotime( $date . ' ' . $start );
		$end_time      = strtotime( $date . ' ' . $end );
		while ( $current_time + ( $duration * 60 ) <= $end_time ) {
			$slot_start = gmdate( 'Y-m-d H:i:s', $current_time );
			$slot_end   = gmdate( 'Y-m-d H:i:s', $current_time + ( $duration * 60 ) );
			$args       = array(
				'post_type'   => 'mcp_appointment',
				'post_status' => 'publish',
				'meta_query'  => array(
					'relation' => 'AND',
					array(
						'key'     => '_status',
						'value'   => array( 'confirmed', 'pending' ),
						'compare' => 'IN',
					),
					array(
						'key'     => '_start_time',
						'value'   => $slot_end,
						'compare' => '<',
						'type'    => 'DATETIME',
					),
					array(
						'key'     => '_end_time',
						'value'   => $slot_start,
						'compare' => '>',
						'type'    => 'DATETIME',
					),
				),
			);
			$query      = new WP_Query( $args );
			if ( ! $query->have_posts() ) {
				$slots[] = array(
					'start_time' => $slot_start,
					'end_time'   => $slot_end,
					'available'  => true,
				);
			}
			$current_time += ( $slot_duration * 60 );
		}
		return $slots;
	}
}
