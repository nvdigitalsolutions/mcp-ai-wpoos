<?php
/**
 * Onboarding Provider Capability Probe.
 *
 * Validates authentication and the capabilities a blueprint actually needs:
 * chat, tool calling, embeddings, and model availability. Expensive modalities
 * are reported from provider metadata rather than billed during onboarding.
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

if ( ! class_exists( 'WP_MCP_AI_Onboarding_Provider_Probe' ) ) {

	/**
	 * Probes configured AI providers.
	 */
	class WP_MCP_AI_Onboarding_Provider_Probe {

		/**
		 * Probe cache transient prefix.
		 */
		const CACHE_PREFIX = 'wp_mcp_ai_onboarding_probe_';

		/**
		 * Cache TTL in seconds.
		 */
		const CACHE_TTL = 300;

		/**
		 * Probe a provider.
		 *
		 * @param string $provider Provider slug.
		 * @param bool   $force    Bypass the cache.
		 * @return array
		 */
		public static function probe( $provider, $force = false ) {
			$provider = sanitize_key( $provider );
			$settings = get_option( 'wp_mcp_ai_settings', array() );
			$config   = self::get_provider_config( $provider, $settings );

			if ( is_wp_error( $config ) ) {
				return self::error_result( $provider, $config->get_error_code(), $config->get_error_message() );
			}

			$cache_key = self::CACHE_PREFIX . md5( $provider . '|' . $config['base'] . '|' . md5( $config['key'] ) . '|' . $config['model'] );
			if ( ! $force ) {
				$cached = get_transient( $cache_key );
				if ( is_array( $cached ) ) {
					$cached['cached'] = true;
					return $cached;
				}
			}

			switch ( $config['kind'] ) {
				case 'openai_compatible':
					$result = self::probe_openai_compatible( $provider, $config );
					break;
				case 'anthropic':
					$result = self::probe_anthropic( $provider, $config );
					break;
				case 'gemini':
					$result = self::probe_gemini( $provider, $config );
					break;
				case 'ollama':
					$result = self::probe_ollama( $provider, $config );
					break;
				case 'cloudflare':
					$result = self::probe_cloudflare( $provider, $config );
					break;
				default:
					$result = self::error_result( $provider, 'unsupported_provider', __( 'This provider cannot be probed automatically yet.', 'mcp-ai-wpoos' ) );
					break;
			}

			/**
			 * Filter a provider probe result.
			 *
			 * @param array  $result   Probe result.
			 * @param string $provider Provider slug.
			 * @param array  $config   Provider configuration.
			 */
			$result           = apply_filters( 'wp_mcp_ai_onboarding_probe_result', $result, $provider, $config );
			$result['cached'] = false;

			set_transient( $cache_key, $result, self::CACHE_TTL );

			return $result;
		}

		/**
		 * Clear cached probes for a provider.
		 *
		 * @param string $provider Provider slug.
		 * @return void
		 */
		public static function clear_cache( $provider = '' ) {
			global $wpdb;

			$provider = sanitize_key( $provider );
			$like     = $provider ? self::CACHE_PREFIX . '%' : self::CACHE_PREFIX . '%';

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Targeted transient cleanup for onboarding probes.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
					'_transient_' . $like,
					'_transient_timeout_' . $like
				)
			);
		}

		/**
		 * Build provider configuration from settings.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $settings Plugin settings.
		 * @return array|WP_Error
		 */
		private static function get_provider_config( $provider, $settings ) {
			$settings = is_array( $settings ) ? $settings : array();

			$map = array(
				'openai'      => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'openai_api_key',
					'base'       => 'https://api.openai.com/v1',
					'model'      => ! empty( $settings['default_model'] ) ? $settings['default_model'] : 'gpt-4o-mini',
				),
				'anthropic'   => array(
					'kind'       => 'anthropic',
					'key_option' => 'anthropic_api_key',
					'base'       => 'https://api.anthropic.com/v1',
					'model'      => ! empty( $settings['anthropic_model'] ) ? $settings['anthropic_model'] : 'claude-3-5-sonnet-latest',
				),
				'gemini'      => array(
					'kind'       => 'gemini',
					'key_option' => 'gemini_api_key',
					'base'       => 'https://generativelanguage.googleapis.com/v1beta',
					'model'      => ! empty( $settings['default_gemini_model'] ) ? $settings['default_gemini_model'] : 'gemini-1.5-flash',
				),
				'huggingface' => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'huggingface_api_key',
					'base'       => ! empty( $settings['huggingface_endpoint_url'] ) ? $settings['huggingface_endpoint_url'] : 'https://router.huggingface.co/v1',
					'model'      => ! empty( $settings['huggingface_model'] ) ? $settings['huggingface_model'] : '',
				),
				'nvidia'      => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'nvidia_api_key',
					'base'       => ! empty( $settings['nvidia_endpoint_url'] ) ? $settings['nvidia_endpoint_url'] : 'https://integrate.api.nvidia.com/v1',
					'model'      => ! empty( $settings['nvidia_model'] ) ? $settings['nvidia_model'] : '',
				),
				'ollama'      => array(
					'kind'       => 'ollama',
					'key_option' => '',
					'base'       => ! empty( $settings['ollama_endpoint_url'] ) ? $settings['ollama_endpoint_url'] : 'http://localhost:11434',
					'model'      => ! empty( $settings['ollama_model'] ) ? $settings['ollama_model'] : '',
				),
				'lm_studio'   => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'lm_studio_api_key',
					'base'       => ! empty( $settings['lm_studio_endpoint_url'] ) ? $settings['lm_studio_endpoint_url'] : 'http://localhost:1234/v1',
					'model'      => ! empty( $settings['lm_studio_model'] ) ? $settings['lm_studio_model'] : '',
				),
				'unsloth'     => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'unsloth_api_key',
					'base'       => ! empty( $settings['unsloth_endpoint_url'] ) ? $settings['unsloth_endpoint_url'] : '',
					'model'      => ! empty( $settings['unsloth_model'] ) ? $settings['unsloth_model'] : '',
				),
				'cloudflare'  => array(
					'kind'       => 'cloudflare',
					'key_option' => 'cloudflare_api_token',
					'base'       => 'https://api.cloudflare.com/client/v4',
					'model'      => ! empty( $settings['cloudflare_model'] ) ? $settings['cloudflare_model'] : '',
					'account'    => ! empty( $settings['cloudflare_account_id'] ) ? $settings['cloudflare_account_id'] : '',
				),
				'deepseek'    => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'deepseek_api_key',
					'base'       => 'https://api.deepseek.com/v1',
					'model'      => ! empty( $settings['deepseek_model'] ) ? $settings['deepseek_model'] : '',
				),
				'openrouter'  => array(
					'kind'       => 'openai_compatible',
					'key_option' => 'openrouter_api_key',
					'base'       => 'https://openrouter.ai/api/v1',
					'model'      => ! empty( $settings['openrouter_model'] ) ? $settings['openrouter_model'] : '',
				),
			);

			if ( ! isset( $map[ $provider ] ) ) {
				return new WP_Error( 'unsupported_provider', __( 'Unknown provider.', 'mcp-ai-wpoos' ) );
			}

			$config             = $map[ $provider ];
			$config['provider'] = $provider;
			$config['base']     = untrailingslashit( (string) $config['base'] );

			if ( 'unsloth' === $provider && '' === $config['base'] ) {
				return new WP_Error( 'missing_endpoint', __( 'Configure the Unsloth endpoint URL before testing.', 'mcp-ai-wpoos' ) );
			}

			if ( in_array( $provider, array( 'lm_studio', 'unsloth' ), true ) && '/v1' !== substr( $config['base'], -3 ) ) {
				$config['base'] .= '/v1';
			}

			$key_option    = isset( $config['key_option'] ) ? (string) $config['key_option'] : '';
			$config['key'] = ( '' !== $key_option && isset( $settings[ $key_option ] ) ) ? (string) $settings[ $key_option ] : '';

			if ( 'cloudflare' === $config['kind'] && '' === $config['account'] ) {
				return new WP_Error( 'missing_account', __( 'Add the Cloudflare account ID before testing.', 'mcp-ai-wpoos' ) );
			}

			$is_local = in_array( $provider, array( 'ollama', 'lm_studio' ), true );
			if ( ! $is_local && '' === $config['key'] ) {
				if ( 'unsloth' === $provider ) {
					return new WP_Error( 'auth_failed', __( 'Unsloth requires an API key. Create or copy one in Unsloth → Settings → API and add it under Providers → Unsloth (Local AI).', 'mcp-ai-wpoos' ) );
				}
				return new WP_Error( 'missing_credentials', __( 'Add an API key before testing.', 'mcp-ai-wpoos' ) );
			}

			return $config;
		}

		/**
		 * Probe an OpenAI-compatible provider.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $config   Provider config.
		 * @return array
		 */
		private static function probe_openai_compatible( $provider, $config ) {
			$headers = array(
				'Content-Type' => 'application/json',
			);
			if ( '' !== $config['key'] ) {
				$headers['Authorization'] = 'Bearer ' . $config['key'];
			}

			$models_response = self::json_request( 'GET', $config['base'] . '/models', array( 'headers' => $headers ) );
			if ( is_wp_error( $models_response ) ) {
				return self::error_result( $provider, 'network_error', $models_response->get_error_message() );
			}
			if ( 401 === $models_response['code'] || 403 === $models_response['code'] ) {
				return self::error_result( $provider, 'auth_failed', __( 'The provider rejected the key. Check that it is active and has the right permissions.', 'mcp-ai-wpoos' ) );
			}

			$models = self::extract_models( $models_response['body'] );
			$model  = $config['model'];
			if ( '' === $model && ! empty( $models ) ) {
				$model = $models[0];
			}
			if ( '' === $model && 'unsloth' === $provider ) {
				$model = 'default';
			}

			$capabilities = array(
				'chat'             => true,
				'tool_calling'     => false,
				'embeddings'       => false,
				'vision'           => null,
				'image_generation' => null,
				'speech'           => null,
			);

			$message = __( 'Authentication succeeded.', 'mcp-ai-wpoos' );

			if ( '' === $model ) {
				return self::result( $provider, 'warning', $capabilities, $models, '', __( 'Authentication succeeded, but no model is available to test.', 'mcp-ai-wpoos' ) );
			}

			$chat = self::probe_chat( $config['base'], $headers, $model, $provider );
			if ( is_wp_error( $chat ) ) {
				$capabilities['chat'] = false;
				$message              = $chat->get_error_message();
			} elseif ( true !== $chat ) {
				$capabilities['chat'] = false;
				$message              = __( 'The model did not answer a minimal chat request.', 'mcp-ai-wpoos' );
			}

			if ( ! empty( $capabilities['chat'] ) ) {
				$tools                        = self::probe_tools( $config['base'], $headers, $model, $provider );
				$capabilities['tool_calling'] = ( true === $tools );
				if ( true !== $tools ) {
					$message .= ' ' . __( 'Tool calling was not confirmed for this model.', 'mcp-ai-wpoos' );
				}

				$provider_settings = get_option( 'wp_mcp_ai_settings', array() );
				$embedding_model   = 'openai' === $config['provider'] && ! empty( $provider_settings['openai_embedding_model'] )
					? $provider_settings['openai_embedding_model']
					: '';
				if ( '' !== $embedding_model ) {
					$embedding                  = self::probe_embeddings( $config['base'], $headers, $embedding_model );
					$capabilities['embeddings'] = ( true === $embedding );
				}
			}

			$capabilities['vision']           = in_array( $provider, array( 'openai', 'huggingface', 'nvidia' ), true ) ? true : null;
			$capabilities['image_generation'] = in_array( $provider, array( 'openai' ), true ) ? true : null;
			$capabilities['speech']           = 'openai' === $provider ? true : null;

			$status = $capabilities['chat'] ? 'verified' : 'warning';
			if ( ! $capabilities['chat'] && '' === $message ) {
				$status = 'failed';
			}

			return self::result( $provider, $status, $capabilities, $models, $model, $message );
		}

		/**
		 * Probe Anthropic.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $config   Provider config.
		 * @return array
		 */
		private static function probe_anthropic( $provider, $config ) {
			$headers = array(
				'x-api-key'         => $config['key'],
				'anthropic-version' => '2023-06-01',
				'Content-Type'      => 'application/json',
			);

			$response = self::json_request( 'GET', $config['base'] . '/models', array( 'headers' => $headers ) );
			if ( is_wp_error( $response ) ) {
				return self::error_result( $provider, 'network_error', $response->get_error_message() );
			}
			if ( 401 === $response['code'] || 403 === $response['code'] ) {
				return self::error_result( $provider, 'auth_failed', __( 'Anthropic rejected the key.', 'mcp-ai-wpoos' ) );
			}

			$models = self::extract_models( $response['body'] );

			return self::result(
				$provider,
				$response['code'] >= 200 && $response['code'] < 300 ? 'verified' : 'warning',
				array(
					'chat'             => true,
					'tool_calling'     => true,
					'embeddings'       => false,
					'vision'           => true,
					'image_generation' => null,
					'speech'           => null,
				),
				$models,
				$config['model'],
				__( 'Anthropic authentication succeeded.', 'mcp-ai-wpoos' )
			);
		}

		/**
		 * Probe Google Gemini.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $config   Provider config.
		 * @return array
		 */
		private static function probe_gemini( $provider, $config ) {
			$url = $config['base'] . '/models?key=' . rawurlencode( $config['key'] );

			$response = self::json_request( 'GET', $url, array() );
			if ( is_wp_error( $response ) ) {
				return self::error_result( $provider, 'network_error', $response->get_error_message() );
			}
			if ( 401 === $response['code'] || 403 === $response['code'] ) {
				return self::error_result( $provider, 'auth_failed', __( 'Google rejected the key.', 'mcp-ai-wpoos' ) );
			}

			$models = self::extract_models( $response['body'] );

			return self::result(
				$provider,
				$response['code'] >= 200 && $response['code'] < 300 ? 'verified' : 'warning',
				array(
					'chat'             => true,
					'tool_calling'     => true,
					'embeddings'       => true,
					'vision'           => true,
					'image_generation' => true,
					'speech'           => null,
				),
				$models,
				$config['model'],
				__( 'Gemini authentication succeeded.', 'mcp-ai-wpoos' )
			);
		}

		/**
		 * Probe Ollama.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $config   Provider config.
		 * @return array
		 */
		private static function probe_ollama( $provider, $config ) {
			$response = self::json_request( 'GET', $config['base'] . '/api/tags', array() );
			if ( is_wp_error( $response ) ) {
				return self::error_result( $provider, 'network_error', __( 'Ollama could not be reached. Check that it is running and the URL is correct.', 'mcp-ai-wpoos' ) );
			}

			$models = array();
			if ( isset( $response['body']['models'] ) && is_array( $response['body']['models'] ) ) {
				foreach ( $response['body']['models'] as $model ) {
					if ( isset( $model['name'] ) ) {
						$models[] = sanitize_text_field( $model['name'] );
					}
				}
			}

			return self::result(
				$provider,
				$response['code'] >= 200 && $response['code'] < 300 ? 'verified' : 'failed',
				array(
					'chat'             => true,
					'tool_calling'     => null,
					'embeddings'       => true,
					'vision'           => null,
					'image_generation' => false,
					'speech'           => false,
				),
				$models,
				$config['model'],
				$models ? __( 'Ollama is running.', 'mcp-ai-wpoos' ) : __( 'Ollama is running but no models are installed.', 'mcp-ai-wpoos' )
			);
		}

		/**
		 * Probe Cloudflare Workers AI.
		 *
		 * @param string $provider Provider slug.
		 * @param array  $config   Provider config.
		 * @return array
		 */
		private static function probe_cloudflare( $provider, $config ) {
			$url = $config['base'] . '/accounts/' . rawurlencode( $config['account'] ) . '/ai/models/search?per_page=1';

			$response = self::json_request(
				'GET',
				$url,
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $config['key'],
						'Content-Type'  => 'application/json',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return self::error_result( $provider, 'network_error', $response->get_error_message() );
			}

			$ok = $response['code'] >= 200 && $response['code'] < 300;

			return self::result(
				$provider,
				$ok ? 'verified' : 'warning',
				array(
					'chat'             => $ok,
					'tool_calling'     => null,
					'embeddings'       => null,
					'vision'           => null,
					'image_generation' => null,
					'speech'           => null,
				),
				array(),
				$config['model'],
				$ok ? __( 'Cloudflare authentication succeeded.', 'mcp-ai-wpoos' ) : __( 'Cloudflare did not confirm the account and token combination.', 'mcp-ai-wpoos' )
			);
		}

		/**
		 * Minimal chat completion probe.
		 *
		 * @param string $base     Provider base URL.
		 * @param array  $headers  Request headers.
		 * @param string $model    Model id.
		 * @param string $provider Provider slug.
		 * @return true|WP_Error
		 */
		private static function probe_chat( $base, $headers, $model, $provider = '' ) {
			$body = array(
				'model'      => $model,
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'ping',
					),
				),
				'max_tokens' => 1,
			);

			if ( 'unsloth' === $provider ) {
				$body['enable_tools'] = false;
			}

			$response = self::json_request(
				'POST',
				$base . '/chat/completions',
				array(
					'headers' => $headers,
					'body'    => wp_json_encode( $body ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			if ( $response['code'] >= 200 && $response['code'] < 300 ) {
				return true;
			}

			if ( 401 === $response['code'] || 403 === $response['code'] ) {
				return new WP_Error( 'auth_failed', __( 'The provider rejected the key during a chat request.', 'mcp-ai-wpoos' ) );
			}

			return new WP_Error( 'chat_failed', __( 'The model did not answer a minimal chat request. It may be unavailable in your region or plan.', 'mcp-ai-wpoos' ) );
		}

		/**
		 * Minimal tool-calling probe.
		 *
		 * @param string $base     Provider base URL.
		 * @param array  $headers  Request headers.
		 * @param string $model    Model id.
		 * @param string $provider Provider slug.
		 * @return true|WP_Error
		 */
		private static function probe_tools( $base, $headers, $model, $provider = '' ) {
			$body = array(
				'model'       => $model,
				'messages'    => array(
					array(
						'role'    => 'user',
						'content' => 'Call the ping tool.',
					),
				),
				'max_tokens'  => 1,
				'tool_choice' => 'auto',
				'tools'       => array(
					array(
						'type'     => 'function',
						'function' => array(
							'name'        => 'ping',
							'description' => 'Return pong.',
							'parameters'  => array(
								'type'       => 'object',
								'properties' => new stdClass(),
							),
						),
					),
				),
			);

			if ( 'unsloth' === $provider ) {
				$body['enable_tools'] = false;
			}

			$response = self::json_request(
				'POST',
				$base . '/chat/completions',
				array(
					'headers' => $headers,
					'body'    => wp_json_encode( $body ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			return ( $response['code'] >= 200 && $response['code'] < 300 );
		}

		/**
		 * Minimal embeddings probe.
		 *
		 * @param string $base    Provider base URL.
		 * @param array  $headers Request headers.
		 * @param string $model   Embedding model id.
		 * @return true|WP_Error
		 */
		private static function probe_embeddings( $base, $headers, $model ) {
			$response = self::json_request(
				'POST',
				$base . '/embeddings',
				array(
					'headers' => $headers,
					'body'    => wp_json_encode(
						array(
							'model' => $model,
							'input' => 'ping',
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}

			return ( $response['code'] >= 200 && $response['code'] < 300 );
		}

		/**
		 * Perform a JSON HTTP request.
		 *
		 * @param string $method HTTP method.
		 * @param string $url    URL.
		 * @param array  $args   Request arguments.
		 * @return array|WP_Error
		 */
		private static function json_request( $method, $url, $args ) {
			$args            = is_array( $args ) ? $args : array();
			$args['method']  = $method;
			$args['timeout'] = 15;

			if ( empty( $args['headers'] ) || ! is_array( $args['headers'] ) ) {
				$args['headers'] = array();
			}
			$args['headers']['Accept'] = 'application/json';

			$response = wp_remote_request( $url, $args );

			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'network_error', self::redact( $response->get_error_message() ) );
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

			return array(
				'code' => $code,
				'body' => is_array( $body ) ? $body : array(),
			);
		}

		/**
		 * Extract model ids from common response shapes.
		 *
		 * @param array $body Response body.
		 * @return string[]
		 */
		private static function extract_models( $body ) {
			$models = array();

			if ( isset( $body['data'] ) && is_array( $body['data'] ) ) {
				foreach ( $body['data'] as $model ) {
					if ( isset( $model['id'] ) ) {
						$models[] = sanitize_text_field( $model['id'] );
					}
				}
			}

			if ( isset( $body['models'] ) && is_array( $body['models'] ) ) {
				foreach ( $body['models'] as $model ) {
					if ( isset( $model['name'] ) ) {
						$models[] = sanitize_text_field( $model['name'] );
					} elseif ( isset( $model['id'] ) ) {
						$models[] = sanitize_text_field( $model['id'] );
					}
				}
			}

			return array_slice( array_values( array_unique( $models ) ), 0, 20 );
		}

		/**
		 * Build a successful or warning result.
		 *
		 * @param string $provider     Provider slug.
		 * @param string $status       Status.
		 * @param array  $capabilities Capability map.
		 * @param array  $models       Models.
		 * @param string $model        Selected model.
		 * @param string $message      Message.
		 * @return array
		 */
		private static function result( $provider, $status, $capabilities, $models, $model, $message ) {
			return array(
				'provider'     => $provider,
				'status'       => $status,
				'capabilities' => $capabilities,
				'models'       => $models,
				'model'        => $model,
				'message'      => $message,
				'error_code'   => '',
				'checked_at'   => gmdate( 'c' ),
				'cached'       => false,
			);
		}

		/**
		 * Build an error result.
		 *
		 * @param string $provider   Provider slug.
		 * @param string $error_code Error code.
		 * @param string $message    Message.
		 * @return array
		 */
		private static function error_result( $provider, $error_code, $message ) {
			return array(
				'provider'     => $provider,
				'status'       => 'failed',
				'capabilities' => array(
					'chat'             => false,
					'tool_calling'     => false,
					'embeddings'       => false,
					'vision'           => null,
					'image_generation' => null,
					'speech'           => null,
				),
				'models'       => array(),
				'model'        => '',
				'message'      => self::redact( $message ),
				'error_code'   => sanitize_key( $error_code ),
				'checked_at'   => gmdate( 'c' ),
				'cached'       => false,
			);
		}

		/**
		 * Redact common secret patterns from a message.
		 *
		 * @param string $message Message.
		 * @return string
		 */
		private static function redact( $message ) {
			$message = (string) $message;
			$message = preg_replace( '/(sk-[A-Za-z0-9_\-]{6})[A-Za-z0-9_\-]+/', '$1...', $message );
			$message = preg_replace( '/(AIza[0-9A-Za-z_\-]{6})[0-9A-Za-z_\-]+/', '$1...', $message );
			$message = preg_replace( '/(Bearer\s+)[A-Za-z0-9\._\-]{8,}/i', '$1...', $message );

			return sanitize_text_field( $message );
		}
	}
}
