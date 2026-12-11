<?php
/**
 * Onboarding Recommendation Engine.
 *
 * Scores the five Setup Blueprints against the Site Brief and returns one
 * recommended setup with plain-language reasons.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Recommender' ) ) {

	/**
	 * Scores blueprints from local site signals.
	 */
	class WP_MCP_AI_Onboarding_Recommender {

		/**
		 * Option that stores the last recommendation.
		 */
		const OPTION = 'wp_mcp_ai_onboarding_recommendation';

		/**
		 * Recommend a blueprint for a profile.
		 *
		 * @param array $profile Site profile.
		 * @return array
		 */
		public static function recommend( $profile ) {
			$blueprints = WP_MCP_AI_Onboarding_Blueprints::get_blueprints();
			$brief      = isset( $profile['brief'] ) && is_array( $profile['brief'] ) ? $profile['brief'] : array();
			$goals      = isset( $brief['goals'] ) ? (array) $brief['goals'] : array();
			$signals    = isset( $profile['signals'] ) ? (array) $profile['signals'] : array();
			$commerce   = isset( $profile['commerce'] ) ? (array) $profile['commerce'] : array();
			$integr     = isset( $profile['integrations'] ) ? (array) $profile['integrations'] : array();
			$content    = isset( $profile['content'] ) ? (array) $profile['content'] : array();

			$scores  = array(
				'content_seo'        => 0.5,
				'storefront_growth'  => 0.3,
				'knowledge_research' => 0.3,
				'site_guardian'      => 0.45,
				'media_studio'       => 0.2,
			);
			$reasons = array_fill_keys( array_keys( $scores ), array() );

			$goal_map = array(
				'content'  => 'content_seo',
				'sell'     => 'storefront_growth',
				'support'  => 'storefront_growth',
				'research' => 'knowledge_research',
				'protect'  => 'site_guardian',
				'visuals'  => 'media_studio',
			);

			$goal_labels = array(
				'content'  => __( 'Write content', 'mcp-ai-wpoos' ),
				'sell'     => __( 'Sell products', 'mcp-ai-wpoos' ),
				'support'  => __( 'Support customers', 'mcp-ai-wpoos' ),
				'research' => __( 'Research and knowledge', 'mcp-ai-wpoos' ),
				'protect'  => __( 'Run and protect the site', 'mcp-ai-wpoos' ),
				'visuals'  => __( 'Create visuals', 'mcp-ai-wpoos' ),
			);

			foreach ( $goals as $goal ) {
				if ( isset( $goal_map[ $goal ] ) ) {
					$id               = $goal_map[ $goal ];
					$scores[ $id ]   += 3;
					$reasons[ $id ][] = sprintf(
						/* translators: %s: goal label */
						__( 'Because you chose "%s".', 'mcp-ai-wpoos' ),
						isset( $goal_labels[ $goal ] ) ? $goal_labels[ $goal ] : $goal
					);
				}
			}

			$product_count = isset( $commerce['products'] ) ? (int) $commerce['products'] : 0;
			if ( ! empty( $commerce['active'] ) ) {
				$scores['storefront_growth']   += 2 + min( 1, $product_count / 100 );
				$reasons['storefront_growth'][] = sprintf(
					/* translators: %d: product count */
					__( 'Because WooCommerce is active and you have %d products.', 'mcp-ai-wpoos' ),
					$product_count
				);
			}

			if ( ! empty( $integr['rank_math'] ) || ! empty( $integr['yoast'] ) ) {
				$scores['content_seo']   += 1;
				$reasons['content_seo'][] = __( 'Because an SEO plugin is active.', 'mcp-ai-wpoos' );
			}

			if ( ! empty( $integr['content_graph'] ) || ! empty( $integr['graphify'] ) ) {
				$scores['knowledge_research']   += 3;
				$reasons['knowledge_research'][] = __( 'Because a knowledge graph is available.', 'mcp-ai-wpoos' );
			}

			$post_count = isset( $content['posts'] ) ? (int) $content['posts'] : 0;
			if ( $post_count >= 20 ) {
				$scores['content_seo']   += 1;
				$reasons['content_seo'][] = sprintf(
					/* translators: %d: post count */
					__( 'Because your site has %d published posts.', 'mcp-ai-wpoos' ),
					$post_count
				);
			}
			if ( $post_count >= 50 ) {
				$scores['knowledge_research'] += 0.5;
			}

			$attachments = isset( $content['attachments'] ) ? (int) $content['attachments'] : 0;
			if ( $attachments >= 20 ) {
				$scores['media_studio']   += 1;
				$reasons['media_studio'][] = sprintf(
					/* translators: %d: attachment count */
					__( 'Because your media library has %d items.', 'mcp-ai-wpoos' ),
					$attachments
				);
			}

			if ( isset( $signals['store'] ) && $signals['store'] > 0.4 ) {
				$scores['storefront_growth'] += 0.5;
			}
			if ( isset( $signals['knowledge'] ) && $signals['knowledge'] > 0.6 ) {
				$scores['knowledge_research'] += 0.5;
			}
			if ( isset( $signals['media'] ) && $signals['media'] > 0.5 ) {
				$scores['media_studio'] += 0.5;
			}

			if ( empty( $goals ) ) {
				$reasons['content_seo'][] = __( 'Because it is a safe general-purpose starting point.', 'mcp-ai-wpoos' );
			}

			$scores = array_map( 'floatval', $scores );
			arsort( $scores );

			$recommended = key( $scores );
			if ( ! isset( $blueprints[ $recommended ] ) ) {
				$recommended = 'content_seo';
			}

			$result = array(
				'version'        => 1,
				'generated_at'   => gmdate( 'c' ),
				'recommended'    => $recommended,
				'scores'         => $scores,
				'reasons'        => $reasons,
				'primary_reason' => self::build_primary_reason( $recommended, $reasons ),
			);

			update_option( self::OPTION, $result, false );

			return $result;
		}

		/**
		 * Return the last stored recommendation.
		 *
		 * @return array
		 */
		public static function get_saved() {
			$saved = get_option( self::OPTION, array() );
			return is_array( $saved ) ? $saved : array();
		}

		/**
		 * Build a one-sentence reason for the recommended blueprint.
		 *
		 * @param string $id      Blueprint id.
		 * @param array  $reasons Reasons keyed by blueprint id.
		 * @return string
		 */
		private static function build_primary_reason( $id, $reasons ) {
			if ( empty( $reasons[ $id ] ) ) {
				return __( 'This is the best match for the signals we found on your site.', 'mcp-ai-wpoos' );
			}

			return implode( ' ', array_slice( $reasons[ $id ], 0, 2 ) );
		}
	}
}
