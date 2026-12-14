<?php
/**
 * ACP Session Bridge.
 *
 * Thin WordPress adapter over the lib/core ACP chat bridge. Resolves the shared
 * ChatOrchestrator and assistant directory and drives one prompt turn.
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
 * Bridge between the ACP protocol and the NV oOS chat orchestrator.
 */
class WP_MCP_AI_ACP_Session_Bridge {

	/**
	 * Legacy chat service reference (kept for compatibility).
	 *
	 * @var mixed
	 */
	protected $chat_service = null;

	/**
	 * Session manager.
	 *
	 * @var WP_MCP_AI_ACP_Session_Manager|null
	 */
	protected $session_manager = null;

	/**
	 * Chat orchestrator override (tests/custom hosts).
	 *
	 * @var Nvoos\Core\Application\Chat\ChatOrchestrator|null
	 */
	protected $orchestrator = null;

	/**
	 * Cached core bridge.
	 *
	 * @var Nvoos\Core\Application\Acp\AcpChatBridge|null
	 */
	protected $core_bridge = null;

	/**
	 * Set the chat service reference (legacy; retained for compatibility).
	 *
	 * @param mixed $chat_service The chat service.
	 */
	public function set_chat_service( $chat_service ) {
		$this->chat_service = $chat_service;
	}

	/**
	 * Share the session manager with the dispatcher.
	 *
	 * @param WP_MCP_AI_ACP_Session_Manager $session_manager Session manager.
	 */
	public function set_session_manager( WP_MCP_AI_ACP_Session_Manager $session_manager ) {
		$this->session_manager = $session_manager;
		$this->core_bridge     = null;
	}

	/**
	 * Resolve the session manager.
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
	 * Inject a chat orchestrator (tests/custom hosts).
	 *
	 * @param object $orchestrator Chat orchestrator.
	 */
	public function set_orchestrator( $orchestrator ) {
		$this->orchestrator = $orchestrator;
		$this->core_bridge  = null;
	}

	/**
	 * Resolve the shared chat orchestrator.
	 *
	 * @return Nvoos\Core\Application\Chat\ChatOrchestrator|null
	 */
	public function orchestrator() {
		if ( null !== $this->orchestrator ) {
			return $this->orchestrator;
		}

		if ( function_exists( 'wp_mcp_ai_oos_orchestrator' ) ) {
			try {
				$this->orchestrator = wp_mcp_ai_oos_orchestrator();
			} catch ( \Throwable $e ) {
				return null;
			}
		}

		return $this->orchestrator;
	}

	/**
	 * Build the shared core chat bridge.
	 *
	 * @return Nvoos\Core\Application\Acp\AcpChatBridge|null
	 */
	public function core_bridge() {
		if ( null !== $this->core_bridge ) {
			return $this->core_bridge;
		}

		if ( ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpChatBridge' ) ) {
			return null;
		}

		$core_manager = $this->session_manager()->core();

		if ( null === $core_manager ) {
			return null;
		}

		$assistants = null;

		if ( class_exists( 'Nvoos\\WordPress\\Adapter\\AssistantDirectory' ) ) {
			$assistants = new Nvoos\WordPress\Adapter\AssistantDirectory();
		}

		$this->core_bridge = new Nvoos\Core\Application\Acp\AcpChatBridge(
			$core_manager,
			$this->orchestrator(),
			$assistants
		);

		return $this->core_bridge;
	}

	/**
	 * Legacy prompt handler.
	 *
	 * Runs a prompt turn for the current user and queues updates on the legacy
	 * `acp_updates_{session}` transient.
	 *
	 * @param array $params Prompt parameters containing session ID and content.
	 * @return array|WP_Error
	 */
	public function handle_prompt( $params ) {
		if ( empty( $params['sessionId'] ) || empty( $params['prompt'] ) || ! is_array( $params['prompt'] ) ) {
			return new WP_Error( -32602, 'Invalid params: sessionId and prompt are required' );
		}

		$core_bridge = $this->core_bridge();

		if ( null === $core_bridge ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP core is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		$core_manager = $this->session_manager()->core();
		$principal    = class_exists( 'WP_MCP_AI_ACP_Principal' )
			? WP_MCP_AI_ACP_Principal::from_auth_context(
				array(
					'user_id'             => get_current_user_id(),
					'token_authenticated' => false,
				)
			)
			: null;

		if ( null === $core_manager || null === $principal ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP core is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		try {
			$session = $core_manager->load( $principal, (string) $params['sessionId'] );

			$session_id = (string) $params['sessionId'];
			$emit       = function ( $update ) use ( $session_id ) {
				$updates = get_transient( 'acp_updates_' . $session_id );

				if ( ! is_array( $updates ) ) {
					$updates = array();
				}

				$updates[] = array(
					'jsonrpc' => '2.0',
					'method'  => 'session/update',
					'params'  => array(
						'sessionId' => $session_id,
						'update'    => $update,
					),
				);

				set_transient( 'acp_updates_' . $session_id, $updates, 60 );
			};

			$result = $core_bridge->run( $session, $principal, $params['prompt'], $emit );

			return array(
				'stopReason' => $result['stopReason'],
			);
		} catch ( \Throwable $e ) {
			$code = -32000;

			if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolException' ) && $e instanceof Nvoos\Core\Application\Acp\AcpProtocolException ) {
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
				$code = $e->jsonRpcCode;
			}

			return new WP_Error( $code, $e->getMessage() );
		}
	}
}
