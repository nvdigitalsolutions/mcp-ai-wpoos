<?php
/**
 * Tests for assistant access restrictions over REST.
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
class WP_MCP_AI_REST_Assistant_Access_Test extends WP_UnitTestCase {

	/**
	 * Ensure chat requests fail for unpublished assistants owned by other users.
	 */
	public function test_chat_request_rejected_for_unpublished_assistant() {
		$owner_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Draft Assistant',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);

		$requesting_user = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $requesting_user );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->never() )
			->method( 'create_chat_completion' );

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 403, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'wp_mcp_ai_assistant_forbidden', $data['code'] );
	}

	/**
	 * Ensure credential tokens can access unpublished assistants they are scoped to.
	 */
	public function test_chat_request_allows_local_token_for_unpublished_assistant() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Draft Assistant',
				'post_status' => 'draft',
			)
		);

		$issuer_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $issuer_id );

		$issued = WP_MCP_AI_Credentials::issue_credential( $assistant_id, $issuer_id );

		wp_set_current_user( 0 );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_header( 'Authorization', 'Bearer ' . $issued['token'] );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Chat probes should short-circuit without calling the language model client.
	 */
	public function test_chat_probe_short_circuits_language_model() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Probe Assistant',
				'post_status' => 'publish',
			)
		);

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->getMock();

		$mock_client
			->expects( $this->never() )
			->method( 'create_chat_completion' );

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Ping',
				),
			)
		);
		$request->set_param( 'options', array( 'probe' => true ) );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( $assistant_id, $data['assistant_id'] );
		$this->assertArrayHasKey( 'probe', $data );
		$this->assertSame( 'ok', $data['probe']['status'] );
	}

	/**
	 * Ensure requests without explicit credentials return actionable guidance.
	 */
	public function test_request_without_credentials_returns_actionable_error() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->never() )
			->method( 'create_chat_completion' );

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 401, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'wp_mcp_ai_missing_credentials', $data['code'] );
		$this->assertArrayHasKey( 'actions', $data );
		$this->assertArrayHasKey( 'supply_bearer_token', $data['actions'] );
	}

	/**
	 * Ensure chat requests succeed for published assistants.
	 */
	public function test_chat_request_allows_published_assistant() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Ensure oversized conversations are trimmed before hitting the language model.
	 */
	public function test_chat_request_trims_messages_exceeding_token_limit() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Published Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$token_limit_filter = static function ( $limit ) {
			return 60;
		};

		$chars_per_token_filter = static function ( $chars ) {
			return 1;
		};

		add_filter( 'wp_mcp_ai_chat_request_token_limit', $token_limit_filter, 10, 3 );
		add_filter( 'wp_mcp_ai_chat_request_chars_per_token', $chars_per_token_filter, 10, 3 );

		$captured_messages = array();

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->with(
				$this->callback(
					function ( $messages ) use ( &$captured_messages ) {
						$captured_messages = $messages;

						return true;
					}
				),
				$this->anything()
			)
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'system',
					'content' => str_repeat( 'S', 40 ),
				),
				array(
					'role'    => 'user',
					'content' => str_repeat( 'A', 40 ),
				),
				array(
					'role'    => 'assistant',
					'content' => str_repeat( 'B', 40 ),
				),
				array(
					'role'    => 'user',
					'content' => str_repeat( 'C', 10 ),
				),
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		try {
			$response = rest_get_server()->dispatch( $request );
		} finally {
			remove_filter( 'wp_mcp_ai_chat_request_token_limit', $token_limit_filter, 10 );
			remove_filter( 'wp_mcp_ai_chat_request_chars_per_token', $chars_per_token_filter, 10 );
		}

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$this->assertCount( 3, $captured_messages );
		$this->assertSame( 'system', $captured_messages[0]['role'] );
		$this->assertSame( 'assistant', $captured_messages[1]['role'] );
		$this->assertSame( 'user', $captured_messages[2]['role'] );

		$this->assertArrayHasKey( 'content', $captured_messages[0] );
		$this->assertArrayHasKey( 'content', $captured_messages[1] );
		$this->assertArrayHasKey( 'content', $captured_messages[2] );
		$this->assertCount( 1, $captured_messages[0]['content'] );
		$this->assertCount( 1, $captured_messages[1]['content'] );
		$this->assertCount( 1, $captured_messages[2]['content'] );

		$this->assertSame( str_repeat( 'S', 40 ), $captured_messages[0]['content'][0]['text'] );
		$this->assertLessThanOrEqual( 12, strlen( $captured_messages[1]['content'][0]['text'] ) );
		$this->assertSame( str_repeat( 'C', 10 ), $captured_messages[2]['content'][0]['text'] );

		foreach ( $captured_messages as $message ) {
			$this->assertStringNotContainsString( str_repeat( 'A', 40 ), wp_json_encode( $message ) );
		}
	}

	/**
	 * Ensure model-specific token ceilings are honoured when trimming chat requests.
	 */
	public function test_chat_request_uses_model_specific_token_limit() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Published Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );

		$captured_limit   = null;
		$captured_context = null;

		$token_limit_filter = static function ( $limit, $messages, $attachments, $context ) use ( &$captured_limit, &$captured_context ) {
			$captured_limit   = $limit;
			$captured_context = $context;

			return $limit;
		};

		add_filter( 'wp_mcp_ai_chat_request_token_limit', $token_limit_filter, 10, 4 );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_param(
			'options',
			array(
				'provider' => 'openai',
				'model'    => 'gpt-5-nano',
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		try {
			$response = rest_get_server()->dispatch( $request );
		} finally {
			remove_filter( 'wp_mcp_ai_chat_request_token_limit', $token_limit_filter, 10 );
		}

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$this->assertSame( 150000, $captured_limit );
		$this->assertIsArray( $captured_context );
		$this->assertSame( 'openai', $captured_context['provider'] );
		$this->assertSame( 'gpt-5-nano', $captured_context['model'] );
	}

	/**
	 * Ensure out-of-range temperatures fall back to the assistant default.
	 */
	public function test_chat_request_uses_assistant_temperature_for_out_of_range_request() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TEMPERATURE, 0.6 );

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->with(
				$this->anything(),
				$this->callback(
					function ( $options ) {
						$this->assertArrayHasKey( 'temperature', $options );
						$this->assertSame( 0.6, $options['temperature'] );

						return true;
					}
				)
			)
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_param(
			'options',
			array(
				'temperature' => 5,
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Ensure temperatures above the supported range are clamped when no assistant default exists.
	 */
	public function test_chat_request_clamps_temperature_above_range_without_assistant_default() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->with(
				$this->anything(),
				$this->callback(
					function ( $options ) {
						$this->assertArrayHasKey( 'temperature', $options );
						$this->assertSame( 2.0, $options['temperature'] );

						return true;
					}
				)
			)
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_param(
			'options',
			array(
				'temperature' => 4.5,
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Ensure temperatures below the supported range are clamped when no assistant default exists.
	 */
	public function test_chat_request_clamps_temperature_below_range_without_assistant_default() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->with(
				$this->anything(),
				$this->callback(
					function ( $options ) {
						$this->assertArrayHasKey( 'temperature', $options );
						$this->assertSame( 0.0, $options['temperature'] );

						return true;
					}
				)
			)
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);
		$request->set_param(
			'options',
			array(
				'temperature' => -2,
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * Ensure bearer token requests can be authorised via the validation filter.
	 */
	public function test_bearer_token_request_honours_validation_filter() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->once() )
			->method( 'create_chat_completion' )
			->willReturn(
				array(
					'id'      => 'chatcmpl-test',
					'choices' => array(),
				)
			);

		$this->bootstrap_rest_controller( $mock_client );

		// A pre-validated bearer token must also map to a WordPress user: the
		// capability gate rejects unmapped bearers (privilege-escalation
		// guard), so map 'test-token' to an administrator.
		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		add_filter(
			'wp_mcp_ai_pre_validate_bearer_token',
			function ( $pre, $token ) {
				if ( 'test-token' === $token ) {
					return true;
				}

				return $pre;
			},
			10,
			2
		);

		add_filter(
			'wp_mcp_ai_map_bearer_to_user_id',
			function ( $user_id ) use ( $admin_id ) {
				return $admin_id;
			},
			10,
			3
		);

		try {
			$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
			$request->set_param( 'assistant_id', $assistant_id );
			$request->set_param(
				'messages',
				array(
					array(
						'role'    => 'user',
						'content' => 'Hello',
					),
				)
			);
			$request->set_header( 'Authorization', 'Bearer test-token' );

			$response = rest_get_server()->dispatch( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $response );
			$this->assertSame( 200, $response->get_status() );
		} finally {
			remove_all_filters( 'wp_mcp_ai_pre_validate_bearer_token' );
			remove_all_filters( 'wp_mcp_ai_map_bearer_to_user_id' );
		}
	}

	/**
	 * Ensure bearer token requests can be rejected via the validation filter.
	 */
	public function test_bearer_token_request_rejected_via_filter_error() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->disableOriginalConstructor()
			->getMock();

		$mock_client
			->expects( $this->never() )
			->method( 'create_chat_completion' );

		$this->bootstrap_rest_controller( $mock_client );

		add_filter(
			'wp_mcp_ai_pre_validate_bearer_token',
			function () {
				return new WP_Error( 'custom', 'Denied' );
			}
		);

		try {
			$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
			$request->set_param( 'assistant_id', $assistant_id );
			$request->set_param(
				'messages',
				array(
					array(
						'role'    => 'user',
						'content' => 'Hello',
					),
				)
			);
			$request->set_header( 'Authorization', 'Bearer invalid' );

			$response = rest_get_server()->dispatch( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $response );
			$this->assertSame( 500, $response->get_status() );
			$this->assertSame( 'custom', $response->get_data()['code'] );
		} finally {
			remove_all_filters( 'wp_mcp_ai_pre_validate_bearer_token' );
		}
	}

	/**
	 * Ensure tool requests fail for unpublished assistants owned by other users.
	 */
	public function test_tool_request_rejected_for_unpublished_assistant() {
		$owner_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Draft Assistant',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);

		$requesting_user = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $requesting_user );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'tool', 'dummy_tool' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 403, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'wp_mcp_ai_assistant_forbidden', $data['code'] );
	}

	/**
	 * Ensure tool requests succeed for published assistants.
	 */
	public function test_tool_request_allows_published_assistant() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Public Assistant',
				'post_status' => 'publish',
			)
		);

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		$registry->register_tool( new WP_MCP_AI_Dummy_Tool() );

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'wp_mcp_ai_dummy_tool' ) );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'tool', 'wp_mcp_ai_dummy_tool' );
		$request->set_param( 'arguments', array() );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'wp_mcp_ai_dummy_tool', $data['tool'] );
		$this->assertSame( array( 'success' => true ), $data['result'] );
	}

	/**
	 * Ensure the attachment search tool excludes files the user cannot access.
	 */
	public function test_search_attachments_tool_respects_permissions() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Attachment Helper',
				'post_status' => 'publish',
			)
		);

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		$registry->register_tool( 'WP_MCP_AI_Tool_Search_Attachments' );

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'search_attachments' ) );

		$author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author_id );

		$other_author = self::factory()->user->create( array( 'role' => 'author' ) );

		$public_parent = self::factory()->post->create(
			array(
				'post_author' => $author_id,
				'post_status' => 'publish',
			)
		);

		$private_parent = self::factory()->post->create(
			array(
				'post_author' => $other_author,
				'post_status' => 'private',
			)
		);

		$public_upload = wp_upload_bits( 'search-public-' . uniqid() . '.txt', null, 'Accessible file' );
		$this->assertIsArray( $public_upload );
		$this->assertArrayHasKey( 'file', $public_upload );
		$this->assertFalse( $public_upload['error'] );

		$public_id = self::factory()->attachment->create_upload_object( $public_upload['file'], $public_parent );
		wp_update_post(
			array(
				'ID'             => $public_id,
				'post_title'     => 'Public Knowledge',
				'post_author'    => $author_id,
				'post_mime_type' => 'text/plain',
			)
		);

		$private_upload = wp_upload_bits( 'search-private-' . uniqid() . '.txt', null, 'Restricted file' );
		$this->assertIsArray( $private_upload );
		$this->assertArrayHasKey( 'file', $private_upload );
		$this->assertFalse( $private_upload['error'] );

		$private_id = self::factory()->attachment->create_upload_object( $private_upload['file'], $private_parent );
		wp_update_post(
			array(
				'ID'             => $private_id,
				'post_title'     => 'Private Knowledge',
				'post_author'    => $other_author,
				'post_parent'    => $private_parent,
				'post_mime_type' => 'text/plain',
			)
		);

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'tool', 'search_attachments' );
		$request->set_param( 'arguments', array( 'limit' => 5 ) );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'result', $data );
		$this->assertIsArray( $data['result'] );
		$this->assertArrayHasKey( 'attachments', $data['result'] );
		$this->assertNotEmpty( $data['result']['attachments'] );
		$this->assertSame( $public_id, $data['result']['attachments'][0]['id'] );

		$returned_ids = wp_list_pluck( $data['result']['attachments'], 'id' );
		$this->assertNotContains( $private_id, $returned_ids );
		$this->assertNotEmpty( $data['result']['attachments'][0]['download_url'] );

		wp_set_current_user( 0 );
	}

	/**
	 * Tool requests authenticated with local tokens should not require a WordPress user.
	 */
	public function test_tool_request_allows_local_token_without_user() {
		delete_option( WP_MCP_AI_Credentials::INDEX_OPTION );

		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Token Assistant',
				'post_status' => 'publish',
			)
		);

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		$registry->register_tool( new WP_MCP_AI_Dummy_Tool() );

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'wp_mcp_ai_dummy_tool' ) );

		$issuer_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $issuer_id );
		$issued = WP_MCP_AI_Credentials::issue_credential( $assistant_id, $issuer_id );
		wp_set_current_user( 0 );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$captured_context = null;
		$callback         = function ( $tool_slug, $arguments, $context ) use ( &$captured_context ) {
			$captured_context = $context;
		};

		add_action( 'wp_mcp_ai_before_tool_execution', $callback, 10, 3 );

		try {
			$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
			$request->set_param( 'assistant_id', $assistant_id );
			$request->set_param( 'tool', 'wp_mcp_ai_dummy_tool' );
			$request->set_param( 'arguments', array() );
			$request->set_header( 'Authorization', 'Bearer ' . $issued['token'] );

			$response = rest_get_server()->dispatch( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $response );
			$this->assertSame( 200, $response->get_status() );

			$this->assertIsArray( $captured_context );
			$this->assertArrayHasKey( 'token_authenticated', $captured_context );
			$this->assertTrue( $captured_context['token_authenticated'] );
			$this->assertSame( 'local_token', $captured_context['token_type'] );
			// Tool executions authenticated by a local credential are attributed
			// to the credential issuer (for auditing and rate limiting) without
			// requiring a logged-in session.
			$this->assertSame( $issuer_id, $captured_context['user_id'] );
			$this->assertArrayHasKey( 'token_context', $captured_context );
			$this->assertArrayHasKey( 'credential', $captured_context['token_context'] );
		} finally {
			remove_action( 'wp_mcp_ai_before_tool_execution', $callback, 10 );
		}
	}

	/**
	 * Tool requests authenticated with bearer tokens should be able to map to a WordPress user ID.
	 */
	public function test_tool_request_allows_bearer_token_without_user() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Bearer Assistant',
				'post_status' => 'publish',
			)
		);

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		$registry->register_tool( new WP_MCP_AI_Dummy_Tool() );

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'wp_mcp_ai_dummy_tool' ) );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$mapped_user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$pre_callback = function ( $pre, $token, $request ) {
			return true;
		};

		$map_callback = function ( $existing, $payload, $request ) use ( $mapped_user_id ) {
			return $mapped_user_id;
		};

		$captured_context = null;
		$context_callback = function ( $tool_slug, $arguments, $context ) use ( &$captured_context ) {
			$captured_context = $context;
		};

		add_filter( 'wp_mcp_ai_pre_validate_bearer_token', $pre_callback, 10, 3 );
		add_filter( 'wp_mcp_ai_map_bearer_to_user_id', $map_callback, 10, 3 );
		add_action( 'wp_mcp_ai_before_tool_execution', $context_callback, 10, 3 );

		try {
			$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
			$request->set_param( 'assistant_id', $assistant_id );
			$request->set_param( 'tool', 'wp_mcp_ai_dummy_tool' );
			$request->set_param( 'arguments', array() );
			$request->set_header( 'Authorization', 'Bearer example-token' );

			$response = rest_get_server()->dispatch( $request );

			$this->assertInstanceOf( WP_REST_Response::class, $response );
			$this->assertSame( 200, $response->get_status() );

			$this->assertIsArray( $captured_context );
			$this->assertArrayHasKey( 'token_authenticated', $captured_context );
			$this->assertTrue( $captured_context['token_authenticated'] );
			$this->assertSame( 'bearer', $captured_context['token_type'] );
			$this->assertSame( $mapped_user_id, $captured_context['user_id'] );
		} finally {
			remove_filter( 'wp_mcp_ai_pre_validate_bearer_token', $pre_callback, 10 );
			remove_filter( 'wp_mcp_ai_map_bearer_to_user_id', $map_callback, 10 );
			remove_action( 'wp_mcp_ai_before_tool_execution', $context_callback, 10 );
		}
	}

	/**
	 * Anonymous requests without any authentication method should continue to fail.
	 */
	public function test_tool_request_blocks_anonymous_without_credentials() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Locked Assistant',
				'post_status' => 'publish',
			)
		);

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		$registry->register_tool( new WP_MCP_AI_Dummy_Tool() );

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'wp_mcp_ai_dummy_tool' ) );

		$mock_client = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();

		$this->bootstrap_rest_controller( $mock_client );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'tool', 'wp_mcp_ai_dummy_tool' );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 401, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'wp_mcp_ai_missing_credentials', $data['code'] );
	}

	/**
	 * Build a fresh chat controller wired to a fresh main REST controller.
	 *
	 * Calling the handler directly (rather than dispatching through the REST
	 * server) avoids duplicate route registrations across tests and keeps the
	 * object-access assertions deterministic.
	 *
	 * @return WP_MCP_AI_REST_Chat_Controller
	 */
	private function build_embedded_config_chat_controller() {
		$mock_client     = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->getMock();
		$registry        = WP_MCP_AI_Tool_Registry::get_instance();
		$main_controller = new WP_MCP_AI_REST( $registry, $mock_client );

		return new WP_MCP_AI_REST_Chat_Controller( $main_controller );
	}

	/**
	 * Ensure embedded-client-config rejects a draft assistant for a user who
	 * lacks read_post on it (e.g. a Contributor holding edit_posts only).
	 */
	public function test_embedded_client_config_rejected_for_unpublished_assistant() {
		$owner_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Draft Embedded Assistant',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_PROVIDER, 'embedded' );
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_SYSTEM_PROMPT, 'Secret draft prompt' );

		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );

		$controller = $this->build_embedded_config_chat_controller();

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/embedded-client-config' );
		$request->set_param( 'assistant_id', $assistant_id );

		$result = $controller->handle_embedded_client_config( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_mcp_ai_assistant_forbidden', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'Secret draft prompt', wp_json_encode( $result->get_error_data() ) );
	}

	/**
	 * Ensure embedded-client-config does not expose a non-public profession's
	 * prompt or memory files to a user who cannot read that profession.
	 */
	public function test_embedded_client_config_ignores_private_profession() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Published Embedded Assistant',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_PROVIDER, 'embedded' );
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_SYSTEM_PROMPT, 'Public prompt' );

		$profession_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Profession_CPT::POST_TYPE,
				'post_title'  => 'Private Profession',
				'post_status' => 'private',
			)
		);
		update_post_meta( $profession_id, WP_MCP_AI_Profession_CPT::META_ROLE_DESCRIPTION, 'Private role description' );
		update_post_meta( $profession_id, WP_MCP_AI_Profession_CPT::META_MEMORY_FILES, array( 12345 ) );

		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );

		$controller = $this->build_embedded_config_chat_controller();

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/embedded-client-config' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'profession_id', $profession_id );

		$result = $controller->handle_embedded_client_config( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$data = $result->get_data();
		$this->assertIsArray( $data );
		$this->assertSame( 'Public prompt', $data['system_prompt'] );
		$this->assertSame( '', $data['professional_prompt'] );
		$this->assertNotContains( 12345, $data['memory_files'] );
	}

	/**
	 * Ensure embedded-client-config serves a published embedded assistant and a
	 * published profession to a normally-authorized user.
	 */
	public function test_embedded_client_config_allows_published_assistant_and_profession() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Published Embedded Assistant',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_PROVIDER, 'embedded' );
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_SYSTEM_PROMPT, 'Public prompt' );

		$profession_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Profession_CPT::POST_TYPE,
				'post_title'  => 'Published Profession',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $profession_id, WP_MCP_AI_Profession_CPT::META_ROLE_DESCRIPTION, 'Public role description' );

		$user_id = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $user_id );

		$controller = $this->build_embedded_config_chat_controller();

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/embedded-client-config' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'profession_id', $profession_id );

		$result = $controller->handle_embedded_client_config( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $result );
		$data = $result->get_data();
		$this->assertSame( 'Public prompt', $data['system_prompt'] );
		$this->assertStringContainsString( 'Public role description', $data['professional_prompt'] );
	}

	/**
	 * Ensure vector-store-preload rejects a draft assistant for a user who lacks
	 * read_post on it (same BOLA class as embedded-client-config).
	 */
	public function test_vector_store_preload_rejected_for_unpublished_assistant() {
		$owner_id     = self::factory()->user->create( array( 'role' => 'author' ) );
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Draft Assistant With Store',
				'post_status' => 'draft',
				'post_author' => $owner_id,
			)
		);
		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_VECTOR_STORE_ID, 'vs_secret_draft_store' );

		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );

		$controller = $this->build_embedded_config_chat_controller();

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/vector-store-preload' );
		$request->set_param( 'assistant_id', $assistant_id );

		$result = $controller->handle_vector_store_preload( $request );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wp_mcp_ai_assistant_forbidden', $result->get_error_code() );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'vs_secret_draft_store', wp_json_encode( $result->get_error_data() ) );
	}

	/**
	 * Bootstrap the REST controller with a mocked client.
	 *
	 * @param WP_MCP_AI_Language_Model_Router $client Client mock instance.
	 */
	protected function bootstrap_rest_controller( $client ) {
		if ( isset( $GLOBALS['wp_mcp_ai_rest_controller'] ) ) {
			remove_action( 'rest_api_init', array( $GLOBALS['wp_mcp_ai_rest_controller'], 'register_routes' ) );
		}

		$registry                             = WP_MCP_AI_Tool_Registry::get_instance();
		$GLOBALS['wp_mcp_ai_rest_controller'] = new WP_MCP_AI_REST( $registry, $client );

		rest_get_server();
		do_action( 'rest_api_init' );
	}
}

/**
 * Simple tool implementation for testing tool execution.
 */
class WP_MCP_AI_Dummy_Tool implements WP_MCP_AI_Tool_Interface {
	use WP_MCP_AI_Tool_Default_Capability;

	/**
	 * Get the tool slug.
	 *
	 * @return string Tool slug.
	 */
	public function get_slug() {
		return 'wp_mcp_ai_dummy_tool';
	}

	/**
	 * Get the tool name.
	 *
	 * @return string Tool name.
	 */
	public function get_name() {
		return 'Dummy Tool';
	}

	/**
	 * Get the tool description.
	 *
	 * @return string Tool description.
	 */
	public function get_description() {
		return 'Test tool.';
	}

	/**
	 * Get the parameters schema.
	 *
	 * @return array Parameters schema.
	 */
	public function get_parameters_schema() {
		return array();
	}

	/**
	 * Execute the tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context Execution context.
	 * @return array|WP_Error Tool result.
	 */
	public function execute( array $arguments = array(), array $context = array() ) {
		return array( 'success' => true );
	}
}
