<?php
/**
 * Admin Settings Base for NV oOS.
 *
 * Handles core settings registration and management.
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

if ( ! class_exists( 'WP_MCP_AI_Admin_Settings_Base' ) ) {
	/**
	 * Core settings registration and management.
	 */
	class WP_MCP_AI_Admin_Settings_Base {
		const DEFAULT_MEMORY_MAX_FILE_BYTES  = 5242880; // 5 MB.
		const MASKED_SECRET_PLACEHOLDER      = '**************';
		const OPTION_NAME                    = 'wp_mcp_ai_settings';
		const CREDENTIALS_OPTION_NAME        = 'wp_mcp_ai_credentials';
		const SETTINGS_GROUP                 = 'wp_mcp_ai_settings_group';
		const PAGE_SLUG                      = 'wp-mcp-ai-settings';
		const SIMPLE_JWT_LOGIN_PLUGIN        = 'simple-jwt-login/simple-jwt-login.php';
		const GMAIL_OAUTH_SCOPE              = 'https://www.googleapis.com/auth/gmail.readonly';
		const GMAIL_OAUTH_AUTHORIZE_ENDPOINT = 'https://accounts.google.com/o/oauth2/v2/auth';
		const GMAIL_OAUTH_TOKEN_ENDPOINT     = 'https://oauth2.googleapis.com/token';
		const GMAIL_PROFILE_ENDPOINT         = 'https://gmail.googleapis.com/gmail/v1/users/me/profile';

		/**
		 * Cached settings for the current request.
		 *
		 * @var array|null
		 */
		private static $settings_cache = null;

		/**
		 * Sanitize settings before saving.
		 *
		 * NOTE: This method is kept for backward compatibility but should NOT be used
		 * as a WordPress sanitize_callback. The Settings Dashboard handles registration
		 * with subtab-aware sanitization. This method is only for legacy code or
		 * programmatic sanitization needs.
		 *
		 * @param array $settings Raw settings input.
		 * @return array Sanitized settings.
		 */
		public function sanitize_settings( $settings ) {
			if ( ! is_array( $settings ) ) {
				return array();
			}

			$sanitized = array();
			$defaults  = self::get_default_settings();
			$current   = get_option( self::OPTION_NAME, array() );

			foreach ( $defaults as $key => $default_value ) {
				// If key is not present in submitted settings, preserve existing value or use default.
				if ( ! isset( $settings[ $key ] ) ) {
					// For boolean defaults (checkboxes), preserve existing value instead of forcing to false.
					// This prevents checkboxes from other tabs/sections from being incorrectly unchecked
					// when saving settings from a different tab.
					if ( is_bool( $default_value ) ) {
						$sanitized[ $key ] = isset( $current[ $key ] ) ? (bool) $current[ $key ] : false;
					} else {
						// For other types, preserve existing value or use default.
						$sanitized[ $key ] = isset( $current[ $key ] ) ? $current[ $key ] : $default_value;
					}
					continue;
				}

				$value = $settings[ $key ];

				// Sanitize based on key patterns and types.
				// Note: strpos() retained here; str_contains() is available at the 8.1 floor.
				if ( self::is_sensitive_setting_key( $key ) ) {
					$current_value     = isset( $current[ $key ] ) ? $current[ $key ] : '';
					$sanitized[ $key ] = self::sanitize_sensitive_setting_value( $value, $current_value );
				} elseif ( false !== strpos( $key, '_email' ) ) {
					$sanitized[ $key ] = sanitize_email( $value );
				} elseif ( false !== strpos( $key, '_url' ) || false !== strpos( $key, '_endpoint' ) ) {
					$sanitized[ $key ] = esc_url_raw( $value );
				} elseif ( false !== strpos( $key, '_model' ) ) {
					$sanitized[ $key ] = sanitize_text_field( $value );
				} elseif ( is_bool( $default_value ) ) {
					$sanitized[ $key ] = ! empty( $value );
				} elseif ( is_int( $default_value ) ) {
					$sanitized[ $key ] = absint( $value );
				} elseif ( is_array( $default_value ) ) {
					$sanitized[ $key ] = is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : array();
				} else {
					$sanitized[ $key ] = sanitize_text_field( $value );
				}
			}

			// Mesh peer sites special handling.
			if ( isset( $settings['mesh_peer_sites'] ) ) {
				$sanitized['mesh_peer_sites'] = $this->sanitize_mesh_peer_sites( $settings['mesh_peer_sites'] );
			}

			// Provider priority list special handling.
			if ( isset( $settings['provider_priority_list'] ) ) {
				$sanitized['provider_priority_list'] = $this->sanitize_provider_priority_list( $settings['provider_priority_list'] );
			}

			// Generate mesh API key if needed.
			// Key should be generated when mesh computing OR either federation setting is enabled.
			$needs_mesh_key = ( isset( $settings['enable_mesh'] ) && ! empty( $settings['enable_mesh'] ) ) ||
								( isset( $settings['enable_federation'] ) && ! empty( $settings['enable_federation'] ) ) ||
								( isset( $settings['enable_federation_directory'] ) && ! empty( $settings['enable_federation_directory'] ) );

			if ( $needs_mesh_key ) {
				if ( empty( $sanitized['mesh_inbound_api_key'] ) ) {
					$sanitized['mesh_inbound_api_key'] = $this->generate_mesh_api_key();
				}
			}

			/**
			 * Filter sanitized settings before saving.
			 *
			 * Allows third-party plugins and extensions to modify or inject settings.
			 *
			 * @since 1.0.0
			 *
			 * @param array $sanitized Sanitized settings array.
			 * @param array $settings  Raw input settings array.
			 */
			$sanitized = apply_filters( 'wp_mcp_ai_admin_settings_sanitize', $sanitized, $settings );

			// Clear settings cache.
			self::reset_settings_cache();

			return $sanitized;
		}

		/**
		 * Generate a secure random API key for mesh networking.
		 *
		 * @return string
		 */
		private function generate_mesh_api_key() {
			return 'mesh_' . bin2hex( random_bytes( 32 ) );
		}

		/**
		 * Sanitize mesh peer sites array.
		 *
		 * @param array $peer_sites Raw peer sites data.
		 * @return array Sanitized peer sites.
		 */
		private function sanitize_mesh_peer_sites( $peer_sites ) {
			if ( ! is_array( $peer_sites ) ) {
				return array();
			}

			$sanitized = array();

			foreach ( $peer_sites as $peer ) {
				if ( ! is_array( $peer ) ) {
					continue;
				}

				$sanitized_peer = array(
					'url'     => isset( $peer['url'] ) ? esc_url_raw( $peer['url'] ) : '',
					'api_key' => isset( $peer['api_key'] ) ? sanitize_text_field( $peer['api_key'] ) : '',
					'name'    => isset( $peer['name'] ) ? sanitize_text_field( $peer['name'] ) : '',
					'enabled' => ! empty( $peer['enabled'] ),
				);

				if ( ! empty( $sanitized_peer['url'] ) && ! empty( $sanitized_peer['api_key'] ) ) {
					$sanitized[] = $sanitized_peer;
				}
			}

			return $sanitized;
		}

		/**
		 * Sanitize provider priority list.
		 *
		 * Ensures the list only contains valid provider keys and removes duplicates.
		 *
		 * @param mixed $priority_list The provider priority list to sanitize.
		 * @return array Sanitized provider priority list.
		 */
		private function sanitize_provider_priority_list( $priority_list ) {
			// Get available providers dynamically from Model Config.
			$available_providers = array( 'openai', 'anthropic', 'gemini', 'huggingface', 'nvidia', 'deepseek', 'openrouter', 'digitalocean', 'kimi', 'baseten', 'ollama', 'lm_studio', 'cloudflare', 'embedded' );
			if ( class_exists( 'WP_MCP_AI_Model_Config' ) ) {
				$configured_providers = WP_MCP_AI_Model_Config::get_all_provider_slugs();
				if ( ! empty( $configured_providers ) ) {
					$available_providers = $configured_providers;
				}
			}

			if ( ! is_array( $priority_list ) ) {
				return $available_providers;
			}

			$sanitized = array();
			$seen      = array();

			foreach ( $priority_list as $provider ) {
				$provider = sanitize_key( $provider );

				// Only include valid providers that haven't been added yet.
				if ( in_array( $provider, $available_providers, true ) && ! in_array( $provider, $seen, true ) ) {
					$sanitized[] = $provider;
					$seen[]      = $provider;
				}
			}

			// Ensure all available providers are in the list (add missing ones at the end).
			foreach ( $available_providers as $provider ) {
				if ( ! in_array( $provider, $sanitized, true ) ) {
					$sanitized[] = $provider;
				}
			}

			return $sanitized;
		}

		/**
		 * Get all settings with defaults.
		 *
		 * @return array
		 */
		public static function get_settings() {
			if ( null !== self::$settings_cache ) {
				return self::$settings_cache;
			}

			$defaults    = self::get_default_settings();
			$saved       = get_option( self::OPTION_NAME, array() );
			$credentials = get_option( self::CREDENTIALS_OPTION_NAME, array() );

			if ( ! is_array( $saved ) ) {
				$saved = array();
			}
			if ( ! is_array( $credentials ) ) {
				$credentials = array();
			}

			// Merge credentials from the separate non-autoload option.
			// Credentials take precedence for keys present in both — they are
			// the canonical source for secrets. This single merge point means
			// every consumer (save, export, import, credential resolver) gets
			// the complete merged settings without knowing about the split.
			if ( count( $credentials ) > 0 ) {
				foreach ( $credentials as $cred_key => $cred_value ) {
					// An empty credential entry must never shadow a real value in
					// the settings option (older migrations copied empty defaults
					// into wp_mcp_ai_credentials).
					if ( ( '' === $cred_value || null === $cred_value )
						&& array_key_exists( $cred_key, $saved )
						&& '' !== $saved[ $cred_key ]
						&& null !== $saved[ $cred_key ]
					) {
						continue;
					}

					$saved[ $cred_key ] = $cred_value;
				}
			}

			$settings = wp_parse_args( $saved, $defaults );

			foreach ( $settings as $key => $val ) {
				if ( self::is_sensitive_setting_key( $key ) ) {
					$settings[ $key ] = self::maybe_decrypt_sensitive_setting_value( $val );
				}
			}

			// Ensure chat_colors is properly merged.
			if ( ! isset( $settings['chat_colors'] ) || ! is_array( $settings['chat_colors'] ) ) {
				$settings['chat_colors'] = self::get_default_chat_colors();
			} else {
				$settings['chat_colors'] = array_merge( self::get_default_chat_colors(), $settings['chat_colors'] );
			}

			self::$settings_cache = $settings;

			return $settings;
		}

		/**
		 * Reset the settings cache.
		 */
		public static function reset_settings_cache() {
			self::$settings_cache = null;
		}

		/**
		 * Determine whether a setting key stores sensitive credentials.
		 *
		 * @param string $key Setting key.
		 * @return bool
		 */
		public static function is_sensitive_setting_key( $key ) {
			return in_array( $key, self::get_sensitive_fields(), true )
				|| false !== strpos( $key, '_api_key' )
				|| false !== strpos( $key, '_api_token' )
				|| false !== strpos( $key, '_secret' )
				|| false !== strpos( $key, '_refresh_token' );
		}

		/**
		 * Sanitize and encrypt a sensitive setting value.
		 *
		 * @param mixed  $value         Submitted value.
		 * @param string $current_value Existing stored value.
		 * @return string
		 */
		public static function sanitize_sensitive_setting_value( $value, $current_value = '' ) {
			$sanitized_value = sanitize_text_field( $value );

			if ( self::MASKED_SECRET_PLACEHOLDER === $sanitized_value ) {
				return is_string( $current_value ) ? $current_value : '';
			}

			if ( '' === $sanitized_value || ! class_exists( 'WP_MCP_AI_Encryption' ) ) {
				return $sanitized_value;
			}

			$encrypted_value = WP_MCP_AI_Encryption::encrypt( $sanitized_value );

			if ( false !== $encrypted_value && '' !== $encrypted_value ) {
				return $encrypted_value;
			}

			return $sanitized_value;
		}

		/**
		 * Decrypt a sensitive setting value when possible.
		 *
		 * @param mixed $value Stored value.
		 * @return mixed
		 */
		public static function maybe_decrypt_sensitive_setting_value( $value ) {
			if ( empty( $value ) || ! is_string( $value ) || ! class_exists( 'WP_MCP_AI_Encryption' ) ) {
				return $value;
			}

			$decrypted_value = WP_MCP_AI_Encryption::decrypt( $value );

			if ( false !== $decrypted_value ) {
				return $decrypted_value;
			}

			return $value;
		}

		/**
		 * Return the masked placeholder for a saved sensitive value.
		 *
		 * Handles both plaintext and encrypted (v2: base64) stored values.
		 * When the value is non-empty (or is an encrypted payload), the placeholder
		 * is returned so the raw secret never appears in UI output.
		 *
		 * @param mixed $value Stored value (may be encrypted or plaintext).
		 * @return string
		 */
		public static function mask_sensitive_setting_value( $value ) {
			// Treat the value as non-empty when it is a non-empty string.
			// Use strlen() rather than empty() so that "0" is treated as a
			// real secret value rather than being silently dropped.
			if ( ! is_string( $value ) || 0 === strlen( $value ) ) {
				return '';
			}

			return self::MASKED_SECRET_PLACEHOLDER;
		}

		/**
		 * Get the list of sensitive fields that should be encrypted.
		 *
		 * @return array
		 */
		public static function get_sensitive_fields() {
			return array(
				'openai_api_key',
				'gemini_api_key',
				'google_maps_api_key',
				'lm_studio_api_key',
				'unsloth_api_key',
				'brave_search_api_key',
				'tavily_api_key',
				'exa_api_key',
				'perplexity_api_key',
				'mubert_api_key',
				'ita_tariff_api_key',
				'crawl4ai_api_key',
				'cloudflare_api_token',
				'nvidia_api_key',
				'cloudways_api_key',
				'cloudways_access_token',
				'mailjet_api_key',
				'mailjet_api_secret',
				'brevo_api_key',
				'brevo_webhook_secret',
				'mailgun_api_key',
				'quickbooks_api_key',
				'gmail_client_secret',
				'gmail_refresh_token',
				'auth0_management_client_secret',
				'mesh_inbound_api_key',
				'digitalocean_api_key',
				'isams_api_key',
				'isams_api_secret',
				'webchat_api_key',
				'socs_api_key',
				'yahoo_client_secret',
				'google_drive_client_secret',
				'google_drive_refresh_token',
				'google_calendar_client_secret',
				'google_calendar_refresh_token',
				'kimi_api_key',
				'anthropic_api_key',
				'huggingface_api_key',
				'higgsfield_api_key_id',
				'higgsfield_api_key_secret',
			);
		}

		/**
		 * Returns the option defaults.
		 *
		 * @return array
		 */
		public static function get_default_settings() {
			// Get dynamic provider list from Model Config.
			$provider_list = array( 'openai', 'anthropic', 'gemini', 'huggingface', 'nvidia', 'deepseek', 'openrouter', 'digitalocean', 'kimi', 'baseten', 'ollama', 'lm_studio', 'unsloth', 'cloudflare', 'embedded' );
			if ( class_exists( 'WP_MCP_AI_Model_Config' ) ) {
				$configured_providers = WP_MCP_AI_Model_Config::get_all_provider_slugs();
				if ( ! empty( $configured_providers ) ) {
					$provider_list = $configured_providers;
				}
			}

			return array(
				// ── General tab defaults ──
				'openai_api_key'                        => '',
				'openai_api_key_type'                   => 'standard',
				'openai_project_id'                     => '',
				'openai_base_url'                       => '',
				'gemini_api_key'                        => '',
				'gemini_api_key_type'                   => 'standard',
				'gemini_base_url'                       => '',
				'higgsfield_api_key_id'                 => '',
				'higgsfield_api_key_secret'             => '',
				'higgsfield_video_resolution'           => '720p',
				'higgsfield_video_aspect_ratio'         => '16:9',
				'higgsfield_video_duration'             => 5,
				'higgsfield_video_generate_audio'       => true,
				'anthropic_api_key_type'                => 'standard',
				'anthropic_base_url'                    => '',
				'ollama_endpoint_url'                   => '',
				'ollama_model'                          => '',
				'ollama_use_openai_compatible_endpoint' => false,
				'lm_studio_endpoint_url'                => '',
				'lm_studio_model'                       => '',
				'lm_studio_api_key'                     => '',
				'lm_studio_use_native_api'              => false,
				'unsloth_endpoint_url'                  => '',
				'unsloth_model'                         => '',
				'unsloth_api_key'                       => '',
				'unsloth_thinking_mode'                 => 'auto',
				'enable_unsloth'                        => false,
				'default_assistant'                     => 0,
				'enable_logging'                        => false,
				'markup_enabled'                        => true,
				'default_model'                         => 'gpt-6.2-sol',
				'default_gemini_model'                  => 'gemini-3.8-flash',
				'default_provider'                      => 'openai',
				'provider_priority_list'                => $provider_list,
				'web_search_provider'                   => 'duckduckgo',
				'brave_search_api_key'                  => '',
				'tavily_api_key'                        => '',
				'exa_api_key'                           => '',
				'perplexity_api_key'                    => '',
				'gemini_thinking_budget_tokens'         => 0,
				'google_maps_api_key'                   => '',
				'ita_tariff_api_key'                    => '',
				'request_timeout'                       => 200,
				'sse_offload_elapsed_seconds'           => 110,
				'memory_max_file_bytes'                 => self::DEFAULT_MEMORY_MAX_FILE_BYTES,
				'auth0_domain'                          => '',
				'auth0_audience'                        => '',
				'auth0_required_scope'                  => '',
				'enable_auth0_github_bridge'            => false,
				'auth0_management_client_id'            => '',
				'auth0_management_client_secret'        => '',
				'enable_wordpress_gravatar_bridge'      => false,
				'wordpress_gravatar_userinfo_endpoint'  => '',
				'enable_simple_jwt_login'               => false,
				'require_confirm_destructive_ops'       => true,
				// Chat Profile system (2.2.0, proposal 015) — read-only mode.
				'chat_profile_enabled'                  => true,
				'default_chat_profile'                  => 'write',
				'guest_chat_profile'                    => 'read-only',
				'delete_on_uninstall'                   => false,
				'crawl4ai_base_url'                     => '',
				'crawl4ai_api_key'                      => '',
				'cloudflare_api_token'                  => '',
				'cloudflare_account_id'                 => '',
				'cloudflare_model'                      => '@cf/meta/llama-4-scout-17b-16e-instruct',
				'cloudflare_image_model'                => '@cf/black-forest-labs/flux-2-dev',
				'cloudflare_image_width'                => 1024,
				'cloudflare_image_height'               => 1024,
				'cloudflare_image_num_steps'            => 20,
				'cloudflare_image_guidance'             => 7.5,
				'cloudflare_zone_id'                    => '',
				'enable_varnish_purge'                  => false,
				'cloudways_email'                       => '',
				'cloudways_api_key'                     => '',
				'cloudways_server_id'                   => '',
				'cloudways_app_id'                      => '',
				// Hugging Face Provider settings.
				'enable_huggingface'                    => false,
				'huggingface_api_key'                   => '',
				'huggingface_endpoint_url'              => 'https://router.huggingface.co/v1',
				'huggingface_model'                     => '',
				// Hugging Face Datasets settings.
				'enable_huggingface_datasets'           => true,
				'huggingface_datasets_api_token'        => '',
				'huggingface_datasets_cache_ttl'        => 3600,
				'huggingface_datasets_default_limit'    => 10,
				// NVIDIA NIM Provider settings.
				'enable_nvidia'                         => false,
				'nvidia_api_key'                        => '',
				'nvidia_endpoint_url'                   => 'https://integrate.api.nvidia.com/v1',
				'nvidia_model'                          => 'nvidia/nemotron-3-nano-30b-a3b',
				// RabbitMQ settings (Cloudways integration).
				'rabbitmq_enabled'                      => false,
				'rabbitmq_host'                         => 'localhost',
				'rabbitmq_port'                         => 5672,
				'rabbitmq_username'                     => 'guest',
				'rabbitmq_password'                     => '',
				'rabbitmq_vhost'                        => '/',
				'rabbitmq_queue_prefix'                 => 'wp_mcp_ai',
				'rabbitmq_priority_queues'              => true,
				'rabbitmq_parallel_execution'           => false,
				'rabbitmq_worker_timeout'               => 300,
				'rabbitmq_max_retries'                  => 3,
				'rabbitmq_retry_delay'                  => 1000,
				'rabbitmq_dead_letter_enabled'          => true,
				'rabbitmq_dead_letter_ttl'              => 86400,
				'queue_worker_dedicated'                => false,
				'mailjet_api_key'                       => '',
				'mailjet_api_secret'                    => '',
				'mailjet_from_email'                    => '',
				'mailjet_from_name'                     => '',
				'mailjet_webhook_secret'                => '',
				'brevo_api_key'                         => '',
				'brevo_from_email'                      => '',
				'brevo_from_name'                       => '',
				'brevo_webhook_secret'                  => '',
				'mailgun_api_key'                       => '',
				'mailgun_domain'                        => '',
				'mailgun_region'                        => 'us',
				'mailgun_from_email'                    => '',
				'mailgun_from_name'                     => '',
				'removebg_api_key'                      => '',
				'quickbooks_company_id'                 => '',
				'quickbooks_api_key'                    => '',
				'quickbooks_client_id'                  => '',
				'quickbooks_client_secret'              => '',
				'google_analytics_property_id'          => '',
				'google_analytics_credentials'          => '',
				'google_analytics_credentials_json'     => '',
				'meta_access_token'                     => '',
				'meta_app_id'                           => '',
				'meta_app_secret'                       => '',
				'meta_business_account_id'              => '',
				'tiktok_access_token'                   => '',
				'tiktok_client_key'                     => '',
				'tiktok_client_secret'                  => '',
				'gmail_client_id'                       => '',
				'gmail_client_secret'                   => '',
				'gmail_refresh_token'                   => '',
				'gmail_user_email'                      => '',
				'google_drive_client_id'                => '',
				'google_drive_client_secret'            => '',
				'google_drive_refresh_token'            => '',
				'google_drive_user_email'               => '',
				'google_calendar_client_id'             => '',
				'google_calendar_client_secret'         => '',
				'google_calendar_refresh_token'         => '',
				'google_calendar_user_email'            => '',
				'google_calendar_granted_scopes'        => '',
				'google_calendar_scope_profile'         => 'minimal',
				'google_calendar_default_calendar_id'   => 'primary',
				'google_calendar_timezone'              => '',
				'github_client_id'                      => '',
				'github_client_secret'                  => '',
				'github_access_token'                   => '',
				'github_username'                       => '',
				'group_email_capability'                => 'publish_posts',
				'group_email_max_recipients'            => 100,
				'openai_image_model'                    => 'gpt-image-2.6-sunburst',
				'openai_image_size'                     => '1024x1024',
				'openai_image_quality'                  => 'medium',
				'openai_image_response_format'          => 'url',
				'openai_speech_model'                   => 'gpt-4o-mini-tts',
				'openai_speech_voice'                   => 'alloy',
				'openai_speech_format'                  => 'mp3',
				'sinhala_speech_provider'               => 'speechgen',
				'sinhala_speechgen_token'               => '',
				'sinhala_speechgen_endpoint'            => '',
				'sinhala_huggingface_model'             => 'facebook/mms-tts-sin',
				'sinhala_custom_endpoint'               => '',
				'openai_transcribe_model'               => 'gpt-transcribe',
				'openai_transcribe_response_format'     => 'verbose_json',
				'openai_transcribe_language'            => '',
				'openai_transcribe_temperature'         => '',
				'openai_embedding_model'                => 'text-embedding-3-small',
				'gemini_image_model'                    => 'gemini-nano-banana-2.1',
				'gemini_image_aspect_ratio'             => '1:1',
				'gemini_image_mime_type'                => 'image/png',
				'max_history_messages'                  => 8,
				'context_strategy'                      => 'sliding_window', // Accepts: sliding_window, bme, or bme_rag.
				'end_window_size'                       => 10,
				'summary_trigger_count'                 => 30,
				'summary_trigger_tokens'                => 0, // Zero means use count-based trigger; positive values enable token-based triggering.
				'summary_model'                         => '', // Empty means use the assistant model; otherwise a model slug.
				'summary_max_tokens'                    => 500,
				'tool_result_summarize_threshold'       => 2000,
				'chat_colors'                           => self::get_default_chat_colors(),
				'allowed_image_mimes'                   => array(),
				'allowed_file_mimes'                    => array(),
				// Chat Client Section settings.
				// `auto` is the honest default: it preserves the long-standing rendering
				// behaviour (a saved visitor choice, else prefers-color-scheme) now that
				// the setting actually reaches the client. A default of `light` would
				// silently pin every un-configured site to light mode on upgrade.
				'chat_theme'                            => 'auto',
				'chat_primary_color'                    => '',
				'chat_user_bubble_color'                => '',
				'chat_assistant_bubble_color'           => '',
				'chat_border_radius'                    => 12,
				'chat_font_size'                        => 14,
				'chat_show_timestamps'                  => true,
				'chat_show_avatars'                     => true,
				'chat_compact_mode'                     => false,
				'chat_max_history_display'              => 50,
				'chat_message_delay'                    => 300,
				'chat_enable_typing_indicator'          => true,
				'chat_auto_scroll'                      => true,
				'chat_enable_markdown'                  => true,
				'chat_enable_code_highlighting'         => true,
				'chat_persist_history'                  => true,
				'chat_welcome_message'                  => '',
				'chat_placeholder_text'                 => '',
				'chat_send_button_text'                 => '',
				'show_usage_costs'                      => false,
				'show_capability_flags'                 => false,
				'chat_enable_copy_button'               => true,
				'chat_enable_save_button'               => true,
				'chat_enable_delete_button'             => true,
				'chat_enable_speech_button'             => true,
				'chat_enable_transcribe_button'         => true,
				'chat_enable_file_upload'               => true,
				'chat_enable_tool_shortcuts'            => true,
				'chat_enable_search'                    => true,
				'chat_enable_export'                    => true,
				'chat_enable_regenerate'                => true,
				'chat_allowed_file_types'               => '',
				'chat_max_file_size_mb'                 => 10,
				'chat_inline_image_optimization'        => true,
				'chat_preset_applied'                   => '',
				'chat_llm_sanitize_level'               => 'moderate',
				'chat_llm_max_response_length'          => 0,
				'chat_llm_show_3_results_buttons'       => false,
				'chat_llm_result_button_1_label'        => '',
				'chat_llm_result_button_1_prompt'       => '',
				'chat_llm_result_button_2_label'        => '',
				'chat_llm_result_button_2_prompt'       => '',
				'chat_llm_result_button_3_label'        => '',
				'chat_llm_result_button_3_prompt'       => '',
				'rest_enable_assistant_list'            => true,
				'rest_enable_assistant_create'          => false,
				'rest_enable_assistant_delete'          => false,
				'sse_enable_post_method'                => false,
				'enable_high_token_model_switch'        => true,
				'high_token_fallback_model'             => 'gemini-3.5-flash-lite',
				'openai_fallback_model'                 => '',
				'anthropic_fallback_model'              => '',
				'gemini_fallback_model'                 => '',
				// ── Security defaults (defence-in-depth) ──
				'enable_rate_limiting'                  => true,
				'rate_limit_requests'                   => 300,
				'rate_limit_window'                     => 3600,
				'rate_limit_by'                         => 'user_id',
				'tool_rate_limit_max'                   => 300,
				'tool_rate_limit_window'                => 60,
				'tool_rate_limit_exempt_tokens'         => true,
				'mcp_require_assistant_scope'           => false,
				'enable_ip_whitelist'                   => false,
				'enable_ip_blacklist'                   => false,
				'require_https'                         => false,
				'enable_security_audit_log'             => true,
				'cors_allow_origin'                     => 'site',
				'cors_allowed_origins'                  => '',
				'mcp_app_allowed_hosts'                 => '',
				// ── Response confidence (Proposal 198, WS1) ──
				// Off by default; enable in shadow mode before per-assistant opt-in.
				'enable_response_confidence'            => false,
				'cascade_confidence_mode'               => 'validator',
				// ── Provider failover (Proposal 017, Wave 3) ──
				'enable_provider_failover'              => false,
				'provider_failover_priority'            => array( 'gemini', 'anthropic', 'openrouter', 'openai' ),
				'provider_health_threshold'             => -10,
				// ── Capacity-aware routing (Proposal 017, Wave 2) ──
				'enable_capacity_aware_routing'         => true,
				// ── SSE stream tuning (Proposal 017, Wave 3) ──
				'sse_max_duration_seconds'              => 120,
				'enable_mesh'                           => false,
				'mesh_inbound_api_key'                  => '',
				'mesh_peer_sites'                       => array(),
				'enable_federation'                     => false,
				'enable_federation_directory'           => false,
				'federation_regions'                    => 'global',
				'federation_data_tags'                  => '',
				'federation_qps'                        => 5,
				'federation_burst'                      => 10,
				'federation_jwks_keys'                  => array(),
				'federation_price_hints'                => array(),
				// A2A Protocol settings.
				'enable_a2a_server'                     => false,
				'a2a_exposed_assistants'                => array(),
				'a2a_enable_push_notifications'         => false,
				'enable_a2a_client'                     => false,
				'a2a_default_auth_type'                 => 'none',
				'a2a_default_auth_token'                => '',
				// Orchestration Layer settings - defaults match "Balanced" preset.
				'orchestration_preset'                  => 'custom',
				'enable_budget_management'              => true,
				'enable_predictive_optimization'        => true,
				'enable_capability_gating'              => true,
				'enable_cron_orchestration'             => true,
				'enable_auto_async_execution'           => true,
				'cron_job_retention_period'             => '24',
				'memory_warning_threshold'              => 70,
				'memory_critical_threshold'             => 85,
				'error_rate_warning_threshold'          => 5,
				'error_rate_critical_threshold'         => 10,
				'high_priority_budget'                  => 100,
				'medium_priority_budget'                => 75,
				'low_priority_budget'                   => 50,
				'critical_health_reduction'             => 50,
				'warning_health_reduction'              => 75,
				'low_tier_max_tokens'                   => 2000,
				'medium_tier_max_tokens'                => 8000,
				'high_tier_max_tokens'                  => 32000,
				'prediction_confidence_threshold'       => 40,
				'prediction_safety_buffer'              => 15,
				'use_ts_build'                          => false,

				// ── Voice & Realtime Settings ──────────────────────────────
				'voice_mode'                            => 'chained',
				'voice_realtime_provider'               => 'openai',
				'voice_auto_play'                       => false,
				'voice_interruptions'                   => true,
				'enable_voice_activity_detection'       => true,
				'vad_silence_threshold'                 => 700,
				'vad_min_speech_duration'               => 300,
				'vad_audio_threshold'                   => -50,
				'vad_prefix_padding_ms'                 => 300,
				'openai_realtime_model'                 => 'gpt-realtime-2.1',
				'openai_realtime_voice'                 => 'marin',
				'realtime_reasoning_effort'             => 'low',
				'realtime_preambles_enabled'            => true,
				'voice_realtime_transport'              => 'webrtc',
				'realtime_translate_input_lang'         => 'en',
				'realtime_translate_output_lang'        => 'es',
				'realtime_whisper_latency_delay'        => 1.0,
				'realtime_safety_identifier_enabled'    => false,
				'gemini_live_model'                     => 'gemini-4-live',
				'gemini_live_voice'                     => 'Puck',
				'chat_enable_voice_chat_button'         => true,

				// ── Embedded Voice & STT Settings ─────────────────────────
				'embedded_stt_backend'                  => 'whisper_cpp_wasm',
				'embedded_stt_model'                    => 'tiny.en',

				// ── Transparency & Compliance (Proposal 017) ───────────────────
				// EU AI Act Article 50 · India IT Rules 2026 (SGI) · CA SB 942
				'enable_ai_disclosure'                  => true,
				'ai_disclosure_message'                 => '',
				'ai_disclosure_position'                => 'banner',
				'enable_consent_modal'                  => true,
				'consent_message'                       => '',
				'enable_transparency_headers'           => true,
				'enable_generation_logging'             => true,
				'generation_log_retention_days'         => 365,
			);
		}

		/**
		 * Get default chat colors configuration.
		 *
		 * @return array
		 */
		public static function get_default_chat_colors() {
			$color_definitions = self::get_chat_color_definitions();
			$defaults          = array();

			foreach ( $color_definitions as $key => $definition ) {
				$defaults[ $key ] = $definition['default'];
			}

			return $defaults;
		}

		/**
		 * Returns metadata about configurable chat colors.
		 *
		 * @return array
		 */
		public static function get_chat_color_definitions() {
			// Delegate to main admin settings class if it exists and has the full definitions.
			if ( class_exists( 'WP_MCP_AI_Admin_Settings' ) && method_exists( 'WP_MCP_AI_Admin_Settings', 'get_chat_color_definitions' ) ) {
				return WP_MCP_AI_Admin_Settings::get_chat_color_definitions();
			}

			// Fallback to basic definitions (this should not happen in practice).
			return array(
				'container-border'     => array(
					'label'       => __( 'Container border', 'mcp-ai-wpoos' ),
					'group'       => 'container',
					'default'     => '#d5d5d5',
					'format'      => 'hex',
					'description' => __( 'Border surrounding the chat interface.', 'mcp-ai-wpoos' ),
				),
				'container-background' => array(
					'label'       => __( 'Container background', 'mcp-ai-wpoos' ),
					'group'       => 'container',
					'default'     => '#fff',
					'format'      => 'hex',
					'description' => __( 'Main background color for the chat container.', 'mcp-ai-wpoos' ),
				),
			);
		}

		/**
		 * Apply memory max file bytes filter.
		 *
		 * @param int $max_bytes Current max bytes.
		 * @param int $attachment_id Attachment ID.
		 * @return int Filtered max bytes.
		 */
		public function filter_memory_max_file_bytes( $max_bytes, $attachment_id ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Parameter required by hook or interface signature but not used in this implementation.
			$settings = self::get_settings();
			if ( isset( $settings['memory_max_file_bytes'] ) && $settings['memory_max_file_bytes'] > 0 ) {
				return absint( $settings['memory_max_file_bytes'] );
			}
			return $max_bytes;
		}
	}
}
