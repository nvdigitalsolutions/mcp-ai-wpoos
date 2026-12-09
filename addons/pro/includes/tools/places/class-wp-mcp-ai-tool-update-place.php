<?php
/**
 * Tool for updating places.
 *
 * Allows AI assistants to update existing place information.
 *
 * @package WP_MCP_AI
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
 * Updates an existing place.
 */
class WP_MCP_AI_Tool_Update_Place implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'update_place';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Update Place', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Updates an existing place with new information. Only provided fields will be updated.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Changing one or more fields on an existing place without recreating it.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'New records; use create_place. Bulk edits belong in import_places with update_existing=true.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'create_place', 'get_place', 'delete_place' ),
			'notes'           => __( 'Only supplied fields are changed; pass place_id plus the fields to update.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'place_id'            => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Place ID to update (required)', 'mcp-ai-wpoos-pro' ),
				),
				'name'                => array(
					'type'        => 'string',
					'description' => __( 'New place name', 'mcp-ai-wpoos-pro' ),
				),
				'description'         => array(
					'type'        => 'string',
					'description' => __( 'New description', 'mcp-ai-wpoos-pro' ),
				),
				'slug'                => array(
					'type'        => 'string',
					'description' => __( 'New URL slug (changes the /places/<slug>/ URL)', 'mcp-ai-wpoos-pro' ),
				),
				'place_type'          => array(
					'type'        => 'string',
					'description' => __( 'New place type', 'mcp-ai-wpoos-pro' ),
				),
				'address'             => array(
					'type'        => 'string',
					'description' => __( 'New address', 'mcp-ai-wpoos-pro' ),
				),
				'latitude'            => array(
					'type'        => 'number',
					'description' => __( 'New latitude', 'mcp-ai-wpoos-pro' ),
				),
				'longitude'           => array(
					'type'        => 'number',
					'description' => __( 'New longitude', 'mcp-ai-wpoos-pro' ),
				),
				'phone'               => array(
					'type'        => 'string',
					'description' => __( 'New phone number', 'mcp-ai-wpoos-pro' ),
				),
				'email'               => array(
					'type'        => 'string',
					'description' => __( 'New email', 'mcp-ai-wpoos-pro' ),
				),
				'website'             => array(
					'type'        => 'string',
					'description' => __( 'New website', 'mcp-ai-wpoos-pro' ),
				),
				'rating'              => array(
					'type'        => 'number',
					'description' => __( 'New rating', 'mcp-ai-wpoos-pro' ),
				),
				'price_level'         => array(
					'type'        => 'integer',
					'description' => __( 'New price level', 'mcp-ai-wpoos-pro' ),
				),
				'business_hours'      => array(
					'type'        => 'object',
					'description' => __( 'New business hours', 'mcp-ai-wpoos-pro' ),
				),
				'amenities'           => array(
					'type'        => 'array',
					'description' => __( 'New amenities list', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'string' ),
				),
				'tags'                => array(
					'type'        => 'array',
					'description' => __( 'New tags', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'string' ),
				),
				'location'            => array(
					'type'        => array( 'string', 'array' ),
					'description' => __( 'New place location term(s) — slug or name, comma-separated or an array.', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'string' ),
				),
				'twitter'             => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'New Twitter/X profile URL', 'mcp-ai-wpoos-pro' ),
				),
				'youtube'             => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'New YouTube channel or video URL', 'mcp-ai-wpoos-pro' ),
				),
				'gallery'             => array(
					'type'        => 'array',
					'description' => __( 'New gallery image URLs', 'mcp-ai-wpoos-pro' ),
					'items'       => array( 'type' => 'string' ),
				),
				'featured'            => array(
					'type'        => 'boolean',
					'description' => __( 'Featured/paid placement flag', 'mcp-ai-wpoos-pro' ),
				),
				'views'               => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'View counter', 'mcp-ai-wpoos-pro' ),
				),
				'reviews_count'       => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Review count', 'mcp-ai-wpoos-pro' ),
				),
				'review_distribution' => array(
					'type'                 => 'object',
					'description'          => __( 'Per-star review counts keyed 1-5 (5 = best). Only an object has a documented direction; a list is rejected.', 'mcp-ai-wpoos-pro' ),
					'additionalProperties' => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
				'criteria'            => array(
					'type'        => 'object',
					'description' => __( 'Review-criteria averages keyed by criterion slug.', 'mcp-ai-wpoos-pro' ),
				),
				'claimable'           => array(
					'type'        => 'boolean',
					'description' => __( 'Whether the listing advertises a claim flow.', 'mcp-ai-wpoos-pro' ),
				),
				'claim_approved'      => array(
					'type'        => 'boolean',
					'description' => __( 'Whether a claim was approved.', 'mcp-ai-wpoos-pro' ),
				),
				'google_url'          => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'Google Maps / business profile URL.', 'mcp-ai-wpoos-pro' ),
				),
				'video'               => array(
					'type'        => 'string',
					'format'      => 'uri',
					'description' => __( 'Video URL for the listing.', 'mcp-ai-wpoos-pro' ),
				),
				'legacy_id'           => array(
					'type'        => 'integer',
					'maximum'     => WP_MCP_AI_Tool_Schema_Helper::MAX_SAFE_INTEGER,
					'description' => __( 'Source CMS id, for migration traceability.', 'mcp-ai-wpoos-pro' ),
				),
				'hours_text'          => array(
					'type'        => 'string',
					'description' => __( 'A human hours line when structured hours are unavailable.', 'mcp-ai-wpoos-pro' ),
				),
				'serve_days'          => array(
					'type'        => 'string',
					'description' => __( 'Legacy open-days shorthand.', 'mcp-ai-wpoos-pro' ),
				),
				'details'             => array(
					'type'        => 'object',
					'description' => __( 'Catch-all details object; merged into _place_details.', 'mcp-ai-wpoos-pro' ),
				),
			),
			'required'             => array( 'place_id' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'edit_posts';
	}

	/**
	 * Get extended tool definition including toolkit metadata.
	 *
	 * @return array Tool definition with metadata.
	 */
	public function get_definition() {
		return array(
			'name'                  => $this->get_name(),
			'description'           => $this->get_description(),
			'toolkit'               => 'places',
			'post_type'             => 'mcp_ai_place',
			'pattern_compatibility' => array( 'orchestrator', 'sequential' ),
			'profession_tags'       => array( 'travel_agent', 'content_creator' ),
			'risk_level'            => 'standard',
		);
	}

		/**
		 * Get capability flags for this tool.
		 *
		 * @return array
		 */
	public function get_capability_flags() {
		return array(
			'pro',
			'database-write',
			'requires-capability',
		);
	}

	/**
	 * Check if the tool is available.
	 *
	 * @return bool
	 */
	public static function is_available() {
		if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
			return false;
		}
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		return ! empty( $settings['enable_places_management'] );
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context including user_id.
	 * @return array|WP_Error Tool results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$current_user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		if ( ! $current_user_id || ! user_can( $current_user_id, 'edit_posts' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to update places.', 'mcp-ai-wpoos-pro' ) );
		}

		$place_id = isset( $arguments['place_id'] ) ? absint( $arguments['place_id'] ) : 0;

		if ( ! $place_id ) {
			return new WP_Error( 'wp_mcp_ai_missing_id', __( 'Place ID is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$place = get_post( $place_id );

		if ( ! $place || 'mcp_ai_place' !== $place->post_type ) {
			return new WP_Error( 'wp_mcp_ai_not_found', __( 'Place not found.', 'mcp-ai-wpoos-pro' ) );
		}

		// Update post fields if provided.
		$update_data = array( 'ID' => $place_id );

		if ( isset( $arguments['name'] ) ) {
			$update_data['post_title'] = sanitize_text_field( $arguments['name'] );
		}

		if ( isset( $arguments['description'] ) ) {
			$update_data['post_content'] = wp_kses_post( $arguments['description'] );
		}

		if ( count( $update_data ) > 1 ) {
			wp_update_post( $update_data );
		}

		// Update taxonomy terms.
		if ( isset( $arguments['place_type'] ) ) {
			wp_set_object_terms( $place_id, sanitize_text_field( $arguments['place_type'] ), 'mcp_ai_place_type', false );
		}

		if ( isset( $arguments['tags'] ) && is_array( $arguments['tags'] ) ) {
			wp_set_object_terms( $place_id, array_map( 'sanitize_text_field', $arguments['tags'] ), 'mcp_ai_place_tag', false );
		}

		// Update metadata.
		$meta_fields = array(
			'address'        => '_place_address',
			'latitude'       => '_place_latitude',
			'longitude'      => '_place_longitude',
			'phone'          => '_place_phone',
			'email'          => '_place_email',
			'website'        => '_place_website',
			'rating'         => '_place_rating',
			'price_level'    => '_place_price_level',
			'business_hours' => '_place_business_hours',
			'amenities'      => '_place_amenities',
		);

		foreach ( $meta_fields as $arg_key => $meta_key ) {
			if ( isset( $arguments[ $arg_key ] ) ) {
				$value = $arguments[ $arg_key ];

				// Sanitize based on field type.
				if ( 'email' === $arg_key ) {
					$value = sanitize_email( $value );
				} elseif ( 'website' === $arg_key ) {
					$value = esc_url_raw( $value );
				} elseif ( in_array( $arg_key, array( 'latitude', 'longitude', 'rating' ), true ) ) {
					$value = floatval( $value );
				} elseif ( 'price_level' === $arg_key ) {
					$value = absint( $value );
				} elseif ( is_array( $value ) ) {
					$value = array_map( 'sanitize_text_field', $value );
				} else {
					$value = sanitize_text_field( $value );
				}

				update_post_meta( $place_id, $meta_key, $value );
			}
		}

		return array(
			'success'  => true,
			'message'  => __( 'Place updated successfully.', 'mcp-ai-wpoos-pro' ),
			'place_id' => $place_id,
		);
	}
}
