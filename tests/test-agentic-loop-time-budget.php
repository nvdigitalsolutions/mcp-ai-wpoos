<?php
/**
 * Agentic-loop wall-clock budget.
 *
 * The contract this pins: a caller with a hard wall-clock ceiling sets
 * `wp_mcp_ai_max_agentic_loop_seconds` and receives a partial answer with a
 * truncation notice instead of an unanswered timeout — while interactive chat,
 * which sets no budget, keeps its existing unbounded behaviour.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Tests for the agentic-loop time budget.
 */
class WP_MCP_AI_Agentic_Loop_Time_Budget_Test extends WP_UnitTestCase {

	/**
	 * Reset global state between tests.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_max_agentic_loop_seconds' );
		remove_all_filters( 'wp_mcp_ai_agentic_loop_budget_notice' );

		if ( isset( $GLOBALS['wp_mcp_ai_rest_controller'] ) ) {
			remove_action( 'rest_api_init', array( $GLOBALS['wp_mcp_ai_rest_controller'], 'register_routes' ) );
			unset( $GLOBALS['wp_mcp_ai_rest_controller'] );
		}

		wp_set_current_user( 0 );

		parent::tearDown();
	}

	/**
	 * A spent budget stops the loop before another tool round and marks the
	 * response partial.
	 */
	public function test_loop_stops_at_the_wall_clock_budget() {
		$assistant_id = $this->create_assistant_post();
		$this->set_admin_user();

		$call_count = 0;
		$mock       = $this->mock_router(
			function () use ( &$call_count ) {
				++$call_count;

				// Only the initial call happens: the budget check runs before the
				// tool round, so no follow-up LLM call is made.
				return $this->tool_call_response();
			}
		);

		$this->bootstrap_rest_controller( $mock );

		$budget_filter = static function () {
			return 0.000001;
		};
		add_filter( 'wp_mcp_ai_max_agentic_loop_seconds', $budget_filter );

		$response = $this->dispatch_chat( $assistant_id );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, $call_count, 'The budget must stop the loop before the follow-up LLM call.' );
		$this->assertTrue( $data['partial'] );
		$this->assertTrue( $data['loop_time_exhausted'] );
		$this->assertSame( 0, $data['agentic_iterations'] );

		$content = $data['data']['choices'][0]['message']['content'];
		$this->assertStringContainsString( 'run budget', $content );
		$this->assertStringContainsString( 're-run to continue', $content );

