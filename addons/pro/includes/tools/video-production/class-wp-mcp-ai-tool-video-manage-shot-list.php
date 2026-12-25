<?php
/**
 * Tool — Manage Video Shot List (Proposal 233, Track B, Story B1-01).
 *
 * CRUD interface to the `mcp_ai_vp_shotlist` CPT: a video plan made of a
 * brief plus an ordered list of shot cards. Shot durations are validated
 * against the 141 media-model catalogue (`WP_MCP_AI_Media_Model_Catalog`)
 * so an out-of-range duration is clamped and reported in `warnings[]`
 * rather than fatally rejected (LiteLLM `drop_params` semantics).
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

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-tool-schema-helper.php';
require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-media-model-catalog.php';

/**
 * Manage video shot lists.
 */
class WP_MCP_AI_Tool_Video_Manage_Shot_List implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	/**
	 * Check if tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_video_production_toolkit'] );
	}

	/**
	 * Get unavailable reason.
	 *
	 * @return string
	 */
	public static function get_unavailable_reason() {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		if ( empty( $settings['enable_video_production_toolkit'] ) ) {
			return __( 'Video Production toolkit is not enabled.', 'mcp-ai-wpoos-pro' );
		}
		return __( 'Video Manage Shot List tool is not available.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'video_manage_shot_list';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Manage Video Shot List', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get the tool description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'List, get, create, update or delete a video shot list (brief + ordered shot cards). Shot durations are clamped to the selected model\'s range from the media-model catalogue and reported in warnings.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Planning a multi-shot AI video: create a shot list from a brief, then add/edit/remove shot cards (duration, camera, action, continuity reference, audio plan).', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'For generating the board images or the clips themselves - use video_generate_storyboard or video_generate_clips_from_shot_list.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'video_generate_storyboard', 'video_generate_clips_from_shot_list', 'video_assemble_timeline', 'generate_video_captions' ),
			'notes'           => __( 'Actions: list, get, create, update, add_shot, remove_shot. Out-of-range shot duration is clamped against the 141 media-model catalogue and reported in warnings. create accepts an idempotency_key to de-duplicate.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Get the parameters schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'action'          => array(
					'type' => 'string',
					'enum' => array( 'list', 'get', 'create', 'update', 'add_shot', 'remove_shot' ),
				),
				'shotlist_id'     => array(
					'type'    => 'integer',
					'maximum' => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
				),
				'title'           => array( 'type' => 'string' ),
				'brief'           => array( 'type' => 'string' ),
				'aspect'          => array(
					'type'        => 'string',
					'description' => 'Default aspect ratio (e.g. 16:9, 9:16, 1:1).',
				),
				'model_hint'      => array(
					'type'        => 'string',
					'description' => 'Optional default model hint from the media-model catalogue.',
				),
				'shot_index'      => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'shot'            => array(
					'type'        => 'object',
					'description' => 'Shot card: description, duration, start, action, camera, ending, aspect, model_hint, continuity_ref, audio_plan.',
				),
				'idempotency_key' => array(
					'type'        => 'string',
					'description' => 'Optional create de-duplication key.',
				),
				'limit'           => array(
					'type'        => 'integer',
					'description' => 'Max results for list action (default 50, max 200).',
				),
			),
			'required'             => array( 'action' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * Get capability flags for this tool.
	 *
	 * @return array
	 */
	public function get_capability_flags() {
		return array( 'pro', 'requires-capability', 'write', 'state-changing' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return array|WP_Error
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();
		if ( ! $user_id || ! user_can( $user_id, 'edit_posts' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to manage shot lists.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! class_exists( 'WP_MCP_AI_Video_Shotlist_CPT' ) ) {
			return new WP_Error( 'wp_mcp_ai_engine_missing', __( 'Shot-list CPT is unavailable.', 'mcp-ai-wpoos-pro' ) );
		}

		$post_type = WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE;
		$action    = isset( $arguments['action'] ) ? sanitize_key( (string) $arguments['action'] ) : '';

		switch ( $action ) {
			case 'list':
				$limit = isset( $arguments['limit'] ) ? max( 1, min( 200, (int) $arguments['limit'] ) ) : 50;
				$query = new WP_Query(
					array(
						'post_type'      => $post_type,
						'post_status'    => array( 'publish', 'draft', 'private' ),
						'posts_per_page' => $limit,
						'orderby'        => 'modified',
						'order'          => 'DESC',
						'no_found_rows'  => true,
					)
				);
				$items = array();
				foreach ( $query->posts as $p ) {
					$items[] = $this->serialize_post( $p );
				}
				return array(
					'success'   => true,
					'count'     => count( $items ),
					'shotlists' => $items,
				);

			case 'get':
				$post = $this->require_shotlist( isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0 );
				if ( is_wp_error( $post ) ) {
					return $post;
				}
				return array(
					'success'  => true,
					'shotlist' => $this->serialize_post( $post ),
				);

			case 'create':
				return $this->action_create( $arguments, $user_id );

			case 'update':
				return $this->action_update( $arguments, $user_id );

			case 'add_shot':
				return $this->action_add_shot( $arguments );

			case 'remove_shot':
				return $this->action_remove_shot( $arguments );
		}

		return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'Unknown action.', 'mcp-ai-wpoos-pro' ) );
	}

	/**
	 * Create a shot list.
	 *
	 * @param array $arguments Arguments.
	 * @param int   $user_id   Author id.
	 * @return array|WP_Error
	 */
	private function action_create( array $arguments, $user_id ) {
		if ( empty( $arguments['title'] ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'title is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$idempotency = isset( $arguments['idempotency_key'] ) ? sanitize_text_field( (string) $arguments['idempotency_key'] ) : '';
		if ( '' !== $idempotency ) {
			$existing = get_posts(
				array(
					'post_type'      => WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE,
					'post_status'    => array( 'publish', 'draft', 'private' ),
					'posts_per_page' => 1,
					'no_found_rows'  => true,
					'meta_key'       => '_vp_shotlist_idempotency_key', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => $idempotency, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'fields'         => 'ids',
				)
			);
			if ( ! empty( $existing ) ) {
				return array(
					'success'     => true,
					'shotlist_id' => (int) $existing[0],
					'shotlist'    => $this->serialize_post( get_post( (int) $existing[0] ) ),
					'idempotent'  => true,
				);
			}
		}

		$post_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => sanitize_text_field( (string) $arguments['title'] ),
				'post_author' => $user_id,
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		update_post_meta( $post_id, '_vp_shotlist_brief', isset( $arguments['brief'] ) ? sanitize_textarea_field( (string) $arguments['brief'] ) : '' );
		update_post_meta( $post_id, '_vp_shotlist_aspect', isset( $arguments['aspect'] ) ? sanitize_text_field( (string) $arguments['aspect'] ) : '16:9' );
		update_post_meta( $post_id, '_vp_shotlist_model_hint', isset( $arguments['model_hint'] ) ? $this->sanitize_model_id( $arguments['model_hint'] ) : '' );
		update_post_meta( $post_id, '_vp_shotlist_status', 'draft' );
		update_post_meta( $post_id, '_vp_shotlist_shots', array() );
		if ( '' !== $idempotency ) {
			update_post_meta( $post_id, '_vp_shotlist_idempotency_key', $idempotency );
		}

		return array(
			'success'     => true,
			'shotlist_id' => (int) $post_id,
			'shotlist'    => $this->serialize_post( get_post( $post_id ) ),
		);
	}

	/**
	 * Update a shot list's top-level fields.
	 *
	 * @param array $arguments Arguments.
	 * @param int   $user_id   User id.
	 * @return array|WP_Error
	 */
	private function action_update( array $arguments, $user_id ) {
		$post_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
		$post    = $this->require_shotlist( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$update = array( 'ID' => $post_id );
		if ( isset( $arguments['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $arguments['title'] );
		}
		if ( count( $update ) > 1 ) {
			$result = wp_update_post( $update, true );
			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}
		if ( isset( $arguments['brief'] ) ) {
			update_post_meta( $post_id, '_vp_shotlist_brief', sanitize_textarea_field( (string) $arguments['brief'] ) );
		}
		if ( isset( $arguments['aspect'] ) ) {
			update_post_meta( $post_id, '_vp_shotlist_aspect', sanitize_text_field( (string) $arguments['aspect'] ) );
		}
		if ( isset( $arguments['model_hint'] ) ) {
			update_post_meta( $post_id, '_vp_shotlist_model_hint', $this->sanitize_model_id( $arguments['model_hint'] ) );
		}
		return array(
			'success'  => true,
			'shotlist' => $this->serialize_post( get_post( $post_id ) ),
		);
	}

	/**
	 * Add a shot card to a shot list.
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private function action_add_shot( array $arguments ) {
		$post_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
		$post    = $this->require_shotlist( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$shot = isset( $arguments['shot'] ) && is_array( $arguments['shot'] ) ? $arguments['shot'] : array();
		if ( empty( $shot['description'] ) ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'shot.description is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$warnings = array();
		$shot     = $this->normalize_shot( $shot, $arguments, $warnings );

		$shots   = $this->get_shots( $post_id );
		$shots[] = $shot;
		$shots   = $this->reindex( $shots );
		update_post_meta( $post_id, '_vp_shotlist_shots', $shots );

		return array(
			'success'  => true,
			'shotlist' => $this->serialize_post( get_post( $post_id ) ),
			'warnings' => $warnings,
		);
	}

	/**
	 * Remove a shot card by index.
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private function action_remove_shot( array $arguments ) {
		$post_id = isset( $arguments['shotlist_id'] ) ? absint( $arguments['shotlist_id'] ) : 0;
		$post    = $this->require_shotlist( $post_id );
		if ( is_wp_error( $post ) ) {
			return $post;
		}
		$index = isset( $arguments['shot_index'] ) ? absint( $arguments['shot_index'] ) : 0;
		$shots = $this->get_shots( $post_id );
		if ( ! isset( $shots[ $index ] ) ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Shot index not found.', 'mcp-ai-wpoos-pro' ) );
		}
		unset( $shots[ $index ] );
		$shots = $this->reindex( array_values( $shots ) );
		update_post_meta( $post_id, '_vp_shotlist_shots', $shots );

		return array(
			'success'  => true,
			'shotlist' => $this->serialize_post( get_post( $post_id ) ),
		);
	}

	/**
	 * Sanitise a model id for storage — dots are legal (e.g. `veo-3.1`).
	 *
	 * Uses the catalogue's own normalisation so the id never misses a lookup.
	 *
	 * @param string $id Raw model id.
	 * @return string
	 */
	private function sanitize_model_id( $id ) {
		if ( class_exists( 'WP_MCP_AI_Media_Model_Catalog' ) ) {
			return WP_MCP_AI_Media_Model_Catalog::normalize_id( $id );
		}
		return strtolower( preg_replace( '/[^a-z0-9._-]/', '', (string) $id ) );
	}

	/**
	 * Normalise a shot card: sanitize + clamp duration to the model range.
	 *
	 * @param array $shot      Raw shot.
	 * @param array $arguments The add_shot arguments (for fallback model/aspect).
	 * @param array $warnings  Warnings collector (by reference).
	 * @return array
	 */
	private function normalize_shot( array $shot, array $arguments, array &$warnings ) {
		$duration   = isset( $shot['duration'] ) ? absint( $shot['duration'] ) : 5;
		$model_hint = isset( $shot['model_hint'] ) ? $this->sanitize_model_id( $shot['model_hint'] ) : '';
		if ( '' === $model_hint && isset( $arguments['model_hint'] ) ) {
			$model_hint = $this->sanitize_model_id( $arguments['model_hint'] );
		}

		$clamped = $this->clamp_duration( $duration, $model_hint, $warnings );

		return array(
			'index'          => 0, // Reindexed after append.
			'duration'       => $clamped,
			'description'    => sanitize_textarea_field( (string) $shot['description'] ),
			'start'          => isset( $shot['start'] ) ? sanitize_text_field( (string) $shot['start'] ) : '',
			'action'         => isset( $shot['action'] ) ? sanitize_text_field( (string) $shot['action'] ) : '',
			'camera'         => isset( $shot['camera'] ) ? sanitize_text_field( (string) $shot['camera'] ) : '',
			'ending'         => isset( $shot['ending'] ) ? sanitize_text_field( (string) $shot['ending'] ) : '',
			'aspect'         => isset( $shot['aspect'] ) ? sanitize_text_field( (string) $shot['aspect'] ) : '',
			'model_hint'     => $model_hint,
			'continuity_ref' => isset( $shot['continuity_ref'] ) ? absint( $shot['continuity_ref'] ) : 0,
			'audio_plan'     => isset( $shot['audio_plan'] ) ? sanitize_text_field( (string) $shot['audio_plan'] ) : '',
			'status'         => isset( $shot['status'] ) ? sanitize_key( (string) $shot['status'] ) : 'pending',
		);
	}

	/**
	 * Clamp a shot duration to the model's declared range from the 141 catalogue.
	 *
	 * @param int    $duration   Requested duration (seconds).
	 * @param string $model_hint Model id (optional).
	 * @param array  $warnings   Warnings collector (by reference).
	 * @return int
	 */
	private function clamp_duration( $duration, $model_hint, array &$warnings ) {
		$duration = max( 0, (int) $duration );
		if ( '' === $model_hint || ! class_exists( 'WP_MCP_AI_Media_Model_Catalog' ) ) {
			return $duration;
		}
		$range = WP_MCP_AI_Media_Model_Catalog::get_duration_range( $model_hint );
		if ( null === $range ) {
			return $duration;
		}
		if ( $duration < $range['min'] ) {
			$warnings[] = sprintf(
				/* translators: 1: requested duration, 2: model id, 3: minimum duration. */
				__( 'Shot duration %1$d s is below %2$s minimum %3$d s; clamped.', 'mcp-ai-wpoos-pro' ),
				$duration,
				$model_hint,
				$range['min']
			);
			return $range['min'];
		}
		if ( $duration > $range['max'] ) {
			$warnings[] = sprintf(
				/* translators: 1: requested duration, 2: model id, 3: maximum duration. */
				__( 'Shot duration %1$d s exceeds %2$s maximum %3$d s; clamped.', 'mcp-ai-wpoos-pro' ),
				$duration,
				$model_hint,
				$range['max']
			);
			return $range['max'];
		}
		return $duration;
	}

	/**
	 * Reindex shot cards sequentially.
	 *
	 * @param array $shots Shots.
	 * @return array
	 */
	private function reindex( array $shots ) {
		$i = 0;
		foreach ( $shots as &$shot ) {
			$shot['index'] = $i++;
		}
		unset( $shot );
		return $shots;
	}

	/**
	 * Get the stored shots for a shot list.
	 *
	 * @param int $post_id Post id.
	 * @return array
	 */
	private function get_shots( $post_id ) {
		$shots = get_post_meta( $post_id, '_vp_shotlist_shots', true );
		return is_array( $shots ) ? $shots : array();
	}

	/**
	 * Resolve a shot-list post id, ensuring it is the right CPT.
	 *
	 * @param int $post_id Post ID.
	 * @return WP_Post|WP_Error
	 */
	private function require_shotlist( $post_id ) {
		$post_id = absint( $post_id );
		if ( ! $post_id ) {
			return new WP_Error( 'wp_mcp_ai_invalid_arguments', __( 'shotlist_id is required.', 'mcp-ai-wpoos-pro' ) );
		}
		$post = get_post( $post_id );
		if ( ! $post || WP_MCP_AI_Video_Shotlist_CPT::POST_TYPE !== $post->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Shot list not found.', 'mcp-ai-wpoos-pro' ) );
		}
		return $post;
	}

	/**
	 * Serialize a shot-list post for tool output.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	private function serialize_post( $post ) {
		if ( ! $post instanceof WP_Post ) {
			return array();
		}
		$shots = $this->get_shots( $post->ID );
		return array(
			'id'         => $post->ID,
			'title'      => $post->post_title,
			'brief'      => (string) get_post_meta( $post->ID, '_vp_shotlist_brief', true ),
			'aspect'     => (string) get_post_meta( $post->ID, '_vp_shotlist_aspect', true ),
			'model_hint' => (string) get_post_meta( $post->ID, '_vp_shotlist_model_hint', true ),
			'status'     => (string) get_post_meta( $post->ID, '_vp_shotlist_status', true ),
			'shots'      => $shots,
			'updated_at' => $post->post_modified_gmt,
		);
	}
}
