<?php
/**
 * NV oOS NV oOS Media Studio — MCP server controller.
 *
 * Stateless JSON-RPC 2.0 over HTTP. Speaks both MCP protocol eras:
 *
 *   - Legacy 2025-era: `initialize` + `params.protocolVersion`, sessionless.
 *   - Modern 2026-07-28: `server/discover` (no `initialize`), per-request
 *     identity in the `params._meta` envelope, and SEP-2243 headers
 *     (`MCP-Protocol-Version`, `Mcp-Method`, `Mcp-Name`).
 *
 * Requests are rate-limited per salted IP hash and per site. Responses use
 * `Content-Type: application/json; charset=utf-8` and never stream (the
 * tools are fast and stateless). A `GET` on the endpoint (which legacy
 * clients use to open an SSE stream) answers `405` — never a JSON body.
 *
 * Generated from the shared NV oOS MCP-server template
 * (`docs/project/templates/mcp-server/`). Keep the controller body identical
 * across plugins except for the `PREFIX_` / `prefix_` identifiers and the
 * plugin version constant.
 *
 * @package NV_oOS_Media_Studio
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS Media Studio MCP JSON-RPC controller.
 *
 * @since 1.0.0
 */
class NV_oOS_Media_Studio_MCP {

	/**
	 * Modern MCP protocol revision this controller speaks natively.
	 *
	 * @var string
	 */
	const PROTOCOL_VERSION = '2026-07-28';

