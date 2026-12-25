<?php
/**
 * Video Production Timeline Custom Post Type.
 *
 * Stores an assembled timeline — the ordering of a shot list's completed
 * clips plus optional audio and caption tracks — used by the
 * `video_assemble_timeline` tool (Proposal 233, Track B, Story B2-01).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Video_Production_Toolkit
 * @since 1.6.0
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
 * Registers and manages the Video Production timeline custom post type.
 *
 * @since 1.6.0
 */
class WP_MCP_AI_Video_Timeline_CPT {

	/**
	 * Post type slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_vp_timeline';

	/**
	 * Initialize the class.
	 *
	 * @since 1.6.0
	 */
	public static function init() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_video_production_toolkit'] ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
	}

	/**
	 * Register the timeline custom post type.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => _x( 'Timelines', 'post type general name', 'mcp-ai-wpoos-pro' ),
					'singular_name'      => _x( 'Timeline', 'post type singular name', 'mcp-ai-wpoos-pro' ),
					'menu_name'          => _x( 'Timelines', 'admin menu', 'mcp-ai-wpoos-pro' ),
					'add_new_item'       => __( 'Add New Timeline', 'mcp-ai-wpoos-pro' ),
					'edit_item'          => __( 'Edit Timeline', 'mcp-ai-wpoos-pro' ),
					'view_item'          => __( 'View Timeline', 'mcp-ai-wpoos-pro' ),
					'all_items'          => __( 'All Timelines', 'mcp-ai-wpoos-pro' ),
					'search_items'       => __( 'Search Timelines', 'mcp-ai-wpoos-pro' ),
					'not_found'          => __( 'No timelines found', 'mcp-ai-wpoos-pro' ),
					'not_found_in_trash' => __( 'No timelines found in trash', 'mcp-ai-wpoos-pro' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => true,
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'hierarchical'    => false,
				'supports'        => array( 'title', 'custom-fields' ),
				'has_archive'     => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Register timeline post-meta keys.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function register_meta() {
		register_post_meta(
			self::POST_TYPE,
			'_vp_timeline_shotlist',
			array(
				'type'              => 'integer',
				'description'       => 'Source shot list post id.',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
			)
		);

		register_post_meta(
			self::POST_TYPE,
			'_vp_timeline_tracks',
			array(
				'type'              => 'array',
				'description'       => 'Tracks JSON: video[], audio[], captions.',
				'single'            => true,
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
				'sanitize_callback' => array( __CLASS__, 'sanitize_tracks' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			'_vp_timeline_output',
			array(
				'type'              => 'integer',
				'description'       => 'Final output attachment id.',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
			)
		);

		register_post_meta(
			self::POST_TYPE,
			'_vp_timeline_duration',
			array(
				'type'              => 'number',
				'description'       => 'Total duration in seconds.',
				'single'            => true,
				'show_in_rest'      => true,
				'sanitize_callback' => array( __CLASS__, 'sanitize_float' ),
			)
		);
	}

	/**
	 * Sanitize tracks array.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize_tracks( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$clean = array();
		foreach ( array( 'video', 'audio' ) as $key ) {
			if ( isset( $value[ $key ] ) && is_array( $value[ $key ] ) ) {
				$clean[ $key ] = array_map( 'absint', $value[ $key ] );
			} else {
				$clean[ $key ] = array();
			}
		}
		if ( isset( $value['captions'] ) && is_array( $value['captions'] ) ) {
			$clean['captions'] = $value['captions'];
		}
		return $clean;
	}

	/**
	 * Sanitize a float value.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return float
	 */
	public static function sanitize_float( $value ) {
		return is_numeric( $value ) ? (float) $value : 0.0;
	}
}
