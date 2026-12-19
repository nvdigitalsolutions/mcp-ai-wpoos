<?php
/**
 * ACP Session Manager.
 *
 * Thin WordPress adapter over the shared lib/core ACP session lifecycle.
 * Keeps the legacy helper methods for backward compatibility while new code
 * goes through `core()` (Nvoos\Core\Application\Acp\AcpSessionManager).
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
 * Manager for ACP sessions.
 */
class WP_MCP_AI_ACP_Session_Manager {

	/**
	 * Legacy transient prefix (kept for tests/compatibility).
	 */
	const TRANSIENT_PREFIX = 'acp_sess_';

	/**
	 * Session lifetime in seconds (24 hours).
	 */
	const SESSION_LIFETIME = 86400;

	/**
	 * Shared core session store.
	 *
	 * @var Nvoos\Core\Domain\Contract\AcpSessionStoreInterface|null
	 */
	protected $store = null;

	/**
	 * Shared core session manager.
	 *
	 * @var Nvoos\Core\Application\Acp\AcpSessionManager|null
	 */
	protected $core = null;

	/**
	 * Constructor.
	 *
	 * @param Nvoos\Core\Domain\Contract\AcpSessionStoreInterface|null    $store      Optional store (tests).
	 * @param Nvoos\Core\Domain\Contract\AssistantDirectoryInterface|null $assistants Optional assistant directory (tests).
	 */
	public function __construct( $store = null, $assistants = null ) {
		if ( ! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpSessionManager' ) ) {
			return;
		}

		if ( null === $store && class_exists( 'WP_MCP_AI_ACP_Session_Store' ) ) {
			$store = new WP_MCP_AI_ACP_Session_Store();

			if (
				class_exists( 'Nvoos\\Core\\Application\\Acp\\ProjectingAcpSessionStore' )
				&& class_exists( 'WP_MCP_AI_ACP_Transcript_Projector' )
				&& (bool) apply_filters( 'wp_mcp_ai_acp_transcript_projection', true )
			) {
				$store = new Nvoos\Core\Application\Acp\ProjectingAcpSessionStore(
					$store,
					new WP_MCP_AI_ACP_Transcript_Projector(),
					self::projection_reporter()
				);
			}
		}

		if ( null === $store ) {
			return;
		}

		if ( null === $assistants && class_exists( 'Nvoos\\WordPress\\Adapter\\AssistantDirectory' ) ) {
			$assistants = new Nvoos\WordPress\Adapter\AssistantDirectory();
		}

		$this->store = $store;
		$this->core  = new Nvoos\Core\Application\Acp\AcpSessionManager( $store, $assistants );
	}

	/**
	 * Shared core session manager.
	 *
	 * @return Nvoos\Core\Application\Acp\AcpSessionManager|null
	 */
	public function core() {
		return $this->core;
	}

	/**
	 * Shared core session store.
	 *
	 * @return Nvoos\Core\Domain\Contract\AcpSessionStoreInterface|null
	 */
	public function store() {
		return $this->store;
	}

