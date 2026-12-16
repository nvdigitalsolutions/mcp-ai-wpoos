<?php
/**
 * Robotics Training — Checkoff CPT (`mcp_ai_rt_checkoff`).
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';

/**
 * `mcp_ai_rt_checkoff` registration.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Checkoff_CPT {

	/**
	 * CPT slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_rt_checkoff';

	/**
	 * Hook CPT registration on `init`.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 12 );
	}

	/**
	 * Register the CPT when the toolkit is enabled.
	 *
	 * @return bool
	 */
	public static function register() {
		if ( ! WP_MCP_AI_Robotics_Training_Settings::is_enabled() ) {
			return false;
		}

		if ( post_type_exists( self::POST_TYPE ) ) {
			return true;
		}

		$labels = array(
			'name'          => __( 'Checkoffs', 'mcp-ai-wpoos-pro' ),
			'singular_name' => __( 'Checkoff', 'mcp-ai-wpoos-pro' ),
			'menu_name'     => __( 'Checkoffs', 'mcp-ai-wpoos-pro' ),
			'add_new_item'  => __( 'Add New Checkoff', 'mcp-ai-wpoos-pro' ),
			'edit_item'     => __( 'Edit Checkoff', 'mcp-ai-wpoos-pro' ),
			'search_items'  => __( 'Search Checkoffs', 'mcp-ai-wpoos-pro' ),
			'not_found'     => __( 'No checkoffs found.', 'mcp-ai-wpoos-pro' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => $labels,
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => false,
				'show_in_rest'        => false,
				'has_archive'         => false,
				'rewrite'             => false,
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'supports'            => array( 'title' ),
				'exclude_from_search' => true,
				'menu_icon'           => 'dashicons-yes-alt',
			)
		);

		return true;
	}

	/**
	 * Return the CPT slug.
	 *
	 * @return string
	 */
	public static function get_post_type() {
		return self::POST_TYPE;
	}
}
