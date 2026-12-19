<?php

/**
 * Laravel adapter: project ACP sessions into the transcript store.
 *
 * One `nvoos_transcripts` row per ACP session, keyed by
 * `session_id = session key` and upserted in place. Projection is a read model:
 * `nvoos_acp_sessions` remains the source of truth for `session/load`. Only
 * allowlisted metadata is copied — permission decisions, credentials, tokens,
 * MCP server configuration and system prompts never enter the projection.
 *
 * @package Nvoos\Laravel
 * @since   1.8.1
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Closure;
use Nvoos\Core\Application\Acp\AcpContentMapper;
use Nvoos\Core\Domain\Contract\AcpProjectionStateInterface;
use Nvoos\Core\Domain\Contract\AcpSessionProjectorInterface;
use Nvoos\Core\Domain\Contract\TranscriptStoreInterface;
use RuntimeException;

class TranscriptAcpSessionProjector implements AcpSessionProjectorInterface {

	/**
	 * Maximum accepted session id length (matches the transcript session_id column).
	 */
	private const MAX_SESSION_ID_LENGTH = 128;

	/**
	 * Transcript store.
	 */
	private TranscriptStoreInterface $store;

	/**
	 * Resolves the current estate, or null when unscoped.
	 *
	 * @var Closure():string|null
	 */
	private ?Closure $tenant;

	/**
	 * @param TranscriptStoreInterface $store  Transcript store to project into.
	 * @param Closure():string|null    $tenant Estate resolver for mismatch checks.
	 */
	public function __construct( TranscriptStoreInterface $store, ?Closure $tenant = null ) {
		$this->store  = $store;
		$this->tenant = $tenant;
	}

	/**
	 * Project one ACP session into the transcript store.
	 *
	 * @param array<string, mixed>       $session Session record.
	 * @param list<array<string, mixed>> $history Message history.
	 * @return string `synced` or `skipped`.
	 * @throws RuntimeException When the transcript store rejects the write.
	 */
	public function project( array $session, array $history ): string {
		$sessionId = isset( $session['session_id'] ) ? (string) $session['session_id'] : '';

		if ( ! self::isValidSessionId( $sessionId ) ) {
			return AcpProjectionStateInterface::SKIPPED;
		}

		if ( ! $this->store->isAvailable() ) {
			return AcpProjectionStateInterface::SKIPPED;
		}

		if ( $this->tenantMismatch( $session ) ) {
			return AcpProjectionStateInterface::SKIPPED;
		}

		$messages    = $this->canonicalMessages( $history );
		$assistantId = isset( $session['assistant_id'] ) ? max( 0, (int) $session['assistant_id'] ) : 0;
		$metadata    = $this->buildMetadata( $session, $sessionId, $messages );

		$result = $this->store->save(
			array(
				'session_id'   => $sessionId,
				'assistant_id' => $assistantId > 0 ? (string) $assistantId : null,
				'messages'     => $messages,
				'metadata'     => $metadata,
			)
		);

		if ( true !== ( $result['success'] ?? false ) ) {
			throw new RuntimeException(
				'Transcript projection write failed: ' . (string) ( $result['error'] ?? 'unknown error' )
			);
		}

		return AcpProjectionStateInterface::SYNCED;
	}

	/**
	 * Remove a session's projected transcript row(s). Idempotent.
	 *
	 * @param string               $sessionId Session identifier.
	 * @param array<string, mixed> $session   Session snapshot, when available.
	 */
	public function forget( string $sessionId, array $session = array() ): void {
		if ( ! self::isValidSessionId( $sessionId ) ) {
			return;
		}

		if ( ! $this->store->isAvailable() ) {
			return;
		}

		$listed      = $this->store->list(
			array(
				'session_id' => $sessionId,
				'limit'      => 200,
			)
		);
		$transcripts = isset( $listed['transcripts'] ) && is_array( $listed['transcripts'] )
			? $listed['transcripts']
			: array();

		foreach ( $transcripts as $transcript ) {
			$transcriptId = isset( $transcript['transcript_id'] ) ? (string) $transcript['transcript_id'] : '';

			if ( '' !== $transcriptId ) {
				$this->store->delete( $transcriptId );
			}
		}
	}

	/**
	 * Whether the session belongs to another estate than the current one.
	 *
	 * @param array<string, mixed> $session Session record.
	 */
	private function tenantMismatch( array $session ): bool {
		if ( null === $this->tenant ) {
			return false;
		}

		$resolved      = ( $this->tenant )();
		$sessionTenant = isset( $session['tenant_id'] ) ? (string) $session['tenant_id'] : '';

		return is_string( $resolved )
			&& '' !== $resolved
			&& '' !== $sessionTenant
			&& $resolved !== $sessionTenant;
	}

	/**
	 * Map history entries to the canonical conversation list.
	 *
	 * Keeps only user/assistant messages with non-empty text; content blocks are
	 * reduced to their text using the core mapper.
	 *
	 * @param list<array<string, mixed>> $history Message history.
	 * @return list<array{role: string, content: string}>
	 */
	private function canonicalMessages( array $history ): array {
		$mapper   = class_exists( AcpContentMapper::class ) ? new AcpContentMapper() : null;
		$messages = array();

		foreach ( $history as $message ) {
			if ( ! is_array( $message ) ) {
				continue;
			}

			$role = isset( $message['role'] ) ? strtolower( trim( (string) $message['role'] ) ) : '';

			if ( 'user' !== $role && 'assistant' !== $role ) {
				continue;
			}

			$content = $message['content'] ?? '';
			$text    = null !== $mapper ? $mapper->textFromMessageContent( $content ) : ( is_string( $content ) ? $content : '' );
			$text    = trim( $this->scrubUtf8( (string) $text ) );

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
	 * Build the allowlisted transcript metadata for a session.
	 *
	 * @param array<string, mixed>             $session   Session record.
	 * @param string                           $sessionId Session ID.
	 * @param list<array{role: string, content: string}> $messages Projected messages.
	 * @return array<string, mixed>
	 */
	private function buildMetadata( array $session, string $sessionId, array $messages ): array {
		$cwd       = isset( $session['cwd'] ) && is_string( $session['cwd'] ) ? $session['cwd'] : '';
		$title     = isset( $session['title'] ) && is_string( $session['title'] ) ? $session['title'] : '';
		$createdAt = isset( $session['created_at'] ) ? max( 0, (int) $session['created_at'] ) : time();
		$updatedAt = isset( $session['updated_at'] ) ? max( 0, (int) $session['updated_at'] ) : $createdAt;

		return array(
			'source' => 'acp',
			'acp'    => array(
				'session_id'    => $sessionId,
				'principal_id'  => isset( $session['principal_id'] ) ? (string) $session['principal_id'] : '',
				'tenant_id'     => isset( $session['tenant_id'] ) ? (string) $session['tenant_id'] : '',
				'user_id'       => isset( $session['user_id'] ) ? max( 0, (int) $session['user_id'] ) : 0,
				'assistant_id'  => isset( $session['assistant_id'] ) ? max( 0, (int) $session['assistant_id'] ) : 0,
				'cwd'           => $cwd,
				'title'         => $title,
				'message_count' => count( $messages ),
				'created_at'    => $createdAt,
				'updated_at'    => $updatedAt,
			),
		);
	}

	/**
	 * Scrub invalid UTF-8 so JSON encoding cannot fail.
	 */
	private function scrubUtf8( string $text ): string {
		if ( '' === $text ) {
			return '';
		}

		if ( function_exists( 'mb_check_encoding' ) ) {
			if ( mb_check_encoding( $text, 'UTF-8' ) ) {
				return $text;
			}

			$converted = mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );

			return is_string( $converted ) ? $converted : '';
		}

		if ( function_exists( 'iconv' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- iconv warns on invalid sequences; the fallback below handles failure.
			$converted = @iconv( 'UTF-8', 'UTF-8//IGNORE', $text );

			if ( is_string( $converted ) ) {
				return $converted;
			}
		}

		$stripped = preg_replace( '/[^\x09\x0A\x0D\x20-\x7E]/', '', $text );

		return is_string( $stripped ) ? $stripped : '';
	}

	/**
	 * Whether a session id is acceptable as a transcript session key.
	 */
	private static function isValidSessionId( string $sessionId ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{1,' . self::MAX_SESSION_ID_LENGTH . '}$/', $sessionId );
	}
}
