<?php
/**
 * Projects ACP sessions into the JetEngine transcript CCT.
 *
 * One CCT row per ACP session, keyed by `session_key = session_id` and upserted
 * in place. Projection is a read model: the `mcp_ai_acp_sessions` table stays
 * the source of truth for `session/load`. Only allowlisted metadata is copied —
 * permission decisions, credentials, tokens, MCP server configuration and system
 * prompts never enter the projection.
 *
 * @package WP_MCP_AI
 * @since   1.2.37
 * @author  NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( interface_exists( 'Nvoos\\Core\\Domain\\Contract\\AcpSessionProjectorInterface' ) ) {

	/**
	 * JetEngine CCT projector for ACP sessions.
	 */
	class WP_MCP_AI_ACP_Transcript_Projector implements Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface {

		/**
		 * Maximum accepted session id length (matches the transcript session_key limit).
		 */
		const MAX_SESSION_ID_LENGTH = 96;

		/**
		 * Storage-availability checker.
		 *
		 * @var callable
		 */
		private $storage_checker;

		/**
		 * JetEngine CCT item handler provider.
		 *
		 * @var callable
		 */
		private $handler_provider;

		/**
		 * Existing CCT row id resolver.
		 *
		 * @var callable
		 */
		private $existing_id_resolver;

		/**
		 * Projected-row deleter.
		 *
		 * @var callable
		 */
		private $deleter;

		/**
		 * Constructor.
		 *
		 * @param array $deps Optional injectable collaborators (tests):
		 *                    `storage_checker`, `handler_provider`, `existing_id_resolver`, `deleter`.
		 */
		public function __construct( $deps = array() ) {
			$deps = is_array( $deps ) ? $deps : array();

			$this->storage_checker = isset( $deps['storage_checker'] ) && is_callable( $deps['storage_checker'] )
				? $deps['storage_checker']
				: static function () {
					return class_exists( 'WP_MCP_AI_JetEngine_CCT' ) && WP_MCP_AI_JetEngine_CCT::is_storage_available();
				};

			$this->handler_provider = isset( $deps['handler_provider'] ) && is_callable( $deps['handler_provider'] )
				? $deps['handler_provider']
				: static function () {
					return class_exists( 'WP_MCP_AI_JetEngine_CCT' ) ? WP_MCP_AI_JetEngine_CCT::get_item_handler() : null;
				};

			$this->existing_id_resolver = isset( $deps['existing_id_resolver'] ) && is_callable( $deps['existing_id_resolver'] )
				? $deps['existing_id_resolver']
				: static function ( $session_key, $user_id ) {
					if ( ! function_exists( 'wp_mcp_ai_get_transcript_repository' ) ) {
						return null;
					}

					$repository = wp_mcp_ai_get_transcript_repository();

					return $repository instanceof WP_MCP_AI_Transcript_Repository
						? $repository->find_existing_session_id( $session_key, $user_id, 0 )
						: null;
				};

			$this->deleter = isset( $deps['deleter'] ) && is_callable( $deps['deleter'] )
				? $deps['deleter']
				: static function ( $session_key, $user_id ) {
					if ( ! function_exists( 'wp_mcp_ai_get_transcript_repository' ) ) {
						return false;
					}

					$repository = wp_mcp_ai_get_transcript_repository();

					return $repository instanceof WP_MCP_AI_Transcript_Repository
						? $repository->delete_transcript( $session_key, $user_id )
						: false;
				};
		}

		/**
		 * Project one ACP session into the transcript CCT.
		 *
		 * @param array $session Session record.
		 * @param array $history Message history.
		 * @return string `synced` or `skipped`.
		 * @throws RuntimeException When JetEngine CCT storage is available but the write fails.
		 */
		public function project( array $session, array $history ): string {
			$session_id = isset( $session['session_id'] ) ? (string) $session['session_id'] : '';

			if ( ! $this->is_valid_session_id( $session_id ) ) {
				return Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SKIPPED;
			}

			$user_id = isset( $session['user_id'] ) ? absint( $session['user_id'] ) : 0;

			// Token-only principals have no WordPress user conversation list.
			if ( $user_id <= 0 ) {
				return Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SKIPPED;
			}

			if ( ! call_user_func( $this->storage_checker ) ) {
				return Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SKIPPED;
			}

			$handler = call_user_func( $this->handler_provider );

			if ( ! is_object( $handler ) || ! method_exists( $handler, 'update_item' ) ) {
				throw new RuntimeException( 'JetEngine transcript CCT handler is unavailable.' );
			}

			$record = $this->build_record( $session, $history, $user_id, $session_id );

			$existing_id = call_user_func( $this->existing_id_resolver, $session_id, $user_id );

			if ( $existing_id ) {
				$record['_ID'] = absint( $existing_id );
			}

			try {
				$result = $handler->update_item( $record );
			} catch ( Throwable $e ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is internal and never echoed.
				throw new RuntimeException( 'Transcript CCT write threw: ' . get_class( $e ) );
			}

			if ( is_wp_error( $result ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception message is internal and never echoed.
				throw new RuntimeException( 'Transcript CCT write failed: ' . $result->get_error_code() );
			}

			if ( false === $result ) {
				throw new RuntimeException( 'Transcript CCT write failed.' );
			}

			return Nvoos\Core\Domain\Contract\AcpProjectionStateInterface::SYNCED;
		}

		/**
		 * Remove the projected CCT row(s) for a session.
		 *
		 * @param string $session_id Session ID.
		 * @param array  $session    Session snapshot, when available.
		 * @throws RuntimeException When the projected CCT row cannot be deleted.
		 */
		public function forget( string $session_id, array $session = array() ): void {
			if ( ! $this->is_valid_session_id( $session_id ) ) {
				return;
			}

			$user_id = isset( $session['user_id'] ) ? absint( $session['user_id'] ) : 0;

			if ( $user_id <= 0 ) {
				return;
			}

			if ( ! call_user_func( $this->storage_checker ) ) {
				return;
			}

			$deleted = call_user_func( $this->deleter, $session_id, $user_id );

			if ( false === $deleted ) {
				throw new RuntimeException( 'Transcript CCT delete failed.' );
			}
		}

		/**
		 * Build the CCT record for a session.
		 *
		 * Public so tests and filters can assert the exact mapping.
		 *
		 * @param array  $session    Session record.
		 * @param array  $history    Message history.
		 * @param int    $user_id    WordPress user ID (> 0).
		 * @param string $session_id Session ID.
		 * @return array Record ready for update_item().
		 */
		public function build_record( array $session, array $history, $user_id, $session_id ) {
			$messages = $this->canonical_messages( $history );

			$assistant_id = isset( $session['assistant_id'] ) ? absint( $session['assistant_id'] ) : 0;
			$config       = isset( $session['config'] ) && is_array( $session['config'] ) ? $session['config'] : array();
			$model        = isset( $config['model'] ) && is_string( $config['model'] ) && '' !== $config['model']
				? $config['model']
				: 'unknown-model';
			$cwd          = isset( $session['cwd'] ) && is_string( $session['cwd'] ) ? $session['cwd'] : '';
			$title        = isset( $session['title'] ) && is_string( $session['title'] ) ? $session['title'] : '';
			$created_at   = isset( $session['created_at'] ) ? absint( $session['created_at'] ) : time();
			$updated_at   = isset( $session['updated_at'] ) ? absint( $session['updated_at'] ) : $created_at;

			$request_payload = array(
				'messages' => $messages,
				'options'  => array(
					'source'     => 'acp',
					'session_id' => $session_id,
					'cwd'        => $cwd,
				),
			);

			$metadata = array(
				'source' => 'acp',
				'acp'    => array(
					'session_id'    => $session_id,
					'principal_id'  => isset( $session['principal_id'] ) ? (string) $session['principal_id'] : '',
					'tenant_id'     => isset( $session['tenant_id'] ) ? (string) $session['tenant_id'] : '',
					'user_id'       => absint( $user_id ),
					'assistant_id'  => $assistant_id,
					'cwd'           => $cwd,
					'title'         => $title,
					'message_count' => count( $messages ),
					'created_at'    => $created_at,
					'updated_at'    => $updated_at,
				),
			);

			$request_json  = wp_json_encode( $request_payload, JSON_INVALID_UTF8_SUBSTITUTE );
			$response_json = wp_json_encode( array( 'source' => 'acp' ), JSON_INVALID_UTF8_SUBSTITUTE );
			$metadata_json = wp_json_encode( $metadata, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES );

			return array(
				'session_key'           => $session_id,
				'user_id'               => absint( $user_id ),
				'cct_author_id'         => absint( $user_id ),
				'assistant_id'          => (string) $assistant_id,
				'assistant_model'       => $model,
				'request_payload'       => is_string( $request_json ) ? $request_json : '{}',
				'response_payload'      => is_string( $response_json ) ? $response_json : '{}',
				'metadata'              => is_string( $metadata_json ) ? $metadata_json : '{}',
				'request_started_at'    => gmdate( 'Y-m-d H:i:s', $created_at > 0 ? $created_at : time() ),
				'response_completed_at' => gmdate( 'Y-m-d H:i:s', $updated_at > 0 ? $updated_at : time() ),
			);
		}

		/**
		 * Map history entries to the canonical conversation list.
		 *
		 * Keeps only user/assistant messages with non-empty text; content blocks
		 * are reduced to their text using the core mapper.
		 *
		 * @param array $history Message history.
		 * @return list<array{role: string, content: string}>
		 */
		private function canonical_messages( array $history ) {
			$mapper   = class_exists( 'Nvoos\\Core\\Application\\Acp\\AcpContentMapper' )
				? new Nvoos\Core\Application\Acp\AcpContentMapper()
				: null;
			$messages = array();

			foreach ( $history as $message ) {
				if ( ! is_array( $message ) ) {
					continue;
				}

				$role = isset( $message['role'] ) ? strtolower( trim( (string) $message['role'] ) ) : '';

				if ( 'user' !== $role && 'assistant' !== $role ) {
					continue;
				}

				$content = isset( $message['content'] ) ? $message['content'] : '';

				if ( null !== $mapper ) {
					$text = $mapper->textFromMessageContent( $content );
				} elseif ( is_string( $content ) ) {
					$text = $content;
				} else {
					$text = '';
				}

				$text = function_exists( 'wp_check_invalid_utf8' )
					? wp_check_invalid_utf8( $text, true )
					: $text;
				$text = trim( (string) $text );

				if ( '' === $text ) {
					continue;
				}

				$messages[] = array(
					'role'    => $role,
					'content' => $text,
				);
			}

			return $messages;
		}

		/**
		 * Whether a session id is acceptable as a transcript session key.
		 *
		 * @param string $session_id Session ID.
		 * @return bool
		 */
		private function is_valid_session_id( $session_id ) {
			return 1 === preg_match( '/^[A-Za-z0-9_-]{1,' . self::MAX_SESSION_ID_LENGTH . '}$/', (string) $session_id );
		}
	}
}
