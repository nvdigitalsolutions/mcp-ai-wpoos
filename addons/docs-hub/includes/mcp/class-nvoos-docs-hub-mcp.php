<?php
/**
 * NV oOS Docs Hub — Docs MCP server.
 *
 * Stateless JSON-RPC 2.0 over HTTP: `initialize`, `notifications/initialized`,
 * `ping`, `tools/list` and `tools/call`. Requests are rate-limited per salted
 * IP hash and per site. Responses always use `Content-Type: application/json;
 * charset=utf-8` and never stream (tools are fast and stateless).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs MCP JSON-RPC controller.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_MCP {

	/**
	 * Current MCP protocol version.
	 *
	 * @var string
	 */
	const PROTOCOL_VERSION = '2025-06-18';

	/**
	 * Supported protocol versions.
	 *
	 * @var string[]
	 */
	const SUPPORTED_VERSIONS = array( '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Maximum request body size in bytes (64 KB).
	 *
	 * @var int
	 */
	const MAX_BODY_BYTES = 65536;

	/**
	 * Handle a raw MCP HTTP request body.
	 *
	 * @since 0.7.0
	 *
	 * @param string $raw_body Raw JSON request body.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function handle_request( $raw_body ) {
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['mcp_enabled'] ) ) {
			return array(
				'status'  => 404,
				'headers' => array(
					'Content-Type'           => 'application/json; charset=utf-8',
					'X-Content-Type-Options' => 'nosniff',
				),
				'body'    => '',
			);
		}

		if ( strlen( (string) $raw_body ) > self::MAX_BODY_BYTES ) {
			return self::json_response(
				self::error_payload( null, -32700, __( 'Request body is too large.', 'nvoos-docs-hub' ) ),
				413
			);
		}

		$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'mcp' );
		if ( empty( $limited['allowed'] ) ) {
			$response                           = self::json_response(
				self::error_payload( null, -32000, __( 'Rate limit exceeded. Please try again later.', 'nvoos-docs-hub' ) ),
				429
			);
			$response['headers']['Retry-After'] = (string) max( 1, (int) $limited['retry_after'] );
			return $response;
		}

		$object = json_decode( (string) $raw_body );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_object( $object ) ) {
			return self::json_response( self::error_payload( null, -32700, __( 'Parse error: invalid JSON.', 'nvoos-docs-hub' ) ) );
		}

		// Preserve an explicit null id vs an absent id (notification).
		$has_id = property_exists( $object, 'id' );
		$id     = $has_id ? $object->id : null;

		if ( isset( $object->jsonrpc ) && '2.0' !== $object->jsonrpc ) {
			return self::json_response( self::error_payload( $id, -32600, __( 'Invalid Request: jsonrpc must be "2.0".', 'nvoos-docs-hub' ) ) );
		}
		if ( ! isset( $object->method ) || ! is_string( $object->method ) || '' === $object->method ) {
			return self::json_response( self::error_payload( $id, -32600, __( 'Invalid Request: method is required.', 'nvoos-docs-hub' ) ) );
		}

		$method = $object->method;
		$params = isset( $object->params ) && is_object( $object->params )
			? get_object_vars( $object->params )
			: ( isset( $object->params ) && is_array( $object->params ) ? $object->params : array() );

		// Notifications never get a JSON-RPC response.
		if ( ! $has_id || 0 === strpos( $method, 'notifications/' ) ) {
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

		$response = self::dispatch( $method, $params, $id );
		return self::json_response( $response );
	}

	/**
	 * Dispatch a JSON-RPC method.
	 *
	 * @since 0.7.0
	 *
	 * @param string $method Method name.
	 * @param array  $params Parameters.
	 * @param mixed  $id     Request id.
	 * @return array JSON-RPC response payload.
	 */
	private static function dispatch( $method, $params, $id ) {
		switch ( $method ) {
			case 'initialize':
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
						'serverInfo'      => array(
							'name'    => 'nvoos-docs-hub',
							'version' => defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0.0.0',
						),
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
						'tools' => NV_oOS_Docs_Hub_MCP_Tools::definitions(),
					),
				);

			case 'tools/call':
				$name      = isset( $params['name'] ) && is_string( $params['name'] ) ? $params['name'] : '';
				$raw_args  = isset( $params['arguments'] ) ? $params['arguments'] : array();
				$arguments = is_array( $raw_args ) ? $raw_args : ( is_object( $raw_args ) ? get_object_vars( $raw_args ) : array() );
				if ( '' === $name ) {
					return self::error_payload( $id, -32602, __( 'Invalid params: tool name is required.', 'nvoos-docs-hub' ) );
				}

				$result = NV_oOS_Docs_Hub_MCP_Tools::call( $name, $arguments );
				if ( is_wp_error( $result ) ) {
					$code = $result->get_error_code();
					if ( in_array( $code, array( 'invalid_params', 'unknown_tool' ), true ) ) {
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
					sprintf( /* translators: %s: JSON-RPC method name */ __( 'Method not found: %s', 'nvoos-docs-hub' ), $method )
				);
		}
	}

	/**
	 * Build a JSON-RPC error payload.
	 *
	 * @since 0.7.0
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
	 * @since 0.7.0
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
}
