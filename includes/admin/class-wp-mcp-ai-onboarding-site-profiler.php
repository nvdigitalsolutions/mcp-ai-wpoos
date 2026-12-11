<?php
/**
 * Onboarding Site Profiler.
 *
 * Builds a deterministic, local-first profile of the current site so the
 * onboarding wizard can recommend a setup without requiring an API key.
 *
 * @package WP_MCP_AI
 * @since   1.2.34
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Site_Profiler' ) ) {

	/**
	 * Builds and stores the onboarding Site Brief.
	 */
	class WP_MCP_AI_Onboarding_Site_Profiler {

		/**
		 * Option that stores the built profile.
		 */
		const OPTION = 'wp_mcp_ai_site_profile';

		/**
		 * Schema version.
		 */
		const VERSION = 1;

		/**
		 * Maximum external response size in bytes.
		 */
		const MAX_EXTERNAL_BYTES = 524288;

		/**
		 * Return the stored profile, building it when missing or stale.
		 *
		 * @param bool $force Rebuild even when a stored profile exists.
		 * @return array
		 */
		public static function get_profile( $force = false ) {
			if ( ! $force ) {
				$stored = get_option( self::OPTION, array() );
				if ( is_array( $stored ) && isset( $stored['version'] ) && self::VERSION === (int) $stored['version'] ) {
					return $stored;
				}
			}

			return self::build_profile();
		}

		/**
		 * Build a fresh profile from local site data and the stored brief.
		 *
		 * @param array $brief Optional brief override.
		 * @return array
		 */
		public static function build_profile( $brief = array() ) {
			$brief = self::sanitize_brief( $brief );

			$post_types = array(
				'post' => wp_count_posts( 'post' ),
				'page' => wp_count_posts( 'page' ),
			);

			$post_count = isset( $post_types['post']->publish ) ? (int) $post_types['post']->publish : 0;
			$page_count = isset( $post_types['page']->publish ) ? (int) $post_types['page']->publish : 0;

			$categories = get_categories(
				array(
					'hide_empty' => false,
					'number'     => 5,
					'orderby'    => 'count',
					'order'      => 'DESC',
				)
			);

			$top_categories = array();
			foreach ( $categories as $category ) {
				if ( isset( $category->name ) ) {
					$top_categories[] = sanitize_text_field( $category->name );
				}
			}

			$recent_titles = array();
			$recent_ids    = get_posts(
				array(
					'numberposts'   => 5,
					'post_status'   => 'publish',
					'post_type'     => 'post',
					'fields'        => 'ids',
					'no_found_rows' => true,
				)
			);
			foreach ( $recent_ids as $recent_id ) {
				$recent_titles[] = sanitize_text_field( get_the_title( $recent_id ) );
			}

			$integrations    = self::detect_integrations();
			$commerce        = self::get_commerce_data();
			$attachments     = self::count_attachments();
			$assistant_post  = wp_count_posts( 'mcp_ai_assistant' );
			$assistant_count = isset( $assistant_post->publish ) ? (int) $assistant_post->publish : 0;

			$signals = self::calculate_signals( $post_count, $page_count, $commerce, $attachments, $integrations );

			$profile = array(
				'version'      => self::VERSION,
				'generated_at' => gmdate( 'c' ),
				'brief'        => $brief,
				'site'         => array(
					'url'         => esc_url_raw( home_url( '/' ) ),
					'name'        => sanitize_text_field( get_bloginfo( 'name' ) ),
					'tagline'     => sanitize_text_field( get_bloginfo( 'description' ) ),
					'locale'      => sanitize_text_field( get_locale() ),
					'timezone'    => sanitize_text_field( wp_timezone_string() ),
					'type'        => self::detect_site_type( $post_count, $commerce, $integrations ),
					'is_https'    => is_ssl(),
					'theme'       => sanitize_text_field( wp_get_theme()->get( 'Name' ) ),
					'block_theme' => function_exists( 'wp_is_block_theme' ) ? (bool) wp_is_block_theme() : false,
				),
				'content'      => array(
					'posts'          => $post_count,
					'pages'          => $page_count,
					'categories'     => count( get_categories( array( 'hide_empty' => false ) ) ),
					'top_categories' => $top_categories,
					'recent_titles'  => $recent_titles,
					'attachments'    => $attachments,
				),
				'commerce'     => $commerce,
				'integrations' => $integrations,
				'capabilities' => array(
					'https'               => is_ssl(),
					'memory_limit'        => defined( 'WP_MEMORY_LIMIT' ) ? WP_MEMORY_LIMIT : (string) ini_get( 'memory_limit' ),
					'max_execution_time'  => (int) ini_get( 'max_execution_time' ),
					'permalink_structure' => (string) get_option( 'permalink_structure', '' ),
					'assistants'          => $assistant_count,
				),
				'signals'      => $signals,
			);

			if ( ! empty( $brief['external_url'] ) && ! empty( $brief['external_consent'] ) ) {
				$summary = self::summarize_external_url( $brief['external_url'] );
				if ( ! is_wp_error( $summary ) ) {
					$profile['brief']['external_summary'] = $summary;
				}
			}

			update_option( self::OPTION, $profile, false );

			return $profile;
		}

		/**
		 * Store a sanitized brief without rebuilding the profile.
		 *
		 * @param array $brief Brief data.
		 * @return array Sanitized brief.
		 */
		public static function save_brief( $brief ) {
			$brief = self::sanitize_brief( $brief );

			$profile          = self::get_profile();
			$profile['brief'] = $brief;
			update_option( self::OPTION, $profile, false );

			return $brief;
		}

		/**
		 * Return the stored brief.
		 *
		 * @return array
		 */
		public static function get_brief() {
			$profile = self::get_profile();
			return isset( $profile['brief'] ) && is_array( $profile['brief'] ) ? $profile['brief'] : self::sanitize_brief( array() );
		}

		/**
		 * Sanitize the Site Brief.
		 *
		 * @param array $brief Raw brief.
		 * @return array
		 */
		public static function sanitize_brief( $brief ) {
			$brief = is_array( $brief ) ? $brief : array();

			$goals = array();
			if ( isset( $brief['goals'] ) && is_array( $brief['goals'] ) ) {
				$allowed = array( 'content', 'sell', 'support', 'research', 'protect', 'visuals' );
				foreach ( $brief['goals'] as $goal ) {
					$goal = sanitize_key( $goal );
					if ( in_array( $goal, $allowed, true ) && ! in_array( $goal, $goals, true ) ) {
						$goals[] = $goal;
					}
					if ( 2 === count( $goals ) ) {
						break;
					}
				}
			}

			$url = isset( $brief['url'] ) ? esc_url_raw( (string) $brief['url'] ) : home_url( '/' );
			if ( '' === $url ) {
				$url = home_url( '/' );
			}

			$home_url = untrailingslashit( home_url( '/' ) );
			$is_home  = untrailingslashit( $url ) === $home_url;

			$brand_voice = isset( $brief['brand_voice'] ) ? sanitize_key( $brief['brand_voice'] ) : 'professional';
			if ( ! in_array( $brand_voice, array( 'professional', 'friendly', 'bold' ), true ) ) {
				$brand_voice = 'professional';
			}

			$description = isset( $brief['description'] ) ? sanitize_textarea_field( $brief['description'] ) : '';
			$description = mb_substr( $description, 0, 500 );

			return array(
				'url'              => $url,
				'external_url'     => $is_home ? '' : $url,
				'external_consent' => ! empty( $brief['external_consent'] ),
				'goals'            => $goals,
				'description'      => $description,
				'brand_voice'      => $brand_voice,
				'external_summary' => isset( $brief['external_summary'] ) && is_array( $brief['external_summary'] ) ? $brief['external_summary'] : null,
			);
		}

		/**
		 * Detect active integrations without loading their code.
		 *
		 * @return array<string, bool>
		 */
		private static function detect_integrations() {
			$registry = class_exists( 'WP_MCP_AI_Tool_Registry' ) ? WP_MCP_AI_Tool_Registry::get_instance() : null;

			return array(
				'woocommerce'   => class_exists( 'WooCommerce' ),
				'rank_math'     => defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath' ),
				'yoast'         => defined( 'WPSEO_VERSION' ),
				'elementor'     => defined( 'ELEMENTOR_VERSION' ),
				'jetengine'     => defined( 'JET_ENGINE_VERSION' ) || class_exists( 'Jet_Engine' ),
				'wpcode'        => defined( 'WPCODE_VERSION' ) || class_exists( 'WPCode' ),
				'content_graph' => self::is_plugin_active_by_slug( 'nvoos-content-graph' ) || defined( 'NVOOS_CONTENT_GRAPH_VERSION' ),
				'graphify'      => $registry ? (bool) $registry->is_tool_registered( 'graphify_graph_stats' ) : false,
				'pro'           => defined( 'WP_MCP_AI_PRO_VERSION' ),
				'complete'      => defined( 'WP_MCP_AI_COMPLETE_VERSION' ) || class_exists( 'WP_MCP_AI_Complete' ),
				'okf'           => class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ),
			);
		}

		/**
		 * Detect whether a plugin is active by a slug fragment.
		 *
		 * @param string $slug Slug fragment.
		 * @return bool
		 */
		private static function is_plugin_active_by_slug( $slug ) {
			$plugins = (array) get_option( 'active_plugins', array() );

			if ( is_multisite() ) {
				$network = (array) get_site_option( 'active_sitewide_plugins', array() );
				$plugins = array_merge( $plugins, array_keys( $network ) );
			}

			foreach ( $plugins as $plugin ) {
				if ( false !== strpos( (string) $plugin, $slug ) ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Collect commerce data when WooCommerce is present.
		 *
		 * @return array
		 */
		private static function get_commerce_data() {
			$active = class_exists( 'WooCommerce' );

			$product_count = 0;
			if ( $active && post_type_exists( 'product' ) ) {
				$counts        = wp_count_posts( 'product' );
				$product_count = isset( $counts->publish ) ? (int) $counts->publish : 0;
			}

			$product_categories = array();
			if ( $active && taxonomy_exists( 'product_cat' ) ) {
				$terms = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false,
						'number'     => 5,
					)
				);
				if ( ! is_wp_error( $terms ) ) {
					foreach ( $terms as $term ) {
						$product_categories[] = sanitize_text_field( $term->name );
					}
				}
			}

			return array(
				'active'             => $active,
				'products'           => $product_count,
				'product_categories' => $product_categories,
				'currency'           => function_exists( 'get_woocommerce_currency' ) ? sanitize_text_field( get_woocommerce_currency() ) : '',
			);
		}

		/**
		 * Count media library attachments.
		 *
		 * @return int
		 */
		private static function count_attachments() {
			$counts = wp_count_attachments();
			$total  = 0;

			if ( is_object( $counts ) ) {
				foreach ( get_object_vars( $counts ) as $count ) {
					$total += (int) $count;
				}
			}

			return $total;
		}

		/**
		 * Decide the broad site type from local signals.
		 *
		 * @param int   $post_count   Published posts.
		 * @param array $commerce     Commerce data.
		 * @param array $integrations Integration flags.
		 * @return string
		 */
		private static function detect_site_type( $post_count, $commerce, $integrations ) {
			if ( ! empty( $commerce['active'] ) && ! empty( $commerce['products'] ) ) {
				return 'store';
			}

			if ( ! empty( $integrations['content_graph'] ) ) {
				return 'knowledge';
			}

			if ( $post_count >= 30 ) {
				return 'content';
			}

			return 'business';
		}

		/**
		 * Calculate recommendation signals from 0 to 1.
		 *
		 * @param int   $post_count   Published posts.
		 * @param int   $page_count   Published pages.
		 * @param array $commerce     Commerce data.
		 * @param int   $attachments  Attachment count.
		 * @param array $integrations Integration flags.
		 * @return array<string, float>
		 */
		private static function calculate_signals( $post_count, $page_count, $commerce, $attachments, $integrations ) {
			$store = 0.0;
			if ( ! empty( $commerce['active'] ) ) {
				$store = 0.5 + min( 0.5, ( (int) $commerce['products'] ) / 100 );
			}

			$content = min( 1.0, ( $post_count + $page_count ) / 50 );

			$knowledge = min( 0.6, $post_count / 100 );
			if ( ! empty( $integrations['content_graph'] ) || ! empty( $integrations['graphify'] ) ) {
				$knowledge = 1.0;
			}

			$media = min( 1.0, $attachments / 200 );

			return array(
				'store'     => round( $store, 3 ),
				'content'   => round( $content, 3 ),
				'knowledge' => round( $knowledge, 3 ),
				'media'     => round( $media, 3 ),
				'ops'       => 0.5,
			);
		}

		/**
		 * Fetch a short summary of an external URL with explicit consent.
		 *
		 * @param string $url External URL.
		 * @return array|WP_Error
		 */
		public static function summarize_external_url( $url ) {
			$url = esc_url_raw( (string) $url );

			if ( '' === $url || ! self::is_safe_external_url( $url ) ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_unsafe_url', __( 'That URL cannot be fetched. Use a public HTTP or HTTPS address.', 'mcp-ai-wpoos' ) );
			}

			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 5,
					'redirection'         => 2,
					'limit_response_size' => self::MAX_EXTERNAL_BYTES,
					'user-agent'          => 'NV-oOS-Onboarding/1.0; ' . home_url( '/' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			if ( $code < 200 || $code >= 400 ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_fetch_failed', __( 'The URL returned an error.', 'mcp-ai-wpoos' ) );
			}

			$html = (string) wp_remote_retrieve_body( $response );
			$html = mb_substr( $html, 0, self::MAX_EXTERNAL_BYTES );

			$title       = '';
			$description = '';
			$headings    = array();

			if ( preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $matches ) ) {
				$title = sanitize_text_field( wp_strip_all_tags( $matches[1] ) );
			}

			if ( preg_match( '#<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']#is', $html, $matches ) ) {
				$description = sanitize_text_field( wp_strip_all_tags( $matches[1] ) );
			} elseif ( preg_match( '#<meta[^>]+content=["\'](.*?)["\'][^>]+name=["\']description["\']#is', $html, $matches ) ) {
				$description = sanitize_text_field( wp_strip_all_tags( $matches[1] ) );
			}

			if ( preg_match_all( '#<h[12][^>]*>(.*?)</h[12]>#is', $html, $matches ) ) {
				foreach ( array_slice( $matches[1], 0, 6 ) as $heading ) {
					$heading = sanitize_text_field( wp_strip_all_tags( $heading ) );
					if ( '' !== $heading ) {
						$headings[] = $heading;
					}
				}
			}

			return array(
				'url'         => $url,
				'title'       => $title,
				'description' => $description,
				'headings'    => $headings,
				'fetched_at'  => gmdate( 'c' ),
			);
		}

		/**
		 * Reject unsafe external URLs before the HTTP call.
		 *
		 * @param string $url URL to test.
		 * @return bool
		 */
		private static function is_safe_external_url( $url ) {
			$parts = wp_parse_url( $url );
			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return false;
			}

			if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
				return false;
			}

			$host = strtolower( $parts['host'] );
			if ( 'localhost' === $host || '.local' === substr( $host, -6 ) ) {
				return false;
			}

			$ip = gethostbyname( $host );
			if ( $ip !== $host && false === filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}

			return true;
		}
	}
}
