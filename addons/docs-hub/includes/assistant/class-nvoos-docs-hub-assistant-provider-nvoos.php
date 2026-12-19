<?php
/**
 * NV oOS Docs Hub — NV oOS base-plugin assistant provider adapter.
 *
 * Uses the base plugin's documented public surface only:
 * `WP_MCP_AI_Language_Model_Router::create_chat_completion()` reached through
 * the `wp_mcp_ai_get_language_model_router()` helper, which returns the
 * configured router built from the site's existing NV oOS provider settings
 * and API keys. All base-plugin coupling is isolated in this file and guarded
 * with `class_exists()` / `function_exists()` so the Docs Hub stays a
 * dependency-free standalone plugin.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS provider adapter.
 *
 * @since 0.11.0
 */
class NV_oOS_Docs_Hub_Assistant_Provider_NVOS extends NV_oOS_Docs_Hub_Assistant_Provider_Base {

	/**
	 * Provider identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_id() {
		return 'nvoos';
	}

	/**
	 * Model identifier (empty means "let the NV oOS router choose").
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_model() {
		return $this->model;
	}

	/**
	 * Whether the NV oOS router surface is available.
	 *
	 * @since 0.11.0
	 *
	 * @return bool
	 */
	public static function is_available() {
		return NV_oOS_Docs_Hub_Assistant_Settings::is_nvoos_available();
	}