		// The unexecuted tool call must not reach the client.
		$this->assertArrayNotHasKey( 'tool_calls', $data['data']['choices'][0]['message'] );
	}

	/**
	 * Without a budget the loop runs to completion, so the default behaviour is
	 * unchanged.
	 */
	public function test_loop_is_unbounded_when_no_budget_is_set() {
		$assistant_id = $this->create_assistant_post();
		$this->set_admin_user();

		$call_count = 0;
		$mock       = $this->mock_router(
			function () use ( &$call_count ) {
				++$call_count;

				if ( 1 === $call_count ) {
					return $this->tool_call_response();
				}

				return array(
					'id'      => 'chatcmpl-test-final',
					'choices' => array(
						array(
							'message' => array(
								'role'    => 'assistant',
								'content' => 'Done.',
							),
						),
					),
				);
			}
		);

		$this->bootstrap_rest_controller( $mock );

		$response = $this->dispatch_chat( $assistant_id );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 2, $call_count );
		$this->assertArrayNotHasKey( 'partial', $data );
		$this->assertStringNotContainsString( 'run budget', (string) $data['data']['choices'][0]['message']['content'] );
	}

	/**
	 * The truncation notice is filterable, and an empty value suppresses it
	 * without suppressing the partial marker.
	 */
	public function test_budget_notice_is_filterable() {
		$assistant_id = $this->create_assistant_post();
		$this->set_admin_user();

		$mock = $this->mock_router(
			function () {
				return $this->tool_call_response();
			}
		);

		$this->bootstrap_rest_controller( $mock );

		add_filter( 'wp_mcp_ai_max_agentic_loop_seconds', static fn () => 0.000001 );
		add_filter( 'wp_mcp_ai_agentic_loop_budget_notice', static fn () => '' );

		$data = $this->dispatch_chat( $assistant_id )->get_data();

		$this->assertTrue( $data['partial'] );
		$this->assertStringNotContainsString( 'run budget', (string) $data['data']['choices'][0]['message']['content'] );
	}

	/**
	 * Create a published assistant post.
	 *
	 * @return int
	 */
	protected function create_assistant_post() {
		$assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'Time Budget Test Assistant',
				'post_status' => 'publish',
			)
		);

		$this->assertNotWPError( $assistant_id );
		$this->assertNotEmpty( $assistant_id );

		return $assistant_id;
	}

	/**
	 * Act as an administrator.
	 *
	 * @return void
	 */
	protected function set_admin_user() {
		$user_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user_id );
	}

	/**
	 * Build a router mock whose create_chat_completion runs the given callback.
	 *
	 * @param callable $callback Response builder.
	 * @return WP_MCP_AI_Language_Model_Router
	 */
	protected function mock_router( callable $callback ) {
		$mock = $this->getMockBuilder( WP_MCP_AI_Language_Model_Router::class )
			->disableOriginalConstructor()
			->onlyMethods( array( 'create_chat_completion' ) )
			->getMock();

		$mock->method( 'create_chat_completion' )->willReturnCallback( $callback );

		return $mock;
	}

	/**
	 * An assistant response that asks for a tool call.
	 *
	 * @return array
	 */
	protected function tool_call_response() {
		return array(
			'id'      => 'chatcmpl-test-tool-call',
			'choices' => array(
				array(
					'message' => array(
						'role'       => 'assistant',
						'content'    => 'Checking the forecast.',
						'tool_calls' => array(
							array(
								'id'       => 'call_weather_123',
								'type'     => 'function',
								'function' => array(
									'name'      => 'get_open_meteo_forecast',
									'arguments' => wp_json_encode(
										array(
											'latitude'  => 48.8566,
											'longitude' => 2.3522,
											'hourly'    => 'temperature_2m',
										)
									),
								),
							),
						),
					),
				),
			),
		);
	}

	/**
	 * Register the REST controller with the mock router.
	 *
	 * @param WP_MCP_AI_Language_Model_Router $mock_client Router mock.
	 * @return void
	 */
	protected function bootstrap_rest_controller( WP_MCP_AI_Language_Model_Router $mock_client ) {
		if ( isset( $GLOBALS['wp_mcp_ai_rest_controller'] ) ) {
			remove_action( 'rest_api_init', array( $GLOBALS['wp_mcp_ai_rest_controller'], 'register_routes' ) );
		}

		$registry                             = WP_MCP_AI_Tool_Registry::get_instance();
		$GLOBALS['wp_mcp_ai_rest_controller'] = new WP_MCP_AI_REST( $registry, $mock_client );

		rest_get_server();
		do_action( 'rest_api_init' );
	}

	/**
	 * The loop raises PHP's script limit to cover its budget.
	 *
	 * A worker reaped by `max_execution_time` never reaches the budget check, so
	 * the caller gets an unanswered timeout instead of a partial answer.
	 */
	public function test_loop_raises_php_time_limit_to_cover_the_budget() {
		$assistant_id = $this->create_assistant_post();
		$this->set_admin_user();

		$mock = $this->mock_router(
			function () {
				return $this->tool_call_response();
			}
		);

		$this->bootstrap_rest_controller( $mock );

		add_filter(
			'wp_mcp_ai_max_agentic_loop_seconds',
			static function () {
				return 300;
			}
		);

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- simulate a host ceiling; WP-CLI defaults to unlimited (0).
		@set_time_limit( 60 );

		try {
			$this->dispatch_chat( $assistant_id );

			$this->assertGreaterThanOrEqual(
				360,
				(int) ini_get( 'max_execution_time' ),
				'The loop must raise the script limit above the budget it was given.'
			);
		} finally {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- restore the CLI default (unlimited) for the rest of the suite.
			@set_time_limit( 0 );
		}
	}

	/**
	 * Dispatch a non-streaming chat request.
	 *
	 * @param int $assistant_id Assistant post ID.
	 * @return WP_REST_Response
	 */
	protected function dispatch_chat( $assistant_id ) {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'stream', false );
		$request->set_param(
			'messages',
			array(
				array(
					'role'    => 'user',
					'content' => 'What is the weather in Paris?',
				),
			)
		);
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );

		return rest_get_server()->dispatch( $request );
	}
}
