<?php
/**
 * Places Management Custom Post Type Registration
 *
 * Registers custom post type for managing places (attractions, businesses, locations).
 * Integrates with Google Maps/Places API for enhanced geospatial capabilities.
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

// Partner integrations (Tripadvisor / Booking.com / Uber Eats). The provider
// layer is stateless; each class documents its partner's display rules.
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-provider.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-provider-tripadvisor.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-provider-booking.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-provider-ubereats.php';

// Domain adapters for the framework-agnostic Places service in lib/core.
// Each file declares nothing when lib/core is absent (a base+pro install), so
// requiring them unconditionally is safe on every build.
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-mapper.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-place-store.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-places-provider-delegator.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/places/class-wp-mcp-ai-places-runtime.php';

/**
 * Register places management custom post type.
 */
function wp_mcp_ai_register_places_management_post_type() {
	// Only register if places management is enabled and not base version, unless Pro addon is active.
	if ( function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version() && ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
		return;
	}

	// Check if places management is enabled in settings.
	$settings = get_option( 'wp_mcp_ai_settings', array() );
	if ( empty( $settings['enable_places_management'] ) ) {
		return;
	}

	// Register Place CPT.
	register_post_type(
		'mcp_ai_place',
		array(
			'labels'             => array(
				'name'               => __( 'Places', 'mcp-ai-wpoos-pro' ),
				'singular_name'      => __( 'Place', 'mcp-ai-wpoos-pro' ),
				'add_new'            => __( 'Add New', 'mcp-ai-wpoos-pro' ),
				'add_new_item'       => __( 'Add New Place', 'mcp-ai-wpoos-pro' ),
				'edit_item'          => __( 'Edit Place', 'mcp-ai-wpoos-pro' ),
				'new_item'           => __( 'New Place', 'mcp-ai-wpoos-pro' ),
				'view_item'          => __( 'View Place', 'mcp-ai-wpoos-pro' ),
				'search_items'       => __( 'Search Places', 'mcp-ai-wpoos-pro' ),
				'not_found'          => __( 'No places found', 'mcp-ai-wpoos-pro' ),
				'not_found_in_trash' => __( 'No places found in trash', 'mcp-ai-wpoos-pro' ),
			),
			'public'             => false,
			'publicly_queryable' => false,
			'show_ui'            => true,
			'show_in_menu'       => true,
			'show_in_rest'       => true,
			'has_archive'        => false,
			'rewrite'            => false,
			'capability_type'    => 'post',
			// 'custom-fields' is required for WordPress to register the REST `meta`
			// object, which is where the `_place_*` fields surface for headless
			// consumers such as the Astro Forge place importer.
			'supports'           => array( 'title', 'editor', 'thumbnail', 'author', 'custom-fields' ),
			'menu_icon'          => 'dashicons-location-alt',
			'taxonomies'         => array( 'mcp_ai_place_type', 'mcp_ai_place_location', 'mcp_ai_place_tag' ),
		)
	);

	// Register Place Type taxonomy.
	register_taxonomy(
		'mcp_ai_place_type',
		'mcp_ai_place',
		array(
			'labels'            => array(
				'name'          => __( 'Place Types', 'mcp-ai-wpoos-pro' ),
				'singular_name' => __( 'Place Type', 'mcp-ai-wpoos-pro' ),
				'search_items'  => __( 'Search Place Types', 'mcp-ai-wpoos-pro' ),
				'all_items'     => __( 'All Place Types', 'mcp-ai-wpoos-pro' ),
				'edit_item'     => __( 'Edit Place Type', 'mcp-ai-wpoos-pro' ),
				'update_item'   => __( 'Update Place Type', 'mcp-ai-wpoos-pro' ),
				'add_new_item'  => __( 'Add New Place Type', 'mcp-ai-wpoos-pro' ),
				'new_item_name' => __( 'New Place Type Name', 'mcp-ai-wpoos-pro' ),
				'menu_name'     => __( 'Place Types', 'mcp-ai-wpoos-pro' ),
			),
			'hierarchical'      => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => false,
		)
	);

	// Register Place Location taxonomy (the directory's where-to-go axis).
	register_taxonomy(
		'mcp_ai_place_location',
		'mcp_ai_place',
		array(
			'labels'            => array(
				'name'          => __( 'Place Locations', 'mcp-ai-wpoos-pro' ),
				'singular_name' => __( 'Place Location', 'mcp-ai-wpoos-pro' ),
				'search_items'  => __( 'Search Place Locations', 'mcp-ai-wpoos-pro' ),
				'all_items'     => __( 'All Place Locations', 'mcp-ai-wpoos-pro' ),
				'edit_item'     => __( 'Edit Place Location', 'mcp-ai-wpoos-pro' ),
				'update_item'   => __( 'Update Place Location', 'mcp-ai-wpoos-pro' ),
				'add_new_item'  => __( 'Add New Place Location', 'mcp-ai-wpoos-pro' ),
				'new_item_name' => __( 'New Place Location Name', 'mcp-ai-wpoos-pro' ),
				'menu_name'     => __( 'Place Locations', 'mcp-ai-wpoos-pro' ),
			),
			'hierarchical'      => true,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => false,
		)
	);

	// Register Place Tag taxonomy.
	register_taxonomy(
		'mcp_ai_place_tag',
		'mcp_ai_place',
		array(
			'labels'            => array(
				'name'          => __( 'Place Tags', 'mcp-ai-wpoos-pro' ),
				'singular_name' => __( 'Place Tag', 'mcp-ai-wpoos-pro' ),
				'search_items'  => __( 'Search Place Tags', 'mcp-ai-wpoos-pro' ),
				'all_items'     => __( 'All Place Tags', 'mcp-ai-wpoos-pro' ),
				'edit_item'     => __( 'Edit Place Tag', 'mcp-ai-wpoos-pro' ),
				'update_item'   => __( 'Update Place Tag', 'mcp-ai-wpoos-pro' ),
				'add_new_item'  => __( 'Add New Place Tag', 'mcp-ai-wpoos-pro' ),
				'new_item_name' => __( 'New Place Tag Name', 'mcp-ai-wpoos-pro' ),
				'menu_name'     => __( 'Place Tags', 'mcp-ai-wpoos-pro' ),
			),
			'hierarchical'      => false,
			'show_ui'           => true,
			'show_admin_column' => true,
			'show_in_rest'      => true,
			'query_var'         => true,
			'rewrite'           => false,
		)
	);

	// Register default place types if they don't exist.
	$default_types = array(
		'restaurant'    => __( 'Restaurant', 'mcp-ai-wpoos-pro' ),
		'cafe'          => __( 'Cafe', 'mcp-ai-wpoos-pro' ),
		'hotel'         => __( 'Hotel', 'mcp-ai-wpoos-pro' ),
		'attraction'    => __( 'Attraction', 'mcp-ai-wpoos-pro' ),
		'museum'        => __( 'Museum', 'mcp-ai-wpoos-pro' ),
		'park'          => __( 'Park', 'mcp-ai-wpoos-pro' ),
		'shopping'      => __( 'Shopping', 'mcp-ai-wpoos-pro' ),
		'entertainment' => __( 'Entertainment', 'mcp-ai-wpoos-pro' ),
		'business'      => __( 'Business', 'mcp-ai-wpoos-pro' ),
		'service'       => __( 'Service', 'mcp-ai-wpoos-pro' ),
	);

	foreach ( $default_types as $slug => $name ) {
		if ( ! term_exists( $slug, 'mcp_ai_place_type' ) ) {
			wp_insert_term( $name, 'mcp_ai_place_type', array( 'slug' => $slug ) );
		}
	}
}
add_action( 'init', 'wp_mcp_ai_register_places_management_post_type' );

