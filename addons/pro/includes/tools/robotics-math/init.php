<?php
/**
 * Robotics Mathematics Pro Toolkit — Initialization.
 *
 * Registers the `enable_robotics_math_toolkit` default in the shared plugin
 * settings schema, then loads the toolkit services and admin settings page
 * when the toggle is on. Tools register through the central Pro tool map in
 * mcp-ai-wpoos-pro.php, gated on the same setting.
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

if ( ! function_exists( 'wp_mcp_ai_robotics_math_settings_defaults' ) ) {
	/**
	 * Register the `enable_robotics_math_toolkit` toggle in the plugin
	 * settings schema.
	 *
	 * @param array $settings Existing settings defaults.
	 * @return array
	 */
	function wp_mcp_ai_robotics_math_settings_defaults( $settings ) {
		if ( is_array( $settings ) ) {
			$settings['enable_robotics_math_toolkit'] = false;
		}

		return $settings;
	}
}
add_filter( 'wp_mcp_ai_settings_defaults', 'wp_mcp_ai_robotics_math_settings_defaults' );

$robotics_math_settings      = get_option( 'wp_mcp_ai_settings', array() );
$robotics_math_is_enabled    = is_array( $robotics_math_settings ) && ! empty( $robotics_math_settings['enable_robotics_math_toolkit'] );
$robotics_math_is_base       = function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version();
$robotics_math_is_pro_active = defined( 'WP_MCP_AI_PRO_VERSION' );

if ( $robotics_math_is_enabled && ( ! $robotics_math_is_base || $robotics_math_is_pro_active ) ) {
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-settings.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-standards.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-geometry-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-kinematics-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-sensing-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-planning-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-control-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-plot-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-presets.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-tool-base.php';

	if ( is_admin() ) {
		$robotics_math_pro_path = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : dirname( __DIR__, 3 ) . '/';
		require_once $robotics_math_pro_path . 'includes/admin/class-wp-mcp-ai-robotics-math-settings-page.php';
		WP_MCP_AI_Robotics_Math_Settings_Page::init();
	}
}
