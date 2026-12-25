<?php
/**
 * Video Production Shot List Custom Post Type.
 *
 * Stores a video plan — a brief plus an ordered list of shots — used by the
 * video shotgun/shot-list orchestration tools (Proposal 233, Track B).
 * Each shot carries the shot-card fields recommended by 2026 multi-shot
 * workflows (start / action / camera / ending), a continuity reference asset,
 * an audio plan, and a status.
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
 * Registers and manages the Video Production shot-list custom post type.
 *
 * @since 1.6.0
 */
class WP_MCP_AI_Video_Shotlist_CPT {

	/**
	 * Post type slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_vp_shotlist';

	/**
	 * Initialize the class.
	 *
	 * @since 1.6.0
	 */
	public static function init() {
		// Only available in Full / Pro version.
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return;
		}

		// Only initialize if the Video Production toolkit is enabled.
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_video_production_toolkit'] ) ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
	}

	/**
	 * Register the shot-list custom post type.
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
					'name'               => _x( 'Shot Lists', 'post type general name', 'mcp-ai-wpoos-pro' ),
					'singular_name'      => _x( 'Shot List', 'post type singular name', 'mcp-ai-wpoos-pro' ),
					'menu_name'          => _x( 'Shot Lists', 'admin menu', 'mcp-ai-wpoos-pro' ),
					'add_new_item'       => __( 'Add New Shot List', 'mcp-ai-wpoos-pro' ),
					'edit_item'          => __( 'Edit Shot List', 'mcp-ai-wpoos-pro' ),
					'view_item'          => __( 'View Shot List', 'mcp-ai-wpoos-pro' ),
					'all_items'          => __( 'All Shot Lists', 'mcp-ai-wpoos-pro' ),
					'search_items'       => __( 'Search Shot Lists', 'mcp-ai-wpoos-pro' ),
					'not_found'          => __( 'No shot lists found', 'mcp-ai-wpoos-pro' ),
					'not_found_in_trash' => __( 'No shot lists found in trash', 'mcp-ai-wpoos-pro' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_rest'    => true,
				'capability_type' => 'post',
				'map_meta_cap'    => true,
				'hierarchical'    => false,
				'supports'        => array( 'title', 'editor', 'custom-fields' ),
				'has_archive'     => false,
				'rewrite'         => false,
				'query_var'       => false,
			)
		);
	}

	/**
	 * Register shot-list post-meta keys.
	 *
	 * @since 1.6.0
	 *
	 * @return void
	 */
	public static function register_meta() {
		$string_meta = array(
			'_vp_shotlist_brief'      => 'The original creative brief for the shot list.',
			'_vp_shotlist_aspect'     => 'Default aspect ratio (e.g. 16:9, 9:16, 1:1).',
			'_vp_shotlist_model_hint' => 'Optional default model hint (from the 141 media-model catalogue).',
			'_vp_shotlist_status'     => 'Shot-list status (draft, in_progress, ready).',
		);
		foreach ( $string_meta as $key => $description ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'description'       => $description,
					'single'            => true,
					'show_in_rest'      => true,
					'sanitize_callback' => 'sanitize_text_field',
				)
			);
		}

		register_post_meta(
			self::POST_TYPE,
			'_vp_shotlist_shots',
			array(
				'type'              => 'array',
				'description'       => 'Ordered list of shot cards: index, duration, description, start, action, camera, ending, aspect, model_hint, continuity_ref, audio_plan, status.',
				'single'            => true,
				'show_in_rest'      => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'object' ),
					),
				),
				'sanitize_callback' => array( __CLASS__, 'sanitize_shots' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			'_vp_shotlist_idempotency_key',
			array(
				'type'              => 'string',
				'description'       => 'Idempotency key for create de-duplication.',
				'single'            => true,
				'show_in_rest'      => false,
				'sanitize_callback' => 'sanitize_text_field',
			)
		);
	}

	/**
	 * Sanitize a shots array.
	 *
	 * @since 1.6.0
	 *
	 * @param mixed $value Raw value.
	 * @return array
	 */
	public static function sanitize_shots( $value ) {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$clean = array();
		foreach ( $value as $shot ) {
			if ( ! is_array( $shot ) ) {
				continue;
			}
			$clean[] = array(
				'index'               => isset( $shot['index'] ) ? absint( $shot['index'] ) : 0,
				'duration'            => isset( $shot['duration'] ) ? absint( $shot['duration'] ) : 0,
				'description'         => isset( $shot['description'] ) ? sanitize_textarea_field( (string) $shot['description'] ) : '',
				'start'               => isset( $shot['start'] ) ? sanitize_text_field( (string) $shot['start'] ) : '',
				'action'              => isset( $shot['action'] ) ? sanitize_text_field( (string) $shot['action'] ) : '',
				'camera'              => isset( $shot['camera'] ) ? sanitize_text_field( (string) $shot['camera'] ) : '',
				'ending'              => isset( $shot['ending'] ) ? sanitize_text_field( (string) $shot['ending'] ) : '',
				'aspect'              => isset( $shot['aspect'] ) ? sanitize_text_field( (string) $shot['aspect'] ) : '',
				'model_hint'          => isset( $shot['model_hint'] ) ? sanitize_key( (string) $shot['model_hint'] ) : '',
				'continuity_ref'      => isset( $shot['continuity_ref'] ) ? absint( $shot['continuity_ref'] ) : 0,
				'audio_plan'          => isset( $shot['audio_plan'] ) ? sanitize_text_field( (string) $shot['audio_plan'] ) : '',
				'status'              => isset( $shot['status'] ) ? sanitize_key( (string) $shot['status'] ) : 'pending',
				'board_attachment_id' => isset( $shot['board_attachment_id'] ) ? absint( $shot['board_attachment_id'] ) : 0,
			);
		}
		return $clean;
	}
}