	/**
	 * Content-free projection failure reporter.
	 *
	 * @return callable
	 */
	public static function projection_reporter() {
		return static function ( $session_id, $operation, $error ) {
			if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
				WP_MCP_AI_Logger::log_event(
					'warning',
					'ACP transcript projection failed',
					array(
						'session_id' => (string) $session_id,
						'operation'  => (string) $operation,
						'exception'  => is_object( $error ) ? get_class( $error ) : 'Error',
					)
				);
			}
		};
	}

	/**
	 * Reconcile unprojected ACP sessions into the transcript CCT.
	 *
	 * Shared by the hourly cron sweep and the `wp mcp-ai acp reconcile` command.
	 *
	 * @param int  $limit           Maximum sessions per batch.
	 * @param bool $include_skipped Also retry sessions previously recorded as skipped.
	 * @param bool $dry_run         List candidates without writing.
	 * @return array{scanned: int, synced: int, skipped: int, failed: int, candidates?: list<string>}
	 */
	public static function reconcile_projections( $limit = 100, $include_skipped = false, $dry_run = false ) {
		$empty = array(
			'scanned' => 0,
			'synced'  => 0,
			'skipped' => 0,
			'failed'  => 0,
		);

		if (
			! class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpSessionProjectorReconciler' )
			|| ! class_exists( 'WP_MCP_AI_ACP_Session_Store' )
			|| ! class_exists( 'WP_MCP_AI_ACP_Transcript_Projector' )
		) {
			return $empty;
		}

		$store      = new WP_MCP_AI_ACP_Session_Store();
		$projector  = new WP_MCP_AI_ACP_Transcript_Projector();
		$reconciler = new Nvoos\Core\Application\Acp\AcpSessionProjectorReconciler(
			$store,
			$projector,
			self::projection_reporter()
		);

		return $reconciler->reconcile( max( 1, (int) $limit ), (bool) $include_skipped, (bool) $dry_run );
	}

	/**
	 * Build the principal for the current WordPress user (legacy helpers).
	 *
	 * @return Nvoos\Core\Domain\Entity\AcpPrincipal|null
	 */
	protected function current_principal() {
		if ( ! class_exists( 'WP_MCP_AI_ACP_Principal' ) ) {
			return null;
		}

		return WP_MCP_AI_ACP_Principal::from_auth_context(
			array(
				'user_id'             => get_current_user_id(),
				'token_authenticated' => false,
			)
		);
	}

	/**
	 * Create a new session for the current user (legacy helper).
	 *
	 * @param array $params Request parameters.
	 * @return array|WP_Error Session details or error.
	 */
	public function create_session( $params ) {
		if ( null === $this->core ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP core is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		$principal = $this->current_principal();

		if ( null === $principal ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP principal is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		$cwd          = isset( $params['cwd'] ) && is_string( $params['cwd'] ) && '' !== $params['cwd'] ? $params['cwd'] : '/';
		$assistant_id = isset( $params['_meta']['nvoos']['assistant_id'] ) ? absint( $params['_meta']['nvoos']['assistant_id'] ) : null;

		try {
			$session = $this->core->create( $principal, $assistant_id, $cwd );

			return array( 'sessionId' => $session['session_id'] );
		} catch ( \Throwable $e ) {
			$code = -32000;

			if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolException' ) && $e instanceof Nvoos\Core\Application\Acp\AcpProtocolException ) {
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
				$code = $e->jsonRpcCode;
			}

			return new WP_Error( $code, $e->getMessage() );
		}
	}

	/**
	 * Load an existing session for the current user (legacy helper).
	 *
	 * @param string $session_id Session ID.
	 * @return array|WP_Error Session details or error.
	 */
	public function load_session( $session_id ) {
		if ( null === $this->core ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP core is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		$principal = $this->current_principal();

		if ( null === $principal ) {
			return new WP_Error( 'acp_core_unavailable', __( 'ACP principal is unavailable on this site.', 'mcp-ai-wpoos' ) );
		}

		try {
			$session = $this->core->load( $principal, (string) $session_id );

			return array( 'sessionId' => $session['session_id'] );
		} catch ( \Throwable $e ) {
			$code = -32000;

			if ( class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpProtocolException' ) && $e instanceof Nvoos\Core\Application\Acp\AcpProtocolException ) {
				// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core camelCase property.
				$code = $e->jsonRpcCode;
			}

			return new WP_Error( $code, $e->getMessage() );
		}
	}

	/**
	 * List existing sessions for the current user (legacy helper).
	 *
	 * @return array List of sessions.
	 */
	public function list_sessions() {
		if ( null === $this->core ) {
			return array( 'sessions' => array() );
		}

		$principal = $this->current_principal();

		if ( null === $principal ) {
			return array( 'sessions' => array() );
		}

		$page = $this->core->list( $principal );

		return array( 'sessions' => $page['sessions'] ?? array() );
	}

	/**
	 * Cancel a session (legacy helper).
	 *
	 * @param string $session_id Session ID.
	 * @return bool True if cancelled.
	 */
	public function cancel_session( $session_id ) {
		if ( null === $this->store ) {
			return false;
		}

		$this->store->setCancel( (string) $session_id, true );

		return true;
	}

	/**
	 * Check if a session has been cancelled.
	 *
	 * @param string $session_id Session ID.
	 * @return bool True if cancelled.
	 */
	public function is_cancelled( $session_id ) {
		if ( null === $this->store ) {
			return false;
		}

		return $this->store->isCancelled( (string) $session_id );
	}

	/**
	 * Clear the cancellation flag.
	 *
	 * @param string $session_id Session ID.
	 */
	public function clear_cancellation( $session_id ) {
		if ( null !== $this->store ) {
			$this->store->setCancel( (string) $session_id, false );
		}
	}

	/**
	 * Retrieve full session data (legacy helper).
	 *
	 * @param string $session_id Session ID.
	 * @return array|false Session data array or false.
	 */
	public function get_session_data( $session_id ) {
		if ( null === $this->store ) {
			return false;
		}

		$record = $this->store->find( (string) $session_id );

		return null !== $record ? $record : false;
	}

	/**
	 * Update session data (legacy helper).
	 *
	 * @param string $session_id Session ID.
	 * @param array  $data       New session data.
	 * @return bool True on success.
	 */
	public function update_session_data( $session_id, $data ) {
		if ( null === $this->store ) {
			return false;
		}

		return null !== $this->store->update( (string) $session_id, is_array( $data ) ? $data : array() );
	}
}
