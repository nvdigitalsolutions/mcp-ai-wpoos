<?php
/**
 * Robotics Training Pro Toolkit — Initialization.
 *
 * Registers the `enable_robotics_training_toolkit` default in the shared
 * plugin settings schema, then loads the toolkit services, CPTs and admin
 * settings page when the toggle is on. Tools register through the central Pro
 * tool map in mcp-ai-wpoos-pro.php, gated on the same setting.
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

if ( ! function_exists( 'wp_mcp_ai_robotics_training_settings_defaults' ) ) {
	/**
	 * Register the `enable_robotics_training_toolkit` toggle in the plugin
	 * settings schema.
	 *
	 * @param array $settings Existing settings defaults.
	 * @return array
	 */
	function wp_mcp_ai_robotics_training_settings_defaults( $settings ) {
		if ( is_array( $settings ) ) {
			$settings['enable_robotics_training_toolkit'] = false;
		}

		return $settings;
	}
}
add_filter( 'wp_mcp_ai_settings_defaults', 'wp_mcp_ai_robotics_training_settings_defaults' );

$robotics_training_settings      = get_option( 'wp_mcp_ai_settings', array() );
$robotics_training_is_enabled    = is_array( $robotics_training_settings ) && ! empty( $robotics_training_settings['enable_robotics_training_toolkit'] );
$robotics_training_is_base       = function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version();
$robotics_training_is_pro_active = defined( 'WP_MCP_AI_PRO_VERSION' );

if ( $robotics_training_is_enabled && ( ! $robotics_training_is_base || $robotics_training_is_pro_active ) ) {
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';

	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-program-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-track-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-lesson-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-trainee-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-checkoff-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-review-cpt.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-cpt.php';

	WP_MCP_AI_Robotics_Training_Program_CPT::init();
	WP_MCP_AI_Robotics_Training_Track_CPT::init();
	WP_MCP_AI_Robotics_Training_Lesson_CPT::init();
	WP_MCP_AI_Robotics_Training_Trainee_CPT::init();
	WP_MCP_AI_Robotics_Training_Checkoff_CPT::init();
	WP_MCP_AI_Robotics_Training_Session_CPT::init();
	WP_MCP_AI_Robotics_Training_Review_CPT::init();
	WP_MCP_AI_Robotics_Training_Run_CPT::init();

	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-curriculum-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-progress-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-session-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-review-service.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-report-builder.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser-csv.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-parser-json.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-run-metrics.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-presets.php';
	require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-tool-base.php';

	// Daily retention sweep for completed sessions older than retention_days.
	add_action( 'wp_mcp_ai_robotics_training_retention_sweep', array( 'WP_MCP_AI_Robotics_Training_Session_Service', 'prune_retention' ) );
	if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'wp_mcp_ai_robotics_training_retention_sweep' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wp_mcp_ai_robotics_training_retention_sweep' );
	}

	if ( is_admin() ) {
		$robotics_training_pro_path = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH : dirname( __DIR__, 3 ) . '/';
		require_once $robotics_training_pro_path . 'includes/admin/class-wp-mcp-ai-robotics-training-settings-page.php';
		WP_MCP_AI_Robotics_Training_Settings_Page::init();
	}
}
