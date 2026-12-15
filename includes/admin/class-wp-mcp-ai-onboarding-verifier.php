<?php
/**
 * Onboarding Verification Framework.
 *
 * Runs the eight pillar checks, persists their state, and decides which
 * failures block launch.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Verifier' ) ) {

	/**
	 * Verifies onboarding pillars.
	 */
	class WP_MCP_AI_Onboarding_Verifier {

		/**
		 * Results option.
		 */
		const OPTION = 'wp_mcp_ai_onboarding_verification';

		/**
		 * Schema version.
		 */
		const VERSION = 1;

		/**
		 * Pillar slugs in display order.
		 *
		 * @var string[]
		 */
		private static $pillars = array(
			'connection',
			'models',
			'assistants',
			'memory',
			'tools',
			'security',
			'cost',
			'first_value',
		);

		/**
		 * Return pillar slugs.
		 *
		 * @return string[]
		 */
		public static function get_pillars() {
			return self::$pillars;
		}

		/**
		 * Return persisted results.
		 *
		 * @return array
		 */
		public static function get_results() {
			$stored = get_option( self::OPTION, array() );
			$stored = is_array( $stored ) ? $stored : array();

			$results = wp_parse_args(
				$stored,
				array(
					'version'    => self::VERSION,
					'blueprint'  => WP_MCP_AI_Onboarding_Blueprints::get_selected(),
					'mode'       => '',
					'checked_at' => '',
					'pillars'    => array(),
				)
			);

			foreach ( self::$pillars as $pillar ) {
				if ( ! isset( $results['pillars'][ $pillar ] ) || ! is_array( $results['pillars'][ $pillar ] ) ) {
					$results['pillars'][ $pillar ] = array(
						'status'     => 'pending',
						'message'    => '',
						'details'    => array(),
						'checked_at' => '',
					);
				}
			}

			return $results;
		}

		/**
		 * Verify every pillar.
		 *
		 * @param array $context Optional context.
		 * @return array
		 */
		public static function verify_all( $context = array() ) {
			$context = self::get_context( $context );

			foreach ( self::$pillars as $pillar ) {
				self::verify_and_store( $pillar, $context, false );
			}

			$results               = self::get_results();
			$results['checked_at'] = gmdate( 'c' );
			update_option( self::OPTION, $results, false );

			return $results;
		}

		/**
		 * Verify one pillar.
		 *
		 * @param string $pillar  Pillar slug.
		 * @param array  $context Optional context.
		 * @return array
		 */
		public static function verify_pillar( $pillar, $context = array() ) {
			$pillar = sanitize_key( $pillar );
			if ( ! in_array( $pillar, self::$pillars, true ) ) {
				return new WP_Error( 'wp_mcp_ai_onboarding_unknown_pillar', __( 'Unknown verification pillar.', 'mcp-ai-wpoos' ) );
			}

			$context = self::get_context( $context );
			return self::verify_and_store( $pillar, $context, true );
		}

		/**
		 * Verify and persist one pillar.
		 *
		 * @param string $pillar        Pillar slug.
		 * @param array  $context       Context.
		 * @param bool   $update_global Whether to update the top-level timestamp.
		 * @return array
		 */
		private static function verify_and_store( $pillar, $context, $update_global ) {
			$method = 'verify_' . $pillar;
			$result = method_exists( __CLASS__, $method ) ? self::$method( $context ) : array(
				'status'  => 'warning',
				'message' => __( 'This check is not implemented yet.', 'mcp-ai-wpoos' ),
				'details' => array(),
			);

			$results                       = self::get_results();
			$results['blueprint']          = $context['blueprint'];
			$results['mode']               = $context['mode'];
			$results['pillars'][ $pillar ] = array(
				'status'     => isset( $result['status'] ) ? $result['status'] : 'warning',
				'message'    => isset( $result['message'] ) ? $result['message'] : '',
				'details'    => isset( $result['details'] ) ? $result['details'] : array(),
				'checked_at' => gmdate( 'c' ),
			);

			if ( $update_global ) {
				$results['checked_at'] = gmdate( 'c' );
			}

			update_option( self::OPTION, $results, false );

			return $results['pillars'][ $pillar ];
		}

		/**
		 * Mark the first-value pillar.
		 *
		 * @param string $status  Status.
		 * @param string $message Message.
		 * @return void
		 */
		public static function mark_first_value( $status = 'verified', $message = '' ) {
			update_option(
				'wp_mcp_ai_onboarding_first_win',
				array(
					'status' => 'done',
					'at'     => gmdate( 'c' ),
					'user'   => get_current_user_id(),
				),
				false
			);

			$results                           = self::get_results();
			$results['pillars']['first_value'] = array(
				'status'     => sanitize_key( $status ),
				'message'    => $message ? $message : __( 'First value completed.', 'mcp-ai-wpoos' ),
				'details'    => array(),
				'checked_at' => gmdate( 'c' ),
			);
			$results['checked_at']             = gmdate( 'c' );
			update_option( self::OPTION, $results, false );
		}

		/**
		 * Whether a pillar blocks launch.
		 *
		 * @param string $pillar       Pillar slug.
		 * @param string $blueprint_id Blueprint id.
		 * @return bool
		 */
		public static function is_critical( $pillar, $blueprint_id = '' ) {
			$critical = array( 'connection', 'models', 'assistants', 'cost' );

			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $blueprint_id );
			if ( $blueprint && 'read_only' !== $blueprint['security_profile'] ) {
				$critical[] = 'security';
			}

			return in_array( $pillar, $critical, true );
		}

		/**
		 * Return pillars that block launch.
		 *
		 * @return array
		 */
		public static function get_blocking_pillars() {
			$results   = self::get_results();
			$blueprint = $results['blueprint'] ? $results['blueprint'] : WP_MCP_AI_Onboarding_Blueprints::get_selected();
			$blocking  = array();

			foreach ( self::$pillars as $pillar ) {
				if ( ! self::is_critical( $pillar, $blueprint ) ) {
					continue;
				}

				$status = isset( $results['pillars'][ $pillar ]['status'] ) ? $results['pillars'][ $pillar ]['status'] : 'pending';
				if ( ! in_array( $status, array( 'verified', 'warning' ), true ) ) {
					$blocking[ $pillar ] = $results['pillars'][ $pillar ];
				}
			}

			return $blocking;
		}

		/**
		 * Return the next issue for Setup Health.
		 *
		 * @return array|null
		 */
		public static function get_next_issue() {
			$results = self::get_results();

			foreach ( self::$pillars as $pillar ) {
				$status = isset( $results['pillars'][ $pillar ]['status'] ) ? $results['pillars'][ $pillar ]['status'] : 'pending';
				if ( in_array( $status, array( 'failed', 'warning', 'pending' ), true ) ) {
					return array(
						'pillar'  => $pillar,
						'status'  => $status,
						'message' => isset( $results['pillars'][ $pillar ]['message'] ) ? $results['pillars'][ $pillar ]['message'] : '',
					);
				}
			}

			return null;
		}

		/**
		 * Return a healthy-pillar score.
		 *
		 * @return array{verified:int, applicable:int, percent:int}
		 */
		public static function get_score() {
			$results    = self::get_results();
			$verified   = 0;
			$applicable = 0;

			foreach ( self::$pillars as $pillar ) {
				$status = isset( $results['pillars'][ $pillar ]['status'] ) ? $results['pillars'][ $pillar ]['status'] : 'pending';
				if ( 'skipped' === $status ) {
					continue;
				}
				++$applicable;
				if ( 'verified' === $status ) {
					++$verified;
				}
			}

			return array(
				'verified'   => $verified,
				'applicable' => $applicable,
				'percent'    => $applicable ? (int) round( ( $verified / $applicable ) * 100 ) : 0,
			);
		}

		/**
		 * Build the verification context.
		 *
		 * @param array $context Context passed by the caller.
		 * @return array
		 */
		private static function get_context( $context ) {
			$context  = is_array( $context ) ? $context : array();
			$settings = get_option( 'wp_mcp_ai_settings', array() );
			$state    = get_option( 'wp_mcp_ai_onboarding_state', array() );
			$state    = is_array( $state ) ? $state : array();
			$seeded   = get_option( 'wp_mcp_ai_onboarding_seeded', array() );
			$seeded   = is_array( $seeded ) ? $seeded : array();

			$blueprint = ! empty( $context['blueprint'] ) ? $context['blueprint'] : WP_MCP_AI_Onboarding_Blueprints::get_selected();
			$mode      = ! empty( $context['mode'] ) ? $context['mode'] : ( ! empty( $state['mode'] ) ? $state['mode'] : '' );
			if ( '' === $mode ) {
				$host = get_option( 'wp_mcp_ai_onboarding_cloud', array() );
				$mode = is_array( $host ) && ! empty( $host['connected'] ) ? 'cloud' : 'byok';
			}

			$assistants = isset( $seeded['assistants'] ) && is_array( $seeded['assistants'] ) ? $seeded['assistants'] : $seeded;

			$presets = isset( $context['presets'] ) && is_array( $context['presets'] ) ? $context['presets'] : array();
			if ( empty( $presets ) && ! empty( $GLOBALS['wp_mcp_ai_onboarding_wizard'] ) && method_exists( $GLOBALS['wp_mcp_ai_onboarding_wizard'], 'get_presets' ) ) {
				$presets = $GLOBALS['wp_mcp_ai_onboarding_wizard']->get_presets();
			}

			return array(
				'blueprint'    => $blueprint,
				'mode'         => $mode,
				'tier'         => isset( $state['tier'] ) ? $state['tier'] : '',
				'provider'     => ! empty( $context['provider'] ) ? $context['provider'] : ( ! empty( $settings['default_provider'] ) ? $settings['default_provider'] : 'openai' ),
				'settings'     => $settings,
				'assistants'   => $assistants,
				'presets'      => $presets,
				'capabilities' => isset( $context['capabilities'] ) && is_array( $context['capabilities'] ) ? $context['capabilities'] : array(),
			);
		}

		/**
		 * Pillar 1: connection and entitlement.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_connection( $context ) {
			if ( 'cloud' === $context['mode'] ) {
				$connection = WP_MCP_AI_Onboarding_Cloud_Client::get_connection();
				if ( empty( $connection['connected'] ) ) {
					return array(
						'status'  => 'failed',
						'message' => __( 'Connect NV oOS Cloud to continue.', 'mcp-ai-wpoos' ),
						'details' => $connection,
					);
				}

				$entitlements = WP_MCP_AI_Onboarding_Cloud_Client::get_entitlements();
				if ( is_wp_error( $entitlements ) ) {
					return array(
						'status'  => 'warning',
						'message' => __( 'The cloud session is connected, but entitlements could not be refreshed.', 'mcp-ai-wpoos' ),
						'details' => array(
							'connection' => $connection,
							'error'      => $entitlements->get_error_message(),
						),
					);
				}

				return array(
					'status'  => 'verified',
					'message' => __( 'NV oOS Cloud is connected.', 'mcp-ai-wpoos' ),
					'details' => array(
						'connection'   => $connection,
						'entitlements' => $entitlements,
					),
				);
			}

			$probe   = WP_MCP_AI_Onboarding_Provider_Probe::probe( $context['provider'], true );
			$status  = isset( $probe['status'] ) ? $probe['status'] : 'failed';
			$message = isset( $probe['message'] ) ? $probe['message'] : '';

			if ( 'verified' === $status ) {
				$message = sprintf(
					/* translators: %s: provider slug */
					__( '%s is connected and answered a capability check.', 'mcp-ai-wpoos' ),
					$context['provider']
				);
			}

			return array(
				'status'  => $status,
				'message' => $message,
				'details' => $probe,
			);
		}

		/**
		 * Pillar 2: model capability and role mapping.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_models( $context ) {
			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $context['blueprint'] );
			if ( ! $blueprint ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'Choose a setup before checking models.', 'mcp-ai-wpoos' ),
					'details' => array(),
				);
			}

			$capabilities = $context['capabilities'];
			if ( empty( $capabilities ) ) {
				if ( 'cloud' === $context['mode'] ) {
					$response = WP_MCP_AI_Onboarding_Cloud_Client::get_capabilities();
					if ( is_wp_error( $response ) ) {
						return array(
							'status'  => 'warning',
							'message' => __( 'Cloud capabilities could not be read. The connection still works, but model roles are unconfirmed.', 'mcp-ai-wpoos' ),
							'details' => array( 'error' => $response->get_error_message() ),
						);
					}
					$capabilities = self::normalize_capabilities( $response );
				} else {
					$probe        = WP_MCP_AI_Onboarding_Provider_Probe::probe( $context['provider'] );
					$capabilities = isset( $probe['capabilities'] ) ? (array) $probe['capabilities'] : array();
				}
			}

			$required = (array) $blueprint['required_capabilities'];
			$optional = (array) $blueprint['optional_capabilities'];
			$missing  = array();
			$unknown  = array();

			foreach ( $required as $capability ) {
				if ( ! isset( $capabilities[ $capability ] ) || null === $capabilities[ $capability ] ) {
					$unknown[] = $capability;
				} elseif ( empty( $capabilities[ $capability ] ) ) {
					$missing[] = $capability;
				}
			}

			$labels = WP_MCP_AI_Onboarding_Blueprints::get_capability_labels();

			if ( ! empty( $missing ) ) {
				$names = array();
				foreach ( $missing as $capability ) {
					$names[] = isset( $labels[ $capability ] ) ? $labels[ $capability ] : $capability;
				}
				return array(
					'status'  => 'failed',
					'message' => sprintf(
						/* translators: %s: comma-separated capability labels */
						__( 'This setup needs capabilities your provider did not confirm: %s.', 'mcp-ai-wpoos' ),
						implode( ', ', $names )
					),
					'details' => array(
						'capabilities' => $capabilities,
						'required'     => $required,
						'optional'     => $optional,
						'missing'      => $missing,
					),
				);
			}

			if ( ! empty( $unknown ) ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'Some capabilities could not be confirmed automatically. You can continue and verify them in a real chat.', 'mcp-ai-wpoos' ),
					'details' => array(
						'capabilities' => $capabilities,
						'unknown'      => $unknown,
					),
				);
			}

			return array(
				'status'  => 'verified',
				'message' => __( 'The selected models support the required capabilities.', 'mcp-ai-wpoos' ),
				'details' => array(
					'capabilities' => $capabilities,
					'required'     => $required,
					'optional'     => $optional,
				),
			);
		}

		/**
		 * Pillar 3: assistants and prompts.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_assistants( $context ) {
			$assistants = (array) $context['assistants'];
			$blueprint  = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $context['blueprint'] );

			if ( empty( $assistants ) ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'Apply a setup to create the starter assistants.', 'mcp-ai-wpoos' ),
					'details' => array(),
				);
			}

			$registry      = class_exists( 'WP_MCP_AI_Tool_Registry' ) ? WP_MCP_AI_Tool_Registry::get_instance() : null;
			$missing       = array();
			$missing_tools = array();
			$created       = array();

			foreach ( $assistants as $preset_key => $assistant_id ) {
				$assistant_id = absint( $assistant_id );
				$post         = $assistant_id ? get_post( $assistant_id ) : null;

				if ( ! $post || 'mcp_ai_assistant' !== $post->post_type ) {
					$missing[] = $preset_key;
					continue;
				}

				$created[] = array(
					'preset' => $preset_key,
					'id'     => $assistant_id,
					'title'  => get_the_title( $assistant_id ),
				);

				if ( $registry ) {
					$tools = get_post_meta( $assistant_id, '_wp_mcp_ai_tools', true );
					$tools = is_array( $tools ) ? $tools : array();
					foreach ( $tools as $tool ) {
						if ( ! $registry->is_tool_registered( $tool ) ) {
							$missing_tools[] = $tool;
						}
					}
				}
			}

			if ( ! empty( $missing ) ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'One or more starter assistants could not be found.', 'mcp-ai-wpoos' ),
					'details' => array(
						'missing' => $missing,
						'created' => $created,
					),
				);
			}

			if ( ! empty( $missing_tools ) ) {
				return array(
					'status'  => 'warning',
					'message' => sprintf(
						/* translators: %s: comma-separated tool slugs */
						__( 'Some preset tools are not available in this edition: %s.', 'mcp-ai-wpoos' ),
						implode( ', ', array_unique( $missing_tools ) )
					),
					'details' => array(
						'created'       => $created,
						'missing_tools' => array_values( array_unique( $missing_tools ) ),
					),
				);
			}

			$required        = $blueprint ? (array) $blueprint['presets'] : array();
			$missing_presets = array_diff( $required, array_keys( $assistants ) );

			if ( ! empty( $missing_presets ) ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'The setup is missing one of its required assistants.', 'mcp-ai-wpoos' ),
					'details' => array(
						'created'         => $created,
						'missing_presets' => array_values( $missing_presets ),
					),
				);
			}

			return array(
				'status'  => 'verified',
				'message' => __( 'The starter assistants exist and their tools resolve.', 'mcp-ai-wpoos' ),
				'details' => array( 'created' => $created ),
			);
		}

		/**
		 * Pillar 4: memory and knowledge.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_memory( $context ) {
			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $context['blueprint'] );
			$required  = $blueprint && 'embeddings_required' === $blueprint['memory'];
			$settings  = (array) $context['settings'];

			$embedding_model  = ! empty( $settings['openai_embedding_model'] ) ? $settings['openai_embedding_model'] : '';
			$has_provider_key = ! empty( $settings['openai_api_key'] )
				|| ! empty( $settings['gemini_api_key'] )
				|| ! empty( $settings['anthropic_api_key'] )
				|| ! empty( $settings['huggingface_api_key'] )
				|| ! empty( $settings['nvidia_api_key'] );
			$has_embeddings   = '' !== $embedding_model && $has_provider_key;

			if ( 'local' === $context['mode'] ) {
				$has_embeddings = ! empty( $settings['ollama_endpoint_url'] ) || ! empty( $settings['lm_studio_endpoint_url'] );
			}

			if ( 'cloud' === $context['mode'] ) {
				$has_embeddings = true;
			}

			$okf_exists = WP_MCP_AI_Onboarding_OKF_Seeder::exists();
			$validation = $okf_exists ? WP_MCP_AI_Onboarding_OKF_Seeder::validate() : new WP_Error( 'okf_missing', __( 'The onboarding knowledge pack has not been built yet.', 'mcp-ai-wpoos' ) );

			$profile_concept  = $okf_exists ? WP_MCP_AI_Onboarding_OKF_Seeder::read_concept( 'site/profile' ) : null;
			$overview_concept = $okf_exists ? WP_MCP_AI_Onboarding_OKF_Seeder::read_concept( 'blueprint/overview' ) : null;

			$okf_readable = ! is_wp_error( $profile_concept ) && ! is_wp_error( $overview_concept );
			$okf_ok       = $okf_exists && ! is_wp_error( $validation ) && ! empty( $validation['conformant'] ) && $okf_readable;

			$wired = 0;
			foreach ( (array) $context['assistants'] as $assistant_id ) {
				$tools = get_post_meta( absint( $assistant_id ), '_wp_mcp_ai_tools', true );
				$tools = is_array( $tools ) ? $tools : array();
				if ( in_array( 'okf_browse', $tools, true ) && in_array( 'okf_search', $tools, true ) ) {
					++$wired;
				}
			}

			$details = array(
				'embeddings' => array(
					'configured' => $has_embeddings,
					'model'      => $embedding_model,
				),
				'okf'        => array(
					'exists'      => $okf_exists,
					'readable'    => $okf_readable,
					'conformance' => is_wp_error( $validation ) ? 'error' : ( ! empty( $validation['conformant'] ) ? 'pass' : 'issues' ),
					'wired'       => $wired,
				),
			);

			if ( ! $okf_ok ) {
				return array(
					'status'  => 'failed',
					'message' => is_wp_error( $validation ) ? $validation->get_error_message() : __( 'The onboarding knowledge pack is missing or not readable.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			if ( $required && ! $has_embeddings ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'This setup needs an embedding model. Configure one or switch to a cloud connection.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			if ( $wired < count( (array) $context['assistants'] ) ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'The knowledge pack is ready, but some assistants are missing OKF tools.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			if ( ! $has_embeddings ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'The knowledge pack is ready. Embeddings are not configured, so semantic search will fall back to keyword search.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			return array(
				'status'  => 'verified',
				'message' => __( 'The knowledge pack is valid and the assistants can use it.', 'mcp-ai-wpoos' ),
				'details' => $details,
			);
		}

		/**
		 * Pillar 5: tools and integrations.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_tools( $context ) {
			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $context['blueprint'] );
			if ( ! $blueprint ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'Choose a setup before checking tools.', 'mcp-ai-wpoos' ),
					'details' => array(),
				);
			}

			$required_tools = WP_MCP_AI_Onboarding_Blueprints::get_required_tools( $context['blueprint'], (array) $context['presets'] );
			$registry       = class_exists( 'WP_MCP_AI_Tool_Registry' ) ? WP_MCP_AI_Tool_Registry::get_instance() : null;
			$missing        = array();

			if ( $registry ) {
				foreach ( $required_tools as $tool ) {
					if ( ! $registry->is_tool_registered( $tool ) ) {
						$missing[] = $tool;
					}
				}
			}

			$integration_warnings = array();

			if ( in_array( 'woocommerce', (array) $blueprint['integrations'], true ) && ! class_exists( 'WooCommerce' ) ) {
				$integration_warnings[] = __( 'WooCommerce is not active.', 'mcp-ai-wpoos' );
			}

			if ( ! empty( $missing ) ) {
				return array(
					'status'  => 'warning',
					'message' => sprintf(
						/* translators: %s: comma-separated tool slugs */
						__( 'Some tools are not available in this edition: %s.', 'mcp-ai-wpoos' ),
						implode( ', ', array_slice( array_unique( $missing ), 0, 10 ) )
					),
					'details' => array(
						'missing_tools' => array_values( array_unique( $missing ) ),
						'integrations'  => $integration_warnings,
					),
				);
			}

			return array(
				'status'  => $integration_warnings ? 'warning' : 'verified',
				'message' => $integration_warnings ? implode( ' ', $integration_warnings ) : __( 'The required tools and integrations are available.', 'mcp-ai-wpoos' ),
				'details' => array(
					'required_tools' => $required_tools,
					'integrations'   => $integration_warnings,
				),
			);
		}

		/**
		 * Pillar 6: security and guardrails.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_security( $context ) {
			$score   = 0;
			$grade   = 'F';
			$wins    = array();
			$errors  = array();
			$warning = array();

			if ( class_exists( 'WP_MCP_AI_Security_Posture' ) ) {
				$posture = new WP_MCP_AI_Security_Posture();
				$report  = $posture->get_report( true );
				$score   = isset( $report['score'] ) ? (int) $report['score'] : 0;
				$grade   = isset( $report['grade'] ) ? $report['grade'] : 'F';
				$wins    = isset( $report['quick_wins'] ) ? (array) $report['quick_wins'] : array();
			} else {
				$errors[] = __( 'The security posture scanner is not available.', 'mcp-ai-wpoos' );
			}

			if ( isset( $context['settings']['require_confirm_destructive_ops'] ) && ! $context['settings']['require_confirm_destructive_ops'] ) {
				$warning[] = __( 'Destructive operations are not gated. Turn the confirmation back on.', 'mcp-ai-wpoos' );
			}

			if ( class_exists( 'WP_MCP_AI_Api_Key_Store' ) ) {
				$plaintext = WP_MCP_AI_Api_Key_Store::find_remaining_plaintext();
				if ( ! empty( $plaintext ) ) {
					$warning[] = __( 'Some API keys are still stored in plaintext and should be migrated.', 'mcp-ai-wpoos' );
				}
			}

			$details = array(
				'score'      => $score,
				'grade'      => $grade,
				'quick_wins' => array_slice( $wins, 0, 3 ),
				'warnings'   => $warning,
				'errors'     => $errors,
			);

			if ( ! empty( $errors ) || $score < 40 ) {
				return array(
					'status'  => 'failed',
					'message' => $errors ? implode( ' ', $errors ) : __( 'The site security score is too low for this setup. Review the quick wins.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			if ( $score < 70 || ! empty( $warning ) ) {
				return array(
					'status'  => 'warning',
					'message' => $warning ? implode( ' ', $warning ) : __( 'Security is acceptable, but a few quick wins remain.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			return array(
				'status'  => 'verified',
				'message' => __( 'Security guardrails are in place.', 'mcp-ai-wpoos' ),
				'details' => $details,
			);
		}

		/**
		 * Pillar 7: cost and operations.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_cost( $context ) {
			$consent = WP_MCP_AI_Onboarding_Pricing::get_consent();
			$cap     = WP_MCP_AI_Onboarding_Pricing::get_cap();

			if ( empty( $consent['consent_id'] ) ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'Accept the cost estimate before launching billable actions.', 'mcp-ai-wpoos' ),
					'details' => array( 'consent' => false ),
				);
			}

			if ( $cap <= 0 ) {
				return array(
					'status'  => 'failed',
					'message' => __( 'Set a monthly spend cap before continuing.', 'mcp-ai-wpoos' ),
					'details' => array(
						'consent' => $consent,
						'cap'     => $cap,
					),
				);
			}

			$missing_budget = array();
			$hourly_budget  = WP_MCP_AI_Onboarding_Pricing::cap_to_hourly_budget( $cap );
			foreach ( (array) $context['assistants'] as $assistant_id ) {
				$budget = (float) get_post_meta( absint( $assistant_id ), 'wp_mcp_ai_hourly_budget', true );
				if ( $budget <= 0 ) {
					$missing_budget[] = absint( $assistant_id );
				}
			}

			$details = array(
				'consent'        => $consent,
				'cap'            => $cap,
				'hourly_budget'  => $hourly_budget,
				'missing_budget' => $missing_budget,
				'spend'          => WP_MCP_AI_Onboarding_Pricing::get_month_spend(),
			);

			if ( ! empty( $missing_budget ) ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'The monthly cap is set, but some assistants are missing a budget guardrail.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			if ( ! wp_next_scheduled( WP_MCP_AI_Onboarding_Pricing::ALERT_HOOK ) ) {
				return array(
					'status'  => 'warning',
					'message' => __( 'The cost cap is set, but usage alerts are not scheduled.', 'mcp-ai-wpoos' ),
					'details' => $details,
				);
			}

			return array(
				'status'  => 'verified',
				'message' => __( 'The cost cap and usage alerts are in place.', 'mcp-ai-wpoos' ),
				'details' => $details,
			);
		}

		/**
		 * Pillar 8: first value.
		 *
		 * @param array $context Context.
		 * @return array
		 */
		private static function verify_first_value( $context ) {
			$first = get_option( 'wp_mcp_ai_onboarding_first_win', array() );
			$first = is_array( $first ) ? $first : array();

			if ( ! empty( $first['status'] ) && 'done' === $first['status'] ) {
				return array(
					'status'  => 'verified',
					'message' => __( 'The first value action was completed.', 'mcp-ai-wpoos' ),
					'details' => $first,
				);
			}

			$blueprint = WP_MCP_AI_Onboarding_Blueprints::get_blueprint( $context['blueprint'] );

			return array(
				'status'  => 'pending',
				'message' => __( 'Launch the first win from the final step.', 'mcp-ai-wpoos' ),
				'details' => array(
					'first_win' => $blueprint ? $blueprint['first_win'] : array(),
				),
			);
		}

		/**
		 * Normalize a cloud capabilities response.
		 *
		 * @param array $raw Raw response.
		 * @return array
		 */
		private static function normalize_capabilities( $raw ) {
			$raw = is_array( $raw ) ? $raw : array();
			if ( isset( $raw['capabilities'] ) && is_array( $raw['capabilities'] ) ) {
				$raw = $raw['capabilities'];
			}

			$keys = array( 'chat', 'tool_calling', 'embeddings', 'vision', 'image_generation', 'speech' );
			$caps = array();

			foreach ( $keys as $key ) {
				$caps[ $key ] = array_key_exists( $key, $raw ) ? (bool) $raw[ $key ] : null;
			}

			if ( null === $caps['chat'] && isset( $raw['models'] ) ) {
				$caps['chat'] = true;
			}

			return $caps;
		}
	}
}
