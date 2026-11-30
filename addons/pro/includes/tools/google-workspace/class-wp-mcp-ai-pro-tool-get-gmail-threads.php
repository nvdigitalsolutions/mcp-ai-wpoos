<?php
/**
 * Tool that reads several Gmail threads in one call.
 *
 * Targets the "N+1 reads" cost of a digest run: a caller that already has the
 * thread IDs from search_gmail can triage ten to twenty-five conversations in
 * one tool round-trip instead of one get_gmail_thread call per thread.
 *
 * Defaults to `read_mode=metadata`, which Gmail bills at 40 quota units per
 * thread against 120 for `full` (see the Gmail API quota reference). That makes
 * the two-stage pattern — metadata first, full bodies only for the threads that
 * survive triage — the cheapest correct way to review a window.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once WP_MCP_AI_PATH . 'includes/interfaces/interface-wp-mcp-ai-tool.php';
require_once WP_MCP_AI_PATH . 'includes/tools/trait-wp-mcp-ai-tool-envelope.php';
require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-admin-settings.php';
require_once __DIR__ . '/class-wp-mcp-ai-pro-gmail-client.php';

/**
 * Provides an assistant tool for reading Gmail threads in batches.
 */
class WP_MCP_AI_Pro_Tool_Get_Gmail_Threads implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface, WP_MCP_AI_Tool_Usage_Guidance_Interface {

	use WP_MCP_AI_Tool_Envelope;

	/**
	 * Maximum number of threads accepted per call.
	 *
	 * 25 × 120 quota units (full) = 3,000 units, safely under the 6,000
	 * per-user-per-minute limit even with a search in the same minute.
	 *
	 * @var int
	 */
	const MAX_THREADS = 25;

	/**
	 * Maximum total body characters returned across the batch.
	 *
	 * @var int
	 */
	const MAX_TOTAL_CHARS = 200000;

