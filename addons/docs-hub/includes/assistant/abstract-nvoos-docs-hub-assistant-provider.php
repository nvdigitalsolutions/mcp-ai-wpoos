<?php
/**
 * NV oOS Docs Hub — Base AI assistant provider adapter.
 *
 * Shared HTTP transport, endpoint validation, response-size caps and error
 * normalization for the BYO provider adapters. No user cookies are forwarded,
 * provider response bodies are capped, and API keys are only ever sent in
 * request headers (never in URLs or error messages).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract provider base shared by the HTTP-backed providers.
 *
 * @since 0.11.0
 */
abstract class NV_oOS_Docs_Hub_Assistant_Provider_Base implements NV_oOS_Docs_Hub_Assistant_Provider {

	/**
	 * Maximum accepted provider response body size in bytes (256 KB).
	 *
	 * @var int
	 */
	const MAX_RESPONSE_BYTES = 262144;

	/**
	 * Model identifier.
	 *
	 * @var string
	 */
	protected $model = '';

	/**
	 * API key (empty for local providers).
	 *
	 * @var string
	 */
	protected $api_key = '';

	/**
	 * Base URL override.
	 *
	 * @var string
	 */
	protected $base_url = '';

	/**
	 * Request timeout in seconds.
	 *
	 * @var int
	 */
	protected $timeout = 30;

	/**
	 * Default max tokens for a completion.
	 *
	 * @var int
	 */
	protected $max_tokens = 700;

	/**
	 * Constructor.
	 *
	 * @since 0.11.0
	 *
	 * @param array $args Optional: model, api_key, base_url, timeout, max_tokens.
	 */
	public function __construct( $args = array() ) {
		$args             = is_array( $args ) ? $args : array();
		$this->model      = isset( $args['model'] ) ? (string) $args['model'] : '';
		$this->api_key    = isset( $args['api_key'] ) ? (string) $args['api_key'] : '';
		$this->base_url   = isset( $args['base_url'] ) ? (string) $args['base_url'] : '';
		$this->timeout    = isset( $args['timeout'] ) ? max( 5, min( 120, (int) $args['timeout'] ) ) : 30;
		$this->max_tokens = isset( $args['max_tokens'] ) ? max( 100, min( 2000, (int) $args['max_tokens'] ) ) : 700;
	}

	/**
	 * Resolved model identifier.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	public function get_model() {
		if ( '' !== $this->model ) {
			return $this->model;
		}
		return NV_oOS_Docs_Hub_Assistant_Settings::default_model( $this->get_id() );
	}

	/**
	 * Build the provider HTTP request.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Chat messages.
	 * @param array $options  Request options.
	 * @return array|WP_Error `{ url, headers, body }` or WP_Error.
	 */
	abstract protected function build_request( array $messages, array $options );

	/**
	 * Parse and normalize a decoded provider response.
	 *
	 * @since 0.11.0
	 *
	 * @param array $decoded Decoded JSON body.
	 * @return array|WP_Error `{ text, model, usage }` or WP_Error.
	 */
	abstract protected function parse_response( array $decoded );

