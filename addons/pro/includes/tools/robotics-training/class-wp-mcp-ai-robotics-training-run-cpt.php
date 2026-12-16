<?php
/**
 * Robotics Training — Run CPT (`mcp_ai_rt_run`).
 *
 * Stores derived metrics, coverage, anomalies and the import hash only —
 * raw CSV/JSON rows and log payloads are never persisted.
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
 * `mcp_ai_rt_run` registration.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Run_CPT {

	/**
	 * CPT slug.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_rt_run';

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
			'name'          => __( 'Robot Runs', 'mcp-ai-wpoos-pro' ),
			'singular_name' => __( 'Robot Run', 'mcp-ai-wpoos-pro' ),
			'menu_name'     => __( 'Robot Runs', 'mcp-ai-wpoos-pro' ),
			'add_new_item'  => __( 'Add New Robot Run', 'mcp-ai-wpoos-pro' ),
			'edit_item'     => __( 'Edit Robot Run', 'mcp-ai-wpoos-pro' ),
			'search_items'  => __( 'Search Robot Runs', 'mcp-ai-wpoos-pro' ),
			'not_found'     => __( 'No robot runs found.', 'mcp-ai-wpoos-pro' ),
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
				'menu_icon'           => 'dashicons-robot',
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

	/**
	 * Format a run post into the canonical array shape.
	 *
	 * @param int $run_id Run post ID.
	 * @return array<string,mixed>|null
	 */
	public static function format_run( $run_id ) {
		$run_id = absint( $run_id );
		$post   = get_post( $run_id );
		if ( ! ( $post instanceof WP_Post ) || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$metrics   = get_post_meta( $run_id, '_rt_run_metrics', true );
		$coverage  = get_post_meta( $run_id, '_rt_run_coverage', true );
		$anomalies = get_post_meta( $run_id, '_rt_run_anomalies', true );
		$pit       = get_post_meta( $run_id, '_rt_run_pit_report', true );
		$map       = get_post_meta( $run_id, '_rt_run_channel_map', true );

		return array(
			'id'             => $run_id,
			'label'          => (string) $post->post_title,
			'program_id'     => absint( get_post_meta( $run_id, '_rt_run_program_id', true ) ),
			'recorded_at'    => (string) get_post_meta( $run_id, '_rt_run_recorded_at', true ),
			'robot_revision' => (string) get_post_meta( $run_id, '_rt_run_robot_revision', true ),
			'battery'        => (string) get_post_meta( $run_id, '_rt_run_battery', true ),
			'notes'          => (string) get_post_meta( $run_id, '_rt_run_notes', true ),
			'lesson_id'      => absint( get_post_meta( $run_id, '_rt_run_lesson_id', true ) ),
			'format'         => (string) get_post_meta( $run_id, '_rt_run_format', true ),
			'source_label'   => (string) get_post_meta( $run_id, '_rt_run_source_label', true ),
			'hash'           => (string) get_post_meta( $run_id, '_rt_run_hash', true ),
			'channel_map'    => is_array( $map ) ? $map : array(),
			'coverage'       => is_array( $coverage ) ? $coverage : array(),
			'metrics'        => is_array( $metrics ) ? $metrics : array(),
			'anomalies'      => is_array( $anomalies ) ? $anomalies : array(),
			'pit_report'     => is_array( $pit ) ? $pit : array(),
		);
	}

	/**
	 * Find an existing run by its import hash.
	 *
	 * @param string $hash SHA-256 import hash.
	 * @return array<string,mixed>|null
	 */
	public static function find_by_hash( $hash ) {
		$hash = (string) $hash;
		if ( '' === $hash ) {
			return null;
		}

		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Hash lookup.
					array(
						'key'   => '_rt_run_hash',
						'value' => $hash,
					),
				),
			)
		);

		return empty( $ids ) ? null : self::format_run( (int) $ids[0] );
	}
}