/**
 * Expose the Places meta to the REST API.
 *
 * A headless build (the Astro forge, a mobile app, an MCP client) can read
 * `title`/`content`/taxonomies from the CPT, but NOT the address, coordinates,
 * hours, rating and contact facts unless they are registered with
 * `show_in_rest`. That is the whole record for a directory — without this
 * every listing renders as a name and a paragraph.
 *
 * Registered on `init` priority 20 (the post type exists by then).
 *
 * @return void
 */
function wp_mcp_ai_register_place_meta() {
	$settings = get_option( 'wp_mcp_ai_settings', array() );
	if ( empty( $settings['enable_places_management'] ) ) {
		return;
	}

	$auth = static function () {
		return current_user_can( 'edit_posts' );
	};

	$fields = array(
		'_place_type'                    => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_address'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_city'                    => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_state'                   => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_country'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_postal_code'             => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_source_url'              => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_phone'                   => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_email'                   => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_email',
		),
		'_place_website'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_facebook'                => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_instagram'               => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_twitter'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_youtube'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_tripadvisor'             => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_booking'                 => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_google_place_id'         => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_relationship_type'       => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_latitude'                => array( 'type' => 'number' ),
		'_place_longitude'               => array( 'type' => 'number' ),
		'_place_rating'                  => array( 'type' => 'number' ),
		'_place_price_level'             => array( 'type' => 'integer' ),
		'_place_view_count'              => array( 'type' => 'integer' ),
		'_place_reviews_count'           => array( 'type' => 'integer' ),
		'_place_review_distribution'     => array( 'type' => 'object' ),
		'_place_featured'                => array( 'type' => 'boolean' ),
		'_place_address_components'      => array( 'type' => 'object' ),
		'_place_business_hours'          => array( 'type' => 'object' ),
		'_place_details'                 => array( 'type' => 'object' ),
		'_place_amenities'               => array( 'type' => 'array' ),
		'_place_gallery'                 => array( 'type' => 'array' ),
		'_place_tripadvisor_location_id' => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_booking_hotel_id'        => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_ubereats'                => array(
			'type'              => 'string',
			'sanitize_callback' => 'esc_url_raw',
		),
		'_place_ubereats_store_id'       => array(
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
		),
		'_place_provider_sync'           => array( 'type' => 'object' ),
	);

	foreach ( $fields as $key => $definition ) {
		$schema = array( 'type' => $definition['type'] );
		if ( 'object' === $definition['type'] ) {
			$schema['additionalProperties'] = true;
		}
		if ( 'array' === $definition['type'] ) {
			$schema['items'] = array( 'type' => 'string' );
		}

		register_post_meta(
			'mcp_ai_place',
			$key,
			array(
				'type'              => $definition['type'],
				'single'            => true,
				'show_in_rest'      => array( 'schema' => $schema ),
				'auth_callback'     => $auth,
				'sanitize_callback' => isset( $definition['sanitize_callback'] ) ? $definition['sanitize_callback'] : null,
			)
		);
	}
}
add_action( 'init', 'wp_mcp_ai_register_place_meta', 20 );

