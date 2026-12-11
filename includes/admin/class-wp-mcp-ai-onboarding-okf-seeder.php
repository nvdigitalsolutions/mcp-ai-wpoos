<?php
/**
 * Onboarding OKF Knowledge Pack Seeder.
 *
 * Creates a per-site OKF bundle from the Site Brief and the selected blueprint,
 * validates it, and wires the OKF read tools plus a short prompt addendum into
 * every seeded assistant.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_OKF_Seeder' ) ) {

	/**
	 * Seeds and maintains the onboarding OKF bundle.
	 */
	class WP_MCP_AI_Onboarding_OKF_Seeder {

		/**
		 * Build metadata option.
		 */
		const OPTION = 'wp_mcp_ai_onboarding_okf';

		/**
		 * Default bundle name.
		 */
		const DEFAULT_BUNDLE = 'site-onboarding';

		/**
		 * OKF read tools attached to seeded assistants.
		 *
		 * @var string[]
		 */
		private static $read_tools = array(
			'okf_browse',
			'okf_search',
			'okf_read_concept',
			'okf_traverse',
			'okf_list_bundles',
		);

		/**
		 * Return the bundle name for the current site.
		 *
		 * @return string
		 */
		public static function get_bundle_name() {
			$name = self::DEFAULT_BUNDLE;

			if ( is_multisite() ) {
				$name .= '-' . get_current_blog_id();
			}

			/**
			 * Filter the onboarding OKF bundle name.
			 *
			 * @param string $name Bundle name.
			 */
			$name = apply_filters( 'wp_mcp_ai_onboarding_okf_bundle_name', $name );

			return preg_replace( '/[^a-z0-9_\-]/', '-', strtolower( (string) $name ) );
		}

		/**
		 * Whether the bundle already exists.
		 *
		 * @return bool
		 */
		public static function exists() {
			return ! is_wp_error( self::get_existing_path() );
		}

		/**
		 * Return the existing bundle path without creating it.
		 *
		 * @return string|WP_Error
		 */
		private static function get_existing_path() {
			if ( ! class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ) ) {
				return new WP_Error( 'okf_unavailable', __( 'The OKF engine is not available on this site.', 'mcp-ai-wpoos' ) );
			}

			$manager = new WP_MCP_AI_OKF_Bundle_Manager();
			return $manager->resolve_bundle_root( self::get_bundle_name() );
		}

		/**
		 * Ensure the bundle exists and return its descriptor.
		 *
		 * @return array|WP_Error
		 */
		public static function ensure_bundle() {
			if ( ! class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ) || ! class_exists( 'WP_MCP_AI_OKF_Writer' ) ) {
				return new WP_Error( 'okf_unavailable', __( 'The OKF engine is not available on this site.', 'mcp-ai-wpoos' ) );
			}

			$name    = self::get_bundle_name();
			$manager = new WP_MCP_AI_OKF_Bundle_Manager();
			$path    = $manager->resolve_bundle_root( $name );

			if ( is_wp_error( $path ) ) {
				if ( 'okf_bundle_not_found' !== $path->get_error_code() ) {
					return $path;
				}

				$created = $manager->create_bundle( $name );
				if ( is_wp_error( $created ) ) {
					return $created;
				}

				return array(
					'bundle' => $name,
					'path'   => $created['path'],
				);
			}

			return array(
				'bundle' => $name,
				'path'   => $path,
			);
		}

		/**
		 * Seed or refresh the knowledge pack.
		 *
		 * @param array  $profile       Site profile.
		 * @param string $blueprint_id  Blueprint id.
		 * @param array  $assistant_map Preset key to assistant post ID.
		 * @param array  $extra         Optional context (presets, tools, estimate).
		 * @return array|WP_Error
		 */
		public static function seed( $profile, $blueprint_id, $assistant_map = array(), $extra = array() ) {
			$bundle = self::ensure_bundle();
			if ( is_wp_error( $bundle ) ) {
				return $bundle;
			}

			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $blueprint_id );
			if ( ! $blueprint ) {
				return new WP_Error( 'okf_blueprint_missing', __( 'The selected setup could not be found.', 'mcp-ai-wpoos' ) );
			}

			$writer   = new WP_MCP_AI_OKF_Writer( $bundle['path'] );
			$meta     = self::get_meta();
			$hashes   = isset( $meta['generated_hashes'] ) && is_array( $meta['generated_hashes'] ) ? $meta['generated_hashes'] : array();
			$edited   = isset( $meta['user_edited'] ) && is_array( $meta['user_edited'] ) ? $meta['user_edited'] : array();
			$concepts = self::build_concepts( $profile, $blueprint, $assistant_map, $extra );
			$written  = array();
			$errors   = array();

			foreach ( $concepts as $concept_id => $concept ) {
				$file_path = $bundle['path'] . '/' . $concept_id . '.md';

				if ( file_exists( $file_path ) ) {
					$current_hash = self::file_hash( $file_path );
					$known_hash   = isset( $hashes[ $concept_id ] ) ? $hashes[ $concept_id ] : '';

					if ( '' === $known_hash || $current_hash !== $known_hash ) {
						$edited[] = $concept_id;
						continue;
					}
				}

				$result = $writer->write_concept( $concept_id, $concept['frontmatter'], $concept['body'] );
				if ( is_wp_error( $result ) ) {
					$errors[ $concept_id ] = $result->get_error_message();
					continue;
				}

				$written[]             = $concept_id;
				$hashes[ $concept_id ] = self::file_hash( $file_path );
			}

			$directories = array( '' );
			foreach ( array_keys( $concepts ) as $concept_id ) {
				$dir = dirname( $concept_id );
				if ( '.' !== $dir && ! in_array( $dir, $directories, true ) ) {
					$directories[] = $dir;
				}
			}
			foreach ( $directories as $dir ) {
				$writer->regenerate_index( $dir );
			}

			$writer->append_log( '', sprintf( 'Seeded the onboarding knowledge pack for blueprint %s.', $blueprint_id ), 'Creation' );

			$validation = $writer->validate_bundle();

			$meta = array(
				'bundle'           => $bundle['bundle'],
				'okf_version'      => '0.2',
				'generated_hashes' => $hashes,
				'user_edited'      => array_values( array_unique( $edited ) ),
				'last_built_at'    => gmdate( 'c' ),
				'conformance'      => ! empty( $validation['conformant'] ) ? 'pass' : 'issues',
				'issues'           => isset( $validation['issues'] ) ? array_slice( (array) $validation['issues'], 0, 20 ) : array(),
			);
			update_option( self::OPTION, $meta, false );

			return array(
				'bundle'      => $bundle['bundle'],
				'path'        => $bundle['path'],
				'written'     => $written,
				'errors'      => $errors,
				'user_edited' => $meta['user_edited'],
				'validation'  => $validation,
			);
		}

		/**
		 * Attach OKF read tools and the prompt addendum to assistants.
		 *
		 * @param int[]  $assistant_ids Assistant post IDs.
		 * @param string $bundle        Bundle name.
		 * @return array
		 */
		public static function wire_assistants( $assistant_ids, $bundle = '' ) {
			$bundle  = $bundle ? $bundle : self::get_bundle_name();
			$updated = array();
			$skipped = array();

			if ( ! class_exists( 'WP_MCP_AI_Tool_Registry' ) ) {
				return array(
					'updated' => array(),
					'skipped' => $assistant_ids,
				);
			}

			$registry = WP_MCP_AI_Tool_Registry::get_instance();
			$tools    = array();
			foreach ( self::$read_tools as $slug ) {
				if ( $registry->is_tool_registered( $slug ) ) {
					$tools[] = $slug;
				}
			}

			foreach ( (array) $assistant_ids as $assistant_id ) {
				$assistant_id = absint( $assistant_id );
				if ( ! $assistant_id || 'mcp_ai_assistant' !== get_post_type( $assistant_id ) ) {
					$skipped[] = $assistant_id;
					continue;
				}

				$existing_tools = get_post_meta( $assistant_id, '_wp_mcp_ai_tools', true );
				$existing_tools = is_array( $existing_tools ) ? $existing_tools : array();
				$merged_tools   = array_values( array_unique( array_merge( $existing_tools, $tools ) ) );
				update_post_meta( $assistant_id, '_wp_mcp_ai_tools', $merged_tools );

				$prompt = (string) get_post_meta( $assistant_id, '_wp_mcp_ai_system_prompt', true );
				if ( false === strpos( $prompt, 'SITE KNOWLEDGE' ) ) {
					$addendum = "\n\nSITE KNOWLEDGE\n"
						. 'You have an OKF bundle named "' . $bundle . '". Before answering questions about this site\'s setup, tools, costs, or security policy, use okf_browse on the bundle index and okf_search or okf_read_concept for the relevant concept. Cite the concept ID. Never invent setup details that are not in the pack.';
					update_post_meta( $assistant_id, '_wp_mcp_ai_system_prompt', $prompt . $addendum );
				}

				$updated[] = $assistant_id;
			}

			return array(
				'updated' => $updated,
				'skipped' => $skipped,
			);
		}

		/**
		 * Validate the bundle.
		 *
		 * @return array|WP_Error
		 */
		public static function validate() {
			$path = self::get_existing_path();
			if ( is_wp_error( $path ) ) {
				return $path;
			}

			$writer = new WP_MCP_AI_OKF_Writer( $path );
			return $writer->validate_bundle();
		}

		/**
		 * Read a concept from the bundle.
		 *
		 * @param string $concept_id Concept id.
		 * @return array|WP_Error
		 */
		public static function read_concept( $concept_id ) {
			$path = self::get_existing_path();
			if ( is_wp_error( $path ) ) {
				return $path;
			}

			$reader = new WP_MCP_AI_OKF_Reader( $path );
			return $reader->get_concept( $concept_id );
		}

		/**
		 * Return build metadata.
		 *
		 * @return array
		 */
		public static function get_meta() {
			$meta = get_option( self::OPTION, array() );
			$meta = is_array( $meta ) ? $meta : array();

			return wp_parse_args(
				$meta,
				array(
					'bundle'           => self::get_bundle_name(),
					'okf_version'      => '0.2',
					'generated_hashes' => array(),
					'user_edited'      => array(),
					'last_built_at'    => '',
					'conformance'      => 'unknown',
					'issues'           => array(),
				)
			);
		}

		/**
		 * Build every generated concept.
		 *
		 * @param array $profile       Site profile.
		 * @param array $blueprint     Blueprint definition.
		 * @param array $assistant_map Preset key to assistant ID.
		 * @param array $extra         Extra context.
		 * @return array
		 */
		private static function build_concepts( $profile, $blueprint, $assistant_map, $extra ) {
			$site         = isset( $profile['site'] ) ? (array) $profile['site'] : array();
			$content      = isset( $profile['content'] ) ? (array) $profile['content'] : array();
			$commerce     = isset( $profile['commerce'] ) ? (array) $profile['commerce'] : array();
			$integrations = isset( $profile['integrations'] ) ? (array) $profile['integrations'] : array();
			$brief        = isset( $profile['brief'] ) ? (array) $profile['brief'] : array();
			$presets      = isset( $extra['presets'] ) ? (array) $extra['presets'] : array();
			$estimate     = isset( $extra['estimate'] ) ? (array) $extra['estimate'] : array();
			$consent      = WP_MCP_AI_Onboarding_Pricing::get_consent();

			$site_name = isset( $site['name'] ) ? $site['name'] : get_bloginfo( 'name' );
			$tags      = array( 'onboarding', $blueprint['id'] );

			$concepts = array();

			$concepts['site/profile'] = self::concept(
				'SiteProfile',
				__( 'Site profile', 'mcp-ai-wpoos' ),
				__( 'What NV oOS detected about this site during onboarding.', 'mcp-ai-wpoos' ),
				array(
					'# ' . $site_name,
					'',
					'- URL: ' . ( isset( $site['url'] ) ? $site['url'] : home_url( '/' ) ),
					'- Type: ' . ( isset( $site['type'] ) ? $site['type'] : 'unknown' ),
					'- Language: ' . ( isset( $site['locale'] ) ? $site['locale'] : get_locale() ),
					'- Posts: ' . ( isset( $content['posts'] ) ? (int) $content['posts'] : 0 ),
					'- Pages: ' . ( isset( $content['pages'] ) ? (int) $content['pages'] : 0 ),
					'- Top categories: ' . ( ! empty( $content['top_categories'] ) ? implode( ', ', $content['top_categories'] ) : 'none yet' ),
					'- Products: ' . ( isset( $commerce['products'] ) ? (int) $commerce['products'] : 0 ),
					'- Media items: ' . ( isset( $content['attachments'] ) ? (int) $content['attachments'] : 0 ),
					'- Your goal: ' . ( ! empty( $brief['description'] ) ? $brief['description'] : 'not specified' ),
					'',
					'Detected integrations: ' . self::format_integrations( $integrations ),
				),
				array_merge( $tags, array( 'site-profile' ) )
			);

			$concepts['blueprint/overview'] = self::concept(
				'Guide',
				__( 'Selected setup', 'mcp-ai-wpoos' ),
				$blueprint['outcome'],
				array(
					'# ' . $blueprint['label'],
					'',
					$blueprint['description'],
					'',
					'- Outcome: ' . $blueprint['outcome'],
					'- Security profile: ' . $blueprint['security_profile'],
					'- Included assistants: ' . self::format_preset_labels( $blueprint['presets'], $presets ),
					'- Optional assistants: ' . self::format_preset_labels( $blueprint['optional_presets'], $presets ),
					'- First win: ' . $blueprint['first_win']['label'],
				),
				$tags
			);

			$assistant_lines = array( '# Assistant roster', '', 'Use the assistant that matches the job, not the first one you see.' );
			foreach ( array_merge( (array) $blueprint['presets'], (array) $blueprint['optional_presets'] ) as $preset_key ) {
				$label = isset( $presets[ $preset_key ]['label'] ) ? $presets[ $preset_key ]['label'] : $preset_key;
				$desc  = isset( $presets[ $preset_key ]['description'] ) ? $presets[ $preset_key ]['description'] : '';
				$id    = isset( $assistant_map[ $preset_key ] ) ? absint( $assistant_map[ $preset_key ] ) : 0;

				$assistant_lines[] = '';
				$assistant_lines[] = '## ' . $label;
				$assistant_lines[] = $desc;
				$assistant_lines[] = 'Preset: `' . $preset_key . '`' . ( $id ? ' (assistant post ' . $id . ')' : '' );
			}

			$concepts['blueprint/assistants'] = self::concept(
				'Reference',
				__( 'Assistant roster', 'mcp-ai-wpoos' ),
				__( 'Which assistant to use for which job.', 'mcp-ai-wpoos' ),
				$assistant_lines,
				array_merge( $tags, array( 'assistants' ) )
			);

			$concepts['guides/first-win'] = self::concept(
				'Guide',
				$blueprint['first_win']['label'],
				__( 'The first action to take after onboarding.', 'mcp-ai-wpoos' ),
				array(
					'# ' . $blueprint['first_win']['label'],
					'',
					'Open the recommended assistant and send this prompt:',
					'',
					'> ' . $blueprint['first_win']['prompt'],
					'',
					'This action is ' . ( ! empty( $blueprint['first_win']['billable'] ) ? 'billable and will ask for confirmation.' : 'read-only or draft-only by default.' ),
				),
				array_merge( $tags, array( 'first-win' ) )
			);

			$tool_lines = array( '# Tool guide', '', 'The assistants can use these tool groups. Writes still require confirmation.' );
			if ( ! empty( $extra['tools'] ) && is_array( $extra['tools'] ) ) {
				foreach ( array_slice( $extra['tools'], 0, 60 ) as $tool ) {
					$tool_lines[] = '- `' . sanitize_text_field( $tool ) . '`';
				}
			} else {
				$tool_lines[] = '- Tool list will be populated after the setup is applied.';
			}
			$concepts['guides/using-tools'] = self::concept(
				'Guide',
				__( 'Using the tools', 'mcp-ai-wpoos' ),
				__( 'What the assistants can do and where writes are gated.', 'mcp-ai-wpoos' ),
				$tool_lines,
				array_merge( $tags, array( 'tools' ) )
			);

			$concepts['policies/cost'] = self::concept(
				'Policy',
				__( 'Cost and spend policy', 'mcp-ai-wpoos' ),
				__( 'How usage is billed and capped.', 'mcp-ai-wpoos' ),
				array(
					'# Cost and spend policy',
					'',
					'- Mode: ' . ( ! empty( $consent['mode'] ) ? $consent['mode'] : 'not set yet' ),
					'- Provider: ' . ( ! empty( $consent['provider'] ) ? $consent['provider'] : 'not set yet' ),
					'- Estimate: ' . ( ! empty( $estimate['typical'] ) ? $estimate['currency'] . ' ' . $estimate['typical'] . ' per month at typical usage' : 'not estimated yet' ),
					'- Monthly cap: ' . ( ! empty( $consent['cap_monthly'] ) ? $consent['currency'] . ' ' . $consent['cap_monthly'] : 'not set yet' ),
					'',
					'Usage varies with message length, images, research runs, and provider rates. The cap is enforced by the cost tracker.',
				),
				array_merge( $tags, array( 'cost' ) )
			);

			$profiles = array(
				'read_only'          => __( 'Read-only: assistants can inspect the site but not change it.', 'mcp-ai-wpoos' ),
				'draft_first_writes' => __( 'Draft-first: content and product changes are drafted and require confirmation before publishing.', 'mcp-ai-wpoos' ),
				'standard'           => __( 'Standard: normal assistant capabilities with the destructive-operations gate enabled.', 'mcp-ai-wpoos' ),
			);
			$profile  = isset( $profiles[ $blueprint['security_profile'] ] ) ? $profiles[ $blueprint['security_profile'] ] : $profiles['standard'];

			$concepts['policies/security'] = self::concept(
				'Policy',
				__( 'Security policy', 'mcp-ai-wpoos' ),
				__( 'The guardrails applied to this setup.', 'mcp-ai-wpoos' ),
				array(
					'# Security policy',
					'',
					$profile,
					'',
					'- Destructive operations require confirmation.',
					'- Provider keys and cloud tokens are stored encrypted and never written to this pack.',
				),
				array_merge( $tags, array( 'security' ) )
			);

			$settings                     = get_option( 'wp_mcp_ai_settings', array() );
			$concepts['reference/models'] = self::concept(
				'Reference',
				__( 'Model roles', 'mcp-ai-wpoos' ),
				__( 'Which model handles which role.', 'mcp-ai-wpoos' ),
				array(
					'# Model roles',
					'',
					'- Default provider: ' . ( ! empty( $settings['default_provider'] ) ? $settings['default_provider'] : 'not set' ),
					'- Primary model: ' . ( ! empty( $settings['default_model'] ) ? $settings['default_model'] : 'not set' ),
					'- Embedding model: ' . ( ! empty( $settings['openai_embedding_model'] ) ? $settings['openai_embedding_model'] : 'not set' ),
					'- Gemini model: ' . ( ! empty( $settings['default_gemini_model'] ) ? $settings['default_gemini_model'] : 'not set' ),
				),
				array_merge( $tags, array( 'models' ) )
			);

			$concepts['reference/integrations'] = self::concept(
				'Reference',
				__( 'Detected integrations', 'mcp-ai-wpoos' ),
				__( 'Plugins and capabilities found on this site.', 'mcp-ai-wpoos' ),
				array(
					'# Detected integrations',
					'',
					self::format_integrations( $integrations ),
				),
				array_merge( $tags, array( 'integrations' ) )
			);

			$concepts['troubleshooting/common-issues'] = self::concept(
				'Guide',
				__( 'Common setup issues', 'mcp-ai-wpoos' ),
				__( 'What to check when a pillar fails.', 'mcp-ai-wpoos' ),
				array(
					'# Common setup issues',
					'',
					'- Authentication fails: confirm the key is active and has the right permissions.',
					'- Tool calling fails: choose a model that supports tools.',
					'- Embeddings fail: configure an embedding model or use a cloud embedding option.',
					'- Knowledge pack missing: run Rebuild knowledge pack in Getting Started.',
					'- Cost cap reached: raise the cap in Settings or wait for the next month.',
				),
				array_merge( $tags, array( 'troubleshooting' ) )
			);

			$concepts['changelog/onboarding'] = self::concept(
				'Note',
				__( 'Onboarding build', 'mcp-ai-wpoos' ),
				__( 'When this pack was generated and which blueprint it describes.', 'mcp-ai-wpoos' ),
				array(
					'# Onboarding build',
					'',
					'- Plugin version: ' . ( defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : 'unknown' ),
					'- Blueprint: ' . $blueprint['id'],
					'- Generated: ' . gmdate( 'c' ),
					'- OKF version: 0.2',
				),
				array_merge( $tags, array( 'changelog' ) )
			);

			return $concepts;
		}

		/**
		 * Build a concept array.
		 *
		 * @param string $type        OKF type.
		 * @param string $title       Title.
		 * @param string $description Description.
		 * @param array  $body_lines  Markdown body lines.
		 * @param array  $tags        Tags.
		 * @return array
		 */
		private static function concept( $type, $title, $description, $body_lines, $tags ) {
			$body = implode( "\n", $body_lines );

			return array(
				'frontmatter' => array(
					'type'        => $type,
					'title'       => $title,
					'description' => $description,
					'status'      => 'stable',
					'stale_after' => gmdate( 'Y-m-d', strtotime( '+90 days' ) ),
					'verified'    => array(
						array(
							'by' => 'process:onboarding',
							'at' => gmdate( 'c' ),
						),
					),
					'tags'        => array_values( array_unique( array_map( 'sanitize_key', (array) $tags ) ) ),
				),
				'body'        => self::redact( $body ),
			);
		}

		/**
		 * Format integration flags as a readable sentence.
		 *
		 * @param array $integrations Integration flags.
		 * @return string
		 */
		private static function format_integrations( $integrations ) {
			$active = array();
			$labels = array(
				'woocommerce'   => 'WooCommerce',
				'rank_math'     => 'Rank Math',
				'yoast'         => 'Yoast SEO',
				'elementor'     => 'Elementor',
				'jetengine'     => 'JetEngine',
				'wpcode'        => 'WPCode',
				'content_graph' => 'Content Graph',
				'graphify'      => 'Graphify',
				'pro'           => 'Pro addon',
				'complete'      => 'Complete plugin',
				'okf'           => 'OKF',
			);

			foreach ( $labels as $key => $label ) {
				if ( ! empty( $integrations[ $key ] ) ) {
					$active[] = $label;
				}
			}

			return $active ? implode( ', ', $active ) : 'none detected';
		}

		/**
		 * Format preset labels.
		 *
		 * @param array $keys    Preset keys.
		 * @param array $presets Preset gallery.
		 * @return string
		 */
		private static function format_preset_labels( $keys, $presets ) {
			$labels = array();

			foreach ( (array) $keys as $key ) {
				$labels[] = isset( $presets[ $key ]['label'] ) ? $presets[ $key ]['label'] : $key;
			}

			return $labels ? implode( ', ', $labels ) : 'none';
		}

		/**
		 * Redact common secret patterns and email addresses.
		 *
		 * @param string $text Text.
		 * @return string
		 */
		private static function redact( $text ) {
			$text = (string) $text;
			$text = preg_replace( '/(sk-[A-Za-z0-9_\-]{6})[A-Za-z0-9_\-]+/', '$1...', $text );
			$text = preg_replace( '/(AIza[0-9A-Za-z_\-]{6})[0-9A-Za-z_\-]+/', '$1...', $text );
			$text = preg_replace( '/(nvoos_cloud_)[A-Za-z0-9_\-]+/i', '$1...', $text );
			$text = preg_replace( '/(Bearer\s+)[A-Za-z0-9\._\-]{8,}/i', '$1...', $text );
			$text = preg_replace( '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[redacted email]', $text );

			return sanitize_textarea_field( $text );
		}

		/**
		 * Hash a file.
		 *
		 * @param string $file_path File path.
		 * @return string
		 */
		private static function file_hash( $file_path ) {
			if ( ! file_exists( $file_path ) ) {
				return '';
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local OKF bundle read.
			$content = file_get_contents( $file_path );

			return false === $content ? '' : hash( 'sha256', $content );
		}
	}
}
