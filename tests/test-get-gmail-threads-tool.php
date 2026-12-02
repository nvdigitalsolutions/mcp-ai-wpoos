<?php
/**
 * Batch Gmail thread read.
 *
 * The contract this pins: one tool call covers many thread IDs, metadata is the
 * default (40 quota units/thread vs 120 for full), one failed thread does not
 * fail the batch, and the metadata shape carries the triage fields without
 * padding the response with empty bodies.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

require_once WP_MCP_AI_PATH . 'addons/pro/includes/tools/google-workspace/class-wp-mcp-ai-pro-tool-get-gmail-threads.php';
require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-admin-settings.php';

/**
 * Tests for get_gmail_threads.
 */
class WP_MCP_AI_Get_Gmail_Threads_Tool_Test extends WP_UnitTestCase {

	/**
	 * Reset state between tests.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * Metadata is the default; one failed thread is reported, not fatal.
	 */
	public function test_metadata_batch_returns_triage_fields_and_partial_errors() {
		$admin_id = $this->configure_credentials();

		$requests = array();
		$stub     = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = $url;

			if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
				return $this->http_response( 200, array( 'access_token' => 'mock-access-token' ) );
			}

			if ( false !== strpos( $url, '/threads/thread-1' ) ) {
				return $this->http_response(
					200,
					$this->thread_payload(
						'thread-1',
						'msg-1',
						array(
							array(
								'filename' => 'invoice.xlsx',
								'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
							),
						),
						'Invoice 317381 is attached.'
					)
				);
			}

			if ( false !== strpos( $url, '/threads/thread-2' ) ) {
				return $this->http_response(
					404,
					array(
						'error' => array(
							'code'    => 404,
							'message' => 'Requested entity was not found.',
						),
					)
				);
			}