	/**
	 * Not used — the NV oOS adapter has no direct HTTP request.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Messages.
	 * @param array $options  Options.
	 * @return WP_Error
	 */
	protected function build_request( array $messages, array $options ) {
		return new WP_Error(
			'assistant_nvoos_unavailable',
			__( 'The NV oOS provider does not make direct HTTP requests.', 'nvoos-docs-hub' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Parse a normalized NV oOS chat completion array.
	 *
	 * The base router returns OpenAI-compatible normalized responses
	 * (`choices[0].message.content`).
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Normalized response array.
	 * @return array|WP_Error
	 */
	protected function parse_response( array $decoded ) {
		$text = '';
		if ( isset( $decoded['choices'][0]['message']['content'] ) ) {
			$content = $decoded['choices'][0]['message']['content'];
			if ( is_string( $content ) ) {
				$text = $content;
			} elseif ( is_array( $content ) ) {
				$pieces = array();
				foreach ( $content as $segment ) {
					if ( is_array( $segment ) && isset( $segment['text'] ) && is_string( $segment['text'] ) ) {
						$pieces[] = $segment['text'];
					} elseif ( is_string( $segment ) ) {
						$pieces[] = $segment;
					}
				}
				$text = implode( "\n", $pieces );
			}
		}
		$model      = isset( $decoded['model'] ) && is_string( $decoded['model'] ) && '' !== $decoded['model'] ? sanitize_text_field( $decoded['model'] ) : '';
		$prompt     = isset( $decoded['usage']['prompt_tokens'] ) ? (int) $decoded['usage']['prompt_tokens'] : null;
		$completion = isset( $decoded['usage']['completion_tokens'] ) ? (int) $decoded['usage']['completion_tokens'] : null;
		return $this->normalize_result( $text, $model, $prompt, $completion );
	}

	/**
	 * Run a completion through the NV oOS language model router.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Chat messages.
	 * @param array $options  Optional overrides.
	 * @return array|WP_Error
	 */
	public function complete( array $messages, array $options = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error(
				'assistant_nvoos_unavailable',
				__( 'The NV oOS base plugin is not active, so the NV oOS assistant mode is unavailable.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		/**
		 * Filter the router instance used by the NV oOS assistant adapter.
		 *
		 * Return an object exposing `create_chat_completion( $messages, $options )`
		 * to override the base plugin's router (useful for testing or custom
		 * routing layers).
		 *
		 * @since 0.11.0
		 *
		 * @param object|null $router   Router instance.
		 * @param array       $messages Chat messages.
		 * @param array       $options  Request options.
		 */
		$router = apply_filters( 'nvoos_docs_hub_assistant_nvoos_router', null, $messages, $options );

		if ( ! is_object( $router ) || ! method_exists( $router, 'create_chat_completion' ) ) {
			$router = null;
			if ( function_exists( 'wp_mcp_ai_get_language_model_router' ) ) {
				try {
					$router = wp_mcp_ai_get_language_model_router();
				} catch ( \Throwable $e ) {
					$router = null;
				}
			}
		}

		if ( ! is_object( $router ) || ! method_exists( $router, 'create_chat_completion' ) ) {
			return new WP_Error(
				'assistant_nvoos_unavailable',
				__( 'The NV oOS language model router is not available.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$router_options = array(
			'max_tokens'  => isset( $options['max_tokens'] ) ? max( 1, (int) $options['max_tokens'] ) : $this->max_tokens,
			'temperature' => isset( $options['temperature'] ) ? (float) $options['temperature'] : 0.2,
		);
		if ( '' !== $this->model ) {
			$router_options['model'] = $this->model;
		}

		/**
		 * Filter the options passed to the NV oOS language model router.
		 *
		 * Use this to pin a provider (e.g. `provider => 'openai'`) or change
		 * model/temperature for the docs assistant without touching the base
		 * plugin defaults.
		 *
		 * @since 0.11.0
		 *
		 * @param array $router_options Router options.
		 * @param array $messages       Chat messages.
		 */
		$router_options = apply_filters( 'nvoos_docs_hub_assistant_nvoos_options', $router_options, $messages );

		try {
			$result = $router->create_chat_completion( $messages, $router_options );
		} catch ( \Throwable $e ) {
			return new WP_Error(
				'assistant_provider_error',
				__( 'The NV oOS AI request failed. Please try again later.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		if ( is_wp_error( $result ) ) {
			return $this->map_nvoos_error( $result );
		}
		if ( ! is_array( $result ) ) {
			return new WP_Error(
				'assistant_malformed',
				__( 'The NV oOS AI provider returned an invalid response.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$normalized = $this->parse_response( $result );
		if ( ! is_wp_error( $normalized ) && '' === $normalized['model'] ) {
			$normalized['model'] = 'nvoos';
		}
		return $normalized;
	}

	/**
	 * Map a base-plugin WP_Error to the assistant error vocabulary.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_Error $error Base plugin error.
	 * @return WP_Error
	 */
	protected function map_nvoos_error( $error ) {
		$code    = (string) $error->get_error_code();
		$data    = $error->get_error_data();
		$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		$message = wp_strip_all_tags( (string) $error->get_error_message() );
		$message = sanitize_text_field( $message );
		if ( function_exists( 'mb_substr' ) ) {
			$message = mb_substr( trim( $message ), 0, 200 );
		} else {
			$message = substr( trim( $message ), 0, 200 );
		}
		$extra = array( 'status' => 503 );
		if ( '' !== $message ) {
			$extra['provider_message'] = $message;
		}

		if ( 429 === $status || false !== strpos( $code, 'rate_limit' ) ) {
			$extra['status'] = 429;
			return new WP_Error(
				'assistant_rate_limited',
				__( 'The AI provider is rate limiting requests. Please try again shortly.', 'nvoos-docs-hub' ),
				$extra
			);
		}
		if ( 401 === $status || 403 === $status ) {
			return new WP_Error(
				'assistant_auth',
				__( 'The NV oOS AI provider rejected its credentials. Check the API keys in the NV oOS settings.', 'nvoos-docs-hub' ),
				$extra
			);
		}
		if ( 400 === $status || 404 === $status ) {
			return new WP_Error(
				'assistant_bad_request',
				__( 'The NV oOS AI provider rejected the request. Check the NV oOS model settings.', 'nvoos-docs-hub' ),
				$extra
			);
		}
		if ( false !== strpos( $code, 'missing' ) || false !== strpos( $code, 'not_configured' ) || false !== strpos( $code, 'no_providers' ) ) {
			return new WP_Error(
				'assistant_not_configured',
				__( 'The NV oOS AI provider is not fully configured. Add a provider API key in the NV oOS settings.', 'nvoos-docs-hub' ),
				$extra
			);
		}
		if ( 503 === $status || false !== strpos( $code, 'circuit' ) || false !== strpos( $code, 'unavailable' ) || false !== strpos( $code, 'overloaded' ) ) {
			return new WP_Error(
				'assistant_unavailable',
				__( 'The NV oOS AI provider is temporarily unavailable. Please try again later.', 'nvoos-docs-hub' ),
				$extra
			);
		}
		return new WP_Error(
			'assistant_provider_error',
			__( 'The NV oOS AI provider returned an error. Please try again later.', 'nvoos-docs-hub' ),
			$extra
		);
	}
}
