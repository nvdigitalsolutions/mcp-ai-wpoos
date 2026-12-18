<?php
/**
 * NV oOS Provider Connectivity Diagnostic Page
 *
 * Test connectivity and configuration for all AI providers:
 * OpenAI, Anthropic, Google Gemini, Ollama (local AI), LM Studio, and Google Maps Platform.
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

// Prevent parse errors on PHP < 8.1 by exiting before class definition.
if ( version_compare( PHP_VERSION, '8.1.0', '<' ) ) {
	return;
}

if ( ! class_exists( 'WP_MCP_AI_Provider_Diagnostics' ) ) {
	/**
	 * Diagnostic page for AI provider connectivity.
	 */
	class WP_MCP_AI_Provider_Diagnostics {
		/**
		 * Page hook suffix.
		 *
		 * @var string
		 */
		private static $page_hook = '';

		/**
		 * Initialize the diagnostic page.
		 */
		public static function init() {
			add_action( 'admin_menu', array( __CLASS__, 'register_page' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
			add_action( 'wp_ajax_wp_mcp_ai_test_provider', array( __CLASS__, 'handle_test_provider' ) );
		}

		/**
		 * Register diagnostic page under Tools menu.
		 *
		 * Note: Located under Tools menu to ensure easy access for troubleshooting.
		 */
		public static function register_page() {
			/**
			 * Kill-switch for the wp-admin provider-diagnostics surface
			 * (Proposal 084 Phase 3). The Complete Console's Diagnostics page
			 * ships the consolidated overview; flip this filter off per cohort
			 * once the SPA surface reaches parity.
			 */
			if ( ! apply_filters( 'wp_mcp_ai_admin_page_enabled_diagnostics_providers', true ) ) {
				return;
			}

			self::$page_hook = add_submenu_page(
				'tools.php',
				__( 'Provider Connectivity Diagnostic', 'mcp-ai-wpoos' ),
				__( 'NV oOS Provider Test', 'mcp-ai-wpoos' ),
				'manage_options',
				'wp-mcp-ai-provider-diagnostic',
				array( __CLASS__, 'render_page' )
			);
		}

		/**
		 * Enqueue assets for the diagnostic page.
		 *
		 * @param string $hook Current admin page hook.
		 */
		public static function enqueue_assets( $hook ) {
			if ( self::$page_hook !== $hook ) {
				return;
			}

			wp_enqueue_style(
				'wp-mcp-ai-provider-diagnostic',
				WP_MCP_AI_URL . 'assets/css/admin-settings.css',
				array(),
				WP_MCP_AI_VERSION
			);
		}

		/**
		 * Render the diagnostic page.
		 */
		public static function render_page() {
			$settings     = WP_MCP_AI_Admin_Settings::get_settings();
			$has_resolver = class_exists( 'WP_MCP_AI_Credential_Resolver' );
			?>
			<div class="wrap">
				<h1><?php esc_html_e( 'AI Provider Connectivity Diagnostics', 'mcp-ai-wpoos' ); ?></h1>
				<p class="description">
					<?php esc_html_e( 'Test connectivity and configuration for all AI providers including OpenAI, Anthropic, Google Gemini, Ollama, LM Studio, and Google Maps Platform.', 'mcp-ai-wpoos' ); ?>
				</p>

				<!-- OpenAI -->
				<div class="card">
					<h2><?php esc_html_e( '1. OpenAI', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<?php $openai_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'openai' ) : ! empty( $settings['openai_api_key'] ); ?>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $openai_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$openai_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'openai' ) : ( $settings['openai_api_key'] ?? '' );
										if ( $openai_key ) {
											echo '<code>' . esc_html( substr( $openai_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'openai' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Default Model', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( isset( $settings['default_model'] ) ? $settings['default_model'] : 'gpt-4o-mini' ); ?></code></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Request Timeout', 'mcp-ai-wpoos' ); ?></th>
								<td><?php echo esc_html( isset( $settings['request_timeout'] ) ? $settings['request_timeout'] : 30 ); ?> <?php esc_html_e( 'seconds', 'mcp-ai-wpoos' ); ?></td>
							</tr>
						</tbody>
					</table>

					<div id="openai-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="openai"
						<?php echo esc_attr( ! $openai_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test OpenAI Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $openai_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your OpenAI API key in settings to enable testing.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>

				<!-- Anthropic (Claude) -->
				<div class="card">
					<h2><?php esc_html_e( '2. Anthropic (Claude)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<?php $anthropic_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'anthropic' ) : ! empty( $settings['anthropic_api_key'] ); ?>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $anthropic_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$anthropic_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'anthropic' ) : ( $settings['anthropic_api_key'] ?? '' );
										if ( $anthropic_key ) {
											echo '<code>' . esc_html( substr( $anthropic_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'anthropic' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Default Model', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( isset( $settings['anthropic_model'] ) ? $settings['anthropic_model'] : 'claude-sonnet-5-5' ); ?></code></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Provider Status', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_anthropic'] ) ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Disabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="anthropic-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="anthropic"
						<?php echo esc_attr( ! $anthropic_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Anthropic Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $anthropic_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Anthropic API key in settings to enable testing.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Anthropic provides Claude models, known for their strong reasoning capabilities and large context windows. Claude 3.5 Sonnet offers excellent performance for complex tasks.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Google Gemini -->
				<div class="card">
					<h2><?php esc_html_e( '3. Google Gemini', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<?php $gemini_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'gemini' ) : ! empty( $settings['gemini_api_key'] ); ?>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $gemini_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$gemini_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'gemini' ) : ( $settings['gemini_api_key'] ?? '' );
										if ( $gemini_key ) {
											echo '<code>' . esc_html( substr( $gemini_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'gemini' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Default Model', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( isset( $settings['default_gemini_model'] ) ? $settings['default_gemini_model'] : 'gemini-3.8-flash' ); ?></code></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'High Token Fallback Model', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( isset( $settings['high_token_fallback_model'] ) ? $settings['high_token_fallback_model'] : 'gemini-3.5-flash-lite' ); ?></code></td>
							</tr>
						</tbody>
					</table>

					<div id="gemini-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="gemini"
						<?php echo esc_attr( ! $gemini_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Gemini Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $gemini_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Google Gemini API key in settings to enable testing.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>

				<!-- Hugging Face -->
				<div class="card">
					<h2><?php esc_html_e( '4. Hugging Face', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<?php $huggingface_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'huggingface' ) : ! empty( $settings['huggingface_api_key'] ); ?>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $huggingface_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$huggingface_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'huggingface' ) : ( $settings['huggingface_api_key'] ?? '' );
										if ( $huggingface_key ) {
											echo '<code>' . esc_html( substr( $huggingface_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'huggingface' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['huggingface_endpoint_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['huggingface_endpoint_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['huggingface_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['huggingface_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="huggingface-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="huggingface"
						<?php echo esc_attr( ! $huggingface_has_key || empty( $settings['huggingface_endpoint_url'] ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Hugging Face Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $huggingface_has_key || empty( $settings['huggingface_endpoint_url'] ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Hugging Face API key and endpoint URL in settings to enable testing.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php endif; ?>
				</div>

				<!-- Ollama (Local AI) -->
				<div class="card">
					<h2><?php esc_html_e( '5. Ollama (Local AI)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['ollama_endpoint_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['ollama_endpoint_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['ollama_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['ollama_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="ollama-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="ollama"
						<?php echo esc_attr( empty( $settings['ollama_endpoint_url'] ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Ollama Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['ollama_endpoint_url'] ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Ollama endpoint URL in settings. Typically http://localhost:11434', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Note: Ollama must be running on your local machine or accessible network.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- LM Studio (Local AI) -->
				<div class="card">
					<h2><?php esc_html_e( '6. LM Studio (Local AI)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['lm_studio_endpoint_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['lm_studio_endpoint_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['lm_studio_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['lm_studio_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="lm_studio-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="lm_studio"
						<?php echo esc_attr( empty( $settings['lm_studio_endpoint_url'] ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test LM Studio Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['lm_studio_endpoint_url'] ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your LM Studio endpoint URL in settings. Typically http://127.0.0.1:1234', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Note: LM Studio must be running with the local server enabled.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Unsloth (Local AI) -->
				<div class="card">
					<h2><?php esc_html_e( '6b. Unsloth (Local AI)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['unsloth_endpoint_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['unsloth_endpoint_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['unsloth_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['unsloth_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Default', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'API Key', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php
									$unsloth_has_key = false;
									if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
										$unsloth_has_key = (bool) WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' );
									} elseif ( ! empty( $settings['unsloth_api_key'] ) ) {
										$unsloth_has_key = true;
									}
									?>
									<?php if ( $unsloth_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'API key configured', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'API key missing', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="unsloth-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="unsloth"
						<?php echo esc_attr( empty( $settings['unsloth_endpoint_url'] ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Unsloth Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['unsloth_endpoint_url'] ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Unsloth endpoint URL in settings. Typically http://127.0.0.1:8888', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Unsloth Studio requires an API key (sk-unsloth-…) on every request. Use --disable-tools whenever Unsloth is reachable beyond localhost.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Cloudflare Workers AI -->
				<div class="card">
					<h2><?php esc_html_e( '7. Cloudflare Workers AI', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_cloudflare'] ) ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $cloudflare_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'cloudflare' ) : ! empty( $settings['cloudflare_api_token'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Token Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $cloudflare_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$cloudflare_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'cloudflare' ) : ( $settings['cloudflare_api_token'] ?? '' );
										if ( $cloudflare_key ) {
											echo '<code>' . esc_html( substr( $cloudflare_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'cloudflare' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Account ID', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['cloudflare_account_id'] ) ) : ?>
										<code><?php echo esc_html( $settings['cloudflare_account_id'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['cloudflare_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['cloudflare_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="cloudflare-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="cloudflare"
						<?php echo esc_attr( empty( $settings['enable_cloudflare'] ) || ! $cloudflare_has_key || empty( $settings['cloudflare_account_id'] ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Cloudflare Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_cloudflare'] ) || ! $cloudflare_has_key || empty( $settings['cloudflare_account_id'] ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Cloudflare Workers AI settings in the Providers tab. You need to enable the provider, set your API token, and account ID.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Cloudflare Workers AI provides access to models like Llama, Mistral, and more running on Cloudflare\'s edge network.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- NVIDIA NIM -->
				<div class="card">
					<h2><?php esc_html_e( '8. NVIDIA NIM', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_nvidia'] ) ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $nvidia_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'nvidia' ) : ! empty( $settings['nvidia_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $nvidia_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$nvidia_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'nvidia' ) : ( $settings['nvidia_api_key'] ?? '' );
										if ( $nvidia_key ) {
											echo '<code>' . esc_html( substr( $nvidia_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'nvidia' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['nvidia_endpoint_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['nvidia_endpoint_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://integrate.api.nvidia.com/v1</code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['nvidia_model'] ) ) : ?>
										<code><?php echo esc_html( $settings['nvidia_model'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="nvidia-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="nvidia"
						<?php echo esc_attr( empty( $settings['enable_nvidia'] ) || ! $nvidia_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test NVIDIA Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_nvidia'] ) || ! $nvidia_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your NVIDIA NIM settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'NVIDIA NIM provides access to optimized AI models via NVIDIA\'s cloud inference platform, including Llama, Mistral, Gemma, and more.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- DeepSeek -->
				<div class="card">
					<h2><?php esc_html_e( '9. DeepSeek', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_deepseek'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $deepseek_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'deepseek' ) : ! empty( $settings['deepseek_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $deepseek_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$deepseek_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'deepseek' ) : ( $settings['deepseek_api_key'] ?? '' );
										if ( $deepseek_key ) {
											echo '<code>' . esc_html( substr( $deepseek_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'deepseek' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['deepseek_model'] ) && '' !== $settings['deepseek_model'] ? $settings['deepseek_model'] : 'deepseek-flash' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Base URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['deepseek_base_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['deepseek_base_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://api.deepseek.com</code>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="deepseek-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="deepseek"
						<?php echo esc_attr( empty( $settings['enable_deepseek'] ) || ! $deepseek_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test DeepSeek Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_deepseek'] ) || ! $deepseek_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your DeepSeek settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=deepseek' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'DeepSeek provides fast, cost-effective AI models with OpenAI-compatible API. deepseek-flash (V4.1 Flash: 1M ctx, native vision) supports tool calling and thinking modes; deepseek-v4-pro stays available — DeepSeek continues V4 Pro service past September 14, 2026 with unchanged billing until further notice.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- OpenRouter -->
				<div class="card">
					<h2><?php esc_html_e( '10. OpenRouter', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_openrouter'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $openrouter_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'openrouter' ) : ! empty( $settings['openrouter_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $openrouter_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$openrouter_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'openrouter' ) : ( $settings['openrouter_api_key'] ?? '' );
										if ( $openrouter_key ) {
											echo '<code>' . esc_html( substr( $openrouter_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'openrouter' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['openrouter_model'] ) && '' !== $settings['openrouter_model'] ? $settings['openrouter_model'] : 'openrouter/auto' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Base URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['openrouter_base_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['openrouter_base_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://openrouter.ai/api/v1</code>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="openrouter-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="openrouter"
						<?php echo esc_attr( empty( $settings['enable_openrouter'] ) || ! $openrouter_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test OpenRouter Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_openrouter'] ) || ! $openrouter_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your OpenRouter settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=openrouter' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'OpenRouter is a unified gateway in front of OpenAI, Anthropic, Google, Meta, Mistral and many other providers — all reachable through a single OpenAI-compatible API key.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- TypeSafe (Jev) -->
				<div class="wp-mcp-ai-provider-card" id="typesafe-card">
					<h3><?php esc_html_e( 'TypeSafe (Jev) — Decision Model', 'mcp-ai-wpoos' ); ?></h3>
					<table class="widefat striped" style="margin-bottom: 10px;">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_typesafe'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $typesafe_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'typesafe' ) : ! empty( $settings['typesafe_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $typesafe_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'typesafe' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['typesafe_model'] ) && '' !== $settings['typesafe_model'] ? $settings['typesafe_model'] : 'jev-latest' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Decision Cache', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_typesafe_cache'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Enabled (short TTL, advisory only)', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span><?php esc_html_e( 'Disabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="typesafe-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="typesafe"
						<?php echo esc_attr( empty( $settings['enable_typesafe'] ) || ! $typesafe_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test TypeSafe Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_typesafe'] ) || ! $typesafe_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your TypeSafe settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=typesafe' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'TypeSafe Jev is a decision model, not a chat model. It returns typed, probabilistic decisions (choice / score / yes-no) about supplied state for the typesafe_decide tool — billing is input-only.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- DigitalOcean Serverless Inference -->
				<div class="card">
					<h2><?php esc_html_e( '11. DigitalOcean Serverless Inference', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_digitalocean'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $digitalocean_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'digitalocean' ) : ! empty( $settings['digitalocean_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'Model Access Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $digitalocean_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$digitalocean_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'digitalocean' ) : ( $settings['digitalocean_api_key'] ?? '' );
										if ( $digitalocean_key ) {
											echo '<code>' . esc_html( substr( $digitalocean_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'digitalocean' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['digitalocean_model'] ) && '' !== $settings['digitalocean_model'] ? $settings['digitalocean_model'] : 'llama3.3-70b-instruct' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Base URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['digitalocean_base_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['digitalocean_base_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://inference.do-ai.run/v1</code>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="digitalocean-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="digitalocean"
						<?php echo esc_attr( empty( $settings['enable_digitalocean'] ) || ! $digitalocean_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test DigitalOcean Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_digitalocean'] ) || ! $digitalocean_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your DigitalOcean settings in the Providers tab. You need to enable the provider and create a model access key in Gradient Platform → Serverless Inference.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=digitalocean' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'DigitalOcean Serverless Inference exposes Llama, DeepSeek-R1 distill, gpt-oss and other open-weights models through an OpenAI-compatible REST API. Embeddings are supported natively.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Kimi (Moonshot AI) -->
				<div class="card">
					<h2><?php esc_html_e( '12. Kimi (Moonshot AI)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_kimi'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $kimi_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'kimi' ) : ! empty( $settings['kimi_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $kimi_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$kimi_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'kimi' ) : ( $settings['kimi_api_key'] ?? '' );
										if ( $kimi_key ) {
											echo '<code>' . esc_html( substr( $kimi_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'kimi' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['kimi_model'] ) && '' !== $settings['kimi_model'] ? $settings['kimi_model'] : 'kimi-k3' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'API Base URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['kimi_base_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['kimi_base_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://api.moonshot.ai/v1</code>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="kimi-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="kimi"
						<?php echo esc_attr( empty( $settings['enable_kimi'] ) || ! $kimi_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Kimi Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_kimi'] ) || ! $kimi_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Kimi settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=kimi' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Kimi (Moonshot AI) provides OpenAI-compatible models. kimi-k3 (July 2026) is the 2.8T flagship with 1M context and vision. kimi-k2.6 / kimi-k2.7-code are the current 256K agentic and coding models. The kimi-k2/k2.5 and moonshot-v1 lines were discontinued in 2026.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
					</div>

					<!-- Baseten -->
					<div class="card">
						<h2><?php esc_html_e( '13. Baseten', 'mcp-ai-wpoos' ); ?></h2>
						<table class="widefat striped">
							<tbody>
								<tr>
									<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( ! empty( $settings['enable_baseten'] ) ) : ?>
											<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php else : ?>
											<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
								<?php $baseten_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'baseten' ) : ! empty( $settings['baseten_api_key'] ); ?>
								<tr>
									<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( $baseten_has_key ) : ?>
											<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
											<?php
											$baseten_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'baseten' ) : ( $settings['baseten_api_key'] ?? '' );
											if ( $baseten_key ) {
												echo '<code>' . esc_html( substr( $baseten_key, 0, 12 ) . '...' ) . '</code>';
											}
											?>
										<?php else : ?>
											<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( $has_resolver ) : ?>
											<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'baseten' ) ) ); ?></code>
										<?php else : ?>
											<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<code><?php echo esc_html( isset( $settings['baseten_model'] ) && '' !== $settings['baseten_model'] ? $settings['baseten_model'] : 'deepseek-ai/DeepSeek-V3' ); ?></code>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'API Base URL', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( ! empty( $settings['baseten_base_url'] ) ) : ?>
											<code><?php echo esc_html( $settings['baseten_base_url'] ); ?></code>
										<?php else : ?>
											<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
											<code>https://inference.baseten.co/v1</code>
										<?php endif; ?>
									</td>
								</tr>
							</tbody>
						</table>

						<div id="baseten-test-result" style="margin: 15px 0;"></div>

						<button
							type="button"
							class="button button-primary test-provider"
							data-provider="baseten"
							<?php echo esc_attr( empty( $settings['enable_baseten'] ) || ! $baseten_has_key ? 'disabled' : '' ); ?>>
							<?php esc_html_e( 'Test Baseten Connection', 'mcp-ai-wpoos' ); ?>
						</button>

						<?php if ( empty( $settings['enable_baseten'] ) || ! $baseten_has_key ) : ?>
							<p class="description" style="margin-top: 10px;">
								<?php esc_html_e( 'Configure your Baseten settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=baseten' ) ); ?>">
									<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
								</a>
							</p>
						<?php else : ?>
							<p class="description" style="margin-top: 10px;">
								<?php esc_html_e( 'Baseten Model APIs offer managed access to open-source LLMs (DeepSeek, GLM, Kimi) through an OpenAI-compatible endpoint with optimized serving. All supported models implement tool calling, and most support structured outputs.', 'mcp-ai-wpoos' ); ?>
							</p>
						<?php endif; ?>
						</div>

						<!-- Z.AI (GLM) -->
				<div class="card">
					<h2><?php esc_html_e( '14. Z.AI (GLM)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_zai'] ) ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php $zai_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'zai' ) : ! empty( $settings['zai_api_key'] ); ?>
							<tr>
								<th><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $zai_has_key ) : ?>
										<span style="color: green;">&#x2713; <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$zai_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'zai' ) : ( $settings['zai_api_key'] ?? '' );
										if ( $zai_key ) {
											echo '<code>' . esc_html( substr( $zai_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">&#x2717; <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'zai' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( isset( $settings['zai_model'] ) && '' !== $settings['zai_model'] ? $settings['zai_model'] : 'glm-5.3' ); ?></code>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'API Base URL', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['zai_base_url'] ) ) : ?>
										<code><?php echo esc_html( $settings['zai_base_url'] ); ?></code>
									<?php else : ?>
										<span style="color: orange;">&#x26a0; <?php esc_html_e( 'Using Default', 'mcp-ai-wpoos' ); ?></span>
										<code>https://api.z.ai/api/paas/v4</code>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<div id="zai-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="zai"
						<?php echo esc_attr( empty( $settings['enable_zai'] ) || ! $zai_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Z.AI Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $settings['enable_zai'] ) || ! $zai_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Z.AI settings in the Providers tab. You need to enable the provider and set your API key.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=zai' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Z.AI (Zhipu AI) provides the GLM model family with up to 1M context windows. GLM-5.3 (August 2026) features tool calling, thinking mode, and day-one coding agent compatibility via OpenAI-compatible and Anthropic Messages endpoints; GLM-5.3 Flash is the budget tier.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Embedded LLM (Pro) -->
				<?php
				// Only show Embedded LLM section if Pro version is active.
				if ( defined( 'WP_MCP_AI_PRO_VERSION' ) ) :
					// Get effective embedded provider settings with defaults applied.
					$embedded_settings = WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings( $settings );
					$enable_embedded   = $embedded_settings['enabled'];
					$embedded_model    = $embedded_settings['model'];
					$embedded_backend  = isset( $embedded_settings['backend'] ) ? (string) $embedded_settings['backend'] : 'auto';

					$embedded_backend_labels = array(
						'auto'        => __( 'Auto', 'mcp-ai-wpoos' ),
						'unsloth'     => __( 'Unsloth Local API', 'mcp-ai-wpoos' ),
						'server_side' => __( 'Server-side llama.cpp', 'mcp-ai-wpoos' ),
						'client_side' => __( 'Client-side WebLLM', 'mcp-ai-wpoos' ),
					);
					$embedded_backend_label  = isset( $embedded_backend_labels[ $embedded_backend ] ) ? $embedded_backend_labels[ $embedded_backend ] : $embedded_backend;
					?>
				<div class="card">
					<h2><?php esc_html_e( '8. Embedded LLM (Local AI - Pro)', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Provider Enabled', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $enable_embedded ) ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php if ( ! isset( $settings['enable_embedded'] ) ) : ?>
											<em><?php esc_html_e( '(auto-enabled, not explicitly set)', 'mcp-ai-wpoos' ); ?></em>
										<?php endif; ?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Enabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Inference Backend', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<code><?php echo esc_html( $embedded_backend ); ?></code> — <?php echo esc_html( $embedded_backend_label ); ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $embedded_model ) ) : ?>
										<code><?php echo esc_html( $embedded_model ); ?></code>
										<?php if ( 'unsloth' === $embedded_backend ) : ?>
											<em><?php esc_html_e( '(from Unsloth settings)', 'mcp-ai-wpoos' ); ?></em>
										<?php elseif ( ! isset( $settings['embedded_model'] ) ) : ?>
											<em><?php esc_html_e( '(default)', 'mcp-ai-wpoos' ); ?></em>
										<?php endif; ?>
									<?php else : ?>
										<?php esc_html_e( 'Not Selected', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Model Type', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( 'unsloth' === $embedded_backend ) : ?>
										<?php esc_html_e( 'Unsloth Local API (OpenAI-compatible server, runs on your machine or server)', 'mcp-ai-wpoos' ); ?>
									<?php elseif ( 'server_side' === $embedded_backend ) : ?>
										<?php esc_html_e( 'GGUF (Server-side, runs on the web server via llama.cpp)', 'mcp-ai-wpoos' ); ?>
									<?php else : ?>
										<?php esc_html_e( 'WebLLM (Client-side, runs in browser using WebGPU/WebAssembly)', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
							<?php if ( 'unsloth' === $embedded_backend ) : ?>
								<?php
								$embedded_unsloth_endpoint = isset( $settings['unsloth_endpoint_url'] ) ? trim( (string) $settings['unsloth_endpoint_url'] ) : '';
								$embedded_unsloth_has_key  = false;
								if ( class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
									$embedded_unsloth_has_key = (bool) WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' );
								} elseif ( ! empty( $settings['unsloth_api_key'] ) ) {
									$embedded_unsloth_has_key = true;
								}
								$embedded_unsloth_connectivity = get_transient( 'wp_mcp_ai_unsloth_connectivity' );
								?>
								<tr>
									<th><?php esc_html_e( 'Unsloth Endpoint URL', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( '' !== $embedded_unsloth_endpoint ) : ?>
											<code><?php echo esc_html( $embedded_unsloth_endpoint ); ?></code>
										<?php else : ?>
											<span style="color: orange;">⚠ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Unsloth API Key', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php if ( $embedded_unsloth_has_key ) : ?>
											<span style="color: green;">✓ <?php esc_html_e( 'API key configured', 'mcp-ai-wpoos' ); ?></span>
										<?php else : ?>
											<span style="color: orange;">⚠ <?php esc_html_e( 'API key missing', 'mcp-ai-wpoos' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
								<tr>
									<th><?php esc_html_e( 'Unsloth Last Connection Test', 'mcp-ai-wpoos' ); ?></th>
									<td>
										<?php
										if ( is_array( $embedded_unsloth_connectivity ) ) {
											$embedded_unsloth_checked_at = isset( $embedded_unsloth_connectivity['checked_at'] ) ? (int) $embedded_unsloth_connectivity['checked_at'] : 0;
											$embedded_unsloth_when       = $embedded_unsloth_checked_at > 0 ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $embedded_unsloth_checked_at ) : '';
											if ( ! empty( $embedded_unsloth_connectivity['ok'] ) ) {
												if ( '' !== $embedded_unsloth_when ) {
													/* translators: %s: date and time of the last successful connection test. */
													echo esc_html( sprintf( __( 'OK — %s', 'mcp-ai-wpoos' ), $embedded_unsloth_when ) );
												} else {
													esc_html_e( 'OK', 'mcp-ai-wpoos' );
												}
											} else {
												$embedded_unsloth_error_code = isset( $embedded_unsloth_connectivity['error_code'] ) ? (string) $embedded_unsloth_connectivity['error_code'] : '';
												$embedded_unsloth_error_code = '' !== $embedded_unsloth_error_code ? $embedded_unsloth_error_code : __( 'unknown', 'mcp-ai-wpoos' );
												/* translators: %s: error code from the last connection test. */
												echo esc_html( sprintf( __( 'Failed (%s)', 'mcp-ai-wpoos' ), $embedded_unsloth_error_code ) );
												if ( '' !== $embedded_unsloth_when ) {
													/* translators: %s: date and time of the last connection test. */
													echo ' — ' . esc_html( $embedded_unsloth_when );
												}
											}
										} else {
											esc_html_e( 'Not tested yet', 'mcp-ai-wpoos' );
										}
										?>
									</td>
								</tr>
							<?php endif; ?>
						</tbody>
					</table>

					<div id="embedded-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="embedded"
						<?php echo esc_attr( empty( $enable_embedded ) ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Embedded LLM Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( empty( $enable_embedded ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Enable Embedded LLM in the Providers tab to use client-side AI models that run directly in the browser.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=embedded' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php elseif ( 'unsloth' === $embedded_backend ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Embedded LLM is using the Unsloth Local API backend. Endpoint, model and API key are configured in Providers → Unsloth (Local AI). Start Unsloth with --disable-tools when it is reachable beyond localhost.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=unsloth' ) ); ?>">
								<?php esc_html_e( 'Unsloth Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Embedded LLM runs small language models directly in the user\'s browser using WebGPU/WebAssembly. Models are loaded from CDN on-demand. Fully private, no server resources or API calls required.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>

					<!-- Server-Side LLM (llama.cpp / GGUF) -->
					<?php
					$embedded_client   = class_exists( 'WP_MCP_AI_Embedded_Client' ) ? new WP_MCP_AI_Embedded_Client() : null;
					$server_binary     = $embedded_client ? $embedded_client->get_binary_status() : array(
						'found'    => false,
						'path'     => '',
						'platform' => '',
						'message'  => '',
					);
					$shared_libs       = $embedded_client ? $embedded_client->get_shared_libs_status() : array(
						'found'   => false,
						'libs'    => array(),
						'bin_dir' => '',
					);
					$downloaded_models = $embedded_client ? $embedded_client->get_downloaded_models() : array();
					$available_models  = $embedded_client ? $embedded_client->get_available_models() : array();
					$server_model_slug = isset( $settings['embedded_server_model'] ) ? $settings['embedded_server_model'] : '';
					$server_binary_ok  = ! empty( $server_binary['found'] );
					$server_ready      = $server_binary_ok && ! empty( $downloaded_models );
					?>
					<hr style="margin: 20px 0;">
					<h3><?php esc_html_e( 'Server-Side LLM (llama.cpp / GGUF Models)', 'mcp-ai-wpoos' ); ?></h3>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'llama-cli Binary', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $server_binary_ok ) : ?>
										<span style="color: green;">&#10003; <?php esc_html_e( 'Installed', 'mcp-ai-wpoos' ); ?></span>
										<?php if ( ! empty( $server_binary['platform'] ) ) : ?>
											<code><?php echo esc_html( $server_binary['platform'] ); ?></code>
										<?php endif; ?>
									<?php else : ?>
										<span style="color: orange;">&#9888; <?php esc_html_e( 'Not Installed', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<?php if ( $server_binary_ok && ! empty( $server_binary['path'] ) ) : ?>
							<tr>
								<th><?php esc_html_e( 'Binary Path', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( $server_binary['path'] ); ?></code></td>
							</tr>
							<?php endif; ?>
							<tr>
								<th><?php esc_html_e( 'Shared Libraries', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $shared_libs['found'] ) : ?>
										<span style="color: green;">&#10003; <?php echo (int) count( $shared_libs['libs'] ); ?> <?php esc_html_e( 'file(s) present', 'mcp-ai-wpoos' ); ?></span>
										<ul style="margin: 5px 0 0 0; padding-left: 20px;">
											<?php foreach ( $shared_libs['libs'] as $lib ) : ?>
												<li><code><?php echo esc_html( $lib ); ?></code></li>
											<?php endforeach; ?>
										</ul>
									<?php elseif ( $server_binary_ok ) : ?>
										<span style="color: orange;">&#9888; <?php esc_html_e( 'No shared libraries found alongside binary', 'mcp-ai-wpoos' ); ?></span>
										<p class="description" style="margin: 4px 0 0 0;">
											<?php esc_html_e( 'On Linux, shared libraries (e.g. libllama.so, libmtmd.so.0) must be placed in the same directory as llama-cli. Copy the lib*.so* files from the llama.cpp release archive into that directory.', 'mcp-ai-wpoos' ); ?>
										</p>
									<?php else : ?>
										<span style="color: #666;">&#8212; <?php esc_html_e( 'N/A (binary not installed)', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Downloaded GGUF Models', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $downloaded_models ) ) : ?>
										<span style="color: green;"><?php echo (int) count( $downloaded_models ); ?> <?php esc_html_e( 'model(s)', 'mcp-ai-wpoos' ); ?></span>
										<ul style="margin: 5px 0 0 0; padding-left: 20px;">
											<?php foreach ( $downloaded_models as $slug => $model ) : ?>
												<li><code><?php echo esc_html( $model['name'] ); ?></code></li>
											<?php endforeach; ?>
										</ul>
									<?php else : ?>
										<span style="color: orange;">&#9888; <?php esc_html_e( 'No models downloaded', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Selected Server Model', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $server_model_slug ) && isset( $available_models[ $server_model_slug ] ) ) : ?>
										<code><?php echo esc_html( $available_models[ $server_model_slug ]['name'] ); ?></code>
									<?php else : ?>
										<?php esc_html_e( 'Auto (uses first downloaded model)', 'mcp-ai-wpoos' ); ?>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Model Type', 'mcp-ai-wpoos' ); ?></th>
								<td><?php esc_html_e( 'GGUF (Server-side, runs on the web server via llama.cpp)', 'mcp-ai-wpoos' ); ?></td>
							</tr>
						</tbody>
					</table>

					<div id="embedded_server-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-secondary test-provider"
						data-provider="embedded_server"
						<?php echo esc_attr( ! $server_ready ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Server-Side LLM', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $server_binary_ok ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Download the llama-cli binary in the Embedded LLM settings to enable server-side inference.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=embedded' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php elseif ( empty( $downloaded_models ) ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Download a GGUF model in the Embedded LLM settings to enable server-side inference.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard&tab=providers&subtab=embedded' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Server-side embedded LLM runs GGUF models directly on the web server using the llama.cpp binary. No external API calls are made.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>
				<?php endif; ?>

				<!-- Google Maps Platform -->
				<div class="card">
					<h2><?php esc_html_e( '10. Google Maps Platform', 'mcp-ai-wpoos' ); ?></h2>
					<table class="widefat striped">
						<tbody>
							<?php $google_maps_has_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'google_maps' ) : ! empty( $settings['google_maps_api_key'] ); ?>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'API Key Configured', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $google_maps_has_key ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Yes', 'mcp-ai-wpoos' ); ?></span>
										<?php
										$google_maps_key = $has_resolver ? WP_MCP_AI_Credential_Resolver::get_api_key( 'google_maps' ) : ( $settings['google_maps_api_key'] ?? '' );
										if ( $google_maps_key ) {
											echo '<code>' . esc_html( substr( $google_maps_key, 0, 12 ) . '...' ) . '</code>';
										}
										?>
									<?php else : ?>
										<span style="color: red;">✗ <?php esc_html_e( 'Not Configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Key Source', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( $has_resolver ) : ?>
										<code><?php echo esc_html( WP_MCP_AI_Credential_Resolver::get_key_source_label( WP_MCP_AI_Credential_Resolver::get_key_source( 'google_maps' ) ) ); ?></code>
									<?php else : ?>
										<code><?php esc_html_e( 'NV oOS Settings (Legacy)', 'mcp-ai-wpoos' ); ?></code>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Available APIs', 'mcp-ai-wpoos' ); ?></th>
								<td><?php esc_html_e( 'Geocoding API, Places API, Maps JavaScript API', 'mcp-ai-wpoos' ); ?></td>
							</tr>
						</tbody>
					</table>

					<div id="google_maps-test-result" style="margin: 15px 0;"></div>

					<button
						type="button"
						class="button button-primary test-provider"
						data-provider="google_maps"
						<?php echo esc_attr( ! $google_maps_has_key ? 'disabled' : '' ); ?>>
						<?php esc_html_e( 'Test Google Maps Connection', 'mcp-ai-wpoos' ); ?>
					</button>

					<?php if ( ! $google_maps_has_key ) : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Configure your Google Maps API key in settings to enable testing.', 'mcp-ai-wpoos' ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
								<?php esc_html_e( 'Go to Settings', 'mcp-ai-wpoos' ); ?>
							</a>
						</p>
					<?php else : ?>
						<p class="description" style="margin-top: 10px;">
							<?php esc_html_e( 'Note: This test verifies API key validity using the Geocoding API. Ensure Geocoding API and Places API are enabled in Google Cloud Console.', 'mcp-ai-wpoos' ); ?>
						</p>
					<?php endif; ?>
				</div>

				<!-- Provider Summary -->
				<div class="card">
					<h2><?php esc_html_e( '11. Provider Summary', 'mcp-ai-wpoos' ); ?></h2>
					<?php
					$default_provider = isset( $settings['default_provider'] ) ? $settings['default_provider'] : 'openai';
					$configured       = array();

					if ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'openai' ) : ! empty( $settings['openai_api_key'] ) ) {
						$configured[] = 'OpenAI';
					}
					if ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'anthropic' ) : ! empty( $settings['anthropic_api_key'] ) ) {
						$configured[] = 'Anthropic';
					}
					if ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'gemini' ) : ! empty( $settings['gemini_api_key'] ) ) {
						$configured[] = 'Gemini';
					}
					if ( ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'huggingface' ) : ! empty( $settings['huggingface_api_key'] ) ) && ! empty( $settings['huggingface_endpoint_url'] ) ) {
						$configured[] = 'Hugging Face';
					}
					if ( ! empty( $settings['ollama_endpoint_url'] ) ) {
						$configured[] = 'Ollama';
					}
					if ( ! empty( $settings['lm_studio_endpoint_url'] ) ) {
						$configured[] = 'LM Studio';
					}
					if ( ! empty( $settings['enable_cloudflare'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'cloudflare' ) : ! empty( $settings['cloudflare_api_token'] ) ) && ! empty( $settings['cloudflare_account_id'] ) ) {
						$configured[] = 'Cloudflare Workers AI';
					}
					if ( ! empty( $settings['enable_nvidia'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'nvidia' ) : ! empty( $settings['nvidia_api_key'] ) ) ) {
						$configured[] = 'NVIDIA NIM';
					}
					if ( ! empty( $settings['enable_deepseek'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'deepseek' ) : ! empty( $settings['deepseek_api_key'] ) ) ) {
						$configured[] = 'DeepSeek';
					}
					if ( ! empty( $settings['enable_openrouter'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'openrouter' ) : ! empty( $settings['openrouter_api_key'] ) ) ) {
						$configured[] = 'OpenRouter';
					}
					if ( ! empty( $settings['enable_typesafe'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'typesafe' ) : ! empty( $settings['typesafe_api_key'] ) ) ) {
						$configured[] = 'TypeSafe (Jev)';
					}
					if ( ! empty( $settings['enable_digitalocean'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'digitalocean' ) : ! empty( $settings['digitalocean_api_key'] ) ) ) {
						$configured[] = 'DigitalOcean Serverless Inference';
					}
					if ( ! empty( $settings['enable_kimi'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'kimi' ) : ! empty( $settings['kimi_api_key'] ) ) ) {
						$configured[] = 'Kimi (Moonshot AI)';
					}
					if ( ! empty( $settings['enable_baseten'] ) && ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'baseten' ) : ! empty( $settings['baseten_api_key'] ) ) ) {
						$configured[] = 'Baseten';
					}
					if ( $has_resolver ? WP_MCP_AI_Credential_Resolver::has_credentials( 'google_maps' ) : ! empty( $settings['google_maps_api_key'] ) ) {
						$configured[] = 'Google Maps';
					}
					?>
					<table class="widefat striped">
						<tbody>
							<tr>
								<th style="width: 30%;"><?php esc_html_e( 'Default Provider', 'mcp-ai-wpoos' ); ?></th>
								<td><code><?php echo esc_html( ucfirst( str_replace( '_', ' ', $default_provider ) ) ); ?></code></td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'Configured Providers', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $configured ) ) : ?>
										<?php echo esc_html( implode( ', ', $configured ) ); ?>
										(<?php echo count( $configured ); ?> <?php esc_html_e( 'total', 'mcp-ai-wpoos' ); ?>)
									<?php else : ?>
										<span style="color: orange;">⚠ <?php esc_html_e( 'No providers configured', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
							<tr>
								<th><?php esc_html_e( 'High Token Model Switch', 'mcp-ai-wpoos' ); ?></th>
								<td>
									<?php if ( ! empty( $settings['enable_high_token_model_switch'] ) ) : ?>
										<span style="color: green;">✓ <?php esc_html_e( 'Enabled', 'mcp-ai-wpoos' ); ?></span>
										→ <code><?php echo esc_html( isset( $settings['high_token_fallback_model'] ) ? $settings['high_token_fallback_model'] : 'gemini-3.5-flash-lite' ); ?></code>
									<?php else : ?>
										<span style="color: gray;">— <?php esc_html_e( 'Disabled', 'mcp-ai-wpoos' ); ?></span>
									<?php endif; ?>
								</td>
							</tr>
						</tbody>
					</table>

					<?php if ( empty( $configured ) ) : ?>
						<div class="notice notice-warning inline">
							<p>
								<strong><?php esc_html_e( 'No AI providers configured!', 'mcp-ai-wpoos' ); ?></strong>
								<?php esc_html_e( 'Configure at least one provider to use the AI assistant features.', 'mcp-ai-wpoos' ); ?>
								<a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>">
									<?php esc_html_e( 'Configure Now', 'mcp-ai-wpoos' ); ?>
								</a>
							</p>
						</div>
					<?php endif; ?>
				</div>

				<!-- Troubleshooting -->
				<div class="card">
					<h2><?php esc_html_e( '12. Troubleshooting Guide', 'mcp-ai-wpoos' ); ?></h2>

					<h3><?php esc_html_e( 'Common Issues:', 'mcp-ai-wpoos' ); ?></h3>
					<ul>
						<li>
							<strong><?php esc_html_e( 'OpenAI connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify API key is correct and active', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check OpenAI account billing and usage limits', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure server can connect to api.openai.com (not blocked by firewall)', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Gemini connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify API key is correct and active', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check Google AI Studio for API quota limits', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure Generative Language API is enabled in Google Cloud Console', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Anthropic connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify API key is correct and active', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check Anthropic Console for API quota and usage limits', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure server can connect to api.anthropic.com (not blocked by firewall)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Verify the selected Claude model is available with your API tier', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Hugging Face connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify API key is correct and active', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check endpoint URL is correct (typically https://router.huggingface.co/v1)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure selected model is available and accessible with your API key', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check Hugging Face account for usage limits and model access', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Ollama connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify Ollama is running (ollama serve)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check endpoint URL is correct (typically http://localhost:11434)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure selected model is installed (ollama list)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check firewall settings if running on different machine', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'LM Studio connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify LM Studio local server is running', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check endpoint URL matches LM Studio server address', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure a model is loaded in LM Studio', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check CORS settings if accessing from different origin', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Cloudflare Workers AI connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify the Cloudflare provider is enabled in settings', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check API token is correct and has Workers AI permissions', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure account ID matches your Cloudflare account', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Verify Workers AI is enabled for your Cloudflare account', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check that selected model is available in your region', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Google Maps connection fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Verify API key is correct and active', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check that Geocoding API and Places API are enabled in Google Cloud Console', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Ensure billing is enabled for your Google Cloud project', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Verify API key restrictions (if any) allow requests from your server', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
						<li>
							<strong><?php esc_html_e( 'Server-side embedded LLM fails:', 'mcp-ai-wpoos' ); ?></strong>
							<ul>
								<li><?php esc_html_e( 'Ensure the Pro addon is active (server-side embedded LLM is a Pro feature)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Download the llama-cli binary in Settings → NV oOS → Providers → Embedded LLM', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Download at least one GGUF model from the Embedded LLM settings page', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Verify proc_open() is not disabled on your server (required for llama.cpp)', 'mcp-ai-wpoos' ); ?></li>
								<li><?php esc_html_e( 'Check server RAM: Qwen2 0.5B needs ~2GB, Granite 2B needs ~4GB, Phi-3 Mini needs ~6GB', 'mcp-ai-wpoos' ); ?></li>
							</ul>
						</li>
					</ul>

					<h3><?php esc_html_e( 'Useful Links:', 'mcp-ai-wpoos' ); ?></h3>
					<ul>
						<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-mcp-ai-dashboard' ) ); ?>"><?php esc_html_e( 'Plugin Settings', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="<?php echo esc_url( admin_url( 'tools.php?page=wp-mcp-ai-mcp-diagnostic' ) ); ?>"><?php esc_html_e( 'MCP Server Diagnostic', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://platform.openai.com/api-keys" target="_blank"><?php esc_html_e( 'OpenAI API Keys', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://console.anthropic.com/" target="_blank"><?php esc_html_e( 'Anthropic Console', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://aistudio.google.com/app/apikey" target="_blank"><?php esc_html_e( 'Google AI Studio', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://console.cloud.google.com/google/maps-apis/credentials" target="_blank"><?php esc_html_e( 'Google Cloud Console - Maps API', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://dash.cloudflare.com/" target="_blank"><?php esc_html_e( 'Cloudflare Dashboard', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://ollama.com/" target="_blank"><?php esc_html_e( 'Ollama Documentation', 'mcp-ai-wpoos' ); ?></a></li>
						<li><a href="https://lmstudio.ai/" target="_blank"><?php esc_html_e( 'LM Studio Download', 'mcp-ai-wpoos' ); ?></a></li>
					</ul>
				</div>
			</div>

			<?php
			// Pre-compute all dynamic PHP values for the provider test script.
			$diag_ajax_url        = admin_url( 'admin-ajax.php' );
			$diag_nonce           = wp_create_nonce( 'wp-mcp-ai-provider-diagnostic' );
			$diag_testing_text    = __( 'Testing...', 'mcp-ai-wpoos' );
			$diag_testing_conn    = __( 'Testing connection...', 'mcp-ai-wpoos' );
			$diag_success_text    = __( 'Success!', 'mcp-ai-wpoos' );
			$diag_error_text      = __( 'Error!', 'mcp-ai-wpoos' );
			$diag_unknown_error   = __( 'Unknown error occurred', 'mcp-ai-wpoos' );
			$diag_test_text       = __( 'Test', 'mcp-ai-wpoos' );
			$diag_connection_text = __( 'Connection', 'mcp-ai-wpoos' );

			ob_start();
			?>
			/* global ajaxurl */
			jQuery(document).ready(function($) {
				// Ensure ajaxurl is defined (should be by WordPress, but adding as fallback).
				var ajaxUrl = typeof ajaxurl !== 'undefined' ? ajaxurl : <?php echo wp_json_encode( $diag_ajax_url ); ?>;

				// Test provider connection.
				$('.test-provider').on('click', function() {
					var button = $(this);
					var provider = button.data('provider');
					var resultDiv = $('#' + provider + '-test-result');

					button.prop('disabled', true).text(<?php echo wp_json_encode( $diag_testing_text ); ?>);
					resultDiv.html('<p>' + <?php echo wp_json_encode( $diag_testing_conn ); ?> + '</p>');

					$.ajax({
						url: ajaxUrl,
						type: 'POST',
						data: {
							action: 'wp_mcp_ai_test_provider',
							nonce: <?php echo wp_json_encode( $diag_nonce ); ?>,
							provider: provider
						},
						success: function(response) {
							if (response.success) {
								var message = response.data.message;
								var details = '';

								if (response.data.details) {
									details = '<ul>';
									$.each(response.data.details, function(key, value) {
										details += '<li><strong>' + key + ':</strong> ' + value + '</li>';
									});
									details += '</ul>';
								}

								resultDiv.html(
									'<div class="notice notice-success inline"><p><strong>' +
									<?php echo wp_json_encode( $diag_success_text ); ?> +
									'</strong> ' + message + '</p>' + details + '</div>'
								);
							} else {
								var errorMessage = (response.data && response.data.message) ? response.data.message : <?php echo wp_json_encode( $diag_unknown_error ); ?>;
								resultDiv.html(
									'<div class="notice notice-error inline"><p><strong>' +
									<?php echo wp_json_encode( $diag_error_text ); ?> +
									'</strong> ' + errorMessage + '</p></div>'
								);
							}
						},
						error: function(xhr, status, error) {
							resultDiv.html(
								'<div class="notice notice-error inline"><p><strong>' +
								<?php echo wp_json_encode( $diag_error_text ); ?> +
								'</strong> ' + error + '</p></div>'
							);
						},
						complete: function() {
							var providerName = provider.replace(/_/g, ' ').replace(/\b\w/g, function(l) { return l.toUpperCase(); });
							button.prop('disabled', false).text(<?php echo wp_json_encode( $diag_test_text ); ?> + ' ' + providerName + ' ' + <?php echo wp_json_encode( $diag_connection_text ); ?>);
						}
					});
				});
			});
			<?php
			$diag_js = ob_get_clean();
			wp_print_inline_script_tag( $diag_js );
		}

		/**
		 * Detect PHPUnit's throwing wp_die() exceptions by class name.
		 *
		 * Under tests, wp_die() is intercepted and thrown as WPDieException (or
		 * its WPAjaxDie* subclasses) once wp_send_json_*() has already emitted
		 * the response. The per-provider catch blocks must let those propagate
		 * instead of converting them into a second wp_send_json_error() call,
		 * which would double-die and corrupt the AJAX harness output buffers.
		 * The class names are compared as strings so production never depends
		 * on test-framework classes.
		 *
		 * @param object $exception Caught exception.
		 * @return bool True when the exception is a test die exception.
		 */
		private static function is_test_die_exception( $exception ) {
			if ( ! is_object( $exception ) ) {
				return false;
			}

			$class = get_class( $exception );

			return in_array(
				$class,
				array(
					'WPDieException',
					'WPAjaxDieContinueException',
					'WPAjaxDieStopException',
				),
				true
			);
		}

		/**
		 * Handle AJAX request to test a provider.
		 */
		public static function handle_test_provider() {
			check_ajax_referer( 'wp-mcp-ai-provider-diagnostic', 'nonce' );

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$provider = isset( $_POST['provider'] ) ? sanitize_text_field( wp_unslash( $_POST['provider'] ) ) : '';

			if ( empty( $provider ) ) {
				wp_send_json_error( array( 'message' => __( 'Provider parameter is required.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			switch ( $provider ) {
				case 'openai':
					self::test_openai( $settings );
					break;

				case 'anthropic':
					self::test_anthropic( $settings );
					break;

				case 'gemini':
					self::test_gemini( $settings );
					break;

				case 'huggingface':
					self::test_huggingface( $settings );
					break;

				case 'ollama':
					self::test_ollama( $settings );
					break;

				case 'lm_studio':
					self::test_lm_studio( $settings );
					break;

				case 'unsloth':
					self::test_unsloth( $settings );
					break;

				case 'cloudflare':
					self::test_cloudflare( $settings );
					break;

				case 'nvidia':
					self::test_nvidia( $settings );
					break;

				case 'deepseek':
					self::test_deepseek( $settings );
					break;

				case 'openrouter':
					self::test_openrouter( $settings );
					break;

				case 'typesafe':
					self::test_typesafe( $settings );
					break;

				case 'digitalocean':
					self::test_digitalocean( $settings );
					break;

				case 'kimi':
					self::test_kimi( $settings );
					break;

				case 'baseten':
					self::test_baseten( $settings );
					break;

				case 'zai':
					self::test_zai( $settings );
					break;

				case 'embedded':
					self::test_embedded( $settings );
					break;

				case 'embedded_server':
					self::test_embedded_server( $settings );
					break;

				case 'google_maps':
					self::test_google_maps( $settings );
					break;

				default:
					wp_send_json_error( array( 'message' => __( 'Unknown provider.', 'mcp-ai-wpoos' ) ) );
					break;
			}
		}

		/**
		 * Test OpenAI connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_openai( $settings ) {
			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'openai' )
				: ! empty( $settings['openai_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'OpenAI API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_OpenAI_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'OpenAI client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_OpenAI_Client();

				// Simple test: list models.
				$response = wp_remote_get(
					'https://api.openai.com/v1/models',
					array(
						'headers' => array(
							'Authorization' => 'Bearer ' . $settings['openai_api_key'],
							'Content-Type'  => 'application/json',
						),
						'timeout' => 30,
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %d: HTTP status code */
								__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
								$response_code
							),
						)
					);
					return;
				}

				$body        = json_decode( wp_remote_retrieve_body( $response ), true );
				$model_count = isset( $body['data'] ) ? count( $body['data'] ) : 0;

				wp_send_json_success(
					array(
						'message' => __( 'OpenAI connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Models Available', 'mcp-ai-wpoos' ) => $model_count,
							__( 'Default Model', 'mcp-ai-wpoos' ) => isset( $settings['default_model'] ) ? $settings['default_model'] : 'gpt-4o-mini',
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Anthropic connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_anthropic( $settings ) {
			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'anthropic' )
				: ! empty( $settings['anthropic_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Anthropic API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Anthropic_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Anthropic client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				// Test by making a simple completion request.
				$api_key = $settings['anthropic_api_key'];
				$model   = isset( $settings['anthropic_model'] ) ? $settings['anthropic_model'] : 'claude-sonnet-5-5';

				$response = wp_remote_post(
					'https://api.anthropic.com/v1/messages',
					array(
						'headers' => array(
							'Content-Type'      => 'application/json',
							'x-api-key'         => $api_key,
							'anthropic-version' => '2023-06-01',
						),
						'body'    => wp_json_encode(
							array(
								'model'      => $model,
								'max_tokens' => 10,
								'messages'   => array(
									array(
										'role'    => 'user',
										'content' => 'Hello',
									),
								),
							)
						),
						'timeout' => 30,
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);

					wp_send_json_error(
						array(
							'message' => $error_message,
						)
					);
					return;
				}

				$body = json_decode( wp_remote_retrieve_body( $response ), true );

				wp_send_json_success(
					array(
						'message' => __( 'Anthropic connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Version', 'mcp-ai-wpoos' ) => '2023-06-01',
							__( 'Response Status', 'mcp-ai-wpoos' ) => isset( $body['stop_reason'] ) ? $body['stop_reason'] : __( 'OK', 'mcp-ai-wpoos' ),
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Gemini connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_gemini( $settings ) {
			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'gemini' )
				: ! empty( $settings['gemini_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Gemini API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Gemini_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Gemini client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				// Test by listing models.
				$url = 'https://generativelanguage.googleapis.com/v1beta/models';

				$response = wp_remote_get(
					$url,
					array(
						'headers' => array(
							'x-goog-api-key' => $settings['gemini_api_key'],
						),
						'timeout' => 30,
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %d: HTTP status code */
								__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
								$response_code
							),
						)
					);
					return;
				}

				$body        = json_decode( wp_remote_retrieve_body( $response ), true );
				$model_count = isset( $body['models'] ) ? count( $body['models'] ) : 0;

				wp_send_json_success(
					array(
						'message' => __( 'Gemini connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Models Available', 'mcp-ai-wpoos' ) => $model_count,
							__( 'Default Model', 'mcp-ai-wpoos' ) => isset( $settings['default_gemini_model'] ) ? $settings['default_gemini_model'] : 'gemini-3.8-flash',
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Ollama connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_ollama( $settings ) {
			if ( empty( $settings['ollama_endpoint_url'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Ollama endpoint URL is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Ollama_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Ollama client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Ollama_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'Ollama connection successful!', 'mcp-ai-wpoos' ),
						'details' => $result,
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Hugging Face connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_huggingface( $settings ) {
			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'huggingface' )
				: ! empty( $settings['huggingface_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Hugging Face API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( empty( $settings['huggingface_endpoint_url'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Hugging Face endpoint URL is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Huggingface_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Hugging Face client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Huggingface_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'Hugging Face connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Endpoint', 'mcp-ai-wpoos' ) => $settings['huggingface_endpoint_url'],
							__( 'Model', 'mcp-ai-wpoos' ) => isset( $settings['huggingface_model'] ) ? $settings['huggingface_model'] : __( 'Not configured', 'mcp-ai-wpoos' ),
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test LM Studio connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_lm_studio( $settings ) {
			if ( empty( $settings['lm_studio_endpoint_url'] ) ) {
				wp_send_json_error( array( 'message' => __( 'LM Studio endpoint URL is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_LM_Studio_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'LM Studio client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_LM_Studio_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'LM Studio connection successful!', 'mcp-ai-wpoos' ),
						'details' => $result,
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Unsloth connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_unsloth( $settings ) {
			if ( empty( $settings['unsloth_endpoint_url'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Unsloth endpoint URL is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Unsloth client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Unsloth_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				wp_send_json_success(
					array(
						'message'       => __( 'Unsloth connection successful!', 'mcp-ai-wpoos' ),
						'models'        => isset( $result['models'] ) ? $result['models'] : array(),
						'model_count'   => isset( $result['model_count'] ) ? (int) $result['model_count'] : 0,
						'loaded_models' => isset( $result['loaded_models'] ) ? $result['loaded_models'] : array(),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Cloudflare Workers AI connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_cloudflare( $settings ) {
			if ( empty( $settings['enable_cloudflare'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Cloudflare Workers AI provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'cloudflare' )
				: ! empty( $settings['cloudflare_api_token'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Cloudflare API token is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( empty( $settings['cloudflare_account_id'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Cloudflare account ID is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Cloudflare_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Cloudflare client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Cloudflare_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					$error_data = $result->get_error_data();
					$error_msg  = $result->get_error_message();

					// Include additional error details if available.
					if ( is_array( $error_data ) ) {
						if ( isset( $error_data['status'] ) ) {
							$error_msg .= ' ' . sprintf(
								/* translators: %d: HTTP status code */
								__( '(HTTP Status: %d)', 'mcp-ai-wpoos' ),
								absint( $error_data['status'] )
							);
						}
						if ( isset( $error_data['body'] ) && is_string( $error_data['body'] ) ) {
							$body_data = json_decode( $error_data['body'], true );
							if ( $body_data && isset( $body_data['errors'] ) && is_array( $body_data['errors'] ) ) {
								foreach ( $body_data['errors'] as $error ) {
									if ( isset( $error['message'] ) ) {
										$error_msg .= ' - ' . esc_html( $error['message'] );
									}
								}
							}
						}
					}

					wp_send_json_error( array( 'message' => $error_msg ) );
					return;
				}

				// Extract model count from the result if available.
				$model_count = isset( $result['model_count'] ) ? $result['model_count'] : 0;
				$account_id  = isset( $settings['cloudflare_account_id'] ) ? $settings['cloudflare_account_id'] : '';

				wp_send_json_success(
					array(
						'message' => __( 'Cloudflare Workers AI connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Account ID', 'mcp-ai-wpoos' )      => $account_id,
							__( 'Models Available', 'mcp-ai-wpoos' ) => $model_count,
							__( 'Selected Model', 'mcp-ai-wpoos' )   => isset( $settings['cloudflare_model'] ) ? $settings['cloudflare_model'] : __( 'Not configured', 'mcp-ai-wpoos' ),
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test NVIDIA NIM connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_nvidia( $settings ) {
			if ( empty( $settings['enable_nvidia'] ) ) {
				wp_send_json_error( array( 'message' => __( 'NVIDIA NIM provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'nvidia' )
				: ! empty( $settings['nvidia_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'NVIDIA API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Nvidia_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'NVIDIA client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Nvidia_Client();
				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					$error_data = $result->get_error_data();
					$error_msg  = $result->get_error_message();

					if ( is_array( $error_data ) && isset( $error_data['status'] ) ) {
						$error_msg .= ' ' . sprintf(
							/* translators: %d: HTTP status code */
							__( '(HTTP Status: %d)', 'mcp-ai-wpoos' ),
							absint( $error_data['status'] )
						);
					}

					wp_send_json_error( array( 'message' => $error_msg ) );
					return;
				}

				$model_count      = isset( $result['model_count'] ) ? $result['model_count'] : 0;
				$configured_count = isset( $result['configured_count'] ) ? $result['configured_count'] : 0;

				wp_send_json_success(
					array(
						'message' => __( 'NVIDIA NIM connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Endpoint', 'mcp-ai-wpoos' )          => isset( $settings['nvidia_endpoint_url'] ) ? $settings['nvidia_endpoint_url'] : 'https://integrate.api.nvidia.com/v1',
							__( 'API Models Available', 'mcp-ai-wpoos' ) => $model_count,
							__( 'Configured Models', 'mcp-ai-wpoos' ) => $configured_count,
							__( 'Selected Model', 'mcp-ai-wpoos' )    => isset( $settings['nvidia_model'] ) ? $settings['nvidia_model'] : __( 'Not configured', 'mcp-ai-wpoos' ),
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}


		/**
		 * Test DeepSeek connection.
		 *
		 * Sends a minimal chat completion request to verify the API key and
		 * network connectivity to api.deepseek.com.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_deepseek( $settings ) {
			if ( empty( $settings['enable_deepseek'] ) ) {
				wp_send_json_error( array( 'message' => __( 'DeepSeek provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'deepseek' )
				: ! empty( $settings['deepseek_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'DeepSeek API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_DeepSeek_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'DeepSeek client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_DeepSeek_Client();
				$model  = isset( $settings['deepseek_model'] ) && '' !== $settings['deepseek_model'] ? $settings['deepseek_model'] : 'deepseek-flash';

				$base_url = isset( $settings['deepseek_base_url'] ) && '' !== trim( $settings['deepseek_base_url'] )
					? untrailingslashit( esc_url_raw( $settings['deepseek_base_url'] ) )
					: 'https://api.deepseek.com';

				// V4.1 Flash rejects `max_tokens`; probe with the key the
				// configured model accepts so a healthy key never looks broken.
				$token_param = $client->requires_max_completion_tokens( $model ) ? 'max_completion_tokens' : 'max_tokens';

				$probe_body = array(
					'model'    => $model,
					'messages' => array(
						array(
							'role'    => 'user',
							'content' => 'Hi',
						),
					),
				);

				$probe_body[ $token_param ] = 5;

				$response = wp_remote_post(
					$base_url . '/chat/completions',
					array(
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $settings['deepseek_api_key'],
							'User-Agent'    => 'WP-MCP-AI-DeepSeek-Client/1.0',
						),
						'body'    => wp_json_encode( $probe_body ),
						'timeout' => 30,
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);
					wp_send_json_error( array( 'message' => $error_message ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'DeepSeek connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' ) => $base_url,
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test OpenRouter connection.
		 *
		 * Sends a minimal chat completion request to verify the API key and
		 * network connectivity to openrouter.ai. Includes the recommended
		 * `HTTP-Referer` and `X-Title` headers per OpenRouter best practices.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_openrouter( $settings ) {
			if ( empty( $settings['enable_openrouter'] ) ) {
				wp_send_json_error( array( 'message' => __( 'OpenRouter provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'openrouter' )
				: ! empty( $settings['openrouter_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'OpenRouter API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_OpenRouter_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'OpenRouter client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_OpenRouter_Client();
				$model  = isset( $settings['openrouter_model'] ) && '' !== $settings['openrouter_model']
					? $settings['openrouter_model']
					: WP_MCP_AI_OpenRouter_Client::DEFAULT_MODEL;

				$base_url = isset( $settings['openrouter_base_url'] ) && '' !== trim( $settings['openrouter_base_url'] )
					? untrailingslashit( esc_url_raw( $settings['openrouter_base_url'] ) )
					: WP_MCP_AI_OpenRouter_Client::DEFAULT_BASE_URL;

				$site_url = ! empty( $settings['openrouter_site_url'] )
					? esc_url_raw( $settings['openrouter_site_url'] )
					: home_url( '/' );

				$app_title = ! empty( $settings['openrouter_app_title'] )
					? sanitize_text_field( $settings['openrouter_app_title'] )
					: get_bloginfo( 'name' );

				$response = wp_remote_post(
					$base_url . '/chat/completions',
					array(
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $settings['openrouter_api_key'],
							'User-Agent'    => 'WP-MCP-AI-OpenRouter-Client/1.0',
							'HTTP-Referer'  => $site_url,
							'X-Title'       => $app_title,
						),
						'body'    => wp_json_encode(
							array(
								'model'      => $model,
								'max_tokens' => 5,
								'messages'   => array(
									array(
										'role'    => 'user',
										'content' => 'Hi',
									),
								),
							)
						),
						'timeout' => 30,
					)
				);

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);
					wp_send_json_error( array( 'message' => $error_message ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'OpenRouter connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' ) => $base_url,
							__( 'Referer', 'mcp-ai-wpoos' ) => $site_url,
							__( 'App Title', 'mcp-ai-wpoos' ) => $app_title,
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test the TypeSafe (Jev) decision provider connection.
		 *
		 * Sends the client's built-in connectivity probe (a single noul
		 * question) to the System One endpoint.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_typesafe( $settings ) {
			if ( empty( $settings['enable_typesafe'] ) ) {
				wp_send_json_error( array( 'message' => __( 'TypeSafe provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'typesafe' )
				: ! empty( $settings['typesafe_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'TypeSafe API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Typesafe_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'TypeSafe client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Typesafe_Client();
				$model  = isset( $settings['typesafe_model'] ) && '' !== $settings['typesafe_model']
					? $settings['typesafe_model']
					: WP_MCP_AI_Typesafe_Client::DEFAULT_MODEL;

				$result = $client->test_connection();

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'TypeSafe connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' ) => $client->get_base_url(),
						),
					)
				);
			} catch ( Exception $e ) {
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test DigitalOcean Serverless Inference connection.
		 *
		 * Sends a GET to /v1/models to verify the model access key and
		 * network connectivity to inference.do-ai.run. This avoids spending
		 * inference credits during the diagnostic probe.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_digitalocean( $settings ) {
			if ( empty( $settings['enable_digitalocean'] ) ) {
				wp_send_json_error( array( 'message' => __( 'DigitalOcean provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'digitalocean' )
				: ! empty( $settings['digitalocean_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'DigitalOcean model access key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_DigitalOcean_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'DigitalOcean client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$base_url = isset( $settings['digitalocean_base_url'] ) && '' !== trim( $settings['digitalocean_base_url'] )
					? untrailingslashit( esc_url_raw( $settings['digitalocean_base_url'] ) )
					: WP_MCP_AI_DigitalOcean_Client::DEFAULT_BASE_URL;

				$model = isset( $settings['digitalocean_model'] ) && '' !== $settings['digitalocean_model']
					? $settings['digitalocean_model']
					: WP_MCP_AI_DigitalOcean_Client::DEFAULT_MODEL;

				$start = microtime( true );

				$response = wp_remote_get(
					$base_url . '/models',
					array(
						'headers'   => array(
							'Authorization' => 'Bearer ' . $settings['digitalocean_api_key'],
							'User-Agent'    => WP_MCP_AI_DigitalOcean_Client::USER_AGENT,
						),
						'timeout'   => 30,
						'sslverify' => true,
					)
				);

				$latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);
					wp_send_json_error( array( 'message' => $error_message ) );
					return;
				}

				$body      = json_decode( wp_remote_retrieve_body( $response ), true );
				$model_cnt = isset( $body['data'] ) && is_array( $body['data'] ) ? count( $body['data'] ) : 0;

				wp_send_json_success(
					array(
						'message' => __( 'DigitalOcean connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Default Model', 'mcp-ai-wpoos' )  => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' )    => $base_url,
							__( 'Models Available', 'mcp-ai-wpoos' ) => (string) $model_cnt,
							__( 'Latency', 'mcp-ai-wpoos' )         => $latency_ms . ' ms',
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Kimi (Moonshot AI) connection.
		 *
		 * Sends a minimal chat completion request to verify the API key and connectivity.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_kimi( $settings ) {
			if ( empty( $settings['enable_kimi'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Kimi provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'kimi' )
				: ! empty( $settings['kimi_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Kimi API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Kimi_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Kimi client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$model = isset( $settings['kimi_model'] ) && '' !== $settings['kimi_model'] ? $settings['kimi_model'] : 'kimi-k3';

				$base_url = isset( $settings['kimi_base_url'] ) && '' !== trim( $settings['kimi_base_url'] )
					? untrailingslashit( esc_url_raw( $settings['kimi_base_url'] ) )
					: 'https://api.moonshot.ai/v1';

				$start = microtime( true );

				$response = wp_remote_post(
					$base_url . '/chat/completions',
					array(
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $settings['kimi_api_key'],
							'User-Agent'    => 'WP-MCP-AI-Kimi-Client/1.0',
						),
						'body'    => wp_json_encode(
							array(
								'model'      => $model,
								'max_tokens' => 5,
								'messages'   => array(
									array(
										'role'    => 'user',
										'content' => 'Hi',
									),
								),
							)
						),
						'timeout' => 30,
					)
				);

				$latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);
					wp_send_json_error( array( 'message' => $error_message ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'Kimi connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' ) => $base_url,
							__( 'Latency', 'mcp-ai-wpoos' ) => $latency_ms . ' ms',
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Baseten connection.
		 *
		 * Sends a minimal chat completion to verify API key and endpoint reachability.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_baseten( $settings ) {
			if ( empty( $settings['enable_baseten'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Baseten provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'baseten' )
				: ! empty( $settings['baseten_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Baseten API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Baseten_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Baseten client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$model = isset( $settings['baseten_model'] ) && '' !== $settings['baseten_model'] ? $settings['baseten_model'] : 'deepseek-ai/DeepSeek-V3';

				$base_url = isset( $settings['baseten_base_url'] ) && '' !== trim( $settings['baseten_base_url'] )
					? untrailingslashit( esc_url_raw( $settings['baseten_base_url'] ) )
					: 'https://inference.baseten.co/v1';

				$start = microtime( true );

				$response = wp_remote_post(
					$base_url . '/chat/completions',
					array(
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $settings['baseten_api_key'],
							'User-Agent'    => 'WP-MCP-AI-Baseten-Client/1.0',
						),
						'body'    => wp_json_encode(
							array(
								'model'      => $model,
								'max_tokens' => 5,
								'messages'   => array(
									array(
										'role'    => 'user',
										'content' => 'Hi',
									),
								),
							)
						),
						'timeout' => 30,
					)
				);

				$latency_ms = (int) round( ( microtime( true ) - $start ) * 1000 );

				if ( is_wp_error( $response ) ) {
					wp_send_json_error(
						array(
							'message' => sprintf(
								/* translators: %s: error message */
								__( 'Connection failed: %s', 'mcp-ai-wpoos' ),
								$response->get_error_message()
							),
						)
					);
					return;
				}

				$response_code = wp_remote_retrieve_response_code( $response );

				if ( 200 !== $response_code ) {
					$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
					$error_message = isset( $error_body['error']['message'] ) ? $error_body['error']['message'] : sprintf(
						/* translators: %d: HTTP status code */
						__( 'API returned error code: %d', 'mcp-ai-wpoos' ),
						$response_code
					);
					wp_send_json_error( array( 'message' => $error_message ) );
					return;
				}

				wp_send_json_success(
					array(
						'message' => __( 'Baseten connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Model', 'mcp-ai-wpoos' ) => $model,
							__( 'API Endpoint', 'mcp-ai-wpoos' ) => $base_url,
							__( 'Latency', 'mcp-ai-wpoos' ) => $latency_ms . ' ms',
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Embedded LLM connection.
		 *
		 * Tests configuration for client-side WebLLM models.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_embedded( $settings ) {
			// Check if Pro version is not available (embedded requires Pro).
			if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
				wp_send_json_error( array( 'message' => __( 'Embedded LLM provider is only available in the Pro version.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			// Get effective embedded provider settings with defaults applied.
			$embedded_settings = WP_MCP_AI_Admin_Settings::get_embedded_provider_effective_settings( $settings );
			$enable_embedded   = $embedded_settings['enabled'];
			if ( empty( $enable_embedded ) ) {
				wp_send_json_error( array( 'message' => __( 'Embedded LLM provider is not enabled.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			// When the active backend is Unsloth, run the Unsloth connection test.
			if ( isset( $embedded_settings['backend'] ) && 'unsloth' === $embedded_settings['backend'] ) {
				self::test_unsloth( $settings );
				return;
			}

			try {
				// Get available WebLLM models (client-side).
				// All available models are listed. Models marked with * support function calling.
				$available_models = array(
					'Hermes-2-Pro-Llama-3-8B-q4f16_1-MLC' => __( 'Hermes 2 Pro Llama 3 8B (~4.5GB) - Recommended*', 'mcp-ai-wpoos' ),
					'Hermes-3-Llama-3.1-8B-q4f16_1-MLC'   => __( 'Hermes 3 Llama 3.1 8B (~4.9GB)*', 'mcp-ai-wpoos' ),
					'DeepSeek-R1-Distill-Llama-8B-q4f16_1-MLC' => __( 'DeepSeek R1 Distill Llama 8B (~5GB)', 'mcp-ai-wpoos' ),
					'DeepSeek-R1-Distill-Qwen-7B-q4f16_1-MLC' => __( 'DeepSeek R1 Distill Qwen 7B (~5.1GB)', 'mcp-ai-wpoos' ),
					'Qwen3-8B-q4f16_1-MLC'                => __( 'Qwen3 8B (~5GB)*', 'mcp-ai-wpoos' ),
					'Qwen2.5-7B-Instruct-q4f16_1-MLC'     => __( 'Qwen2.5 7B Instruct (~4.5GB)*', 'mcp-ai-wpoos' ),
					'Qwen3-4B-q4f16_1-MLC'                => __( 'Qwen3 4B (~2.5GB)*', 'mcp-ai-wpoos' ),
					'Phi-3.5-mini-instruct-q4f16_1-MLC'   => __( 'Phi-3.5 Mini Instruct (~2.5GB)*', 'mcp-ai-wpoos' ),
					'gemma-2-2b-it-q4f16_1-MLC'           => __( 'Gemma 2 2B Instruct (~1.9GB)', 'mcp-ai-wpoos' ),
					'Llama-3.2-3B-Instruct-q4f16_1-MLC'   => __( 'Llama 3.2 3B Instruct (~2GB)', 'mcp-ai-wpoos' ),
					'SmolLM2-1.7B-Instruct-q4f16_1-MLC'   => __( 'SmolLM2 1.7B Instruct (~1.8GB)', 'mcp-ai-wpoos' ),
					'Qwen3-1.7B-q4f16_1-MLC'              => __( 'Qwen3 1.7B (~1.1GB)*', 'mcp-ai-wpoos' ),
					'Qwen2.5-1.5B-Instruct-q4f16_1-MLC'   => __( 'Qwen2.5 1.5B Instruct (~1GB)*', 'mcp-ai-wpoos' ),
					'Llama-3.2-1B-Instruct-q4f16_1-MLC'   => __( 'Llama 3.2 1B Instruct (~800MB)', 'mcp-ai-wpoos' ),
					'Qwen3-0.6B-q4f16_1-MLC'              => __( 'Qwen3 0.6B (~400MB)', 'mcp-ai-wpoos' ),
					'Qwen2.5-0.5B-Instruct-q4f16_1-MLC'   => __( 'Qwen2.5 0.5B Instruct (~400MB)', 'mcp-ai-wpoos' ),
				);

				$model_count    = count( $available_models );
				$selected_model = isset( $settings['embedded_model'] ) ? $settings['embedded_model'] : '';

				// Get model name if a model is selected.
				$selected_model_name = __( 'Not configured', 'mcp-ai-wpoos' );
				if ( $selected_model && isset( $available_models[ $selected_model ] ) ) {
					$selected_model_name = $available_models[ $selected_model ];
				}

				wp_send_json_success(
					array(
						'message' => __( 'Embedded LLM configuration verified!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Available Models', 'mcp-ai-wpoos' )  => $model_count,
							__( 'Selected Model', 'mcp-ai-wpoos' )    => $selected_model_name,
							__( 'Model Identifier', 'mcp-ai-wpoos' )  => $selected_model ? $selected_model : __( 'None', 'mcp-ai-wpoos' ),
							__( 'Model Type', 'mcp-ai-wpoos' )        => __( 'WebLLM (Client-side)', 'mcp-ai-wpoos' ),
							__( 'Runtime', 'mcp-ai-wpoos' )           => __( 'Browser (WebGPU/WebAssembly)', 'mcp-ai-wpoos' ),
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test server-side embedded LLM (llama.cpp / GGUF) connection.
		 *
		 * Verifies that the llama-cli binary is installed and operational.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_embedded_server( $settings ) {
			if ( ! defined( 'WP_MCP_AI_PRO_VERSION' ) ) {
				wp_send_json_error( array( 'message' => __( 'Server-side embedded LLM is only available in the Pro version.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Embedded_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Embedded LLM client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client        = new WP_MCP_AI_Embedded_Client();
				$binary_status = $client->get_binary_status();

				if ( empty( $binary_status['found'] ) ) {
					wp_send_json_error(
						array(
							'message' => __( 'llama-cli binary not found. Please download the binary in Settings > NV oOS > Providers > Embedded LLM.', 'mcp-ai-wpoos' ),
							'details' => array(
								__( 'Platform', 'mcp-ai-wpoos' ) => isset( $binary_status['platform'] ) ? $binary_status['platform'] : '',
							),
						)
					);
					return;
				}

				$connection = $client->test_connection();

				if ( is_wp_error( $connection ) ) {
					wp_send_json_error( array( 'message' => $connection->get_error_message() ) );
					return;
				}

				$downloaded        = $client->get_downloaded_models();
				$model_count       = count( $downloaded );
				$available_models  = $client->get_available_models();
				$server_model_slug = isset( $settings['embedded_server_model'] ) ? $settings['embedded_server_model'] : '';
				$server_model_name = ! empty( $server_model_slug ) && isset( $available_models[ $server_model_slug ] )
					? $available_models[ $server_model_slug ]['name']
					: ( $model_count > 0 ? __( 'Auto (first downloaded)', 'mcp-ai-wpoos' ) : __( 'None', 'mcp-ai-wpoos' ) );

				wp_send_json_success(
					array(
						'message' => __( 'Server-side embedded LLM is working!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'Binary Status', 'mcp-ai-wpoos' )     => isset( $binary_status['message'] ) ? $binary_status['message'] : '',
							__( 'Platform', 'mcp-ai-wpoos' )          => isset( $binary_status['platform'] ) ? $binary_status['platform'] : '',
							__( 'Downloaded Models', 'mcp-ai-wpoos' ) => $model_count,
							__( 'Active Model', 'mcp-ai-wpoos' )      => $server_model_name,
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}

		/**
		 * Test Google Maps connection.
		 *
		 * @param array $settings Plugin settings.
		 *
		 * @throws Exception When a PHPUnit die exception must propagate
		 *                   instead of being converted into a second error
		 *                   response.
		 */
		private static function test_google_maps( $settings ) {
			$has_key = class_exists( 'WP_MCP_AI_Credential_Resolver' )
				? WP_MCP_AI_Credential_Resolver::has_credentials( 'google_maps' )
				: ! empty( $settings['google_maps_api_key'] );
			if ( ! $has_key ) {
				wp_send_json_error( array( 'message' => __( 'Google Maps API key is not configured.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			if ( ! class_exists( 'WP_MCP_AI_Google_Maps_Client' ) ) {
				wp_send_json_error( array( 'message' => __( 'Google Maps client class not found.', 'mcp-ai-wpoos' ) ) );
				return;
			}

			try {
				$client = new WP_MCP_AI_Google_Maps_Client();

				// Test with a simple geocoding request to a well-known location.
				$result = $client->geocode( 'New York City, NY, USA' );

				if ( is_wp_error( $result ) ) {
					wp_send_json_error( array( 'message' => $result->get_error_message() ) );
					return;
				}

				// Check if we got results.
				$results_count = isset( $result['results'] ) ? count( $result['results'] ) : 0;

				wp_send_json_success(
					array(
						'message' => __( 'Google Maps connection successful!', 'mcp-ai-wpoos' ),
						'details' => array(
							__( 'API Status', 'mcp-ai-wpoos' )     => __( 'Valid', 'mcp-ai-wpoos' ),
							__( 'Test Results', 'mcp-ai-wpoos' )   => $results_count > 0 ? __( 'Geocoding works', 'mcp-ai-wpoos' ) : __( 'No results', 'mcp-ai-wpoos' ),
							__( 'Results Found', 'mcp-ai-wpoos' ) => $results_count,
						),
					)
				);
			} catch ( Exception $e ) {
				// Under PHPUnit, wp_send_json_*() terminates via a throwable
				// WPDieException; converting that into a second error response
				// would double-die and corrupt the AJAX test harness buffers.
				if ( self::is_test_die_exception( $e ) ) {
					throw $e;
				}
				wp_send_json_error(
					array(
						'message' => sprintf(
							/* translators: %s: error message */
							__( 'Test failed: %s', 'mcp-ai-wpoos' ),
							$e->getMessage()
						),
					)
				);
			}
		}
	}

	// Initialize the diagnostic page.
	WP_MCP_AI_Provider_Diagnostics::init();
}