/**
 * Directory ordering for the Places REST collection.
 *
 * WordPress exposes a fixed `orderby` enum (`date`, `title`, `id`, …) and a
 * directory needs `rating`, `views`, `reviews` and `featured`. Without these
 * the forge would have to fetch every record and sort in memory — fine at 127
 * listings, wrong at 10,000.
 *
 * @param array  $params    Collection parameters.
 * @param string $post_type Post type.
 * @return array
 */
function wp_mcp_ai_place_collection_params( $params, $post_type ) {
	if ( 'mcp_ai_place' !== $post_type || empty( $params['orderby']['enum'] ) ) {
		return $params;
	}
	$params['orderby']['enum'] = array_values(
		array_unique(
			array_merge(
				$params['orderby']['enum'],
				array( 'rating', 'views', 'reviews', 'featured', 'title', 'date' )
			)
		)
	);
	return $params;
}
add_filter( 'rest_mcp_ai_place_collection_params', 'wp_mcp_ai_place_collection_params', 10, 2 );

/**
 * Translate the directory `orderby` aliases into a meta query.
 *
 * @param array           $args    WP_Query arguments.
 * @param WP_REST_Request $request Request.
 * @return array
 */
function wp_mcp_ai_place_rest_query( $args, $request ) {
	$orderby = $request->get_param( 'orderby' );
	$map     = array(
		'rating'   => '_place_rating',
		'views'    => '_place_view_count',
		'reviews'  => '_place_reviews_count',
		'featured' => '_place_featured',
	);

	if ( isset( $map[ $orderby ] ) ) {
		// Ordering by a registered numeric meta key is intentional here: the
		// directory's sort options ARE meta facts (rating, views, reviews).
		$args['meta_key'] = $map[ $orderby ]; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Numeric meta ordering, indexed by the toolkit's orderby contract.
		$args['orderby']  = 'meta_value_num';
	}

	return $args;
}
add_filter( 'rest_mcp_ai_place_query', 'wp_mcp_ai_place_rest_query', 10, 2 );

// Load Place CPT admin enhancements.
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-place-cpt.php';

// Register Place meta fields with JetEngine for listing/discovery.
if ( function_exists( 'jet_engine' ) && class_exists( 'WP_MCP_AI_JetEngine_Meta_Helper' ) ) {
	WP_MCP_AI_JetEngine_Meta_Helper::register_cpt_fields( 'mcp_ai_place' );
}

// Load Place Research & Add page.
if ( is_admin() ) {
	// Check if places management is enabled and not in base version (unless Pro addon is active).
	$settings      = get_option( 'wp_mcp_ai_settings', array() );
	$is_enabled    = ! empty( $settings['enable_places_management'] );
	$is_base       = function_exists( 'wp_mcp_ai_is_base_version' ) && wp_mcp_ai_is_base_version();
	$is_pro_active = defined( 'WP_MCP_AI_PRO_VERSION' );

	if ( $is_enabled && ( ! $is_base || $is_pro_active ) ) {
		require_once WP_MCP_AI_PRO_PATH . 'includes/admin/class-wp-mcp-ai-place-research-page.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/admin/class-wp-mcp-ai-place-settings-page.php';
	}
}
