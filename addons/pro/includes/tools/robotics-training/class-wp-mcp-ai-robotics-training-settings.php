<?php
/**
 * Robotics Training Pro Toolkit — Settings.
 *
 * Central configuration for the Team Academy and Robot Companion features.
 * All values live in the dedicated `wp_mcp_ai_robotics_training_settings`
 * option; the toolkit master toggle remains in the shared
 * `wp_mcp_ai_settings` option so the central registry and Tools section can
 * gate loading exactly like every other Pro toolkit.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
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
 * Settings accessor for the Robotics Training toolkit.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Settings {

	/**
	 * Dedicated toolkit settings option name.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'wp_mcp_ai_robotics_training_settings';

	/**
	 * Default settings.
	 *
	 * @var array<string,mixed>
	 */
	private static $defaults = array(
		'default_program_id'          => 0,
		'default_timezone'            => '',
		'mentor_timezone'             => '',
		'consent_required'            => true,
		'allow_self_service_progress' => false,
		'default_quiz_pass_threshold' => 80,
		'evidence_host_allowlist'     => array( 'github.com' ),
		'max_evidence_urls'           => 10,
		'retention_days'              => 0,
		'enable_robot_companion'      => true,
		'pit_model_provider'          => 'ollama',
		'pit_model'                   => '',
		'voltage_dip_threshold_v'     => 11.5,
		'loop_overrun_threshold_ms'   => 20.0,
		'can_util_threshold_pct'      => 80.0,
		'stator_limits_a'             => array(),
		'telemetry_max_rows'          => 50000,
	);

	/**
	 * Return the default settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults() {
		return self::$defaults;
	}

	/**
	 * Get all settings merged over the defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function get_all() {
		$saved = get_option( self::OPTION_KEY, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$all = wp_parse_args( $saved, self::$defaults );

		// A single scalar where a list/map is expected is ignored rather than
		// causing type errors downstream.
		if ( ! is_array( $all['evidence_host_allowlist'] ) ) {
			$all['evidence_host_allowlist'] = array();
		}
		if ( ! is_array( $all['stator_limits_a'] ) ) {
			$all['stator_limits_a'] = array();
		}

		return $all;
	}

	/**
	 * Get a single setting.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $fallback Fallback when the key is unset.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::get_all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether the toolkit master toggle is enabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return is_array( $settings ) && ! empty( $settings['enable_robotics_training_toolkit'] );
	}

	/**
	 * Whether the Robot Companion feature (Feature B) is enabled.
	 *
	 * Requires both the toolkit master toggle and the Robot Companion
	 * sub-toggle (default on).
	 *
	 * @return bool
	 */
	public static function is_robot_companion_enabled() {
		return self::is_enabled() && (bool) self::get( 'enable_robot_companion', true );
	}

	/**
	 * Whether the Robot Companion sub-toggle itself is on (independent of the
	 * master toggle). Used by the preset registry, which loads presets even
	 * before the toolkit is enabled in some admin contexts.
	 *
	 * @return bool
	 */
	public static function is_robot_companion_toggle_on() {
		return (bool) self::get( 'enable_robot_companion', true );
	}

	/**
	 * Resolve the effective timezone: explicit value, configured default, site
	 * timezone, then UTC.
	 *
	 * @param string $explicit Optional explicit IANA timezone.
	 * @return string
	 */
	public static function resolve_timezone( $explicit = '' ) {
		$candidates = array(
			(string) $explicit,
			(string) self::get( 'default_timezone', '' ),
			function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '',
			'UTC',
		);

		foreach ( $candidates as $candidate ) {
			if ( '' === $candidate ) {
				continue;
			}
			try {
				new DateTimeZone( $candidate );
				return $candidate;
			} catch ( Exception $e ) {
				continue;
			}
		}

		return 'UTC';
	}

	/**
	 * Validate an IANA timezone identifier.
	 *
	 * @param string $timezone Candidate timezone.
	 * @return bool
	 */
	public static function is_valid_timezone( $timezone ) {
		if ( ! is_string( $timezone ) || '' === trim( $timezone ) ) {
			return false;
		}

		try {
			new DateTimeZone( $timezone );
			return true;
		} catch ( Exception $e ) {
			return false;
		}
	}
}
