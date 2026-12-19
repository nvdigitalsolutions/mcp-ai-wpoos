<?php
/**
 * Unsloth API client wrapper.
 *
 * Unsloth Desktop / Unsloth Studio / `unsloth run` expose an OpenAI-compatible
 * API on a local port (commonly http://127.0.0.1:8888). Unlike Ollama and
 * LM Studio, Unsloth Studio requires an API key (`sk-unsloth-…`) on every
 * request, including `GET /v1/models`.
 *
 * Safety note: Unsloth can execute Python, terminal commands and web search on
 * the host when `enable_tools: true` is sent. This client always sends
 * `enable_tools: false` unless the advanced `wp_mcp_ai_unsloth_enable_server_tools`
 * filter explicitly overrides it, and never sends `enabled_tools` or `session_id`.
 * NV oOS executes its own tools client-side as usual.
 *
 * @package WP_MCP_AI
 * @since   1.2.38
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Unsloth_Client' ) ) {
	/**
	 * Provides a wrapper around Unsloth's OpenAI-compatible endpoints.
	 */
	class WP_MCP_AI_Unsloth_Client {

		/**
		 * Transient key used to cache the `/v1/models` list (default 5 min).
		 *
		 * @var string
		 */
		const MODELS_TRANSIENT = 'wp_mcp_ai_unsloth_models';

		/**
		 * Transient key used to cache the last connectivity result (default 5 min).
		 *
		 * @var string
		 */
		const CONNECTIVITY_TRANSIENT = 'wp_mcp_ai_unsloth_connectivity';

		/**
		 * TOCTOU-safe API key override set via set_api_key().
		 *
		 * @var string|null
		 */
		private $api_key_override = null;

		/**
		 * Instance-level endpoint override set via set_endpoint_url().
		 *
		 * @var string|null
		 */
		private $endpoint_override = null;

		/**
		 * Override the API key for the lifetime of this instance.
		 *
		 * @param string|null $key The API key to use, or null to clear the override.
		 * @return void
		 */
		public function set_api_key( $key ) {
			$this->api_key_override = is_string( $key ) && '' !== $key ? $key : null;
		}

		/**
		 * Override the endpoint URL for the lifetime of this instance.
		 *
		 * Used by AJAX connection tests and unit tests so a posted URL can be
		 * exercised without persisting it to the settings option.
		 *
		 * @param string|null $url The endpoint URL to use, or null to clear the override.
		 * @return void
		 */
		public function set_endpoint_url( $url ) {
			$this->endpoint_override = is_string( $url ) && '' !== trim( $url ) ? trim( $url ) : null;
		}

		/**
		 * Retrieve the configured Unsloth endpoint URL.
		 *
		 * @return string
		 */
		public function get_endpoint_url() {
			if ( null !== $this->endpoint_override ) {
				return $this->endpoint_override;
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			return isset( $settings['unsloth_endpoint_url'] ) ? (string) $settings['unsloth_endpoint_url'] : '';
		}

		/**
		 * Normalise a configured endpoint URL into its API root.
		 *
		 * Accepts both `http://host:port` and `http://host:port/v1` (with or
		 * without a trailing slash) and returns `http://host:port` so callers
		 * can append `/v1/...` without producing `/v1/v1/...`.
		 *
		 * @param string $url Raw endpoint URL.
		 * @return string Normalised root, or '' when invalid.
		 */
		protected function normalise_endpoint( $url ) {
			$url = trim( (string) $url );

			if ( '' === $url ) {
				return '';
			}

			$parts = wp_parse_url( $url );

			if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
				return '';
			}

			$scheme = strtolower( (string) $parts['scheme'] );

			if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
				return '';
			}

			$root = $scheme . '://' . $parts['host'];

			if ( ! empty( $parts['port'] ) ) {
				$root .= ':' . (int) $parts['port'];
			}

			$path = isset( $parts['path'] ) ? untrailingslashit( (string) $parts['path'] ) : '';

			if ( '/v1' === $path ) {
				$path = '';
			} elseif ( strlen( $path ) > 3 && '/v1' === substr( $path, -3 ) ) {
				$path = untrailingslashit( substr( $path, 0, -3 ) );
			}

			if ( '' !== $path && '/' !== $path ) {
				$root .= $path;
			}

			return $root;
		}

		/**
		 * Return the normalised API root (without `/v1`).
		 *
		 * @return string Empty string when no valid endpoint is configured.
		 */
		public function get_api_root() {
			return $this->normalise_endpoint( $this->get_endpoint_url() );
		}

		/**
		 * Return the OpenAI-compatible base URL (with a single `/v1` suffix).
		 *
		 * @return string Empty string when no valid endpoint is configured.
		 */
		public function get_openai_base() {
			$root = $this->get_api_root();

			return '' === $root ? '' : $root . '/v1';
		}

		/**
		 * Retrieve the configured model.
		 *
		 * @return string
		 */
		public function get_model() {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();

			return isset( $settings['unsloth_model'] ) ? trim( (string) $settings['unsloth_model'] ) : '';
		}

		/**
		 * Retrieve the Unsloth API key.
		 *
		 * Resolution order: instance override → `unsloth_api_key` setting →
		 * `WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' )` (which
		 * resolves `UNSLOTH_API_KEY` environment variable / constant).
		 *
		 * @return string Empty string when no key is configured.
		 */
		public function get_api_key() {
			if ( null !== $this->api_key_override ) {
				return $this->api_key_override;
			}

			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$key      = isset( $settings['unsloth_api_key'] ) ? trim( (string) $settings['unsloth_api_key'] ) : '';

			if ( '' === $key && class_exists( 'WP_MCP_AI_Credential_Resolver' ) ) {
				$key = (string) ( WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) ?? '' );
			}

			return $key;
		}

		/**
		 * Build the Authorization header array when an API key is configured.
		 *
		 * @return array Empty array when no key is set, otherwise ['Authorization' => 'Bearer …'].
		 */
		protected function build_auth_headers() {
			$api_key = $this->get_api_key();

			if ( '' === $api_key ) {
				return array();
			}

			return array( 'Authorization' => 'Bearer ' . $api_key );
		}

		/**
		 * Build request headers for JSON API calls.
		 *
		 * @param bool $include_content_type Whether to add Content-Type: application/json (POST).
		 * @return array
		 */
		protected function build_request_headers( $include_content_type = false ) {
			$headers = array( 'Accept' => 'application/json' );

			if ( $include_content_type ) {
				$headers['Content-Type'] = 'application/json';
			}

			return array_merge( $headers, $this->build_auth_headers() );
		}

		/**
		 * Resolve the model identifier for the request.
		 *
		 * Resolution order: `$options['model']` → `unsloth_model` setting →
		 * `'default'` (Unsloth's default/active model selector). Model ids are
		 * preserved exactly — they may contain `/` and `:`.
		 *
		 * @param array $options Request options.
		 * @return string
		 */
		protected function resolve_model( array $options ) {
			if ( ! empty( $options['model'] ) ) {
				$requested = trim( sanitize_text_field( (string) $options['model'] ) );
				if ( '' !== $requested ) {
					return $requested;
				}
			}

			$configured = $this->get_model();

			if ( '' !== $configured ) {
				return $configured;
			}

			return 'default';
		}

		/**
		 * Resolve the effective timeout for a request mode.
		 *
		 * @param array  $options Request options (may contain `timeout`).
		 * @param string $mode    'chat' (min 120s) or 'test' (min 30s).
		 * @return int Effective timeout in seconds.
		 */
		protected function resolve_timeout( array $options = array(), $mode = 'chat' ) {
			$settings     = WP_MCP_AI_Admin_Settings::get_settings();
			$resource_mgr = WP_MCP_AI_Resource_Manager::instance();
			$timeout      = isset( $settings['request_timeout'] ) ? absint( $settings['request_timeout'] ) : $resource_mgr->get_request_timeout( true );

			if ( isset( $options['timeout'] ) && $options['timeout'] ) {
				$timeout = absint( $options['timeout'] );
			}

			$minimum = ( 'chat' === $mode ) ? 120 : 30;
			$timeout = max( $minimum, $timeout );

			// Ensure PHP execution time is sufficient for the HTTP request timeout.
			if ( method_exists( $resource_mgr, 'ensure_execution_time' ) ) {
				$resource_mgr->ensure_execution_time( $timeout + 10 );
			}

			return $timeout;
		}

		/**
		 * Return the configured thinking mode (auto|on|off).
		 *
		 * @return string
		 */
		public function get_thinking_mode() {
			$settings = WP_MCP_AI_Admin_Settings::get_settings();
			$mode     = isset( $settings['unsloth_thinking_mode'] ) ? sanitize_key( (string) $settings['unsloth_thinking_mode'] ) : 'auto';

			return in_array( $mode, array( 'auto', 'on', 'off' ), true ) ? $mode : 'auto';
		}

		/**
		 * Resolve the `enable_thinking` payload value for a request.
		 *
		 * @param array $options Request options.
		 * @return bool|null True/false to send `enable_thinking`, or null to omit the key.
		 */
		protected function resolve_thinking( array $options ) {
			if ( array_key_exists( 'enable_thinking', $options ) && is_bool( $options['enable_thinking'] ) ) {
				return $options['enable_thinking'];
			}

			if ( isset( $options['thinking_mode'] ) && is_string( $options['thinking_mode'] ) ) {
				$option_mode = sanitize_key( $options['thinking_mode'] );
				if ( 'on' === $option_mode ) {
					return true;
				}
				if ( 'off' === $option_mode ) {
					return false;
				}
				if ( 'auto' === $option_mode ) {
					return null;
				}
			}

			$mode = $this->get_thinking_mode();

			if ( 'on' === $mode ) {
				return true;
			}

			if ( 'off' === $mode ) {
				return false;
			}

			return null;
		}

		/**
		 * Error returned when the endpoint URL is missing or invalid.
		 *
		 * @return WP_Error
		 */
		protected function not_configured_error() {
			return new WP_Error(
				'wp_mcp_ai_unsloth_not_configured',
				__( 'Configure the Unsloth endpoint URL in Settings → NV oOS → Providers → Unsloth (Local AI).', 'mcp-ai-wpoos' ),
				array(
					'status'  => 400,
					'actions' => array(
						'configure_unsloth_endpoint' => __( 'Add the endpoint URL printed by Unsloth Studio or `unsloth run` (for example http://127.0.0.1:8888).', 'mcp-ai-wpoos' ),
					),
				)
			);
		}

		/**
		 * Error returned when the API key is missing or rejected.
		 *
		 * @return WP_Error
		 */
		protected function unauthorized_error() {
			return new WP_Error(
				'wp_mcp_ai_unsloth_unauthorized',
				__( 'Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (sk-unsloth-…), paste it here, and retry. Revoked keys return 401.', 'mcp-ai-wpoos' ),
				array(
					'status'  => 401,
					'actions' => array(
						'auth_info' => __( 'Set the Unsloth API key in Settings → NV oOS → Providers → Unsloth (Local AI).', 'mcp-ai-wpoos' ),
					),
				)
			);
		}

		/**
		 * Test the connection to the Unsloth server.
		 *
		 * Uses an authenticated `GET /v1/models` request (no completion tokens
		 * are spent) and caches the model list and connectivity result.
		 *
		 * @return array|WP_Error
		 */
		public function test_connection() {
			$base = $this->get_openai_base();

			if ( '' === $base ) {
				return $this->not_configured_error();
			}

			if ( '' === $this->get_api_key() ) {
				// Short-circuit: do not send an unauthenticated request that would 401.
				return $this->unauthorized_error();
			}

			$timeout = $this->resolve_timeout( array(), 'test' );
			$url     = $base . '/models';

			WP_MCP_AI_Logger::log_event(
				'unsloth_test_connection',
				'Testing Unsloth connection.',
				array(
					'url'     => $url,
					'timeout' => $timeout,
				)
			);

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => $timeout,
					'headers' => $this->build_request_headers( false ),
				)
			);

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'Unsloth connection test failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The Unsloth connection test failed to complete.', 'mcp-ai-wpoos' ),
					__( 'Unsloth', 'mcp-ai-wpoos' )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );

			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
				$this->cache_connectivity( false, 0, array(), 'wp_mcp_ai_invalid_response' );
				WP_MCP_AI_Logger::log_error( 'Unsloth returned malformed JSON during connection test.', array( 'code' => $code ) );

				return new WP_Error(
					'wp_mcp_ai_invalid_response',
					__( 'Unsloth returned malformed JSON.', 'mcp-ai-wpoos' ),
					array( 'status' => $code )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				$error = $this->handle_api_error( $code, $decoded, $response );
				$this->cache_connectivity( false, 0, array(), $error->get_error_code() );

				return $error;
			}

			$models = $this->parse_models_response( $decoded );
			$this->cache_models( $models );

			$ids    = array();
			$loaded = array();

			foreach ( $models as $model ) {
				$ids[] = $model['id'];
				if ( ! empty( $model['loaded'] ) ) {
					$loaded[] = $model['id'];
				}
			}

			$this->cache_connectivity( true, count( $models ), $loaded );

			WP_MCP_AI_Logger::log_event( 'unsloth_test_connection', 'Unsloth connection successful.', array( 'model_count' => count( $models ) ) );

			return array(
				'success'       => true,
				'message'       => __( 'Successfully connected to Unsloth.', 'mcp-ai-wpoos' ),
				'models'        => $ids,
				'model_count'   => count( $models ),
				'loaded_models' => $loaded,
				'api_base'      => $base,
			);
		}

		/**
		 * Parse a `/v1/models` JSON response into normalised entries.
		 *
		 * Tolerates missing optional fields (`loaded`, `owned_by`).
		 *
		 * @param array $decoded Decoded JSON response.
		 * @return array<int, array{id:string, owned_by:string, loaded:bool|null}>
		 */
		protected function parse_models_response( array $decoded ) {
			$models = array();

			if ( ! isset( $decoded['data'] ) || ! is_array( $decoded['data'] ) ) {
				return $models;
			}

			foreach ( $decoded['data'] as $model ) {
				if ( ! is_array( $model ) || ! isset( $model['id'] ) || ! is_string( $model['id'] ) ) {
					continue;
				}

				$id = trim( sanitize_text_field( $model['id'] ) );

				if ( '' === $id ) {
					continue;
				}

				$entry = array(
					'id'       => $id,
					'owned_by' => isset( $model['owned_by'] ) && is_string( $model['owned_by'] ) ? sanitize_text_field( $model['owned_by'] ) : '',
					'loaded'   => array_key_exists( 'loaded', $model ) ? (bool) $model['loaded'] : null,
				);

				$models[] = $entry;
			}

			return $models;
		}

		/**
		 * Cache the normalised model list in a short-lived transient.
		 *
		 * @param array $models Normalised model entries.
		 * @return void
		 */
		protected function cache_models( array $models ) {
			$ttl = (int) apply_filters( 'wp_mcp_ai_unsloth_models_cache_ttl', 5 * MINUTE_IN_SECONDS );

			set_transient(
				self::MODELS_TRANSIENT,
				array(
					'models'     => $models,
					'fetched_at' => time(),
				),
				max( 1, $ttl )
			);
		}

		/**
		 * Cache the last connectivity result (no secrets stored).
		 *
		 * @param bool   $ok         Whether the last connection attempt succeeded.
		 * @param int    $count      Model count.
		 * @param array  $loaded     Loaded model ids.
		 * @param string $error_code Error code when failed.
		 * @return void
		 */
		protected function cache_connectivity( $ok, $count, array $loaded, $error_code = '' ) {
			$ttl = (int) apply_filters( 'wp_mcp_ai_unsloth_connectivity_cache_ttl', 5 * MINUTE_IN_SECONDS );

			set_transient(
				self::CONNECTIVITY_TRANSIENT,
				array(
					'ok'          => (bool) $ok,
					'checked_at'  => time(),
					'model_count' => (int) $count,
					'loaded'      => array_values( $loaded ),
					'error_code'  => (string) $error_code,
				),
				max( 1, $ttl )
			);
		}

		/**
		 * Extract normalised model entries from a cached transient value.
		 *
		 * Accepts both the canonical `array( 'models' => [...], 'fetched_at' => int )`
		 * shape and a defensive plain list of ids.
		 *
		 * @param mixed $cached Cached value.
		 * @return array|null Normalised entries, or null on cache miss.
		 */
		protected function extract_cached_models( $cached ) {
			if ( ! is_array( $cached ) ) {
				return null;
			}

			if ( isset( $cached['models'] ) && is_array( $cached['models'] ) ) {
				$entries = array();
				foreach ( $cached['models'] as $entry ) {
					if ( is_array( $entry ) && isset( $entry['id'] ) ) {
						$entries[] = array(
							'id'       => (string) $entry['id'],
							'owned_by' => isset( $entry['owned_by'] ) ? (string) $entry['owned_by'] : '',
							'loaded'   => array_key_exists( 'loaded', $entry ) ? $entry['loaded'] : null,
						);
					} elseif ( is_string( $entry ) && '' !== $entry ) {
						$entries[] = array(
							'id'       => $entry,
							'owned_by' => '',
							'loaded'   => null,
						);
					}
				}

				return $entries;
			}

			// Defensive: a plain list of ids.
			if ( array_is_list( $cached ) ) {
				$entries = array();
				foreach ( $cached as $entry ) {
					if ( is_string( $entry ) && '' !== $entry ) {
						$entries[] = array(
							'id'       => $entry,
							'owned_by' => '',
							'loaded'   => null,
						);
					}
				}

				return $entries;
			}

			return null;
		}

		/**
		 * List available models from the Unsloth server.
		 *
		 * Returns cached entries unless `$force` is true or the cache is empty.
		 *
		 * @param bool $force Bypass the transient cache.
		 * @return array|WP_Error Array of normalised entries (`id`, `owned_by`, `loaded`) or WP_Error.
		 */
		public function list_models( $force = false ) {
			if ( ! $force ) {
				$entries = $this->extract_cached_models( get_transient( self::MODELS_TRANSIENT ) );
				if ( null !== $entries ) {
					return $entries;
				}
			}

			return $this->fetch_models();
		}

		/**
		 * Fetch `/v1/models` from the server and cache the result.
		 *
		 * @return array|WP_Error
		 */
		protected function fetch_models() {
			$base = $this->get_openai_base();

			if ( '' === $base ) {
				return $this->not_configured_error();
			}

			if ( '' === $this->get_api_key() ) {
				return $this->unauthorized_error();
			}

			$timeout = $this->resolve_timeout( array(), 'test' );
			$url     = $base . '/models';

			WP_MCP_AI_Logger::log_event( 'unsloth_list_models', 'Fetching models from Unsloth.', array( 'url' => $url ) );

			$response = wp_remote_get(
				$url,
				array(
					'timeout' => $timeout,
					'headers' => $this->build_request_headers( false ),
				)
			);

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'Unsloth model listing failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The Unsloth model listing request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'Unsloth', 'mcp-ai-wpoos' )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );

			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode Unsloth model list response.', array( 'code' => $code ) );

				return new WP_Error(
					'wp_mcp_ai_invalid_response',
					__( 'Unsloth returned malformed JSON.', 'mcp-ai-wpoos' ),
					array( 'status' => $code )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				return $this->handle_api_error( $code, $decoded, $response );
			}

			$models = $this->parse_models_response( $decoded );
			$this->cache_models( $models );

			WP_MCP_AI_Logger::log_event( 'unsloth_list_models', 'Unsloth models retrieved.', array( 'count' => count( $models ) ) );

			return $models;
		}

		/**
		 * Return cached model ids only (no network).
		 *
		 * @return array<int, string>
		 */
		public function get_cached_model_ids() {
			$entries = $this->extract_cached_models( get_transient( self::MODELS_TRANSIENT ) );

			if ( null === $entries ) {
				return array();
			}

			$ids = array();

			foreach ( $entries as $entry ) {
				if ( ! empty( $entry['id'] ) ) {
					$ids[] = (string) $entry['id'];
				}
			}

			return array_values( array_unique( $ids ) );
		}

		/**
		 * Return the last cached connectivity result (no network).
		 *
		 * @return array|null
		 */
		public function get_cached_connectivity() {
			$cached = get_transient( self::CONNECTIVITY_TRANSIENT );

			return is_array( $cached ) ? $cached : null;
		}

		/**
		 * Perform a chat completion request against Unsloth.
		 *
		 * Supports non-streaming and SSE streaming (real-time cURL when a
		 * callback is provided and cURL is available; otherwise buffered
		 * `wp_remote_post` plus an SSE parser). Always sends `enable_tools: false`
		 * unless the advanced filter overrides it.
		 *
		 * @param array $messages Message payload.
		 * @param array $options  Options (model, temperature, tools, tool_choice, stream, stream_callback, timeout, enable_thinking, thinking_mode, system_prompt, memory_documents).
		 * @return array|WP_Error
		 */
		public function create_chat_completion( array $messages, array $options = array() ) {
			$base = $this->get_openai_base();

			if ( '' === $base ) {
				return $this->not_configured_error();
			}

			if ( '' === $this->get_api_key() ) {
				return $this->unauthorized_error();
			}

			$model = $this->resolve_model( $options );

			$payload = $this->build_payload( $messages, $options, $model );

			if ( is_wp_error( $payload ) ) {
				return $payload;
			}

			$url          = $base . '/chat/completions';
			$is_streaming = ! empty( $payload['stream'] );

			/**
			 * Filter whether real-time cURL streaming is enabled.
			 *
			 * @param bool $enabled Whether real-time cURL streaming is enabled.
			 */
			$realtime_stream_enabled = (bool) apply_filters( 'wp_mcp_ai_unsloth_realtime_stream_enabled', function_exists( 'curl_init' ) );

			if ( $is_streaming && $realtime_stream_enabled ) {
				$realtime_cb = isset( $options['stream_callback'] ) && is_callable( $options['stream_callback'] ) ? $options['stream_callback'] : null;

				if ( null !== $realtime_cb ) {
					WP_MCP_AI_Logger::log_event(
						'unsloth_request',
						'Sending real-time streaming request to Unsloth via cURL.',
						array(
							'model'    => $model,
							'realtime' => true,
						)
					);

					return $this->do_realtime_curl_stream( $url, $payload, $model, $this->resolve_timeout( $options, 'chat' ), $realtime_cb );
				}
			}

			$request_args = array(
				'headers' => array_merge(
					array( 'Content-Type' => 'application/json' ),
					$this->build_request_headers( false )
				),
				'body'    => wp_json_encode( $payload ),
				'timeout' => $this->resolve_timeout( $options, 'chat' ),
			);

			if ( $is_streaming ) {
				/**
				 * Filter the HTTP request arguments for Unsloth streaming requests.
				 *
				 * @param array $request_args wp_remote_post() arguments.
				 * @param array $options      Original request options.
				 * @param array $payload      JSON payload being sent.
				 */
				$request_args = apply_filters( 'wp_mcp_ai_unsloth_stream_request_args', $request_args, $options, $payload );
			}

			WP_MCP_AI_Logger::log_event(
				'unsloth_request',
				'Sending request to Unsloth.',
				array(
					'model'     => $model,
					'streaming' => $is_streaming,
				)
			);

			$response = wp_remote_post( $url, $request_args );

			if ( is_wp_error( $response ) ) {
				WP_MCP_AI_Logger::log_error( 'Unsloth request failed.', array( 'error' => $response->get_error_message() ) );

				return WP_MCP_AI_HTTP::prepare_transport_error(
					$response,
					'wp_mcp_ai_http_error',
					__( 'The Unsloth API request failed to complete.', 'mcp-ai-wpoos' ),
					__( 'Unsloth', 'mcp-ai-wpoos' )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = wp_remote_retrieve_body( $response );

			if ( $is_streaming ) {
				$stream_callback = isset( $options['stream_callback'] ) && is_callable( $options['stream_callback'] ) ? $options['stream_callback'] : null;

				return $this->handle_sse_streaming_response( $body, $model, $code, $stream_callback );
			}

			$decoded = json_decode( $body, true );

			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
				WP_MCP_AI_Logger::log_error( 'Failed to decode Unsloth response.', array( 'code' => $code ) );

				return new WP_Error(
					'wp_mcp_ai_invalid_response',
					__( 'Unsloth returned malformed JSON.', 'mcp-ai-wpoos' ),
					array( 'status' => $code )
				);
			}

			if ( $code < 200 || $code >= 300 ) {
				return $this->handle_api_error( $code, $decoded, $response );
			}

			$normalized = $this->normalize_response( $decoded, $model );

			WP_MCP_AI_Logger::log_event( 'unsloth_response', 'Unsloth request completed.' );

			return $normalized;
		}

		/**
		 * Build the OpenAI-compatible request payload.
		 *
		 * @param array  $messages Chat messages.
		 * @param array  $options  Request options.
		 * @param string $model    Resolved model identifier.
		 * @return array|WP_Error
		 */
		protected function build_payload( array $messages, array $options, $model ) {
			if ( empty( $messages ) ) {
				return new WP_Error(
					'wp_mcp_ai_missing_messages',
					__( 'No chat messages were provided for the request.', 'mcp-ai-wpoos' ),
					array( 'status' => 400 )
				);
			}

			$system_messages = array();

			if ( ! empty( $options['system_prompt'] ) ) {
				$system_messages[] = array(
					'role'    => 'system',
					'content' => wp_kses_post( (string) $options['system_prompt'] ),
				);
			}

			if ( ! empty( $options['memory_documents'] ) && is_array( $options['memory_documents'] ) ) {
				$system_messages = array_merge( $system_messages, $this->build_memory_messages_from_options( $options ) );
			}

			$formatted = array();

			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$role = isset( $message['role'] ) ? sanitize_key( $message['role'] ) : '';

				if ( '' === $role ) {
					continue;
				}

				$content = isset( $message['content'] ) ? $message['content'] : '';

				if ( is_string( $content ) ) {
					$content = wp_kses_post( $content );
				} elseif ( is_array( $content ) ) {
					$content = array_values( $content );
				} else {
					$content = (string) $content;
				}

				$entry = array(
					'role'    => $role,
					'content' => $content,
				);

				if ( isset( $message['name'] ) && is_string( $message['name'] ) && '' !== $message['name'] ) {
					$entry['name'] = sanitize_text_field( $message['name'] );
				}

				if ( isset( $message['tool_call_id'] ) && is_string( $message['tool_call_id'] ) && '' !== $message['tool_call_id'] ) {
					$entry['tool_call_id'] = sanitize_text_field( $message['tool_call_id'] );
				}

				if ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) && ! empty( $message['tool_calls'] ) ) {
					$entry['tool_calls'] = $message['tool_calls'];
				}

				if ( is_string( $content ) && '' === trim( $content ) && empty( $entry['tool_calls'] ) && ! isset( $entry['tool_call_id'] ) ) {
					continue;
				}

				$formatted[] = $entry;
			}

			if ( ! empty( $system_messages ) ) {
				$formatted = array_merge( $system_messages, $formatted );
			}

			$formatted = $this->normalise_messages_for_payload( $formatted );
			$formatted = $this->filter_tool_messages_for_payload( $formatted );

			$payload = array(
				'model'    => $model,
				'messages' => $formatted,
				'stream'   => ! empty( $options['stream'] ),
			);

			/*
			 * Safety invariant: Unsloth can execute Python, terminal commands and
			 * web search on the host when `enable_tools: true` is sent, and
			 * `unsloth run` enables server-side tools by default (even on 0.0.0.0).
			 * Always opt out explicitly and never send `enabled_tools`/`session_id`.
			 * The filter is an advanced/unsafe escape hatch only.
			 */
			$payload['enable_tools'] = (bool) apply_filters( 'wp_mcp_ai_unsloth_enable_server_tools', false, $options );

			if ( ! empty( $options['tools'] ) ) {
				$tools = $this->normalise_tools_for_payload( $options['tools'] );

				if ( ! empty( $tools ) ) {
					$payload['tools'] = $tools;
				}

				if ( isset( $options['tool_choice'] ) ) {
					if ( is_string( $options['tool_choice'] ) && in_array( $options['tool_choice'], array( 'auto', 'none', 'required' ), true ) ) {
						$payload['tool_choice'] = $options['tool_choice'];
					} elseif ( is_array( $options['tool_choice'] ) && isset( $options['tool_choice']['type'] ) && 'function' === $options['tool_choice']['type'] && isset( $options['tool_choice']['function']['name'] ) ) {
						$payload['tool_choice'] = array(
							'type'     => 'function',
							'function' => array(
								'name' => sanitize_text_field( $options['tool_choice']['function']['name'] ),
							),
						);
					}
				}

				if ( isset( $options['parallel_tool_calls'] ) ) {
					$payload['parallel_tool_calls'] = (bool) $options['parallel_tool_calls'];
				}
			}

			// Only pass generation options that the caller explicitly provided.
			if ( isset( $options['temperature'] ) && '' !== $options['temperature'] && null !== $options['temperature'] ) {
				$payload['temperature'] = (float) $options['temperature'];
			}

			if ( isset( $options['top_p'] ) && is_numeric( $options['top_p'] ) ) {
				$payload['top_p'] = (float) $options['top_p'];
			}

			if ( isset( $options['max_tokens'] ) && is_numeric( $options['max_tokens'] ) ) {
				$payload['max_tokens'] = absint( $options['max_tokens'] );
			} elseif ( isset( $options['max_completion_tokens'] ) && is_numeric( $options['max_completion_tokens'] ) ) {
				$payload['max_tokens'] = absint( $options['max_completion_tokens'] );
			}

			$thinking = $this->resolve_thinking( $options );

			if ( null !== $thinking ) {
				$payload['enable_thinking'] = $thinking;
			}

			return $payload;
		}

		/**
		 * Collapse text-only content-part arrays into strings while preserving
		 * multimodal content-part arrays (vision) unchanged.
		 *
		 * @param array $messages Formatted messages.
		 * @return array
		 */
		protected function normalise_messages_for_payload( array $messages ) {
			$normalised = array();

			foreach ( $messages as $message ) {
				if ( ! isset( $message['content'] ) || ! is_array( $message['content'] ) ) {
					$normalised[] = $message;
					continue;
				}

				$segments = array_values( $message['content'] );

				if ( empty( $segments ) ) {
					$message['content'] = '';
					$normalised[]       = $message;
					continue;
				}

				$all_text   = true;
				$text_parts = array();

				foreach ( $segments as $segment ) {
					if ( ! is_array( $segment ) ) {
						$all_text = false;
						break;
					}

					$type = isset( $segment['type'] ) ? sanitize_key( $segment['type'] ) : '';

					if ( 'text' !== $type ) {
						$all_text = false;
						break;
					}

					$text_parts[] = isset( $segment['text'] ) ? (string) $segment['text'] : '';
				}

				if ( $all_text ) {
					$text_parts         = array_filter(
						$text_parts,
						static function ( $part ) {
							return '' !== trim( $part );
						}
					);
					$message['content'] = implode( "\n\n", $text_parts );
				} else {
					$message['content'] = $segments;
				}

				$normalised[] = $message;
			}

			return $normalised;
		}

		/**
		 * Drop orphaned tool messages and incomplete assistant tool-call groups.
		 *
		 * Local OpenAI-compatible servers reject malformed histories, so only
		 * keep `role: tool` messages whose `tool_call_id` matches a pending
		 * `assistant.tool_calls[].id`, and drop assistant groups with unresolved
		 * calls when the next non-tool message arrives.
		 *
		 * @param array $messages Messages after normalisation.
		 * @return array
		 */
		protected function filter_tool_messages_for_payload( array $messages ) {
			if ( empty( $messages ) ) {
				return $messages;
			}

			$filtered       = array();
			$pending_calls  = array();
			$awaiting       = false;
			$group_start_at = null;

			foreach ( $messages as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$role = isset( $message['role'] ) ? sanitize_key( $message['role'] ) : '';

				if ( '' === $role ) {
					continue;
				}

				if ( in_array( $role, array( 'system', 'user' ), true ) ) {
					if ( $awaiting && null !== $group_start_at ) {
						$filtered = array_slice( $filtered, 0, $group_start_at );
					}

					$pending_calls  = array();
					$awaiting       = false;
					$group_start_at = null;
					$filtered[]     = $message;
					continue;
				}

				if ( 'assistant' === $role ) {
					if ( $awaiting && null !== $group_start_at ) {
						$filtered = array_slice( $filtered, 0, $group_start_at );
					}

					$pending_calls  = array();
					$awaiting       = false;
					$group_start_at = null;

					if ( isset( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
						foreach ( $message['tool_calls'] as $tool_call ) {
							if ( ! is_array( $tool_call ) ) {
								continue;
							}

							$call_id = isset( $tool_call['id'] ) ? sanitize_text_field( (string) $tool_call['id'] ) : '';

							if ( '' !== $call_id ) {
								$pending_calls[ $call_id ] = true;
							}
						}
					}

					if ( ! empty( $pending_calls ) ) {
						$awaiting       = true;
						$group_start_at = count( $filtered );
					}

					$filtered[] = $message;
					continue;
				}

				if ( 'tool' === $role ) {
					$tool_call_id = isset( $message['tool_call_id'] ) ? sanitize_text_field( (string) $message['tool_call_id'] ) : '';

					if ( '' === $tool_call_id || ! $awaiting || ! isset( $pending_calls[ $tool_call_id ] ) ) {
						continue;
					}

					unset( $pending_calls[ $tool_call_id ] );

					if ( empty( $pending_calls ) ) {
						$awaiting       = false;
						$group_start_at = null;
					}

					$filtered[] = $message;
					continue;
				}

				$pending_calls  = array();
				$awaiting       = false;
				$group_start_at = null;
				$filtered[]     = $message;
			}

			return array_values( $filtered );
		}

		/**
		 * Normalise tool definitions to the OpenAI payload schema.
		 *
		 * @param mixed $tools Tool definitions.
		 * @return array
		 */
		protected function normalise_tools_for_payload( $tools ) {
			if ( $tools instanceof \Traversable ) {
				$tools = iterator_to_array( $tools );
			}

			if ( is_object( $tools ) ) {
				$tools = (array) $tools;
			}

			if ( ! is_array( $tools ) ) {
				return array();
			}

			$normalised = array();

			foreach ( $tools as $tool ) {
				if ( $tool instanceof \Traversable ) {
					$tool = iterator_to_array( $tool );
				}

				if ( is_object( $tool ) ) {
					$tool = (array) $tool;
				}

				if ( ! is_array( $tool ) || empty( $tool ) ) {
					continue;
				}

				$type = isset( $tool['type'] ) ? sanitize_key( $tool['type'] ) : '';

				if ( '' === $type ) {
					$type         = 'function';
					$tool['type'] = 'function';
				}

				if ( 'function' !== $type ) {
					continue;
				}

				if ( ! isset( $tool['function'] ) || ! is_array( $tool['function'] ) ) {
					$fallback_name = '';
					foreach ( array( 'name', 'slug', 'id' ) as $key ) {
						if ( isset( $tool[ $key ] ) && is_string( $tool[ $key ] ) && '' !== trim( $tool[ $key ] ) ) {
							$fallback_name = trim( $tool[ $key ] );
							break;
						}
					}

					if ( '' === $fallback_name ) {
						continue;
					}

					$tool['function'] = array(
						'name'        => $fallback_name,
						'description' => '',
						'parameters'  => array(
							'type'       => 'object',
							'properties' => array(),
						),
					);
				}

				$name = isset( $tool['function']['name'] ) ? trim( (string) $tool['function']['name'] ) : '';

				if ( '' === $name ) {
					continue;
				}

				$tool['function']['name'] = sanitize_text_field( $name );

				if ( ! isset( $tool['function']['parameters'] ) || ! is_array( $tool['function']['parameters'] ) ) {
					$tool['function']['parameters'] = array(
						'type'       => 'object',
						'properties' => array(),
					);
				} else {
					$tool['function']['parameters'] = $this->sanitize_parameters_for_openai( $tool['function']['parameters'] );
				}

				$normalised[] = $tool;
			}

			return array_values( $normalised );
		}

		/**
		 * Sanitize a function parameter schema to meet OpenAI-compatible rules.
		 *
		 * Removes root-level composition keywords and ensures the root type is
		 * `object`, recursing into `properties` and `items`.
		 *
		 * @param array  $schema     JSON Schema array.
		 * @param string $parent_key Parent key ('' signals root-level checks).
		 * @return array
		 */
		protected function sanitize_parameters_for_openai( array $schema, $parent_key = '' ) {
			if ( '' === $parent_key ) {
				foreach ( array( 'oneOf', 'anyOf', 'allOf', 'not' ) as $keyword ) {
					if ( isset( $schema[ $keyword ] ) ) {
						unset( $schema[ $keyword ] );
					}
				}

				if ( ! isset( $schema['type'] ) ) {
					$schema['type'] = 'object';
				}
			}

			if ( isset( $schema['properties'] ) && is_array( $schema['properties'] ) ) {
				foreach ( $schema['properties'] as $prop_key => $sub_schema ) {
					if ( is_array( $sub_schema ) ) {
						$schema['properties'][ $prop_key ] = $this->sanitize_parameters_for_openai( $sub_schema, (string) $prop_key );
					}
				}
			}

			if ( isset( $schema['items'] ) && is_array( $schema['items'] ) ) {
				$schema['items'] = $this->sanitize_parameters_for_openai( $schema['items'], 'items' );
			}

			return $schema;
		}

		/**
		 * Build additional system messages from memory documents.
		 *
		 * @param array $options Chat request options containing memory_documents.
		 * @return array
		 */
		protected function build_memory_messages_from_options( array $options ) {
			if ( empty( $options['memory_documents'] ) || ! is_array( $options['memory_documents'] ) ) {
				return array();
			}

			$messages = array();

			foreach ( $options['memory_documents'] as $document ) {
				if ( empty( $document['chunks'] ) || ! is_array( $document['chunks'] ) ) {
					continue;
				}

				$title      = isset( $document['title'] ) && '' !== $document['title'] ? sanitize_text_field( $document['title'] ) : __( 'Document', 'mcp-ai-wpoos' );
				$chunks     = array_values( array_filter( array_map( 'strval', $document['chunks'] ) ) );
				$parts      = count( $chunks );
				$part_index = 0;

				foreach ( $chunks as $chunk ) {
					++$part_index;

					$label = $title;

					if ( $parts > 1 ) {
						/* translators: %1$s: document title, %2$d: chunk number. */
						$label = sprintf( __( '%1$s (Part %2$d)', 'mcp-ai-wpoos' ), $title, $part_index );
					}

					$messages[] = array(
						'role'    => 'system',
						/* translators: %1$s: document title, %2$s: extracted text snippet. */
						'content' => sprintf( __( 'Reference document "%1$s": %2$s', 'mcp-ai-wpoos' ), $label, wp_kses_post( $chunk ) ),
					);
				}
			}

			return $messages;
		}

		/**
		 * Normalise an OpenAI-compatible Unsloth response.
		 *
		 * Extracts `reasoning_content` / `<think>` blocks and content-part
		 * arrays, repairs malformed tool-call arguments, and sets `provider`.
		 *
		 * @param array  $response Decoded response.
		 * @param string $model    Model identifier.
		 * @return array
		 */
		protected function normalize_response( array $response, $model ) {
			if ( ! isset( $response['choices'] ) || ! is_array( $response['choices'] ) ) {
				$response['choices'] = array();
			}

			foreach ( $response['choices'] as $index => $choice ) {
				if ( ! isset( $choice['message'] ) || ! is_array( $choice['message'] ) ) {
					continue;
				}

				$message = $choice['message'];

				if ( ! empty( $message['reasoning_content'] ) && is_string( $message['reasoning_content'] ) ) {
					$response['choices'][ $index ]['message']['reasoning_content'] = (string) $message['reasoning_content'];
				} elseif ( ! empty( $message['reasoning'] ) && is_string( $message['reasoning'] ) ) {
					$response['choices'][ $index ]['message']['reasoning_content'] = (string) $message['reasoning'];
				}

				$raw_content = isset( $message['content'] ) ? $message['content'] : '';

				if ( is_string( $raw_content ) && false !== strpos( $raw_content, '<think>' ) ) {
					$think_extracted = '';
					$cleaned_content = preg_replace_callback(
						'/<think>(.*?)<\/think>/s',
						function ( $matches ) use ( &$think_extracted ) {
							$think_extracted .= $matches[1];
							return '';
						},
						$raw_content
					);

					if ( '' !== $think_extracted ) {
						if ( empty( $response['choices'][ $index ]['message']['reasoning_content'] ) ) {
							$response['choices'][ $index ]['message']['reasoning_content'] = wp_strip_all_tags( trim( $think_extracted ) );
						}

						$response['choices'][ $index ]['message']['content'] = trim( (string) $cleaned_content );
						$raw_content = $response['choices'][ $index ]['message']['content'];
					}
				}

				if ( is_string( $raw_content ) ) {
					$response['choices'][ $index ]['message']['content'] = array(
						array(
							'type' => 'text',
							'text' => $raw_content,
						),
					);
				}

				if ( ! empty( $message['tool_calls'] ) && is_array( $message['tool_calls'] ) ) {
					foreach ( $response['choices'][ $index ]['message']['tool_calls'] as $tc_idx => $tc ) {
						if ( ! isset( $tc['function']['arguments'] ) ) {
							continue;
						}

						$args = $tc['function']['arguments'];

						if ( is_array( $args ) || is_object( $args ) ) {
							$response['choices'][ $index ]['message']['tool_calls'][ $tc_idx ]['function']['arguments'] = wp_json_encode( $args );
						} elseif ( is_string( $args ) ) {
							json_decode( $args );
							if ( JSON_ERROR_NONE !== json_last_error() ) {
								// Narrow repair for the most common truncation failure mode.
								$repaired = $args . '}';
								json_decode( $repaired );
								if ( JSON_ERROR_NONE === json_last_error() ) {
									$response['choices'][ $index ]['message']['tool_calls'][ $tc_idx ]['function']['arguments'] = $repaired;
								}
							}
						}
					}
				}
			}

			$response['provider'] = 'unsloth';

			if ( ! isset( $response['model'] ) ) {
				$response['model'] = $model;
			}

			return $response;
		}

		/**
		 * Translate an Unsloth HTTP error into a WP_Error.
		 *
		 * @param int        $code    HTTP status code.
		 * @param array      $decoded Decoded response body.
		 * @param array|null $response Full WP HTTP response (optional).
		 * @param string     $model   Model identifier (optional).
		 * @return WP_Error
		 */
		protected function handle_api_error( $code, array $decoded, $response = null, $model = '' ) {
			$server_message = '';

			if ( isset( $decoded['error'] ) ) {
				if ( is_array( $decoded['error'] ) && isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
					$server_message = $decoded['error']['message'];
				} elseif ( is_string( $decoded['error'] ) ) {
					$server_message = $decoded['error'];
				}
			}

			if ( '' === $server_message && isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				$server_message = $decoded['message'];
			}

			if ( '' === $server_message && isset( $decoded['detail'] ) && is_string( $decoded['detail'] ) ) {
				$server_message = $decoded['detail'];
			}

			$server_message = trim( wp_strip_all_tags( $server_message ) );

			if ( strlen( $server_message ) > 300 ) {
				$server_message = substr( $server_message, 0, 300 );
			}

			$raw_body = '';

			if ( is_array( $response ) && isset( $response['body'] ) && is_string( $response['body'] ) ) {
				$raw_body = $response['body'];
			}

			$lost_connection = ( '' !== $server_message && false !== stripos( $server_message, 'Lost connection to the model server' ) )
				|| ( '' !== $raw_body && false !== stripos( $raw_body, 'Lost connection to the model server' ) );

			$data = array(
				'status'   => (int) $code,
				'provider' => 'unsloth',
			);

			if ( '' !== $model ) {
				$data['model'] = $model;
			}

			if ( 401 === $code || 403 === $code ) {
				$error = new WP_Error(
					'wp_mcp_ai_unsloth_unauthorized',
					__( 'Unsloth rejected the API key. Create or copy a key in Unsloth → Settings → API (sk-unsloth-…), paste it here, and retry. Revoked keys return 401.', 'mcp-ai-wpoos' ),
					array_merge(
						$data,
						array(
							'actions' => array(
								'auth_info' => __( 'Verify the Unsloth API key in Settings → NV oOS → Providers → Unsloth (Local AI).', 'mcp-ai-wpoos' ),
							),
						)
					)
				);
			} elseif ( 404 === $code ) {
				$error = new WP_Error(
					'wp_mcp_ai_unsloth_not_found',
					__( 'Endpoint returned 404. Check the host/port and path (Unsloth Studio commonly listens on http://127.0.0.1:8888); confirm the URL works at /v1/models.', 'mcp-ai-wpoos' ),
					$data
				);
			} elseif ( 408 === $code || 504 === $code ) {
				$error = new WP_Error(
					'wp_mcp_ai_unsloth_timeout',
					__( 'Unsloth did not answer in time. The model may still be loading; check Unsloth\'s console and increase the request timeout.', 'mcp-ai-wpoos' ),
					$data
				);
			} elseif ( $code >= 500 || $lost_connection ) {
				$error = new WP_Error(
					'wp_mcp_ai_unsloth_server_error',
					__( 'Unsloth\'s model server stopped or crashed. Reload the model in Unsloth and retry.', 'mcp-ai-wpoos' ),
					$data
				);
			} elseif ( 400 === $code ) {
				$detail = '' !== $server_message ? $server_message : __( 'The request was rejected by Unsloth.', 'mcp-ai-wpoos' );

				$error = new WP_Error(
					'wp_mcp_ai_unsloth_bad_request',
					sprintf(
						/* translators: %s: server error detail */
						__( '%s Check that the selected model supports tool calling and that the context fits the model window.', 'mcp-ai-wpoos' ),
						$detail
					),
					$data
				);
			} elseif ( 429 === $code ) {
				$error = new WP_Error(
					'wp_mcp_ai_rate_limit_exceeded',
					__( 'The Unsloth server is rate limiting requests. Try again in a few moments.', 'mcp-ai-wpoos' ),
					$data
				);
			} else {
				$error = new WP_Error(
					'wp_mcp_ai_unsloth_api_error',
					'' !== $server_message ? $server_message : __( 'Unsloth returned an unexpected response.', 'mcp-ai-wpoos' ),
					$data
				);
			}

			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_error(
					'Unsloth returned an error response.',
					array(
						'code'       => $code,
						'error_code' => $error->get_error_code(),
					)
				);
			}

			return $error;
		}

		/**
		 * Parse an SSE (or plain JSON) streaming response body and assemble a
		 * chat.completion-shaped response.
		 *
		 * @param string        $body            Raw response body.
		 * @param string        $model           Model identifier.
		 * @param int           $http_code       HTTP status code.
		 * @param callable|null $stream_callback Called with each decoded SSE chunk.
		 * @return array|WP_Error
		 */
		protected function handle_sse_streaming_response( $body, $model, $http_code, $stream_callback = null ) {
			if ( '' === trim( (string) $body ) ) {
				WP_MCP_AI_Logger::log_error( 'Empty SSE response from Unsloth.', array( 'model' => $model ) );

				return new WP_Error(
					'wp_mcp_ai_empty_streaming_response',
					__( 'Empty streaming response from Unsloth.', 'mcp-ai-wpoos' ),
					array( 'status' => (int) $http_code )
				);
			}

			if ( $http_code >= 400 ) {
				$decoded = json_decode( $body, true );

				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					$decoded = array();
				}

				return $this->handle_api_error( (int) $http_code, $decoded, array( 'body' => $body ), $model );
			}

			// If the server ignored stream:true and returned plain JSON, normalise it.
			if ( false === strpos( $body, 'data:' ) ) {
				$decoded = json_decode( $body, true );

				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					return new WP_Error(
						'wp_mcp_ai_invalid_response',
						__( 'Unsloth returned malformed JSON.', 'mcp-ai-wpoos' ),
						array( 'status' => (int) $http_code )
					);
				}

				return $this->normalize_response( $decoded, $model );
			}

			$lines = preg_split( "/\r\n|\r|\n/", (string) $body );

			$accumulated_content   = '';
			$accumulated_reasoning = '';
			$tool_calls_by_index   = array();
			$response_id           = '';
			$finish_reason         = null;
			$usage                 = null;
			$found_done            = false;

			foreach ( $lines as $line ) {
				$line = trim( (string) $line );

				if ( '' === $line || ':' === $line[0] ) {
					continue;
				}

				if ( 0 !== strpos( $line, 'data:' ) ) {
					continue;
				}

				$json = trim( substr( $line, 5 ) );

				if ( '[DONE]' === $json ) {
					$found_done = true;
					break;
				}

				$chunk = json_decode( $json, true );

				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $chunk ) ) {
					continue;
				}

				if ( '' === $response_id && isset( $chunk['id'] ) ) {
					$response_id = (string) $chunk['id'];
				}

				if ( null !== $stream_callback ) {
					call_user_func( $stream_callback, $chunk );
				}

				if ( empty( $chunk['choices'] ) || ! is_array( $chunk['choices'] ) ) {
					continue;
				}

				$choice = $chunk['choices'][0];
				$delta  = isset( $choice['delta'] ) && is_array( $choice['delta'] ) ? $choice['delta'] : array();

				if ( isset( $delta['content'] ) && is_string( $delta['content'] ) ) {
					$accumulated_content .= $delta['content'];
				}

				foreach ( array( 'reasoning_content', 'reasoning' ) as $reason_key ) {
					if ( isset( $delta[ $reason_key ] ) && is_string( $delta[ $reason_key ] ) ) {
						$accumulated_reasoning .= $delta[ $reason_key ];
					}
				}

				if ( isset( $delta['tool_calls'] ) && is_array( $delta['tool_calls'] ) ) {
					foreach ( $delta['tool_calls'] as $tc_delta ) {
						if ( ! is_array( $tc_delta ) || ! isset( $tc_delta['index'] ) ) {
							continue;
						}

						$tc_idx = (int) $tc_delta['index'];

						if ( ! isset( $tool_calls_by_index[ $tc_idx ] ) ) {
							$tool_calls_by_index[ $tc_idx ] = array(
								'index'    => $tc_idx,
								'id'       => '',
								'type'     => 'function',
								'function' => array(
									'name'      => '',
									'arguments' => '',
								),
							);
						}

						if ( isset( $tc_delta['id'] ) ) {
							$tool_calls_by_index[ $tc_idx ]['id'] = (string) $tc_delta['id'];
						}
						if ( isset( $tc_delta['type'] ) ) {
							$tool_calls_by_index[ $tc_idx ]['type'] = (string) $tc_delta['type'];
						}
						if ( isset( $tc_delta['function']['name'] ) ) {
							$tool_calls_by_index[ $tc_idx ]['function']['name'] .= (string) $tc_delta['function']['name'];
						}
						if ( isset( $tc_delta['function']['arguments'] ) ) {
							$tool_calls_by_index[ $tc_idx ]['function']['arguments'] .= (string) $tc_delta['function']['arguments'];
						}
					}
				}

				if ( isset( $choice['finish_reason'] ) && null !== $choice['finish_reason'] ) {
					$finish_reason = $choice['finish_reason'];
				}

				if ( isset( $chunk['usage'] ) && is_array( $chunk['usage'] ) ) {
					$usage = $chunk['usage'];
				}
			}

			if ( ! $found_done ) {
				WP_MCP_AI_Logger::log_event(
					'unsloth_stream',
					'SSE stream ended without [DONE] sentinel (model may have been interrupted).',
					array( 'model' => $model )
				);
			}

			$message = array(
				'role'    => 'assistant',
				'content' => $accumulated_content,
			);

			if ( '' !== $accumulated_reasoning ) {
				$message['reasoning_content'] = $accumulated_reasoning;
			}

			if ( ! empty( $tool_calls_by_index ) ) {
				ksort( $tool_calls_by_index );
				$message['tool_calls'] = array_values( $tool_calls_by_index );
			}

			$assembled = array(
				'id'      => $response_id,
				'object'  => 'chat.completion',
				'choices' => array(
					array(
						'index'         => 0,
						'message'       => $message,
						'finish_reason' => $finish_reason,
					),
				),
			);

			if ( null !== $usage ) {
				$assembled['usage'] = $usage;
			}

			WP_MCP_AI_Logger::log_event( 'unsloth_stream', 'SSE streaming response assembled.', array( 'model' => $model ) );

			return $this->normalize_response( $assembled, $model );
		}

		/**
		 * Perform a real-time SSE stream request to Unsloth using direct cURL.
		 *
		 * The wp_remote_post() call buffers the full response body, so a direct cURL
		 * CURLOPT_WRITEFUNCTION loop is used to forward tokens as they arrive.
		 *
		 * @param string   $url             Full chat/completions URL.
		 * @param array    $payload         Request payload (stream true).
		 * @param string   $model           Resolved model identifier.
		 * @param int      $timeout         Timeout in seconds.
		 * @param callable $stream_callback Invoked with each content/reasoning chunk.
		 * @return array|WP_Error
		 */
		protected function do_realtime_curl_stream( $url, array $payload, $model, $timeout, $stream_callback ) {
			$curl_headers = array(
				'Content-Type: application/json',
				'Accept: text/event-stream',
			);

			foreach ( $this->build_auth_headers() as $header_name => $header_value ) {
				$curl_headers[] = $header_name . ': ' . $header_value;
			}

			$parsed_url = wp_parse_url( $url );
			$host       = ! empty( $parsed_url['host'] ) ? $parsed_url['host'] : '';
			$settings   = WP_MCP_AI_Admin_Settings::get_settings();
			$bypass_ssl = isset( $settings['enable_loopback_ssl_bypass'] ) ? (bool) $settings['enable_loopback_ssl_bypass'] : true;
			$skip_ssl   = $bypass_ssl && class_exists( 'WP_MCP_AI_HTTP_Helper' ) && WP_MCP_AI_HTTP_Helper::is_loopback_address( $host );

			$sse_buffer          = '';
			$error_body          = '';
			$http_status         = 0;
			$accumulated_content = '';
			$accumulated_reason  = '';
			$tool_calls_by_idx   = array();
			$response_id         = '';
			$finish_reason       = null;
			$usage               = null;
			$found_done          = false;

			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_setopt_array
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_exec
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_errno
			// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_error

			$ch = curl_init();

			curl_setopt_array(
				$ch,
				array(
					CURLOPT_URL            => $url,
					CURLOPT_POST           => true,
					CURLOPT_POSTFIELDS     => wp_json_encode( $payload ),
					CURLOPT_HTTPHEADER     => $curl_headers,
					CURLOPT_TIMEOUT        => max( 120, $timeout ),
					CURLOPT_RETURNTRANSFER => false,
					CURLOPT_SSL_VERIFYPEER => ! $skip_ssl,
					CURLOPT_SSL_VERIFYHOST => $skip_ssl ? 0 : 2,

					CURLOPT_HEADERFUNCTION => function ( $_curl_handle, $header ) use ( &$http_status ) {
						if ( preg_match( '/^HTTP\/[\d.]+ (\d+)/', $header, $matches ) ) {
							$http_status = (int) $matches[1];
						}
						return strlen( $header );
					},

					CURLOPT_WRITEFUNCTION  => function ( $_curl_handle, $data ) use ( &$sse_buffer, &$error_body, &$http_status, &$accumulated_content, &$accumulated_reason, &$tool_calls_by_idx, &$response_id, &$finish_reason, &$usage, &$found_done, $stream_callback ) {
						if ( $http_status >= 400 ) {
							$error_body .= $data;
							return strlen( $data );
						}

						$sse_buffer .= $data;

						// phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition -- Standard SSE line-splitting loop.
						while ( false !== ( $newline_pos = strpos( $sse_buffer, "\n" ) ) ) {
							$line       = trim( substr( $sse_buffer, 0, $newline_pos ) );
							$sse_buffer = substr( $sse_buffer, $newline_pos + 1 );

							if ( '' === $line || ':' === $line[0] ) {
								continue;
							}

							if ( 'data: [DONE]' === $line || 'data:[DONE]' === $line ) {
								$found_done = true;
								continue;
							}

							if ( 0 !== strpos( $line, 'data:' ) ) {
								continue;
							}

							$chunk = json_decode( trim( substr( $line, 5 ) ), true );

							if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $chunk ) ) {
								continue;
							}

							if ( '' === $response_id && isset( $chunk['id'] ) ) {
								$response_id = (string) $chunk['id'];
							}

							$choice = isset( $chunk['choices'][0] ) ? $chunk['choices'][0] : array();
							$delta  = isset( $choice['delta'] ) && is_array( $choice['delta'] ) ? $choice['delta'] : array();

							if ( isset( $delta['content'] ) && is_string( $delta['content'] ) && '' !== $delta['content'] ) {
								$accumulated_content .= $delta['content'];
								call_user_func(
									$stream_callback,
									array(
										'choices' => array(
											array( 'delta' => array( 'content' => $delta['content'] ) ),
										),
									)
								);
							}

							foreach ( array( 'reasoning_content', 'reasoning' ) as $reason_key ) {
								if ( isset( $delta[ $reason_key ] ) && is_string( $delta[ $reason_key ] ) && '' !== $delta[ $reason_key ] ) {
									$accumulated_reason .= $delta[ $reason_key ];
									call_user_func(
										$stream_callback,
										array(
											'choices' => array(
												array( 'delta' => array( 'reasoning_content' => $delta[ $reason_key ] ) ),
											),
										)
									);
								}
							}

							if ( isset( $delta['tool_calls'] ) && is_array( $delta['tool_calls'] ) ) {
								foreach ( $delta['tool_calls'] as $tc_delta ) {
									if ( ! is_array( $tc_delta ) || ! isset( $tc_delta['index'] ) ) {
										continue;
									}

									$idx = (int) $tc_delta['index'];

									if ( ! isset( $tool_calls_by_idx[ $idx ] ) ) {
										$tool_calls_by_idx[ $idx ] = array(
											'index'    => $idx,
											'id'       => '',
											'type'     => 'function',
											'function' => array(
												'name' => '',
												'arguments' => '',
											),
										);
									}

									if ( isset( $tc_delta['id'] ) ) {
										$tool_calls_by_idx[ $idx ]['id'] = (string) $tc_delta['id'];
									}
									if ( isset( $tc_delta['type'] ) ) {
										$tool_calls_by_idx[ $idx ]['type'] = (string) $tc_delta['type'];
									}
									if ( isset( $tc_delta['function']['name'] ) ) {
										$tool_calls_by_idx[ $idx ]['function']['name'] .= (string) $tc_delta['function']['name'];
									}
									if ( isset( $tc_delta['function']['arguments'] ) ) {
										$tool_calls_by_idx[ $idx ]['function']['arguments'] .= (string) $tc_delta['function']['arguments'];
									}
								}
							}

							if ( isset( $choice['finish_reason'] ) && null !== $choice['finish_reason'] ) {
								$finish_reason = $choice['finish_reason'];
							}
							if ( isset( $chunk['usage'] ) && is_array( $chunk['usage'] ) ) {
								$usage = $chunk['usage'];
							}
						}

						return strlen( $data );
					},
				)
			);

			curl_exec( $ch );
			$curl_errno = curl_errno( $ch );
			$curl_error = curl_error( $ch );
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_init
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_setopt_array
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_exec
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_errno
			// phpcs:enable WordPress.WP.AlternativeFunctions.curl_curl_error

			if ( $curl_errno ) {
				WP_MCP_AI_Logger::log_error(
					'Unsloth real-time streaming failed.',
					array(
						'error' => $curl_error,
						'errno' => $curl_errno,
					)
				);

				if ( 28 === (int) $curl_errno ) {
					return new WP_Error(
						'wp_mcp_ai_unsloth_timeout',
						__( 'Unsloth did not answer in time. The model may still be loading; check Unsloth\'s console and increase the request timeout.', 'mcp-ai-wpoos' ),
						array( 'status' => 504 )
					);
				}

				return new WP_Error(
					'wp_mcp_ai_http_error',
					$curl_error ? $curl_error : __( 'cURL streaming request failed.', 'mcp-ai-wpoos' )
				);
			}

			if ( $http_status >= 400 ) {
				$decoded = json_decode( $error_body, true );

				if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
					$decoded = array();
				}

				return $this->handle_api_error( $http_status, $decoded, array( 'body' => $error_body ), $model );
			}

			if ( ! $found_done ) {
				WP_MCP_AI_Logger::log_event(
					'unsloth_realtime_stream',
					'Real-time SSE stream ended without [DONE] sentinel (model may have been interrupted).',
					array( 'model' => $model )
				);
			}

			$message = array(
				'role'    => 'assistant',
				'content' => $accumulated_content,
			);

			if ( '' !== $accumulated_reason ) {
				$message['reasoning_content'] = $accumulated_reason;
			}

			if ( ! empty( $tool_calls_by_idx ) ) {
				ksort( $tool_calls_by_idx );
				$message['tool_calls'] = array_values( $tool_calls_by_idx );
			}

			$assembled = array(
				'id'      => $response_id,
				'object'  => 'chat.completion',
				'choices' => array(
					array(
						'index'         => 0,
						'message'       => $message,
						'finish_reason' => $finish_reason,
					),
				),
			);

			if ( null !== $usage ) {
				$assembled['usage'] = $usage;
			}

			WP_MCP_AI_Logger::log_event( 'unsloth_realtime_stream', 'Real-time streaming response assembled.', array( 'model' => $model ) );

			return $this->normalize_response( $assembled, $model );
		}
	}
}
