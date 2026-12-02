<?php

/**
 * Queue message normalisation tests.
 *
 * @package WP_MCP_AI
 * @subpackage Tests
 * @group queue
 */

/**
 * Queue message normaliser tests.
 */
class Test_WP_MCP_AI_Queue_Worker_Normalize extends WP_UnitTestCase {

	/**
	 * Load the normaliser.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/class-wp-mcp-ai-queue-message.php';
	}

	/**
	 * The legacy tool envelope is recognised.
	 */
	public function test_legacy_tool_envelope(): void {
		$normalized = WP_MCP_AI_Queue_Message::normalize(
			array(
				'job_id'    => 'job-1',
				'tool_name' => 'get_posts',
				'arguments' => array( 'limit' => 5 ),
				'context'   => array( 'user_id' => 7 ),
			)
		);

		$this->assertSame( 'tool', $normalized['type'] );
		$this->assertSame( 'job-1', $normalized['job_id'] );
		$this->assertSame( 'get_posts', $normalized['tool_name'] );
		$this->assertSame( array( 'limit' => 5 ), $normalized['arguments'] );
		$this->assertSame( array( 'user_id' => 7 ), $normalized['context'] );
	}

	/**
	 * The queue-client envelope is recognised.
	 */
	public function test_queue_client_envelope(): void {
		$normalized = WP_MCP_AI_Queue_Message::normalize(
			array(
				'job_id'  => 'job-2',
				'handler' => 'my_custom_handler',
				'payload' => array( 'value' => 1 ),
			)
		);

		$this->assertSame( 'handler', $normalized['type'] );
		$this->assertSame( 'my_custom_handler', $normalized['handler'] );
		$this->assertSame( array( 'value' => 1 ), $normalized['payload'] );
	}

	/**
	 * The wrapped ML request is unwrapped.
	 */
	public function test_ml_training_request_is_unwrapped(): void {
		$normalized = WP_MCP_AI_Queue_Message::normalize(
			array(
				'job_id'  => 'job-3',
				'handler' => WP_MCP_AI_Queue_Message::HANDLER_ML_TRAIN,
				'payload' => array( 'request' => array( 'algorithm' => 'linear_regression' ) ),
			)
		);

		$this->assertSame( 'ml_train', $normalized['type'] );
		$this->assertSame( array( 'algorithm' => 'linear_regression' ), $normalized['request'] );
	}

	/**
	 * An unwrapped ML request is tolerated for older producers.
	 */
	public function test_ml_training_request_payload_fallback(): void {
		$normalized = WP_MCP_AI_Queue_Message::normalize(
			array(
				'job_id'  => 'job-4',
				'handler' => WP_MCP_AI_Queue_Message::HANDLER_ML_TRAIN,
				'payload' => array( 'algorithm' => 'k_means' ),
			)
		);

		$this->assertSame( 'ml_train', $normalized['type'] );
		$this->assertSame( array( 'algorithm' => 'k_means' ), $normalized['request'] );
	}

	/**
	 * Unknown messages are marked invalid instead of guessing.
	 */
	public function test_invalid_message(): void {
		$normalized = WP_MCP_AI_Queue_Message::normalize( array( 'nothing' => true ) );

		$this->assertSame( 'invalid', $normalized['type'] );
		$this->assertSame( '', $normalized['job_id'] );
	}
}
