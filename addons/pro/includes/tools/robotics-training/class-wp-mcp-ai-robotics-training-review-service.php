<?php
/**
 * Robotics Training — Code Review Service.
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
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-standards.php';
require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-review-cpt.php';

/**
 * Code review validation and persistence.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Review_Service {

	/**
	 * Validate evidence-style URLs against scheme and allowlist rules.
	 *
	 * Exact host match against `evidence_host_allowlist`; an empty allowlist
	 * allows any http(s) host.
	 *
	 * @param string $url Candidate URL.
	 * @return true|WP_Error
	 */
	public static function validate_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return new WP_Error(
				'robotics_invalid_evidence_url',
				__( 'A URL is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$clean = esc_url_raw( $url );
		if ( '' === $clean || false === filter_var( $clean, FILTER_VALIDATE_URL ) ) {
			return new WP_Error(
				'robotics_invalid_evidence_url',
				/* translators: %s: URL */
				sprintf( __( 'The URL "%s" is not valid.', 'mcp-ai-wpoos-pro' ), $url ),
				array( 'url' => $url )
			);
		}

		$scheme = strtolower( (string) wp_parse_url( $clean, PHP_URL_SCHEME ) );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error(
				'robotics_invalid_evidence_url',
				__( 'Only http and https URLs are accepted.', 'mcp-ai-wpoos-pro' ),
				array( 'url' => $clean )
			);
		}

		$host = strtolower( (string) wp_parse_url( $clean, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return new WP_Error(
				'robotics_invalid_evidence_url',
				__( 'The URL must include a host.', 'mcp-ai-wpoos-pro' )
			);
		}

		$allowlist = WP_MCP_AI_Robotics_Training_Settings::get( 'evidence_host_allowlist', array() );
		if ( is_array( $allowlist ) && ! empty( $allowlist ) ) {
			$allowed = array_map(
				static function ( $item ) {
					return strtolower( trim( (string) $item ) );
				},
				$allowlist
			);
			if ( ! in_array( $host, $allowed, true ) ) {
				return new WP_Error(
					'robotics_invalid_evidence_url',
					/* translators: %s: host name */
					sprintf( __( 'The host "%s" is not on the evidence host allowlist.', 'mcp-ai-wpoos-pro' ), $host ),
					array( 'host' => $host )
				);
			}
		}

		return true;
	}

	/**
	 * Validate a code-review reference (URL or safe text like `#123` / a SHA).
	 *
	 * @param string $ref Raw reference.
	 * @return array|WP_Error `{ ref: string }` on success.
	 */
	public static function sanitize_ref( $ref ) {
		$ref = trim( (string) $ref );
		if ( '' === $ref ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A review reference is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		if ( preg_match( '#^https?://#i', $ref ) ) {
			$valid = self::validate_url( $ref );
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			return array( 'ref' => esc_url_raw( $ref ) );
		}

		$clean = sanitize_text_field( $ref );
		if ( strlen( $clean ) > 200 ) {
			$clean = substr( $clean, 0, 200 );
		}

		return array( 'ref' => $clean );
	}

	/**
	 * Validate checklist items.
	 *
	 * @param mixed $items Raw items.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	public static function validate_items( $items ) {
		if ( ! is_array( $items ) || empty( $items ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'At least one review checklist item is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$vocabulary = WP_MCP_AI_Robotics_Training_Standards::review_checklist_items();
		$out        = array();

		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || empty( $item['item'] ) ) {
				return new WP_Error(
					'robotics_invalid_argument',
					__( 'Every checklist item requires an item key.', 'mcp-ai-wpoos-pro' )
				);
			}
			$key = sanitize_key( (string) $item['item'] );
			if ( ! in_array( $key, $vocabulary, true ) ) {
				return new WP_Error(
					'robotics_invalid_argument',
					/* translators: %s: checklist item key */
					sprintf( __( 'Unknown checklist item "%s".', 'mcp-ai-wpoos-pro' ), $key ),
					array( 'item' => $key )
				);
			}
			$out[] = array(
				'item'    => $key,
				'met'     => ! empty( $item['met'] ),
				'comment' => isset( $item['comment'] ) ? sanitize_textarea_field( (string) $item['comment'] ) : '',
			);
		}

		return $out;
	}

	/**
	 * Create a code review record.
	 *
	 * @param array $args Review arguments.
	 * @return array|WP_Error Formatted review.
	 */
	public static function create( array $args ) {
		$trainee_id = isset( $args['trainee_id'] ) ? absint( $args['trainee_id'] ) : 0;
		if ( $trainee_id <= 0 ) {
			return new WP_Error(
				'robotics_trainee_not_found',
				__( 'The requested trainee was not found.', 'mcp-ai-wpoos-pro' )
			);
		}

		$items = self::validate_items( isset( $args['items'] ) ? $args['items'] : array() );
		if ( is_wp_error( $items ) ) {
			return $items;
		}

		$outcome = isset( $args['outcome'] ) ? sanitize_key( (string) $args['outcome'] ) : '';
		if ( ! in_array( $outcome, WP_MCP_AI_Robotics_Training_Standards::review_outcome(), true ) ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'The review outcome must be approved, changes_requested or commented.', 'mcp-ai-wpoos-pro' )
			);
		}

		$repo = sanitize_text_field( isset( $args['repo'] ) ? (string) $args['repo'] : '' );
		if ( '' === $repo ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'A repository name is required.', 'mcp-ai-wpoos-pro' )
			);
		}

		$ref = self::sanitize_ref( isset( $args['ref'] ) ? (string) $args['ref'] : '' );
		if ( is_wp_error( $ref ) ) {
			return $ref;
		}

		$review_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Review_CPT::POST_TYPE,
				'post_title'  => sprintf( 'Code review: %1$s %2$s', $repo, $ref['ref'] ),
				'post_status' => 'publish',
			),
			true
		);

		if ( is_wp_error( $review_id ) || 0 === (int) $review_id ) {
			return new WP_Error(
				'robotics_invalid_argument',
				__( 'Could not create the code review record.', 'mcp-ai-wpoos-pro' )
			);
		}

		$review_id = (int) $review_id;

		update_post_meta( $review_id, '_rt_review_program_id', isset( $args['program_id'] ) ? absint( $args['program_id'] ) : 0 );
		update_post_meta( $review_id, '_rt_review_trainee_id', $trainee_id );
		update_post_meta( $review_id, '_rt_review_checkoff_id', isset( $args['checkoff_id'] ) ? absint( $args['checkoff_id'] ) : 0 );
		update_post_meta( $review_id, '_rt_review_repo', $repo );
		update_post_meta( $review_id, '_rt_review_ref', $ref['ref'] );
		update_post_meta( $review_id, '_rt_review_checklist', $items );
		update_post_meta( $review_id, '_rt_review_outcome', $outcome );
		update_post_meta( $review_id, '_rt_review_reviewer_id', isset( $args['reviewer_id'] ) ? absint( $args['reviewer_id'] ) : 0 );
		update_post_meta( $review_id, '_rt_review_comment', isset( $args['comment'] ) ? sanitize_textarea_field( (string) $args['comment'] ) : '' );
		update_post_meta( $review_id, '_rt_review_created_at', gmdate( 'c' ) );

		return self::format_review( $review_id );
	}

	/**
	 * Format a review post.
	 *
	 * @param int $review_id Review post ID.
	 * @return array<string,mixed>|null
	 */
	public static function format_review( $review_id ) {
		$review_id = absint( $review_id );
		$post      = get_post( $review_id );
		if ( ! ( $post instanceof WP_Post ) || WP_MCP_AI_Robotics_Training_Review_CPT::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$checklist = get_post_meta( $review_id, '_rt_review_checklist', true );

		return array(
			'id'          => $review_id,
			'title'       => (string) $post->post_title,
			'program_id'  => absint( get_post_meta( $review_id, '_rt_review_program_id', true ) ),
			'trainee_id'  => absint( get_post_meta( $review_id, '_rt_review_trainee_id', true ) ),
			'checkoff_id' => absint( get_post_meta( $review_id, '_rt_review_checkoff_id', true ) ),
			'repo'        => (string) get_post_meta( $review_id, '_rt_review_repo', true ),
			'ref'         => (string) get_post_meta( $review_id, '_rt_review_ref', true ),
			'checklist'   => is_array( $checklist ) ? $checklist : array(),
			'outcome'     => (string) get_post_meta( $review_id, '_rt_review_outcome', true ),
			'reviewer_id' => absint( get_post_meta( $review_id, '_rt_review_reviewer_id', true ) ),
			'comment'     => (string) get_post_meta( $review_id, '_rt_review_comment', true ),
			'created_at'  => (string) get_post_meta( $review_id, '_rt_review_created_at', true ),
		);
	}
}
