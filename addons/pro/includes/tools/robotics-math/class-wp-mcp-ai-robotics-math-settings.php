<?php
/**
 * Robotics Mathematics Pro Toolkit — Settings.
 *
 * Central configuration for the deterministic robotics-maths toolkit. All
 * values live in the dedicated `wp_mcp_ai_robotics_math_settings` option;
 * the toolkit master toggle remains in the shared `wp_mcp_ai_settings`
 * option so the central registry and Tools section can gate loading exactly
 * like every other Pro toolkit.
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
 * Settings accessor for the Robotics Mathematics toolkit.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Settings {

	/**
	 * Dedicated toolkit settings option name.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'wp_mcp_ai_robotics_math_settings';

	/**
	 * Default settings.
	 *
	 * @var array<string,mixed>
	 */
	private static $defaults = array(
		'default_angle_unit'       => 'rad',
		'default_frame_convention' => 'z_up_right_handed',
		'accuracy_tolerance'       => 1.0e-6,
		'ik_max_iterations'        => 200,
		'ik_damping'               => 1.0e-3,
		'rrt_max_samples'          => 5000,
		'trajectory_max_samples'   => 1000,
		'point_cloud_max'          => 100000,
		'plot_max_width'           => 1024,
		'plot_max_height'          => 1024,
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

		$all['default_angle_unit']       = in_array( $all['default_angle_unit'], array( 'rad', 'deg' ), true ) ? $all['default_angle_unit'] : 'rad';
		$all['default_frame_convention'] = is_string( $all['default_frame_convention'] ) && '' !== $all['default_frame_convention'] ? $all['default_frame_convention'] : 'z_up_right_handed';
		$all['accuracy_tolerance']       = (float) $all['accuracy_tolerance'];
		if ( $all['accuracy_tolerance'] <= 0.0 ) {
			$all['accuracy_tolerance'] = 1.0e-6;
		}
		$all['ik_max_iterations']      = max( 1, absint( $all['ik_max_iterations'] ) );
		$all['ik_damping']             = max( 1.0e-12, (float) $all['ik_damping'] );
		$all['rrt_max_samples']        = max( 1, absint( $all['rrt_max_samples'] ) );
		$all['trajectory_max_samples'] = max( 2, absint( $all['trajectory_max_samples'] ) );
		$all['point_cloud_max']        = max( 1, absint( $all['point_cloud_max'] ) );
		$all['plot_max_width']         = max( 64, absint( $all['plot_max_width'] ) );
		$all['plot_max_height']        = max( 64, absint( $all['plot_max_height'] ) );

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

		return is_array( $settings ) && ! empty( $settings['enable_robotics_math_toolkit'] );
	}

	/**
	 * Effective angle unit (normalised to rad/deg).
	 *
	 * @param string $explicit Optional explicit unit.
	 * @return string
	 */
	public static function resolve_angle_unit( $explicit = '' ) {
		$unit = '' !== (string) $explicit ? (string) $explicit : (string) self::get( 'default_angle_unit', 'rad' );

		return in_array( $unit, array( 'rad', 'deg' ), true ) ? $unit : 'rad';
	}

	/**
	 * Effective frame convention.
	 *
	 * @param string $explicit Optional explicit convention.
	 * @return string
	 */
	public static function resolve_frame_convention( $explicit = '' ) {
		$conv = '' !== (string) $explicit ? (string) $explicit : (string) self::get( 'default_frame_convention', 'z_up_right_handed' );

		return '' !== $conv ? $conv : 'z_up_right_handed';
	}
}