	/**
	 * {@inheritdoc}
	 */
	public function get_slug() {
		return 'get_gmail_threads';
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_name() {
		return __( 'Get Gmail Threads (Batch)', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_description() {
		return __( 'Reads up to 25 Gmail threads in one call from thread IDs returned by search_gmail. read_mode=metadata (default) returns headers, labels and snippets without bodies (40 quota units per thread); read_mode=full returns bodies too (120 quota units per thread), capped per message and by max_total_chars; read_mode=attachments returns the complete attachment queue for the batch with a decoder classification per file (text, pdf, spreadsheet decode inline; images need pro_document_ocr) and no body tokens (120 quota units per thread). Partial failures are reported per thread in errors[]; budget_exhausted marks that max_total_chars stopped the batch. Use get_gmail_thread when you only need one thread or need attachment text extraction.', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Get usage guidance for the tool.
	 *
	 * @return array
	 */
	public function get_usage_guidance() {
		return array(
			'when_to_use'     => __( 'Triaging a window of known thread IDs (for example after search_gmail) in one call, or reading several invoice/support threads at once.', 'mcp-ai-wpoos-pro' ),
			'when_not_to_use' => __( 'Finding thread IDs; use search_gmail. Reading one thread or extracting attachment text; use get_gmail_thread. Reading one message; use get_gmail_message.', 'mcp-ai-wpoos-pro' ),
			'related_tools'   => array( 'search_gmail', 'get_gmail_thread', 'get_gmail_message', 'list_gmail_connections' ),
			'notes'           => __( 'Two-stage read: keep read_mode=metadata for the first pass, then call again with read_mode=full for the survivors. Use read_mode=attachments to size the decode work in one pass before reading anything: attachment_queue lists every file with decoder/decodable/requires_ocr, and attachment_ocr_count tells you how many OCR tasks the run needs. estimated_quota_units reports the request cost. The batch stops at max_total_chars (default 60,000) and sets budget_exhausted so the next call can continue.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_parameters_schema() {
		return array(
			'type'                 => 'object',
			'properties'           => array(
				'thread_ids'          => array(
					'type'        => 'array',
					'description' => __( 'Gmail thread IDs to read (1-25, duplicates removed). Obtain them from search_gmail results.', 'mcp-ai-wpoos-pro' ),
					'items'       => array(
						'type' => 'string',
					),
					'minItems'    => 1,
					'maxItems'    => 25,
				),
				'connection_id'       => array(
					'type'        => 'string',
					'description' => __( 'Optional Gmail connection ID from Remote Sites. If not provided, uses settings-based credentials; when those are not configured, the only enabled Remote Sites Gmail connection is used automatically (if several are enabled, pass one explicitly). Call list_gmail_connections to discover IDs.', 'mcp-ai-wpoos-pro' ),
				),
				'read_mode'           => array(
					'type'        => 'string',
					'enum'        => array( 'metadata', 'full', 'attachments' ),
					'description' => __( 'Gmail read format. "metadata" (default, 40 quota units per thread) omits bodies; "full" (120 units per thread) returns bodies; "attachments" (120 units per thread, no body tokens) returns the complete attachment queue for the batch with a decoder classification per file — text, pdf and spreadsheet decode inline, images require pro_document_ocr. Use metadata for triage, attachments to size the decode work in one pass, then full only for the threads that survive.', 'mcp-ai-wpoos-pro' ),
					'default'     => 'metadata',
				),
				'body_format'         => array(
					'type'        => 'string',
					'enum'        => array( 'plain', 'html' ),
					'description' => __( 'Body format when read_mode=full: "plain" strips tags (default), "html" returns sanitised HTML.', 'mcp-ai-wpoos-pro' ),
					'default'     => 'plain',
				),
				'max_messages'        => array(
					'type'        => 'integer',
					'description' => __( 'Maximum number of messages to return per thread (1-50).', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 1,
					'maximum'     => 50,
					'default'     => 10,
				),
				'max_chars'           => array(
					'type'        => 'integer',
					'description' => __( 'Maximum body characters per message when read_mode=full (100-50000). Longer bodies are truncated at a word boundary.', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 100,
					'maximum'     => 50000,
					'default'     => 4000,
				),
				'max_total_chars'     => array(
					'type'        => 'integer',
					'description' => __( 'Maximum total body characters returned across the batch (5,000-200,000). The batch stops and sets budget_exhausted when the cap is reached.', 'mcp-ai-wpoos-pro' ),
					'minimum'     => 5000,
					'maximum'     => 200000,
					'default'     => 60000,
				),
				'include_attachments' => array(
					'type'        => 'boolean',
					'description' => __( 'When true, includes attachment filenames and MIME types per message. Default true.', 'mcp-ai-wpoos-pro' ),
					'default'     => true,
				),
			),
			'required'             => array( 'thread_ids' ),
			'additionalProperties' => false,
		);
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_required_capability() {
		return 'manage_options';
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context including user_id.
	 * @return array|WP_Error Tool results or error.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		$user_id = ! empty( $context['user_id'] ) ? absint( $context['user_id'] ) : get_current_user_id();

		$required_capability = apply_filters( 'wp_mcp_ai_get_gmail_threads_capability', 'manage_options', $context, $arguments, $this );

		if ( $required_capability && ( ! $user_id || ! user_can( $user_id, $required_capability ) ) ) { // phpcs:ignore WordPress.WP.Capabilities.Undetermined -- Capability resolved via the wp_mcp_ai_get_gmail_threads_capability filter (default manage_options).
			return new WP_Error( 'wp_mcp_ai_gmail_forbidden', __( 'You do not have permission to read Gmail threads.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( is_multisite() && $user_id && ! is_user_member_of_blog( $user_id, get_current_blog_id() ) ) {
			return new WP_Error( 'wp_mcp_ai_gmail_wrong_site', __( 'You do not have access to this site.', 'mcp-ai-wpoos-pro' ) );
		}

		// Gate 1 — sanitise at entry.
		$thread_ids          = $this->sanitize_thread_ids( isset( $arguments['thread_ids'] ) ? $arguments['thread_ids'] : array() );
		$connection_id       = isset( $arguments['connection_id'] ) ? sanitize_key( $arguments['connection_id'] ) : '';
		$read_mode           = isset( $arguments['read_mode'] ) ? sanitize_key( $arguments['read_mode'] ) : 'metadata';
		$body_format         = isset( $arguments['body_format'] ) ? sanitize_key( $arguments['body_format'] ) : 'plain';
		$max_messages        = isset( $arguments['max_messages'] ) ? absint( $arguments['max_messages'] ) : 10;
		$max_chars           = isset( $arguments['max_chars'] ) ? absint( $arguments['max_chars'] ) : 4000;
		$max_total_chars     = isset( $arguments['max_total_chars'] ) ? absint( $arguments['max_total_chars'] ) : 60000;
		$include_attachments = array_key_exists( 'include_attachments', $arguments ) ? (bool) $arguments['include_attachments'] : true;

		if ( empty( $thread_ids ) ) {
			return new WP_Error( 'wp_mcp_ai_gmail_missing_thread_ids', __( 'At least one Gmail thread ID is required. Obtain thread IDs from search_gmail results.', 'mcp-ai-wpoos-pro' ) );
		}

		$requested_count   = count( $thread_ids );
		$request_truncated = false;

		if ( $requested_count > self::MAX_THREADS ) {
			$thread_ids        = array_slice( $thread_ids, 0, self::MAX_THREADS );
			$request_truncated = true;
		}

		$read_mode   = in_array( $read_mode, array( 'full', 'attachments' ), true ) ? $read_mode : 'metadata';
		$body_format = ( 'html' === $body_format ) ? 'html' : 'plain';

		// Attachment parts are only present in a full payload, so the attachment
		// queue trades bodies for parts rather than doing two requests.
		$request_format = 'metadata' === $read_mode ? 'metadata' : 'full';

		$max_messages    = max( 1, min( 50, $max_messages ) );
		$max_chars       = max( 100, min( 50000, $max_chars ) );
		$max_total_chars = max( 5000, min( self::MAX_TOTAL_CHARS, $max_total_chars ) );

		$credentials = WP_MCP_AI_Pro_Gmail_Client::resolve_credentials( $connection_id, $context );
		if ( is_wp_error( $credentials ) ) {
			return $credentials;
		}

		$resolved_id   = isset( $credentials['connection_id'] ) ? (string) $credentials['connection_id'] : '';
		$resolved_name = isset( $credentials['connection_name'] ) ? (string) $credentials['connection_name'] : '';

		$timeout = WP_MCP_AI_Pro_Gmail_Client::get_request_timeout();

		$access_token = WP_MCP_AI_Pro_Gmail_Client::request_access_token(
			$credentials['client_id'],
			$credentials['client_secret'],
			$credentials['refresh_token'],
			$timeout
		);
		if ( is_wp_error( $access_token ) ) {
			return $access_token;
		}

		$gmail_user = '' !== $credentials['configured_user'] ? $credentials['configured_user'] : 'me';

		$threads          = array();
		$errors           = array();
		$attempted        = 0;
		$chars_used       = 0;
		$budget_exhausted = false;
		$attachment_queue = array();

		foreach ( $thread_ids as $thread_id ) {
			if ( $budget_exhausted ) {
				break;
			}

			++$attempted;

			$payload = WP_MCP_AI_Pro_Gmail_Client::request(
				'GET',
				$gmail_user,
				'threads/' . rawurlencode( $thread_id ),
				$access_token,
				$timeout,
				array( 'format' => $request_format )
			);

			if ( is_wp_error( $payload ) ) {
				$errors[] = array(
					'thread_id' => $thread_id,
					'code'      => $payload->get_error_code(),
					'message'   => $payload->get_error_message(),
				);
				continue;
			}

			$raw_messages = isset( $payload['messages'] ) && is_array( $payload['messages'] ) ? $payload['messages'] : array();

			// The Gmail API does not guarantee thread message ordering — sort newest first.
			usort(
				$raw_messages,
				static function ( $a, $b ) {
					$ta = WP_MCP_AI_Pro_Gmail_Client::get_timestamp( $a );
					$tb = WP_MCP_AI_Pro_Gmail_Client::get_timestamp( $b );
					$ta = null === $ta ? 0 : $ta;
					$tb = null === $tb ? 0 : $tb;

					return $tb <=> $ta;
				}
			);

			$messages = array();

			foreach ( array_slice( $raw_messages, 0, $max_messages ) as $message_payload ) {
				$message_id = isset( $message_payload['id'] ) ? (string) $message_payload['id'] : '';

				$message = WP_MCP_AI_Pro_Gmail_Client::normalize_message(
					$message_payload,
					$body_format,
					$max_chars,
					false,
					$include_attachments,
					$message_id
				);

				$message['attachment_types'] = WP_MCP_AI_Pro_Gmail_Client::get_attachment_types( $message_payload );

				if ( 'full' === $read_mode ) {
					$chars_used += isset( $message['body_chars'] ) ? (int) $message['body_chars'] : 0;
				} else {
					// metadata and attachments carry no body; drop the empty-body
					// fields so the response is not padded with misleading nulls.
					unset( $message['body'], $message['body_source'], $message['body_empty_reason'], $message['body_chars'], $message['truncated'], $message['body_format'] );
				}

				if ( 'attachments' === $read_mode && $include_attachments ) {
					$queue = array();

					foreach ( WP_MCP_AI_Pro_Gmail_Client::get_attachment_descriptors( $message_payload ) as $descriptor ) {
						$kind = WP_MCP_AI_Pro_Gmail_Client::classify_attachment_decoder( $descriptor['mime_type'] );
						$row  = array(
							'filename'      => $descriptor['filename'],
							'mime_type'     => $descriptor['mime_type'],
							'size'          => $descriptor['size'],
							'attachment_id' => $descriptor['attachment_id'],
							'part_id'       => $descriptor['part_id'],
							'message_id'    => $message_id,
							'thread_id'     => $thread_id,
							'decoder'       => $kind['decoder'],
							'decodable'     => $kind['decodable'],
							'requires_ocr'  => $kind['requires_ocr'],
						);

						$queue[]            = $row;
						$attachment_queue[] = $row;
					}

					$message['attachments'] = $queue;
				}

				$messages[] = $message;

				if ( 'full' === $read_mode && $chars_used >= $max_total_chars ) {
					$budget_exhausted = true;
					break;
				}
			}

			$threads[] = array(
				'thread_id'      => isset( $payload['id'] ) ? (string) $payload['id'] : $thread_id,
				'history_id'     => isset( $payload['historyId'] ) ? (string) $payload['historyId'] : '',
				'message_count'  => count( $raw_messages ),
				'returned_count' => count( $messages ),
				'messages'       => $messages,
			);
		}

		if ( empty( $threads ) && ! empty( $errors ) ) {
			return new WP_Error(
				'wp_mcp_ai_gmail_threads_all_failed',
				__( 'None of the requested Gmail threads could be read.', 'mcp-ai-wpoos-pro' ),
				array( 'errors' => $errors )
			);
		}

		$decodable_count = 0;
		$ocr_count       = 0;

		foreach ( $attachment_queue as $queued ) {
			if ( ! empty( $queued['decodable'] ) ) {
				++$decodable_count;
			}
			if ( ! empty( $queued['requires_ocr'] ) ) {
				++$ocr_count;
			}
		}

		$data = array(
			'threads'                    => $threads,
			'requested_count'            => $requested_count,
			'processed_count'            => $attempted,
			'returned_count'             => count( $threads ),
			'error_count'                => count( $errors ),
			'errors'                     => $errors,
			'read_mode'                  => $read_mode,
			'estimated_quota_units'      => count( $thread_ids ) * ( 'metadata' === $read_mode ? 40 : 120 ),
			'body_chars_used'            => $chars_used,
			'max_total_chars'            => $max_total_chars,
			'budget_exhausted'           => $budget_exhausted,
			'request_truncated'          => $request_truncated,
			'attachment_queue'           => $attachment_queue,
			'attachment_count'           => count( $attachment_queue ),
			'attachment_decodable_count' => $decodable_count,
			'attachment_ocr_count'       => $ocr_count,
			'connection_id'              => $resolved_id,
			'connection_name'            => $resolved_name,
		);

		return $this->format_success_response(
			__( 'Gmail threads retrieved.', 'mcp-ai-wpoos-pro' ),
			array( 'data' => $data )
		);
	}

	/**
	 * Normalise the thread ID list: sanitise, drop empties, dedupe.
	 *
	 * A string is accepted as a comma/whitespace separated list so a caller
	 * that stringifies the array still gets a useful result instead of zero.
	 *
	 * @param mixed $value Raw thread_ids argument.
	 * @return array<string>
	 */
	protected function sanitize_thread_ids( $value ) {
		$raw = array();

		if ( is_array( $value ) ) {
			$raw = $value;
		} elseif ( is_string( $value ) ) {
			$raw = preg_split( '/[\s,]+/', $value );
		}

		$ids = array();

		foreach ( (array) $raw as $thread_id ) {
			$thread_id = sanitize_text_field( (string) $thread_id );

			if ( '' !== $thread_id ) {
				$ids[] = $thread_id;
			}
		}

		return array_values( array_unique( $ids ) );
	}

	/**
	 * {@inheritdoc}
	 */
	public function get_capability_flags() {
		return array(
			'pro',                  // Pro tier tool.
			'read-only',            // Only reads data, does not modify state.
			'external-api',         // Calls the Gmail API.
			'network-dependent',    // Requires internet connectivity.
			'requires-capability',  // Requires user capabilities.
			'pii-data',             // Thread bodies contain personal data.
		);
	}
}
