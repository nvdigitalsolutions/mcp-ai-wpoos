<?php
/**
 * Architectural 3D Job Helper (Proposal 233, Track A, A1-05/06/07/09).
 *
 * Shared helpers for the async render-job tools: create a `mcp_ai_arch_job`
 * record (status queued) with an idempotency key, read / cancel / serialize
 * job records. Keeps the job contract in one place so the four render/job
 * tools stay consistent.
 *
 * @package WP_MCP_AI_Pro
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
 * Job record helpers for the architectural 3D module.
 */
class WP_MCP_AI_Architectural_3D_Jobs {

	/**
	 * Terminal job statuses.
	 *
	 * @var string[]
	 */
	const TERMINAL = array( 'done', 'failed', 'cancelled' );

	/**
	 * Create (or return the existing) queued job for an idempotency key.
	 *
	 * When a non-terminal job with the same `_arch_job_idempotency_key` exists it
	 * is returned rather than a duplicate (idempotency-key replay).
	 *
	 * @param string $kind            Job kind (still|panorama|walkthrough|export).
	 * @param int    $scene_id        Scene post id.
	 * @param string $idempotency_key Caller-supplied idempotency key (optional).
	 * @param int    $user_id         Author user id.
	 * @return int|WP_Error Job post id.
	 */
	public static function create_job( $kind, $scene_id, $idempotency_key, $user_id ) {
		$kind            = sanitize_key( (string) $kind );
		$scene_id        = absint( $scene_id );
		$idempotency_key = '' !== (string) $idempotency_key ? sanitize_text_field( (string) $idempotency_key ) : '';

		if ( '' !== $idempotency_key ) {
			$existing = self::find_by_idempotency_key( $idempotency_key );
			if ( $existing ) {
				return $existing;
			}
		}

		$job_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Architectural_3D_CPTs::JOB,
				'post_status' => 'publish',
				'post_title'  => sprintf(
					/* translators: 1: job kind, 2: scene id. */
					__( '3D %1$s job — scene %2$d', 'mcp-ai-wpoos-pro' ),
					$kind,
					$scene_id
				),
				'post_author' => absint( $user_id ),
			),
			true
		);
		if ( is_wp_error( $job_id ) ) {
			return $job_id;
		}

		update_post_meta( $job_id, '_arch_job_kind', $kind );
		update_post_meta( $job_id, '_arch_job_status', 'queued' );
		update_post_meta( $job_id, '_arch_job_error', '' );
		update_post_meta( $job_id, '_arch_job_output', 0 );
		update_post_meta( $job_id, '_arch_job_idempotency_key', $idempotency_key );
		update_post_meta( $job_id, '_arch_job_scene', $scene_id );
		update_post_meta( $job_id, '_arch_job_correlation_id', wp_generate_uuid4() );

		return (int) $job_id;
	}

	/**
	 * Find a non-terminal job by idempotency key.
	 *
	 * @param string $idempotency_key Key.
	 * @return int Job post id or 0.
	 */
	public static function find_by_idempotency_key( $idempotency_key ) {
		$posts = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Architectural_3D_CPTs::JOB,
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					'relation' => 'AND',
					array(
						'key'   => '_arch_job_idempotency_key',
						'value' => $idempotency_key,
					),
					array(
						'key'     => '_arch_job_status',
						'value'   => array( 'queued', 'running' ),
						'compare' => 'IN',
					),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * Serialize a job post.
	 *
	 * @param int $job_id Job post id.
	 * @return array
	 */
	public static function serialize( $job_id ) {
		$job_id = absint( $job_id );
		return array(
			'id'             => $job_id,
			'kind'           => (string) get_post_meta( $job_id, '_arch_job_kind', true ),
			'status'         => (string) get_post_meta( $job_id, '_arch_job_status', true ),
			'output'         => (int) get_post_meta( $job_id, '_arch_job_output', true ),
			'error'          => (string) get_post_meta( $job_id, '_arch_job_error', true ),
			'scene_id'       => (int) get_post_meta( $job_id, '_arch_job_scene', true ),
			'correlation_id' => (string) get_post_meta( $job_id, '_arch_job_correlation_id', true ),
		);
	}

	/**
	 * Mark a job cancelled if it is not yet terminal.
	 *
	 * @param int $job_id Job post id.
	 * @return bool True when the job was cancelled (or already terminal).
	 */
	public static function cancel( $job_id ) {
		$job_id = absint( $job_id );
		$status = (string) get_post_meta( $job_id, '_arch_job_status', true );
		if ( in_array( $status, self::TERMINAL, true ) ) {
			return false;
		}
		update_post_meta( $job_id, '_arch_job_status', 'cancelled' );
		return true;
	}
}
