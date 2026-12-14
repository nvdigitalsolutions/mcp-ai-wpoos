<?php
/**
 * ACP JSON-RPC 2.0 Dispatcher.
 *
 * Thin WordPress adapter over the shared lib/core AcpJsonRpcDispatcher. Keeps
 * the class name and constructor signature for backward compatibility.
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
 * Dispatcher for ACP JSON-RPC methods.
 */
class WP_MCP_AI_ACP_JSONRPC_Dispatcher {

	/**
	 * Session Manager instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager
	 */
	protected $session_manager;

	/**
	 * Session Bridge instance.
	 *
	 * @var WP_MCP_AI_ACP_Session_Bridge
	 */
	protected $session_bridge;

	/**
	 * Legacy chat service reference.
	 *
	 * @var mixed
	 */
	protected $chat_service = null;

	/**
	 * Shared core dispatcher.
	 *
	 * @var Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher|null
	 */
	protected $core = null;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_ACP_Session_Manager $session_manager Session manager.
	 * @param WP_MCP_AI_ACP_Session_Bridge  $session_bridge  Session bridge.
	 */
	public function __construct( WP_MCP_AI_ACP_Session_Manager $session_manager, WP_MCP_AI_ACP_Session_Bridge $session_bridge ) {
		$this->session_manager = $session_manager;
		$this->session_bridge  = $session_bridge;
		$this->session_bridge->set_session_manager( $session_manager );
	}

	/**
	 * Connected session manager.
	 *
	 * @return WP_MCP_AI_ACP_Session_Manager
	 */
	public function session_manager() {
		return $this->session_manager;
	}

	/**
	 * Connected session bridge.
	 *
	 * @return WP_MCP_AI_ACP_Session_Bridge
	 */
	public function session_bridge() {
		return $this->session_bridge;
	}

	/**
	 * Inject the chat service (legacy; forwarded to the bridge).
	 *
	 * @param mixed $chat_service Instance of chat service.
	 */
	public function set_chat_service( $chat_service ) {
		$this->chat_service = $chat_service;
		$this->session_bridge->set_chat_service( $chat_service );
	}

	/**
	 * Build the shared core dispatcher.
	 *
	 * @return Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher|null
	 */
	protected function core_dispatcher() {
		if ( null !== $this->core ) {
			return $this->core;
		}

		if ( ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpJsonRpcDispatcher' ) ) {
			return null;
		}

		$core_manager = $this->session_manager->core();

		if ( null === $core_manager ) {
			return null;
		}

		$version  = defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : '1.0.0';
		$protocol = new Nvoos\Core\Application\Acp\AcpProtocolV1( 'nv-oos', 'NV oOS', $version );

		$this->core = new Nvoos\Core\Application\Acp\AcpJsonRpcDispatcher(
			$core_manager,
			$protocol,
			$this->session_bridge->core_bridge()
		);

		return $this->core;
	}

	/**
	 * Process an incoming JSON-RPC request.
	 *
	 * @param array                                  $request Request body array.
	 * @param Nvoos\Core\Application\Acp\AcpConnectionContext|null $context Connection context (optional).
	 * @return array|null Response array in JSON-RPC format, or null for notifications.
	 */
	public function dispatch( $request, $context = null ) {
		$core = $this->core_dispatcher();

		if ( null === $core ) {
			return self::error_response( null, -32603, 'Internal error: ACP core is unavailable.' );
		}

		if ( null === $context ) {
			$principal = class_exists( 'WP_MCP_AI_ACP_Principal' )
				? WP_MCP_AI_ACP_Principal::from_auth_context(
					array(
						'user_id'             => get_current_user_id(),
						'token_authenticated' => false,
					)
				)
				: null;

			if ( null === $principal ) {
				return self::error_response( null, -32603, 'Internal error: ACP core is unavailable.' );
			}

			$context = new Nvoos\Core\Application\Acp\AcpConnectionContext( $principal, array(), array(), true );
		}

		return $core->dispatch( is_array( $request ) ? $request : array(), $context );
	}

	/**
	 * Format an error JSON-RPC response.
	 *
	 * @param mixed  $id      Request ID.
	 * @param int    $code    Error code.
	 * @param string $message Error message.
	 * @param array  $data    Optional error data.
	 * @return array
	 */
	protected static function error_response( $id, $code, $message, $data = array() ) {
		if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolV1' ) ) {
			return Nvoos\Core\Application\Acp\AcpProtocolV1::errorEnvelope( $id, $code, $message, $data );
		}

		$error = array(
			'code'    => $code,
			'message' => $message,
		);

		if ( ! empty( $data ) ) {
			$error['data'] = $data;
		}

		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => $error,
		);
	}
}