			return false;
		};

		add_filter( 'pre_http_request', $stub, 10, 3 );

		$result = ( new WP_MCP_AI_Pro_Tool_Get_Gmail_Threads() )->execute(
			array(
				'thread_ids' => array( 'thread-1', 'thread-2' ),
			),
			array( 'user_id' => $admin_id )
		);

		remove_filter( 'pre_http_request', $stub, 10 );

		$this->assertNotWPError( $result );
		$this->assertTrue( $result['success'] );

		$data = $result['data'];
		$this->assertSame( 'metadata', $data['read_mode'] );
		$this->assertSame( 2, $data['requested_count'] );
		$this->assertSame( 1, $data['returned_count'] );
		$this->assertSame( 1, $data['error_count'] );
		$this->assertSame( 80, $data['estimated_quota_units'] );
		$this->assertSame( 'thread-2', $data['errors'][0]['thread_id'] );

		$thread = $data['threads'][0];
		$this->assertSame( 'thread-1', $thread['thread_id'] );
		$this->assertSame( 1, $thread['message_count'] );

		$message = $thread['messages'][0];
		$this->assertSame( 'Invoice 317381', $message['subject'] );
		$this->assertSame( 'guardsman.example', $message['from_domain'] );
		$this->assertSame( 'invoices@example.com', $message['delivered_to'] );
		$this->assertSame( 'Invoice 317381 is attached.', $message['snippet'] );
		$this->assertSame( array( 'invoice.xlsx' ), $message['attachment_names'] );
		$this->assertContains(
			'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			$message['attachment_types']
		);

		// Metadata mode must not pad the row with empty body fields.
		$this->assertArrayNotHasKey( 'body', $message );
		$this->assertArrayNotHasKey( 'body_chars', $message );
		$this->assertArrayNotHasKey( 'body_source', $message );

		$thread_request = '';
		foreach ( $requests as $url ) {
			if ( false !== strpos( $url, '/threads/thread-1' ) ) {
				$thread_request = $url;
			}
		}

		$this->assertStringContainsString( 'format=metadata', $thread_request );
	}

	/**
	 * Full mode returns bodies and reports the higher quota cost.
	 */
	public function test_full_mode_returns_bodies() {
		$admin_id = $this->configure_credentials();

		$stub = function ( $preempt, $args, $url ) {
			if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
				return $this->http_response( 200, array( 'access_token' => 'mock-access-token' ) );
			}

			if ( false !== strpos( $url, '/threads/thread-3' ) ) {
				return $this->http_response(
					200,
					$this->thread_payload(
						'thread-3',
						'msg-3',
						array( $this->plain_part( 'Invoice total is 100.00.' ) )
					)
				);
			}

			return false;
		};

		add_filter( 'pre_http_request', $stub, 10, 3 );

		$result = ( new WP_MCP_AI_Pro_Tool_Get_Gmail_Threads() )->execute(
			array(
				'thread_ids' => array( 'thread-3' ),
				'read_mode'  => 'full',
			),
			array( 'user_id' => $admin_id )
		);

		remove_filter( 'pre_http_request', $stub, 10 );

		$this->assertNotWPError( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 'full', $result['data']['read_mode'] );
		$this->assertSame( 120, $result['data']['estimated_quota_units'] );

		$message = $result['data']['threads'][0]['messages'][0];
		$this->assertSame( 'Invoice total is 100.00.', $message['body'] );
		$this->assertSame( 'plain', $message['body_format'] );
	}

	/**
	 * A subscriber cannot read threads.
	 */
	public function test_requires_permission() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$result = ( new WP_MCP_AI_Pro_Tool_Get_Gmail_Threads() )->execute(
			array( 'thread_ids' => array( 'thread-1' ) ),
			array( 'user_id' => $user_id )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_gmail_forbidden', $result->get_error_code() );
	}

	/**
	 * Attachments mode enumerates the whole decode queue in one pass.
	 */
	public function test_attachments_mode_returns_the_decode_queue() {
		$admin_id = $this->configure_credentials();

		$requests = array();
		$stub     = function ( $preempt, $args, $url ) use ( &$requests ) {
			$requests[] = $url;

			if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
				return $this->http_response( 200, array( 'access_token' => 'mock-access-token' ) );
			}

			if ( false !== strpos( $url, '/threads/thread-4' ) ) {
				return $this->http_response(
					200,
					$this->thread_payload(
						'thread-4',
						'msg-4',
						array(
							$this->attachment_part( 'statement.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'att-xlsx' ),
							$this->attachment_part( 'receipt.png', 'image/png', 'att-png' ),
							$this->attachment_part( 'invoice.pdf', 'application/pdf', 'att-pdf' ),
						)
					)
				);
			}

			return false;
		};

		add_filter( 'pre_http_request', $stub, 10, 3 );

		$result = ( new WP_MCP_AI_Pro_Tool_Get_Gmail_Threads() )->execute(
			array(
				'thread_ids' => array( 'thread-4' ),
				'read_mode'  => 'attachments',
			),
			array( 'user_id' => $admin_id )
		);

		remove_filter( 'pre_http_request', $stub, 10 );

		$this->assertNotWPError( $result );

		$data = $result['data'];

		$this->assertSame( 'attachments', $data['read_mode'] );
		$this->assertSame( 120, $data['estimated_quota_units'] );
		$this->assertSame( 3, $data['attachment_count'] );
		$this->assertSame( 2, $data['attachment_decodable_count'] );
		$this->assertSame( 1, $data['attachment_ocr_count'] );

		$by_name = array();
		foreach ( $data['attachment_queue'] as $queued ) {
			$by_name[ $queued['filename'] ] = $queued;
		}

		$this->assertSame( 'spreadsheet', $by_name['statement.xlsx']['decoder'] );
		$this->assertTrue( $by_name['statement.xlsx']['decodable'] );
		$this->assertSame( 'pdf', $by_name['invoice.pdf']['decoder'] );
		$this->assertSame( 'ocr', $by_name['receipt.png']['decoder'] );
		$this->assertTrue( $by_name['receipt.png']['requires_ocr'] );
		$this->assertSame( 'msg-4', $by_name['statement.xlsx']['message_id'] );
		$this->assertSame( 'thread-4', $by_name['statement.xlsx']['thread_id'] );
		$this->assertSame( 'att-xlsx', $by_name['statement.xlsx']['attachment_id'] );

		// Attachments mode must not pay for bodies.
		$this->assertArrayNotHasKey( 'body', $data['threads'][0]['messages'][0] );

		$thread_request = '';
		foreach ( $requests as $url ) {
			if ( false !== strpos( $url, '/threads/thread-4' ) ) {
				$thread_request = $url;
			}
		}

		// Attachment parts only exist in a full payload.
		$this->assertStringContainsString( 'format=full', $thread_request );
	}

	/**
	 * Configure settings-based credentials and return an admin user.
	 *
	 * @return int
	 */
	protected function configure_credentials() {
		$settings                        = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['gmail_client_id']     = 'client-id';
		$settings['gmail_client_secret'] = 'client-secret';
		$settings['gmail_refresh_token'] = 'refresh-token';
		$settings['gmail_user_email']    = 'me';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		return $admin_id;
	}

	/**
	 * Build a WP HTTP API response fixture.
	 *
	 * @param int   $code HTTP status.
	 * @param array $body Decoded body.
	 * @return array
	 */
	protected function http_response( $code, $body ) {
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => $code,
				'message' => 200 === $code ? 'OK' : 'Error',
			),
		);
	}

	/**
	 * Build a threads.get payload fixture.
	 *
	 * @param string $thread_id Thread ID.
	 * @param string $message_id Message ID.
	 * @param array  $parts Payload parts.
	 * @param string $snippet Snippet.
	 * @return array
	 */
	protected function thread_payload( $thread_id, $message_id, $parts = array(), $snippet = 'Snippet.' ) {
		return array(
			'id'        => $thread_id,
			'historyId' => '1000',
			'messages'  => array(
				array(
					'id'           => $message_id,
					'threadId'     => $thread_id,
					'labelIds'     => array( 'INBOX', 'CATEGORY_PERSONAL' ),
					'internalDate' => '1700000000000',
					'snippet'      => $snippet,
					'payload'      => array(
						'mimeType' => 'multipart/mixed',
						'headers'  => array(
							array(
								'name'  => 'Subject',
								'value' => 'Invoice 317381',
							),
							array(
								'name'  => 'From',
								'value' => 'Guardsman Metaverse Billing <billing@guardsman.example>',
							),
							array(
								'name'  => 'To',
								'value' => 'me@example.com',
							),
							array(
								'name'  => 'Delivered-To',
								'value' => 'invoices@example.com',
							),
							array(
								'name'  => 'Date',
								'value' => 'Tue, 14 May 2024 12:00:00 +0000',
							),
						),
						'parts'    => $parts,
					),
				),
			),
		);
	}

	/**
	 * Build a text/plain part fixture.
	 *
	 * @param string $text Body text.
	 * @return array
	 */
	protected function plain_part( $text ) {
		return array(
			'mimeType' => 'text/plain',
			'body'     => array(
				'data' => $this->b64url( $text ),
			),
		);
	}

	/**
	 * Build a fetchable attachment part fixture.
	 *
	 * @param string $filename      Attachment filename.
	 * @param string $mime_type     Attachment MIME type.
	 * @param string $attachment_id Gmail attachment ID.
	 * @return array
	 */
	protected function attachment_part( $filename, $mime_type, $attachment_id ) {
		return array(
			'partId'   => '2',
			'filename' => $filename,
			'mimeType' => $mime_type,
			'body'     => array(
				'attachmentId' => $attachment_id,
				'size'         => 1024,
			),
		);
	}

	/**
	 * Base64url encode text for a Gmail payload fixture.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	protected function b64url( $text ) {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Encoding fixture data for Gmail API stubs.
		return rtrim( strtr( base64_encode( $text ), '+/', '-_' ), '=' );
	}
}
