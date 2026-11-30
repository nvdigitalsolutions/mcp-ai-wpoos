<?php
/**
 * Search Gmail Tool
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */


require_once WP_MCP_AI_PATH . 'addons/pro/includes/tools/google-workspace/class-wp-mcp-ai-pro-tool-search-gmail.php';
require_once WP_MCP_AI_PATH . 'includes/admin/class-wp-mcp-ai-admin-settings.php';

/**
 * Tests for the Gmail search assistant tool.
 */
class WP_MCP_AI_Search_Gmail_Tool_Test extends WP_UnitTestCase {
	/**
	 * Prepare default settings for each test.
	 */
	public function setUp(): void {
		parent::setUp();

		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, WP_MCP_AI_Admin_Settings::get_default_settings() );
	}

	/**
	 * Clean up between tests.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * Ensure the tool enforces capability checks.
	 */
	public function test_execute_requires_permission() {
		$user_id = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $user_id );

		$tool   = new WP_MCP_AI_Pro_Tool_Search_Gmail();
		$result = $tool->execute(
			array(
				'query' => 'subject:test',
			),
			array(
				'user_id' => $user_id,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_gmail_forbidden', $result->get_error_code() );
	}

	/**
	 * Ensure credentials must be configured before executing the tool.
	 */
	public function test_execute_requires_credentials() {
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$tool   = new WP_MCP_AI_Pro_Tool_Search_Gmail();
		$result = $tool->execute(
			array(
				'query' => 'from:test@example.com',
			),
			array(
				'user_id' => $admin_id,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_gmail_missing_credentials', $result->get_error_code() );
	}

	/**
	 * Ensure successful searches return structured message data.
	 */
	public function test_execute_returns_messages() {
		$settings                        = WP_MCP_AI_Admin_Settings::get_default_settings();
		$settings['gmail_client_id']     = 'client-id';
		$settings['gmail_client_secret'] = 'client-secret';
		$settings['gmail_refresh_token'] = 'refresh-token';
		$settings['gmail_user_email']    = 'me';
		update_option( WP_MCP_AI_Admin_Settings::OPTION_NAME, $settings );

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$http_requests = array();
		$http_stub     = function ( $preempt, $args, $url ) use ( &$http_requests ) {
			$http_requests[] = array(
				'url'  => $url,
				'args' => $args,
			);

			if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'access_token' => 'mock-access-token' ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			if ( false !== strpos( $url, '/gmail/v1/users/me/messages?' ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'messages'           => array(
								array(
									'id'       => 'abc123',
									'threadId' => 'thread-1',
								),
								array(
									'id'       => 'def456',
									'threadId' => 'thread-2',
								),
							),
							'resultSizeEstimate' => 2,
							'nextPageToken'      => 'next-token',
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			if ( false !== strpos( $url, '/messages/abc123' ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'id'           => 'abc123',
							'threadId'     => 'thread-1',
							'labelIds'     => array( 'INBOX', 'IMPORTANT' ),
							'snippet'      => 'First snippet',
							'internalDate' => '1700000000000',
							'payload'      => array(
								'headers' => array(
									array(
										'name'  => 'Subject',
										'value' => 'First Subject',
									),
									array(
										'name'  => 'From',
										'value' => 'Example Sender <sender@example.com>',
									),
									array(
										'name'  => 'To',
										'value' => 'recipient@example.com',
									),
									array(
										'name'  => 'Date',
										'value' => 'Tue, 14 May 2024 12:00:00 +0000',
									),
									array(
										'name'  => 'Delivered-To',
										'value' => 'invoices@example.com',
									),
								),
							),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			if ( false !== strpos( $url, '/messages/def456' ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'id'           => 'def456',
							'threadId'     => 'thread-2',
							'labelIds'     => array( 'INBOX' ),
							'snippet'      => 'Second snippet',
							'internalDate' => '1700003600000',
							'payload'      => array(
								'headers' => array(
									array(
										'name'  => 'Subject',
										'value' => 'Second Subject',
									),
									array(
										'name'  => 'From',
										'value' => 'Another Sender <other@example.com>',
									),
								),
							),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			return false;
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );

		$tool   = new WP_MCP_AI_Pro_Tool_Search_Gmail();
		$result = $tool->execute(
			array(
				'query'       => 'from:sender@example.com',
				'max_results' => 2,
				'label_ids'   => array( 'INBOX' ),
				'page_token'  => 'prev-token',
			),
			array(
				'user_id' => $admin_id,
			)
		);

		remove_filter( 'pre_http_request', $http_stub, 10 );

		$this->assertNotWPError( $result );
		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'messages', $result );
		$this->assertCount( 2, $result['messages'] );
		$this->assertSame( 'next-token', $result['next_page_token'] );
		$this->assertTrue( $result['has_more'], 'has_more should be true when a next page token exists.' );
		$this->assertSame( 2, $result['result_size_estimate'] );

		// Results are sorted newest-first by internalDate.
		$first = $result['messages'][0];
		$this->assertSame( 'def456', $first['id'] );
		$this->assertSame( 'thread-2', $first['thread_id'] );
		$this->assertSame( 'Second Subject', $first['subject'] );
		$this->assertSame( 'Another Sender <other@example.com>', $first['from'] );
		$this->assertSame( 'Second snippet', $first['snippet'] );
		$this->assertSame( 1700003600, $first['timestamp'] );
		$this->assertFalse( $first['has_attachments'] );
		$this->assertSame( array(), $first['attachment_names'] );

		$second = $result['messages'][1];
		$this->assertSame( 'abc123', $second['id'] );
		$this->assertSame( 'thread-1', $second['thread_id'] );
		$this->assertSame( 'First Subject', $second['subject'] );
		$this->assertSame( 'Example Sender <sender@example.com>', $second['from'] );
		$this->assertSame( 'example.com', $second['from_domain'] );
		$this->assertSame( 'recipient@example.com', $second['to'] );
		$this->assertSame( 'invoices@example.com', $second['delivered_to'] );
		$this->assertSame( 'First snippet', $second['snippet'] );
		$this->assertSame( 1700000000, $second['timestamp'] );
		$this->assertStringContainsString( 'abc123', $second['permalink'] );
		$this->assertSame( array( 'INBOX', 'IMPORTANT' ), $second['labels'] );
		$this->assertFalse( $second['has_attachments'] );
		$this->assertSame( array(), $second['attachment_names'] );

		$this->assertNotEmpty( $http_requests );
		$list_request = $http_requests[1];
		$this->assertStringContainsString( 'maxResults=2', $list_request['url'] );
		$this->assertStringContainsString( 'labelIds=INBOX', $list_request['url'] );
		$this->assertStringContainsString( 'pageToken=prev-token', $list_request['url'] );
		$this->assertStringContainsString( rawurlencode( 'from:sender@example.com' ), $list_request['url'] );
	}

	/**
	 * The default noise filter excludes the promotional tabs at the Gmail layer.
	 */
	public function test_default_noise_filter_adds_category_exclusions() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'    => 'newer_than:7d older_than:1d',
				'ids_only' => true,
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertSame( 'standard', $outcome['result']['noise_filter'] );
		$this->assertSame(
			array( '-category:promotions', '-category:social', '-category:forums' ),
			$outcome['result']['noise_suppressed']
		);
		$this->assertStringContainsString( rawurlencode( '-category:promotions' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( '-category:social' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( '-category:forums' ), $outcome['list_url'] );
		$this->assertStringNotContainsString( rawurlencode( '-category:updates' ), $outcome['list_url'] );
	}

	/**
	 * Callers can always ask for promotional mail explicitly.
	 */
	public function test_noise_filter_off_preserves_a_promotions_query() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'        => 'category:promotions after:2026/01/01',
				'ids_only'     => true,
				'noise_filter' => 'off',
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertSame( 'off', $outcome['result']['noise_filter'] );
		$this->assertSame( array(), $outcome['result']['noise_suppressed'] );
		$this->assertStringNotContainsString( rawurlencode( '-category:' ), $outcome['list_url'] );
	}

	/**
	 * Structured filters are composed into the effective query before noise suppression.
	 */
	public function test_structured_filters_are_composed_into_the_query() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'           => 'subject:invoice',
				'date_from'       => '2026-11-23',
				'date_to'         => '2026-11-29',
				'exclude_domains' => array( 'news.example.com' ),
				'has_attachment'  => true,
				'ids_only'        => true,
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertStringContainsString( rawurlencode( 'after:2026/11/23' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( 'before:2026/11/30' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( '-from:news.example.com' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( 'has:attachment' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( '-category:promotions' ), $outcome['list_url'] );
	}

	/**
	 * Non-ISO date bounds fail before any HTTP request is made.
	 */
	public function test_invalid_date_bounds_are_rejected() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'     => 'subject:invoice',
				'date_from' => '23-11-2026',
				'ids_only'  => true,
			),
			$admin_id
		);

		$this->assertWPError( $outcome['result'] );
		$this->assertSame( 'wp_mcp_ai_gmail_invalid_date', $outcome['result']->get_error_code() );
		$this->assertSame( '', $outcome['list_url'] );
	}

	/**
	 * The default scope keeps archived mail out of the result page.
	 */
	public function test_default_scope_restricts_the_search_to_the_inbox() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'    => 'subject:invoice',
				'ids_only' => true,
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertSame( 'inbox', $outcome['result']['scope'] );
		$this->assertSame( 'in:inbox', $outcome['result']['scope_clause'] );
		$this->assertStringContainsString( rawurlencode( 'in:inbox' ), $outcome['list_url'] );
	}

	/**
	 * `scope: all` restores Gmail's native breadth for retrieval questions.
	 */
	public function test_scope_all_does_not_restrict_the_search() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'    => 'subject:invoice',
				'scope'    => 'all',
				'ids_only' => true,
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertSame( 'all', $outcome['result']['scope'] );
		$this->assertSame( '', $outcome['result']['scope_clause'] );
		$this->assertStringNotContainsString( rawurlencode( 'in:inbox' ), $outcome['list_url'] );
	}

	/**
	 * An empty query plus date bounds is a complete search, not an error: the
	 * "review emails for the past 7 days" prompt sends no free text.
	 */
	public function test_empty_query_with_date_bounds_is_accepted() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search(
			array(
				'query'     => '',
				'date_from' => '2026-11-23',
				'date_to'   => '2026-11-29',
				'ids_only'  => true,
			),
			$admin_id
		);

		$this->assertNotWPError( $outcome['result'] );
		$this->assertSame( 'inbox', $outcome['result']['scope'] );
		$this->assertStringContainsString( rawurlencode( 'after:2026/11/23' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( 'before:2026/11/30' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( 'in:inbox' ), $outcome['list_url'] );
		$this->assertStringContainsString( rawurlencode( '-category:promotions' ), $outcome['list_url'] );
	}

	/**
	 * A completely bare call is still a valid recent-inbox search.
	 */
	public function test_fully_empty_arguments_produce_a_scoped_search() {
		$admin_id = $this->configure_credentials();

		$outcome = $this->run_id_only_search( array( 'ids_only' => true ), $admin_id );

		$this->assertNotWPError( $outcome['result'] );
		$this->assertStringContainsString( rawurlencode( 'in:inbox' ), $outcome['list_url'] );
	}

	/**
	 * Configure settings-based Gmail credentials and return an admin user.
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
	 * Run an ids_only search against a stub that serves the token and list calls.
	 *
	 * @param array $arguments Tool arguments.
	 * @param int   $admin_id  Acting user.
	 * @return array{result: array|WP_Error, list_url: string}
	 */
	protected function run_id_only_search( $arguments, $admin_id ) {
		$list_url = '';

		$http_stub = function ( $preempt, $args, $url ) use ( &$list_url ) {
			if ( false !== strpos( $url, 'oauth2.googleapis.com/token' ) ) {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'access_token' => 'mock-access-token' ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			if ( false !== strpos( $url, '/gmail/v1/users/me/messages?' ) ) {
				$list_url = $url;

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'messages'           => array(),
							'resultSizeEstimate' => 0,
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
				);
			}

			return false;
		};

		add_filter( 'pre_http_request', $http_stub, 10, 3 );
		$result = ( new WP_MCP_AI_Pro_Tool_Search_Gmail() )->execute( $arguments, array( 'user_id' => $admin_id ) );
		remove_filter( 'pre_http_request', $http_stub, 10 );

		return array(
			'result'   => $result,
			'list_url' => $list_url,
		);
	}
}
