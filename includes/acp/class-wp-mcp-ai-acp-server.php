<?php
/**
 * Main ACP (Agent Client Protocol) Server class.
 *
 * Bootstraps the WordPress adapter objects (session manager, session bridge,
 * JSON-RPC dispatcher) used by the HTTP transport. Kept as a small factory so
 * the REST mount code, diagnostics, and tests share one construction path.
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
 * Orchestrator for the Agent Client Protocol implementation.
 */
class WP_MCP_AI_ACP_Server {

	/**
	 * JSON-RPC Dispatcher.
	 *
	 * @var WP_MCP_AI_ACP_JSONRPC_Dispatcher|null
	 */
	protected $dispatcher = null;

	/**
	 * Session Manager.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager|null
	 */
	protected $session_manager = null;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_ACP_JSONRPC_Dispatcher|null $dispatcher      Optional dispatcher.
	 * @param WP_MCP_AI_ACP_Session_Manager|null    $session_manager Optional session manager.
	 */
	public function __construct( $dispatcher = null, $session_manager = null ) {
		$this->dispatcher      = $dispatcher;
		$this->session_manager = $session_manager;
	}

	/**
	 * Initialize the ACP Server.
	 *
	 * Routes are registered by WP_MCP_AI_ACP_Transport_HTTP from the REST
	 * controller bootstrap; this method is retained as a no-op hook.
	 */
	public function init() {
	}

	/**
	 * Session manager (created lazily).
	 *
	 * @return WP_MCP_AI_ACP_Session_Manager
	 */
	public function session_manager() {
		if ( null === $this->session_manager ) {
			$this->session_manager = new WP_MCP_AI_ACP_Session_Manager();
		}

		return $this->session_manager;
	}

	/**
	 * Dispatcher (created lazily).
	 *
	 * @return WP_MCP_AI_ACP_JSONRPC_Dispatcher
	 */
	public function dispatcher() {
		if ( null === $this->dispatcher ) {
			$manager          = $this->session_manager();
			$bridge           = new WP_MCP_AI_ACP_Session_Bridge();
			$this->dispatcher = new WP_MCP_AI_ACP_JSONRPC_Dispatcher( $manager, $bridge );
		}

		return $this->dispatcher;
	}

	/**
	 * Bridge contract version advertised by this host.
	 *
	 * @return int
	 */
	public static function bridge_version() {
		if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolV1' ) ) {
			return Nvoos\Core\Application\Acp\AcpProtocolV1::BRIDGE_VERSION;
		}

		return 1;
	}
}
