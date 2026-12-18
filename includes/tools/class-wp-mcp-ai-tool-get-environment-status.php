<?php
/**
 * Tool returning a diagnostic snapshot of the NV oOS environment.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summarises WordPress, PHP, plugin, and assistant state for troubleshooting.
 */
class WP_MCP_AI_Tool_Get_Environment_Status implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Shortcuts_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {
	use WP_MCP_AI_Tool_Chat_Response;

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'get_environment_status';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Get MCP Environment Status', 'mcp-ai-wpoos' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Returns WordPress, PHP, and NV oOS configuration details to accelerate troubleshooting on live sites.', 'mcp-ai-wpoos' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Diagnosing setup issues with a WordPress, PHP, and NV oOS configuration snapshot.', 'mcp-ai-wpoos' ),
			'when_not_to_use' => __( 'Site Health test results, log tails, or pending updates; use get_site_health, get_system_logs, or get_update_status.', 'mcp-ai-wpoos' ),
			'related_tools'   => array( 'get_site_health', 'get_system_logs', 'get_update_status' ),
			'notes'           => __( 'No parameters; requires manage_options and includes supported-plugin statuses, the effective model for the default provider, and assistant warnings.', 'mcp-ai-wpoos' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => new stdClass(),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_shortcut_tasks() {
		return array(
			array(
				'title'       => __( 'Check NV oOS environment health', 'mcp-ai-wpoos' ),
				'description' => __( 'Summarise WordPress versions, assistant defaults, and connector warnings for the current site.', 'mcp-ai-wpoos' ),
				'arguments'   => new stdClass(),
			),
		);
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
	 * @param array $context   Execution context including user_id.
	 * @return array|WP_Error Tool results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = isset( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		if ( ! $user_id || ! user_can( $user_id, 'manage_options' ) ) {
			return new WP_Error( 'wp_mcp_ai_forbidden', __( 'You do not have permission to inspect the NV oOS environment.', 'mcp-ai-wpoos' ) );
		}

		if ( is_multisite() && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return new WP_Error( 'wp_mcp_ai_wrong_site', __( 'You do not have access to this site.', 'mcp-ai-wpoos' ) );
		}

		$settings = WP_MCP_AI_Admin_Settings::get_settings();

		$environment = array(
			'wordpress_version' => get_bloginfo( 'version' ),
			'php_version'       => PHP_VERSION,
			'environment_type'  => function_exists( 'wp_get_environment_type' ) ? wp_get_environment_type() : 'production',
			'site_url'          => site_url(),
			'home_url'          => home_url(),
		);

		$plugin = array(
			'version'              => defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : 'dev',
			'default_provider'     => isset( $settings['default_provider'] ) ? $settings['default_provider'] : '',
			'default_model'        => isset( $settings['default_model'] ) ? $settings['default_model'] : '',
			'default_gemini_model' => isset( $settings['default_gemini_model'] ) ? $settings['default_gemini_model'] : '',
			'request_timeout'      => isset( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : 30,
			'logging_enabled'      => ! empty( $settings['enable_logging'] ),
		);

		// The model chats actually use for the default provider, which lives
		// under a provider-specific key (e.g. deepseek_model) rather than the
		// OpenAI-only default_model.
		$plugin['default_provider_model'] = $this->resolve_provider_model( $plugin['default_provider'], $settings );

		$assistants = $this->summarise_assistants( $settings );

		$supported_plugins = $this->get_supported_plugin_statuses();
		$warnings          = $this->build_warnings( $plugin, $settings, $assistants, $supported_plugins );

		// Build the human-readable summary text here where the data is available.
		$summary_text = sprintf(
			/* translators: 1: plugin count, 2: total warnings */
			__( 'Environment status: %1$d plugin(s) checked, %2$d warning(s)', 'mcp-ai-wpoos' ),
			count( $supported_plugins ),
			count( $warnings )
		);

		return array(
			'checked_at'        => gmdate( 'c' ),
			'environment'       => $environment,
			'plugin'            => $plugin,
			'assistants'        => $assistants,
			'supported_plugins' => $supported_plugins,
			'warnings'          => $warnings,
			'message'           => $summary_text,
			'summary'           => $summary_text,
		);
	}

	/**
	 * Build assistant summary metadata.
	 *
	 * @param array $settings Plugin settings.
	 * @return array
	 */
	protected function summarise_assistants( array $settings ) {
		$default_id = isset( $settings['default_assistant'] ) ? absint( $settings['default_assistant'] ) : 0;
		$summary    = array(
			'default_assistant_id' => $default_id,
			'total_assistants'     => 0,
			'default_assistant'    => null,
		);

		if ( class_exists( 'WP_MCP_AI_Assistant_CPT' ) ) {
			$counts = wp_count_posts( WP_MCP_AI_Assistant_CPT::POST_TYPE );
			if ( $counts && isset( $counts->publish ) ) {
				$summary['total_assistants'] = (int) $counts->publish;
			}
		}

		if ( $default_id && class_exists( 'WP_MCP_AI_Assistant_CPT' ) ) {
			$assistant_post = get_post( $default_id );
			if ( $assistant_post && WP_MCP_AI_Assistant_CPT::POST_TYPE === $assistant_post->post_type ) {
				$summary['default_assistant'] = array(
					'id'        => $assistant_post->ID,
					'title'     => get_the_title( $assistant_post ),
					'status'    => get_post_status( $assistant_post ),
					'permalink' => get_permalink( $assistant_post ),
					'provider'  => (string) get_post_meta( $assistant_post->ID, '_wp_mcp_ai_provider', true ),
					'model'     => (string) get_post_meta( $assistant_post->ID, '_wp_mcp_ai_model', true ),
				);

				if ( current_user_can( 'edit_post', $assistant_post->ID ) ) {
					$summary['default_assistant']['edit_link'] = get_edit_post_link( $assistant_post->ID, 'raw' );
				}
			}
		}

		return array(
			'environment' => $summary,
		);
	}

	/**
	 * Resolve the effective default model for a provider.
	 *
	 * Chat clients read a provider-specific model key (deepseek_model,
	 * anthropic_model, …) while the generic default_model key only covers
	 * OpenAI, so reporting default_model alongside a non-OpenAI provider is
	 * misleading. This mirrors the per-provider keys the provider sections
	 * and clients use.
	 *
	 * @param string $provider Provider slug.
	 * @param array  $settings Plugin settings.
	 * @return string Configured model for that provider, or empty string.
	 */
	protected function resolve_provider_model( $provider, array $settings ) {
		$provider_model_keys = array(
			'openai'       => 'default_model',
			'gemini'       => 'default_gemini_model',
			'anthropic'    => 'anthropic_model',
			'deepseek'     => 'deepseek_model',
			'ollama'       => 'ollama_model',
			'lm_studio'    => 'lm_studio_model',
			'unsloth'      => 'unsloth_model',
			'cloudflare'   => 'cloudflare_model',
			'huggingface'  => 'huggingface_model',
			'nvidia'       => 'nvidia_model',
			'openrouter'   => 'openrouter_model',
			'digitalocean' => 'digitalocean_model',
			'kimi'         => 'kimi_model',
			'baseten'      => 'baseten_model',
			'zai'          => 'zai_model',
		);

		$key = isset( $provider_model_keys[ $provider ] ) ? $provider_model_keys[ $provider ] : '';

		if ( '' !== $key && isset( $settings[ $key ] ) ) {
			return $settings[ $key ];
		}

		return '';
	}

	/**
	 * Retrieve supported plugin statuses matching the CLI helper.
	 *
	 * @return array[]
	 */
	protected function get_supported_plugin_statuses() {
		$definitions = array(
			'woocommerce' => array(
				'name'        => __( 'WooCommerce', 'mcp-ai-wpoos' ),
				'slug'        => 'woocommerce',
				'plugin_file' => 'woocommerce/woocommerce.php',
				'description' => __( 'Enables WooCommerce aware NV oOS tools.', 'mcp-ai-wpoos' ),
			),
			'jet-engine'  => array(
				'name'        => __( 'JetEngine', 'mcp-ai-wpoos' ),
				'slug'        => 'jet-engine',
				'plugin_file' => 'jet-engine/jet-engine.php',
				'description' => __( 'Unlocks JetEngine powered NV oOS tools.', 'mcp-ai-wpoos' ),
			),
		);

		/**
		 * Filter the supported plugin list surfaced by the diagnostics tool.
		 *
		 * @param array[] $definitions Associative array of plugin metadata keyed by slug.
		 */
		$definitions = apply_filters( 'wp_mcp_ai_supported_plugins', $definitions );

		if ( ! is_array( $definitions ) ) {
			$definitions = array();
		}

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$statuses = array();

		foreach ( $definitions as $slug => $definition ) {
			$plugin_file = isset( $definition['plugin_file'] ) ? $definition['plugin_file'] : $slug . '/' . $slug . '.php';
			$status      = 'missing';

			if ( defined( 'WP_PLUGIN_DIR' ) && file_exists( WP_PLUGIN_DIR . '/' . $plugin_file ) ) {
							$status = is_plugin_active( $plugin_file ) ? 'active' : 'inactive';
			}

			$statuses[] = array(
				'slug'        => $slug,
				'name'        => isset( $definition['name'] ) ? $definition['name'] : $slug,
				'status'      => $status,
				'plugin_file' => $plugin_file,
				'description' => isset( $definition['description'] ) ? $definition['description'] : '',
			);
		}

		return $statuses;
	}

	/**
	 * Build warning messages highlighting potential misconfigurations.
	 *
	 * @param array   $plugin            Plugin defaults snapshot.
	 * @param array   $settings          Raw plugin settings.
	 * @param array   $assistants        Assistant summary.
	 * @param array[] $supported_plugins Supported plugin statuses.
	 * @return array
	 */
	protected function build_warnings( array $plugin, array $settings, array $assistants, array $supported_plugins ) {
		$warnings = array();

		$default_provider = isset( $plugin['default_provider'] ) ? $plugin['default_provider'] : '';

		// summarise_assistants() wraps its payload under an 'environment' key to
		// mirror the top-level snapshot, so unwrap it before reading the counts.
		$assistant_summary = isset( $assistants['environment'] ) && is_array( $assistants['environment'] ) ? $assistants['environment'] : $assistants;

		$provider_key_map = array(
			'openai'      => 'openai_api_key',
			'anthropic'   => 'anthropic_api_key',
			'gemini'      => 'gemini_api_key',
			'deepseek'    => 'deepseek_api_key',
			'huggingface' => 'huggingface_api_key',
			'nvidia'      => 'nvidia_api_key',
			'cloudflare'  => 'cloudflare_api_token',
		);

		$provider_endpoint_map = array(
			'ollama'    => 'ollama_endpoint_url',
			'lm_studio' => 'lm_studio_endpoint_url',
			'unsloth'   => 'unsloth_endpoint_url',
		);

		$provider_labels = array(
			'openai'      => 'OpenAI',
			'anthropic'   => 'Anthropic',
			'gemini'      => 'Gemini',
			'deepseek'    => 'DeepSeek',
			'huggingface' => 'Hugging Face',
			'nvidia'      => 'NVIDIA',
			'cloudflare'  => 'Cloudflare',
			'ollama'      => 'Ollama',
			'lm_studio'   => 'LM Studio',
			'unsloth'     => 'Unsloth',
		);

		if ( isset( $provider_key_map[ $default_provider ] ) && empty( $settings[ $provider_key_map[ $default_provider ] ] ) ) {
			$label = isset( $provider_labels[ $default_provider ] ) ? $provider_labels[ $default_provider ] : $default_provider;
			/* translators: %s: AI provider name (e.g. OpenAI, Anthropic). */
			$warnings[] = sprintf( __( '%s is the default provider but no API key is configured.', 'mcp-ai-wpoos' ), $label );
		}

		if ( isset( $provider_endpoint_map[ $default_provider ] ) && empty( $settings[ $provider_endpoint_map[ $default_provider ] ] ) ) {
			$label = isset( $provider_labels[ $default_provider ] ) ? $provider_labels[ $default_provider ] : $default_provider;
			/* translators: %s: AI provider name (e.g. Ollama, LM Studio). */
			$warnings[] = sprintf( __( '%s is the default provider but no endpoint URL is configured.', 'mcp-ai-wpoos' ), $label );
		}

		if ( empty( $assistant_summary['total_assistants'] ) ) {
			$warnings[] = __( 'No assistants are published yet. Create or publish an assistant before exposing the chat surfaces.', 'mcp-ai-wpoos' );
		}

		if ( ! empty( $assistant_summary['default_assistant_id'] ) && empty( $assistant_summary['default_assistant'] ) ) {
			$warnings[] = __( 'The configured default assistant could not be loaded. Update the default assistant in Settings → NV oOS.', 'mcp-ai-wpoos' );
		}

		foreach ( $supported_plugins as $plugin_status ) {
			if ( 'missing' === $plugin_status['status'] ) {
				$plugin_name = isset( $plugin_status['name'] ) ? $plugin_status['name'] : $plugin_status['slug'];

				/* translators: %s: Supported plugin name. */
				$warnings[] = sprintf( __( '%s is not installed. Install it to unlock the related NV oOS tools.', 'mcp-ai-wpoos' ), $plugin_name );
			}
		}

		return array_values( array_unique( $warnings ) );
	}


	/**

	 * Get extended tool definition including toolkit metadata.
	 *
	 * @since 1.1.0
	 *
	 * @return array Tool definition with metadata.
	 */
	public function get_definition() {

		return array(

			'name'                  => $this->get_name(),

			'description'           => $this->get_description(),

			'toolkit'               => 'developer_technical',

			'pattern_compatibility' => array( 'skill_router' ),

			'profession_tags'       => array( 'devops_engineer', 'systems_administrator' ),

			'risk_level'            => 'info',

		);
	}


	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'read-only',            // Only reads data, does not modify state.
			'local-only',           // No external API calls.
			'requires-capability',  // Requires user capabilities.
		);
	}
}