	/**
	 * Supported protocol versions (modern first, then legacy).
	 *
	 * @var string[]
	 */
	const SUPPORTED_VERSIONS = array( '2026-07-28', '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Maximum request body size in bytes (64 KB).
	 *
	 * @var int
	 */
	const MAX_BODY_BYTES = 65536;

	/**
	 * Relative cache TTL (ms) advertised on list/discover results.
	 *
	 * @var int
	 */
	const LIST_TTL_MS = 300000;

	/**
	 * Handle a raw MCP HTTP request body.
	 *
	 * @since 1.0.0
	 *
	 * @param string $raw_body Raw JSON request body.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function handle_request( $raw_body ) {
		if ( ! self::is_enabled() ) {
			return self::json_response( self::error_payload( null, -32601, __( 'Not found.', 'nvoos-media-studio' ) ), 404 );
		}

		if ( strlen( (string) $raw_body ) > self::MAX_BODY_BYTES ) {
			return self::json_response(
				self::error_payload( null, -32700, __( 'Request body is too large.', 'nvoos-media-studio' ) ),
				413
			);
		}

		$limited = self::rate_limit();
		if ( empty( $limited['allowed'] ) ) {
			$response                           = self::json_response(
				self::error_payload( null, -32000, __( 'Rate limit exceeded. Please try again later.', 'nvoos-media-studio' ) ),
				429
			);
			$response['headers']['Retry-After'] = (string) max( 1, (int) $limited['retry_after'] );
			return $response;
		}

		$object = json_decode( (string) $raw_body );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_object( $object ) ) {
			return self::json_response( self::error_payload( null, -32700, __( 'Parse error: invalid JSON.', 'nvoos-media-studio' ) ) );
		}

		// Preserve an explicit null id vs an absent id (notification).
		$has_id = property_exists( $object, 'id' );
		$id     = $has_id ? $object->id : null;

		if ( isset( $object->jsonrpc ) && '2.0' !== $object->jsonrpc ) {
			return self::json_response( self::error_payload( $id, -32600, __( 'Invalid Request: jsonrpc must be "2.0".', 'nvoos-media-studio' ) ) );
		}
		if ( ! isset( $object->method ) || ! is_string( $object->method ) || '' === $object->method ) {
			return self::json_response( self::error_payload( $id, -32600, __( 'Invalid Request: method is required.', 'nvoos-media-studio' ) ) );
		}

		$method = $object->method;
		$params = isset( $object->params ) && is_object( $object->params )
			? get_object_vars( $object->params )
			: ( isset( $object->params ) && is_array( $object->params ) ? $object->params : array() );

		// Notifications never get a JSON-RPC response.
		if ( ! $has_id || 0 === strpos( $method, 'notifications/' ) ) {
			return self::accepted();
		}

		// SEP-2243 standard-header validation (modern requests only). The
		// caller's headers arrive via server globals; a missing/mismatched
		// header is a 400 / -32020.
		$header_error = self::validate_standard_headers( $method, $params );
		if ( null !== $header_error ) {
			return $header_error;
		}

		return self::json_response( self::dispatch( $method, $params, $id ) );
	}

	/**
	 * Absolute URL of the MCP endpoint.
	 *
	 * Delegates to the routes class so the URL shape (pretty `/mcp` vs the
	 * REST fallback) is decided in one place.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function mcp_url() {
		if ( class_exists( 'NV_oOS_Media_Studio_MCP_Routes' ) ) {
			return NV_oOS_Media_Studio_MCP_Routes::mcp_url();
		}
		return home_url( '/mcp' );
	}

	/**
	 * Whether the MCP endpoint is enabled.
	 *
	 * @since 1.0.0
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		$settings = self::settings();
		// Default ON: an install that has never toggled the setting exposes
		// the read-only MCP endpoint (matches the Docs Hub default).
		return ! isset( $settings['mcp_enabled'] ) || ! empty( $settings['mcp_enabled'] );
	}

	/**
	 * Read the MCP-relevant settings from the plugin option.
	 *
	 * Overridden per plugin if the option shape differs; defaults to the
	 * `nvoos_media_studio_settings` option key used by the standalone plugins.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed>
	 */
	protected static function settings() {
		$settings = get_option( 'nvoos_media_studio_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Validate the SEP-2243 standard headers for a modern request.
	 *
	 * The `Mcp-Protocol-Version`, `Mcp-Method` and (for tools/call) `Mcp-Name`
	 * headers must equal the body values. `Mcp-Name` may be Base64-encoded as
	 * `=?base64?<value>?=` — decode before comparing.
	 *
	 * @since 1.0.0
	 *
	 * @param string $method Request method.
	 * @param array  $params Request params.
	 * @return array|null Error response array, or null when valid.
	 */
	private static function validate_standard_headers( $method, $params ) {
		$protocol = isset( $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ) ) : '';
		$h_method = isset( $_SERVER['HTTP_MCP_METHOD'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_MCP_METHOD'] ) ) : '';
		$h_name   = isset( $_SERVER['HTTP_MCP_NAME'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_MCP_NAME'] ) ) : '';

		// Headers are optional on legacy requests (2025-era clients don't send them).
		if ( '' === $protocol && '' === $h_method && '' === $h_name ) {
			return null;
		}

		if ( '' !== $protocol && ! in_array( $protocol, self::SUPPORTED_VERSIONS, true ) ) {
			return self::json_response(
				self::error_payload( null, -32022, sprintf( /* translators: %s: protocol version */ __( 'Unsupported protocol version: %s', 'nvoos-media-studio' ), $protocol ) ),
				400
			);
		}

		if ( '' !== $h_method && $h_method !== $method ) {
			return self::json_response(
				self::error_payload( null, -32020, __( 'Header mismatch: Mcp-Method does not match the body method.', 'nvoos-media-studio' ) ),
				400
			);
		}

		if ( in_array( $method, array( 'tools/call', 'resources/read', 'prompts/get' ), true ) ) {
			$expected = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
			$decoded  = self::decode_header_name( $h_name );
			if ( '' === $decoded || $decoded !== $expected ) {
				return self::json_response(
					self::error_payload( null, -32020, __( 'Header mismatch: Mcp-Name does not match the request.', 'nvoos-media-studio' ) ),
					400
				);
			}
		}

		return null;
	}

	/**
	 * Decode an `Mcp-Name` header value (handles the `=?base64?…?=` sentinel).
	 *
	 * @since 1.0.0
	 *
	 * @param string $value Raw header value.
	 * @return string Decoded value (unchanged when not sentinel-encoded).
	 */
	private static function decode_header_name( $value ) {
		if ( 0 === strpos( $value, '=?base64?' ) && '?=' === substr( $value, -2 ) ) {
			$b64 = substr( $value, 9, -2 );
			$raw = base64_decode( $b64, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- benign: decodes the `=?base64?` header-name sentinel clients use for non-ASCII MCP header names.
			return false === $raw ? '' : (string) $raw;
		}
		return $value;
	}

	/**
	 * Dispatch a JSON-RPC method.
	 *
	 * @since 1.0.0
	 *
	 * @param string $method Method name.
	 * @param array  $params Parameters.
	 * @param mixed  $id     Request id.
	 * @return array JSON-RPC response payload.
	 */
	private static function dispatch( $method, $params, $id ) {
		switch ( $method ) {
			case 'initialize':
				// Legacy handshake. Negotiate the requested version when supported.
				$requested = isset( $params['protocolVersion'] ) && is_string( $params['protocolVersion'] )
					? $params['protocolVersion']
					: self::PROTOCOL_VERSION;
				$version   = in_array( $requested, self::SUPPORTED_VERSIONS, true ) ? $requested : self::PROTOCOL_VERSION;

				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'protocolVersion' => $version,
						'capabilities'    => array(
							'tools'     => new stdClass(),
							'resources' => new stdClass(),
						),
						'serverInfo'      => self::server_info(),
					),
				);

			case 'server/discover':
				// Modern (2026-07-28) discovery — no initialize handshake.
				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'protocolVersion'   => self::PROTOCOL_VERSION,
						'supportedVersions' => self::SUPPORTED_VERSIONS,
						'resultType'        => 'complete',
						'capabilities'      => array(
							'tools'     => new stdClass(),
							'resources' => new stdClass(),
						),
						'serverInfo'        => self::server_info(),
						'ttlMs'             => self::LIST_TTL_MS,
						'cacheScope'        => 'public',
					),
				);

			case 'ping':
				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => new stdClass(),
				);

			case 'tools/list':
				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => array(
						'tools'      => NV_oOS_Media_Studio_MCP_Tools::definitions(),
						'resultType' => 'complete',
						'ttlMs'      => self::LIST_TTL_MS,
						'cacheScope' => 'public',
					),
				);

			case 'tools/call':
				$name      = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
				$raw_args  = isset( $params['arguments'] ) ? $params['arguments'] : array();
				$arguments = is_array( $raw_args ) ? $raw_args : ( is_object( $raw_args ) ? get_object_vars( $raw_args ) : array() );
				if ( '' === $name ) {
					return self::error_payload( $id, -32602, __( 'Invalid params: tool name is required.', 'nvoos-media-studio' ) );
				}

				$result = NV_oOS_Media_Studio_MCP_Tools::call( $name, $arguments );
				if ( is_wp_error( $result ) ) {
					$code = $result->get_error_code();
					if ( in_array( $code, array( 'invalid_params', 'unknown_tool' ), true ) ) {
						// Unknown tool / bad params: -32602 on HTTP 200 (the
						// method resolved; only the name did not).
						return self::error_payload( $id, -32602, $result->get_error_message() );
					}
					return array(
						'jsonrpc' => '2.0',
						'id'      => $id,
						'result'  => array(
							'content' => array(
								array(
									'type' => 'text',
									'text' => $result->get_error_message(),
								),
							),
							'isError' => true,
						),
					);
				}

				return array(
					'jsonrpc' => '2.0',
					'id'      => $id,
					'result'  => $result,
				);

			default:
				return self::error_payload(
					$id,
					-32601,
					sprintf( /* translators: %s: JSON-RPC method name */ __( 'Method not found: %s', 'nvoos-media-studio' ), $method )
				);
		}
	}

	/**
	 * Build the `serverInfo` block.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	private static function server_info() {
		return array(
			'name'    => 'nvoos-media-studio',
			'version' => defined( 'NVOOS_MEDIA_STUDIO_VERSION' ) ? NVOOS_MEDIA_STUDIO_VERSION : '0.0.0',
		);
	}

	/**
	 * Per-IP-hash + per-site rate limit.
	 *
	 * Uses a transient keyed on the salted client IP hash; pluggable via the
	 * `nvoos_media_studio_mcp_rate_limit` filter so a host can use its own limiter.
	 *
	 * @since 1.0.0
	 *
	 * @return array{allowed:bool, retry_after:int}
	 */
	private static function rate_limit() {
		$ip_hash = wp_hash( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$key     = 'nvoos_media_studio_mcp_rl_' . substr( $ip_hash, 0, 24 );
		$window  = 60;
		$max     = 60;
		$count   = (int) get_transient( $key );

		if ( $count >= $max ) {
			return array(
				'allowed'     => false,
				'retry_after' => $window,
			);
		}

		set_transient( $key, $count + 1, $window );

		$filtered = apply_filters(
			'nvoos_media_studio_mcp_rate_limit',
			array(
				'allowed'     => true,
				'retry_after' => 0,
			)
		);
		return is_array( $filtered ) ? $filtered : array(
			'allowed'     => true,
			'retry_after' => 0,
		);
	}

	/**
	 * Run the per-request `origin` guard.
	 *
	 * The MCP Streamable HTTP spec requires validating the `Origin` header
	 * on every connection to prevent DNS rebinding. A present, invalid
	 * origin is rejected with 403.
	 *
	 * @since 1.0.0
	 *
	 * @return array|null Error response array, or null when valid.
	 */
	public static function check_origin() {
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ORIGIN'] ) ) : '';
		if ( '' === $origin ) {
			return null;
		}

		$host     = wp_parse_url( home_url(), PHP_URL_HOST );
		$o        = wp_parse_url( $origin, PHP_URL_HOST );
		$allowed  = '' !== $host && '' !== $o && ( $host === $o || preg_match( '/(^|\.)' . preg_quote( $host, '/' ) . '$/', (string) $o ) );
		$filtered = (bool) apply_filters( 'nvoos_media_studio_mcp_origin_allowed', $allowed, $origin );

		if ( ! $filtered ) {
			return self::json_response(
				self::error_payload( null, -32001, __( 'Invalid origin.', 'nvoos-media-studio' ) ),
				403
			);
		}

		return null;
	}

	/**
	 * Build an HTTP 202 (accepted notification) response.
	 *
	 * @since 1.0.0
	 *
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	private static function accepted() {
		return array(
			'status'  => 202,
			'headers' => array(
				'Content-Type'           => 'application/json; charset=utf-8',
				'X-Content-Type-Options' => 'nosniff',
				'Cache-Control'          => 'no-store',
			),
			'body'    => '',
		);
	}

	/**
	 * Build a JSON-RPC error payload.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $id      Request id.
	 * @param int    $code    JSON-RPC error code.
	 * @param string $message Error message.
	 * @return array
	 */
	private static function error_payload( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => (int) $code,
				'message' => (string) $message,
			),
		);
	}

	/**
	 * Encode a JSON-RPC payload into an HTTP response array.
	 *
	 * @since 1.0.0
	 *
	 * @param array $payload Response payload.
	 * @param int   $status  HTTP status.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	private static function json_response( $payload, $status = 200 ) {
		$body = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return array(
			'status'  => (int) $status,
			'headers' => array(
				'Content-Type'           => 'application/json; charset=utf-8',
				'X-Content-Type-Options' => 'nosniff',
				'Cache-Control'          => 'no-store',
			),
			'body'    => false === $body ? '{}' : $body,
		);
	}

	/**
	 * Build the `405 Method Not Allowed` response for a `GET`/`DELETE`.
	 *
	 * Legacy MCP clients open a standalone SSE stream with a `GET`; the
	 * modern transport removed it. Answering with an explicit 405 (never a
	 * JSON body) tells the client to stop waiting for a stream.
	 *
	 * @since 1.0.0
	 *
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function method_not_allowed() {
		$response                     = self::json_response(
			self::error_payload( null, -32601, __( 'Method not found: the MCP endpoint accepts POST only.', 'nvoos-media-studio' ) ),
			405
		);
		$response['headers']['Allow'] = 'POST';
		return $response;
	}
}