	/**
	 * Run the completion request.
	 *
	 * @since 0.11.0
	 *
	 * @param array $messages Chat messages.
	 * @param array $options  Optional overrides.
	 * @return array|WP_Error
	 */
	public function complete( array $messages, array $options = array() ) {
		$request = $this->build_request( $messages, $options );
		if ( is_wp_error( $request ) ) {
			return $request;
		}

		$url   = isset( $request['url'] ) ? (string) $request['url'] : '';
		$valid = $this->validate_endpoint( $url );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$body = wp_json_encode( isset( $request['body'] ) ? $request['body'] : array() );
		if ( false === $body ) {
			return new WP_Error(
				'assistant_request_failed',
				__( 'Could not encode the assistant request.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		$args = array(
			'headers'             => isset( $request['headers'] ) && is_array( $request['headers'] ) ? $request['headers'] : array(),
			'body'                => $body,
			'timeout'             => $this->timeout,
			'redirection'         => 0,
			'limit_response_size' => self::MAX_RESPONSE_BYTES,
			'user-agent'          => $this->user_agent(),
			// Never forward the visitor's cookies to the AI provider.
			'cookies'             => array(),
		);

		// The safe HTTP API rejects loopback and private addresses — ideal for
		// remote providers. Local models (Ollama, LM Studio) are reached over
		// loopback only, validated by validate_endpoint() first.
		$response = $this->is_loopback_url( $url )
			? wp_remote_post( $url, $args )
			: wp_safe_remote_post( $url, $args );

		if ( is_wp_error( $response ) ) {
			return $this->map_transport_error( $response );
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );

		if ( strlen( $raw ) > self::MAX_RESPONSE_BYTES || ( $code >= 200 && $code < 300 && strlen( $raw ) >= self::MAX_RESPONSE_BYTES ) ) {
			return new WP_Error(
				'assistant_response_too_large',
				__( 'The AI provider returned a response that is too large.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		if ( $code < 200 || $code >= 300 ) {
			return $this->map_http_error( $code, $raw );
		}

		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error(
				'assistant_malformed',
				__( 'The AI provider returned an invalid response.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}

		return $this->parse_response( $decoded );
	}

	/**
	 * Normalize a successful completion payload.
	 *
	 * @since 0.11.0
	 *
	 * @param string   $text              Answer text.
	 * @param string   $model             Model identifier.
	 * @param int|null $prompt_tokens     Prompt tokens (optional).
	 * @param int|null $completion_tokens Completion tokens (optional).
	 * @return array|WP_Error
	 */
	protected function normalize_result( $text, $model, $prompt_tokens = null, $completion_tokens = null ) {
		$text = trim( (string) $text );
		if ( '' === $text ) {
			return new WP_Error(
				'assistant_malformed',
				__( 'The AI provider returned an empty response.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		$usage = array();
		if ( null !== $prompt_tokens ) {
			$usage['prompt_tokens'] = max( 0, (int) $prompt_tokens );
		}
		if ( null !== $completion_tokens ) {
			$usage['completion_tokens'] = max( 0, (int) $completion_tokens );
		}
		return array(
			'text'  => $text,
			'model' => '' !== (string) $model ? (string) $model : $this->get_model(),
			'usage' => $usage,
		);
	}

	/**
	 * Build the request user agent from the site name.
	 *
	 * @since 0.11.0
	 *
	 * @return string
	 */
	protected function user_agent() {
		$site = '';
		if ( function_exists( 'get_bloginfo' ) ) {
			$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$site = trim( preg_replace( '/[\r\n]+/', ' ', $site ) );
		if ( '' === $site ) {
			$site = 'WordPress';
		}
		$version = defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0';
		$agent   = $site . ' NV-oOS-Docs-Hub/' . $version;
		return substr( $agent, 0, 120 );
	}

	/**
	 * Extract the host component of a URL (lowercase).
	 *
	 * @since 0.11.0
	 *
	 * @param string $url URL.
	 * @return string
	 */
	protected function host_of( $url ) {
		$host = wp_parse_url( (string) $url, PHP_URL_HOST );
		return is_string( $host ) ? strtolower( $host ) : '';
	}

	/**
	 * Whether a host is a loopback hostname.
	 *
	 * @since 0.11.0
	 *
	 * @param string $host Hostname.
	 * @return bool
	 */
	protected function is_loopback_host( $host ) {
		return in_array( strtolower( (string) $host ), array( 'localhost', '127.0.0.1', '::1', '[::1]' ), true );
	}

	/**
	 * Whether a URL points at a loopback host.
	 *
	 * @since 0.11.0
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	protected function is_loopback_url( $url ) {
		return $this->is_loopback_host( $this->host_of( $url ) );
	}

	/**
	 * Validate an outbound endpoint URL.
	 *
	 * HTTPS is required except for loopback hosts.
	 *
	 * @since 0.11.0
	 *
	 * @param string $url Endpoint URL.
	 * @return true|WP_Error
	 */
	protected function validate_endpoint( $url ) {
		$parts = wp_parse_url( (string) $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return new WP_Error(
				'assistant_invalid_endpoint',
				__( 'The AI provider endpoint URL is invalid.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		if ( ! empty( $parts['user'] ) || ! empty( $parts['pass'] ) ) {
			return new WP_Error(
				'assistant_invalid_endpoint',
				__( 'The AI provider endpoint URL must not include credentials.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		$scheme = strtolower( (string) $parts['scheme'] );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return new WP_Error(
				'assistant_invalid_endpoint',
				__( 'The AI provider endpoint URL must use HTTPS.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		if ( 'http' === $scheme && ! $this->is_loopback_host( (string) $parts['host'] ) ) {
			return new WP_Error(
				'assistant_insecure_endpoint',
				__( 'The AI provider endpoint must use HTTPS (plain HTTP is only allowed for localhost).', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		return true;
	}

	/**
	 * Map a transport-level failure to a normalized WP_Error.
	 *
	 * @since 0.11.0
	 *
	 * @param WP_Error $error Transport error.
	 * @return WP_Error
	 */
	protected function map_transport_error( $error ) {
		$message = strtolower( (string) $error->get_error_message() );
		if ( false !== strpos( $message, 'timed out' ) || false !== strpos( $message, 'timeout' ) || false !== strpos( $message, 'curl error 28' ) ) {
			return new WP_Error(
				'assistant_timeout',
				__( 'The AI provider did not respond in time. Please try again.', 'nvoos-docs-hub' ),
				array( 'status' => 503 )
			);
		}
		return new WP_Error(
			'assistant_unreachable',
			__( 'The AI provider could not be reached. Please try again later.', 'nvoos-docs-hub' ),
			array( 'status' => 503 )
		);
	}

	/**
	 * Map an HTTP error response to a normalized WP_Error.
	 *
	 * @since 0.11.0
	 *
	 * @param int    $code HTTP status code.
	 * @param string $raw  Raw response body.
	 * @return WP_Error
	 */
	protected function map_http_error( $code, $raw ) {
		$code    = (int) $code;
		$details = $this->extract_error_message( $raw );
		$data    = array( 'status' => 503 );
		if ( '' !== $details ) {
			$data['provider_message'] = $details;
		}
		if ( 401 === $code || 403 === $code ) {
			$data['status'] = 503;
			return new WP_Error(
				'assistant_auth',
				__( 'The AI provider rejected the API key. Check the assistant API key in the settings.', 'nvoos-docs-hub' ),
				$data
			);
		}
		if ( 429 === $code ) {
			$data['status'] = 429;
			return new WP_Error(
				'assistant_rate_limited',
				__( 'The AI provider is rate limiting requests. Please try again shortly.', 'nvoos-docs-hub' ),
				$data
			);
		}
		if ( 400 === $code || 404 === $code || 422 === $code ) {
			return new WP_Error(
				'assistant_bad_request',
				__( 'The AI provider rejected the request. Check the model name in the assistant settings.', 'nvoos-docs-hub' ),
				$data
			);
		}
		if ( $code >= 500 ) {
			return new WP_Error(
				'assistant_unavailable',
				__( 'The AI provider is temporarily unavailable. Please try again later.', 'nvoos-docs-hub' ),
				$data
			);
		}
		return new WP_Error(
			'assistant_http_error',
			__( 'The AI provider returned an unexpected error.', 'nvoos-docs-hub' ),
			$data
		);
	}

	/**
	 * Extract a short, sanitized provider error message from a response body.
	 *
	 * @since 0.11.0
	 *
	 * @param string $raw Raw body.
	 * @return string
	 */
	protected function extract_error_message( $raw ) {
		$decoded = json_decode( (string) $raw, true );
		$message = '';
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['error']['message'] ) && is_string( $decoded['error']['message'] ) ) {
				$message = $decoded['error']['message'];
			} elseif ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
				$message = $decoded['error'];
			} elseif ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				$message = $decoded['message'];
			}
		}
		$message = wp_strip_all_tags( $message );
		$message = sanitize_text_field( $message );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( trim( $message ), 0, 200 );
		}
		return substr( trim( $message ), 0, 200 );
	}
}
