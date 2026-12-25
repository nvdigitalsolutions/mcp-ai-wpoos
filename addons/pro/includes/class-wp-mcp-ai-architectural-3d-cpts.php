<?php
/**
 * Architectural 3D Custom Post Types (Proposal 233, Track A — A1-10).
 *
 * - `mcp_ai_arch_scene`: a named 3D scene built from a floor plan.
 * - `mcp_ai_arch_job`: a render/scene job (async contract: status, output, error).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Architectural_Design_Toolkit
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
 * Registers the architectural 3D CPTs.
 *
 * @since 1.6.0
 */
class WP_MCP_AI_Architectural_3D_CPTs {

	/**
	 * Scene CPT slug.
	 *
	 * @var string
	 */
	const SCENE = 'mcp_ai_arch_scene';

	/**
	 * Job CPT slug.
	 *
	 * @var string
	 */
	const JOB = 'mcp_ai_arch_job';

	/**
	 * Initialize.
	 *
	 * @since 1.6.0
	 */
	public static function init() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_architectural_design_toolkit'] ) ) {
			return;
		}
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Register both CPTs and their meta.
	 *
	 * @since 1.6.0
	 */
	public static function register() {
		foreach ( array( self::SCENE, self::JOB ) as $post_type ) {
			register_post_type(
				$post_type,
				array(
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

		$string_meta = array(
			self::SCENE => array( '_arch_scene_units', '_arch_scene_engine', '_arch_scene_gltf_hash' ),
			self::JOB   => array( '_arch_job_kind', '_arch_job_status', '_arch_job_error', '_arch_job_idempotency_key', '_arch_job_correlation_id' ),
		);
		foreach ( $string_meta as $post_type => $keys ) {
			foreach ( $keys as $key ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => 'string',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'sanitize_text_field',
					)
				);
			}
		}

		$int_meta = array(
			self::SCENE => array( '_arch_scene_source_plan' ),
			self::JOB   => array( '_arch_job_output' ),
		);
		foreach ( $int_meta as $post_type => $keys ) {
			foreach ( $keys as $key ) {
				register_post_meta(
					$post_type,
					$key,
					array(
						'type'              => 'integer',
						'single'            => true,
						'show_in_rest'      => true,
						'sanitize_callback' => 'absint',
					)
				);
			}
		}
	}
}
