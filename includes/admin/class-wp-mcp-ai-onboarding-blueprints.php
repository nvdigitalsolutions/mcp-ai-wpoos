<?php
/**
 * Onboarding Setup Blueprints.
 *
 * Five outcome-first configuration bundles layered above the existing
 * assistant preset gallery. Blueprints reference existing preset slugs and
 * describe the plugin-wide configuration the onboarding wizard should apply.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Blueprints' ) ) {

	/**
	 * Registry for the five onboarding setup blueprints.
	 */
	class WP_MCP_AI_Onboarding_Blueprints {

		/**
		 * Option that stores the selected blueprint id.
		 */
		const SELECTED_OPTION = 'wp_mcp_ai_onboarding_blueprint';

		/**
		 * Return all blueprint definitions.
		 *
		 * @return array<string, array>
		 */
		public static function get_blueprints() {
			$defaults = array(
				'content_seo'        => array(
					'id'                    => 'content_seo',
					'label'                 => __( 'Content and SEO Engine', 'mcp-ai-wpoos' ),
					'icon'                  => '✍️',
					'outcome'               => __( 'Publish faster with research, drafting, SEO metadata, internal links, and images.', 'mcp-ai-wpoos' ),
					'description'           => __( 'Best for blogs, publishers, and content teams that want an AI writing and SEO workflow.', 'mcp-ai-wpoos' ),
					'tier'                  => array( 'base', 'pro', 'complete' ),
					'presets'               => array( 'content_creator', 'seo_research' ),
					'optional_presets'      => array( 'media_creative' ),
					'required_capabilities' => array( 'chat', 'tool_calling' ),
					'optional_capabilities' => array( 'embeddings', 'image_generation' ),
					'integrations'          => array( 'rank_math', 'yoast' ),
					'memory'                => 'embeddings_optional',
					'security_profile'      => 'draft_first_writes',
					'toolkit_toggles'       => array(),
					'cost_profile'          => 'content_seo',
					'first_win'             => array(
						'label'    => __( 'Draft a post with SEO metadata', 'mcp-ai-wpoos' ),
						'prompt'   => __( 'Research one of my top categories, draft a blog post outline and body, then suggest an SEO title, meta description, and a featured image prompt. Do not publish anything yet.', 'mcp-ai-wpoos' ),
						'billable' => false,
					),
					'usage'                 => array(
						'chat_messages_per_month'     => 240,
						'input_tokens_per_message'    => 900,
						'output_tokens_per_message'   => 600,
						'embedding_tokens_per_month'  => 500000,
						'images_per_month'            => 20,
						'research_runs_per_month'     => 6,
						'speech_characters_per_month' => 0,
					),
				),
				'storefront_growth'  => array(
					'id'                    => 'storefront_growth',
					'label'                 => __( 'Storefront Growth', 'mcp-ai-wpoos' ),
					'icon'                  => '🛒',
					'outcome'               => __( 'Turn product pages into revenue with better copy, images, and shopper support.', 'mcp-ai-wpoos' ),
					'description'           => __( 'Best for WooCommerce stores that want product content and customer support automation.', 'mcp-ai-wpoos' ),
					'tier'                  => array( 'base', 'pro', 'complete' ),
					'presets'               => array( 'ecommerce', 'customer_support' ),
					'optional_presets'      => array( 'media_creative' ),
					'required_capabilities' => array( 'chat', 'tool_calling', 'vision' ),
					'optional_capabilities' => array( 'embeddings', 'image_generation' ),
					'integrations'          => array( 'woocommerce' ),
					'memory'                => 'embeddings_optional',
					'security_profile'      => 'draft_first_writes',
					'toolkit_toggles'       => array(),
					'cost_profile'          => 'storefront_growth',
					'first_win'             => array(
						'label'    => __( 'Improve one product draft', 'mcp-ai-wpoos' ),
						'prompt'   => __( 'Pick one existing product and produce an improved description, alt text, and a lifestyle image brief. Do not modify the product until I confirm.', 'mcp-ai-wpoos' ),
						'billable' => false,
					),
					'usage'                 => array(
						'chat_messages_per_month'     => 320,
						'input_tokens_per_message'    => 800,
						'output_tokens_per_message'   => 500,
						'embedding_tokens_per_month'  => 1000000,
						'images_per_month'            => 40,
						'research_runs_per_month'     => 4,
						'speech_characters_per_month' => 0,
					),
				),
				'knowledge_research' => array(
					'id'                    => 'knowledge_research',
					'label'                 => __( 'Knowledge and Research Hub', 'mcp-ai-wpoos' ),
					'icon'                  => '🧠',
					'outcome'               => __( 'Answer questions from your own content with citations, memory, and deep research.', 'mcp-ai-wpoos' ),
					'description'           => __( 'Best for knowledge bases, documentation sites, and teams that need grounded answers.', 'mcp-ai-wpoos' ),
					'tier'                  => array( 'base', 'pro', 'complete' ),
					'presets'               => array( 'seo_research', 'general' ),
					'optional_presets'      => array( 'knowledge_graph' ),
					'required_capabilities' => array( 'chat', 'tool_calling', 'embeddings' ),
					'optional_capabilities' => array( 'vision' ),
					'integrations'          => array( 'content_graph', 'graphify', 'okf' ),
					'memory'                => 'embeddings_required',
					'security_profile'      => 'read_only',
					'toolkit_toggles'       => array(),
					'cost_profile'          => 'knowledge_research',
					'first_win'             => array(
						'label'    => __( 'Answer a question from site content', 'mcp-ai-wpoos' ),
						'prompt'   => __( 'What are the three main topics on this site, and how are they connected? Answer using my site content and cite the pages or concepts you used.', 'mcp-ai-wpoos' ),
						'billable' => false,
					),
					'usage'                 => array(
						'chat_messages_per_month'     => 300,
						'input_tokens_per_message'    => 1200,
						'output_tokens_per_message'   => 700,
						'embedding_tokens_per_month'  => 2000000,
						'images_per_month'            => 0,
						'research_runs_per_month'     => 12,
						'speech_characters_per_month' => 0,
					),
				),
				'site_guardian'      => array(
					'id'                    => 'site_guardian',
					'label'                 => __( 'Site Guardian', 'mcp-ai-wpoos' ),
					'icon'                  => '🛡️',
					'outcome'               => __( 'Keep the site healthy and secure with read-only audits and prioritized fixes.', 'mcp-ai-wpoos' ),
					'description'           => __( 'Best for site owners and developers who want AI-assisted operations without risky writes.', 'mcp-ai-wpoos' ),
					'tier'                  => array( 'base', 'pro', 'complete' ),
					'presets'               => array( 'site_admin', 'developer' ),
					'optional_presets'      => array(),
					'required_capabilities' => array( 'chat', 'tool_calling' ),
					'optional_capabilities' => array( 'vision' ),
					'integrations'          => array( 'cron', 'logs' ),
					'memory'                => 'none',
					'security_profile'      => 'read_only',
					'toolkit_toggles'       => array(),
					'cost_profile'          => 'site_guardian',
					'first_win'             => array(
						'label'    => __( 'Run a read-only site audit', 'mcp-ai-wpoos' ),
						'prompt'   => __( 'Run a read-only health, security, and update audit. List the top five fixes with severity. Do not change anything.', 'mcp-ai-wpoos' ),
						'billable' => false,
					),
					'usage'                 => array(
						'chat_messages_per_month'     => 120,
						'input_tokens_per_message'    => 700,
						'output_tokens_per_message'   => 450,
						'embedding_tokens_per_month'  => 0,
						'images_per_month'            => 0,
						'research_runs_per_month'     => 2,
						'speech_characters_per_month' => 0,
					),
				),
				'media_studio'       => array(
					'id'                    => 'media_studio',
					'label'                 => __( 'Media and Creative Studio', 'mcp-ai-wpoos' ),
					'icon'                  => '🎨',
					'outcome'               => __( 'Create on-brand visuals and accessible media without leaving WordPress.', 'mcp-ai-wpoos' ),
					'description'           => __( 'Best for creators and marketing teams that need images, alt text, and media optimization.', 'mcp-ai-wpoos' ),
					'tier'                  => array( 'base', 'pro', 'complete' ),
					'presets'               => array( 'media_creative' ),
					'optional_presets'      => array( 'content_creator' ),
					'required_capabilities' => array( 'chat', 'tool_calling', 'vision' ),
					'optional_capabilities' => array( 'image_generation', 'speech' ),
					'integrations'          => array( 'media_library', 'elementor' ),
					'memory'                => 'embeddings_optional',
					'security_profile'      => 'standard',
					'toolkit_toggles'       => array(),
					'cost_profile'          => 'media_studio',
					'first_win'             => array(
						'label'    => __( 'Create a small visual set', 'mcp-ai-wpoos' ),
						'prompt'   => __( 'Create a four-image, brand-consistent visual set for my next post, with alt text and size variants. Ask me to confirm the image cost before generating.', 'mcp-ai-wpoos' ),
						'billable' => true,
					),
					'usage'                 => array(
						'chat_messages_per_month'     => 160,
						'input_tokens_per_message'    => 700,
						'output_tokens_per_message'   => 400,
						'embedding_tokens_per_month'  => 0,
						'images_per_month'            => 80,
						'research_runs_per_month'     => 2,
						'speech_characters_per_month' => 20000,
					),
				),
			);

			/**
			 * Filter the onboarding setup blueprints.
			 *
			 * @param array $defaults Blueprint definitions keyed by id.
			 */
			return apply_filters( 'wp_mcp_ai_onboarding_blueprints', $defaults );
		}

		/**
		 * Return a single blueprint or null.
		 *
		 * @param string $id Blueprint id.
		 * @return array|null
		 */
		public static function get_blueprint( $id ) {
			$blueprints = self::get_blueprints();
			return isset( $blueprints[ $id ] ) ? $blueprints[ $id ] : null;
		}

		/**
		 * Return required preset keys for a blueprint.
		 *
		 * @param string $id Blueprint id.
		 * @return string[]
		 */
		public static function get_preset_keys( $id ) {
			$blueprint = self::get_blueprint( $id );
			if ( ! $blueprint ) {
				return array();
			}

			return array_values( array_unique( array_merge( (array) $blueprint['presets'], (array) $blueprint['optional_presets'] ) ) );
		}

		/**
		 * Return only the required preset keys for a blueprint.
		 *
		 * @param string $id Blueprint id.
		 * @return string[]
		 */
		public static function get_required_preset_keys( $id ) {
			$blueprint = self::get_blueprint( $id );
			return $blueprint ? (array) $blueprint['presets'] : array();
		}

		/**
		 * Collect the tools required by a blueprint from the preset gallery.
		 *
		 * @param string $id      Blueprint id.
		 * @param array  $presets Preset gallery from the wizard.
		 * @return string[]
		 */
		public static function get_required_tools( $id, $presets ) {
			$tools = array();

			foreach ( self::get_required_preset_keys( $id ) as $preset_key ) {
				if ( isset( $presets[ $preset_key ]['tools'] ) && is_array( $presets[ $preset_key ]['tools'] ) ) {
					$tools = array_merge( $tools, $presets[ $preset_key ]['tools'] );
				}
			}

			return array_values( array_unique( $tools ) );
		}

		/**
		 * Return the currently selected blueprint id.
		 *
		 * @return string
		 */
		public static function get_selected() {
			$selected = get_option( self::SELECTED_OPTION, '' );
			return is_string( $selected ) ? $selected : '';
		}

		/**
		 * Store the selected blueprint id.
		 *
		 * @param string $id Blueprint id.
		 * @return bool
		 */
		public static function set_selected( $id ) {
			if ( ! self::get_blueprint( $id ) ) {
				return false;
			}

			update_option( self::SELECTED_OPTION, $id, false );
			return true;
		}

		/**
		 * Return a human-readable blueprint label.
		 *
		 * @param string $id Blueprint id.
		 * @return string
		 */
		public static function get_label( $id ) {
			$blueprint = self::get_blueprint( $id );
			return $blueprint ? $blueprint['label'] : $id;
		}

		/**
		 * Capability labels used by the UI and verifier.
		 *
		 * @return array<string, string>
		 */
		public static function get_capability_labels() {
			return array(
				'chat'             => __( 'Chat', 'mcp-ai-wpoos' ),
				'tool_calling'     => __( 'Tool calling', 'mcp-ai-wpoos' ),
				'vision'           => __( 'Vision', 'mcp-ai-wpoos' ),
				'embeddings'       => __( 'Embeddings', 'mcp-ai-wpoos' ),
				'image_generation' => __( 'Image generation', 'mcp-ai-wpoos' ),
				'speech'           => __( 'Speech', 'mcp-ai-wpoos' ),
			);
		}
	}
}
