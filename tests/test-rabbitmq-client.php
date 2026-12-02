<?php
/**
 * Tests for RabbitMQ Client.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test RabbitMQ Client functionality.
 *
 * @group rabbitmq
 */
class Test_RabbitMQ_Client extends WP_UnitTestCase {

	/**
	 * Test get_instance returns singleton.
	 */
	public function test_get_instance_returns_singleton() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$instance1 = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$instance2 = WP_MCP_AI_RabbitMQ_Client::get_instance();

		$this->assertSame( $instance1, $instance2, 'Should return the same singleton instance.' );
	}

	/**
	 * Test is_available returns false when not enabled.
	 */
	public function test_is_available_returns_false_when_disabled() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		// Ensure rabbitmq is disabled.
		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => false )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$this->assertFalse( $client->is_available(), 'Should return false when RabbitMQ is disabled.' );
	}

	/**
	 * Test health_check returns disabled when not enabled.
	 */
	public function test_health_check_returns_disabled_when_not_enabled() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => false )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$status = $client->health_check();

		$this->assertIsArray( $status );
		$this->assertEquals( 'disabled', $status['status'] );
		$this->assertFalse( $status['enabled'] );
	}

	/**
	 * Test health_check returns extension_missing when AMQP not loaded.
	 */
	public function test_health_check_returns_extension_missing_without_amqp() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		if ( extension_loaded( 'amqp' ) ) {
			$this->markTestSkipped( 'AMQP extension is loaded — cannot test extension_missing path.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => true )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$status = $client->health_check();

		$this->assertIsArray( $status );
		$this->assertEquals( 'extension_missing', $status['status'] );
		$this->assertTrue( $status['enabled'] );
		$this->assertFalse( $status['extension'] );
	}

	/**
	 * Test get_config returns configured values.
	 */
	public function test_get_config_returns_values() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array(
					'rabbitmq_enabled'      => true,
					'rabbitmq_host'         => 'my-broker.local',
					'rabbitmq_port'         => 5673,
					'rabbitmq_vhost'        => '/test',
					'rabbitmq_queue_prefix' => 'nvoos_test',
				)
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();

		$this->assertEquals( true, $client->get_config( 'enabled' ) );
		$this->assertEquals( 'my-broker.local', $client->get_config( 'host' ) );
		$this->assertEquals( 5673, $client->get_config( 'port' ) );
		$this->assertEquals( '/test', $client->get_config( 'vhost' ) );
		$this->assertEquals( 'nvoos_test', $client->get_config( 'prefix' ) );
	}

	/**
	 * Test get_config returns default for unknown key.
	 */
	public function test_get_config_returns_default_for_unknown_key() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();

		$this->assertNull( $client->get_config( 'nonexistent_key' ) );
		$this->assertEquals( 'fallback', $client->get_config( 'nonexistent_key', 'fallback' ) );
	}

	/**
	 * Test get_queue_name prepends prefix.
	 */
	public function test_get_queue_name_prepends_prefix() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_queue_prefix' => 'my_prefix' )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();

		$this->assertEquals( 'my_prefix.tool.execution', $client->get_queue_name( 'tool.execution' ) );
		$this->assertEquals( 'my_prefix.deadletter.queue', $client->get_queue_name( 'deadletter.queue' ) );
	}

	/**
	 * Test queue_tool_execution returns false when unavailable.
	 */
	public function test_queue_tool_execution_returns_false_when_unavailable() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => false )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$job_id = $client->queue_tool_execution(
			'test_tool',
			array( 'param' => 'value' ),
			array( 'user_id' => 1 ),
			'normal'
		);

		$this->assertFalse( $job_id, 'Should return false when RabbitMQ is unavailable.' );
	}

	/**
	 * Test get_job_result returns null for unknown job.
	 */
	public function test_get_job_result_returns_null_for_unknown_job() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$result = $client->get_job_result( 'nonexistent-job-id-12345' );

		$this->assertNull( $result, 'Should return null for unknown job IDs.' );
	}

	/**
	 * Test exchange definitions are well-formed.
	 */
	public function test_exchange_definitions_have_required_keys() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$exchanges = WP_MCP_AI_RabbitMQ_Client::EXCHANGES;

		$this->assertIsArray( $exchanges );
		$this->assertNotEmpty( $exchanges );

		$valid_types = array( 'direct', 'topic', 'fanout', 'headers' );

		foreach ( $exchanges as $key => $config ) {
			$this->assertArrayHasKey( 'name', $config, "Exchange '$key' should have a name." );
			$this->assertArrayHasKey( 'type', $config, "Exchange '$key' should have a type." );
			$this->assertContains( $config['type'], $valid_types, "Exchange '$key' type '{$config['type']}' is invalid." );
		}
	}

	/**
	 * Test queue definitions are well-formed.
	 */
	public function test_queue_definitions_have_required_keys() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$queues = WP_MCP_AI_RabbitMQ_Client::QUEUES;

		$this->assertIsArray( $queues );
		$this->assertNotEmpty( $queues );

		foreach ( $queues as $name => $config ) {
			$this->assertArrayHasKey( 'exchange', $config, "Queue '$name' should reference an exchange." );
			$this->assertArrayHasKey( 'routing_key', $config, "Queue '$name' should have a routing key." );

			// Verify the referenced exchange exists.
			$exchange_key = $config['exchange'];
			$this->assertArrayHasKey(
				$exchange_key,
				WP_MCP_AI_RabbitMQ_Client::EXCHANGES,
				"Queue '$name' references unknown exchange '$exchange_key'."
			);
		}
	}

	/**
	 * Test publish returns false when unavailable.
	 */
	public function test_publish_returns_false_when_unavailable() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => false )
			)
		);

		$client  = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$success = $client->publish( 'tools', 'test.routing', array( 'test' => 'data' ) );

		$this->assertFalse( $success, 'Should return false when RabbitMQ is unavailable.' );
	}

	/**
	 * Test store_job_result creates a retrievable transient.
	 */
	public function test_store_job_result_creates_transient() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$job_id = 'test-job-' . wp_generate_uuid4();

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->store_job_result( $job_id, array( 'ok' => true ), 'success' );

		$saved = get_transient( 'wp_mcp_ai_job_result_' . $job_id );
		$this->assertNotFalse( $saved, 'Result should be stored in transient.' );
		$this->assertEquals( $job_id, $saved['job_id'] );
		$this->assertEquals( 'success', $saved['status'] );
		$this->assertEquals( array( 'ok' => true ), $saved['result'] );

		// Clean up.
		delete_transient( 'wp_mcp_ai_job_result_' . $job_id );
	}

	/**
	 * Test get_job_result retrieves and cleans up stored result.
	 */
	public function test_get_job_result_retrieves_and_cleans_up() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$job_id = 'test-job-' . wp_generate_uuid4();

		// Set up both transients.
		set_transient(
			'wp_mcp_ai_job_result_' . $job_id,
			array(
				'job_id' => $job_id,
				'result' => array( 'data' => 'value' ),
				'status' => 'success',
			),
			3600
		);
		set_transient( 'wp_mcp_ai_job_' . $job_id, array( 'tool_name' => 'test' ), 3600 );

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$result = $client->get_job_result( $job_id );

		$this->assertIsArray( $result );
		$this->assertEquals( $job_id, $result['job_id'] );
		$this->assertEquals( array( 'data' => 'value' ), $result['result'] );

		// Both transients should be cleaned up.
		$this->assertFalse( get_transient( 'wp_mcp_ai_job_result_' . $job_id ) );
		$this->assertFalse( get_transient( 'wp_mcp_ai_job_' . $job_id ) );
	}

	/**
	 * Test the canonical message includes both alias pairs.
	 */
	public function test_build_tool_execution_message_carries_both_alias_pairs() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$message = WP_MCP_AI_RabbitMQ_Client::build_tool_execution_message(
			'job_123',
			'ml_train',
			array( 'algorithm' => 'logistic_regression' ),
			array( 'user_id' => 7 ),
			'high'
		);

		$this->assertSame( WP_MCP_AI_RabbitMQ_Client::MESSAGE_SCHEMA_VERSION, $message['schema_version'] );
		$this->assertSame( 'job_123', $message['job_id'] );
		$this->assertSame( 'ml_train', $message['tool_name'] );
		$this->assertSame( 'ml_train', $message['handler'] );
		$this->assertSame( $message['arguments'], $message['payload'] );
		$this->assertSame( 'high', $message['priority'] );
		$this->assertSame( 7, $message['user_id'] );
	}

	/**
	 * Test routing keys map each priority bucket.
	 */
	public function test_routing_key_for_priority() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$this->assertSame( 'execute.high', WP_MCP_AI_RabbitMQ_Client::routing_key_for_priority( 'high' ) );
		$this->assertSame( 'execute.async', WP_MCP_AI_RabbitMQ_Client::routing_key_for_priority( 'async' ) );
		$this->assertSame( 'execute.normal', WP_MCP_AI_RabbitMQ_Client::routing_key_for_priority( 'normal' ) );
		$this->assertSame( 'execute.normal', WP_MCP_AI_RabbitMQ_Client::routing_key_for_priority( 'unexpected' ) );
	}

	/**
	 * Test normalisation accepts the canonical tool shape.
	 */
	public function test_normalize_job_message_accepts_canonical_shape() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$normalized = WP_MCP_AI_RabbitMQ_Client::normalize_job_message(
			array(
				'job_id'    => 'job_1',
				'tool_name' => 'ml_evaluate',
				'arguments' => array( 'model_id' => 'churn' ),
				'context'   => array( 'user_id' => 3 ),
				'priority'  => 'high',
			)
		);

		$this->assertIsArray( $normalized );
		$this->assertSame( 'job_1', $normalized['job_id'] );
		$this->assertSame( 'ml_evaluate', $normalized['tool_name'] );
		$this->assertSame( array( 'model_id' => 'churn' ), $normalized['arguments'] );
		$this->assertSame( 3, $normalized['user_id'] );
		$this->assertSame( 'high', $normalized['priority'] );
	}

	/**
	 * Test normalisation accepts the legacy adapter shape.
	 */
	public function test_normalize_job_message_accepts_handler_payload_shape() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$normalized = WP_MCP_AI_RabbitMQ_Client::normalize_job_message(
			array(
				'job_id'  => 'job_2',
				'handler' => 'customer_segmentation_ml',
				'payload' => array( 'k' => 3 ),
				'user_id' => 11,
			)
		);

		$this->assertIsArray( $normalized );
		$this->assertSame( 'customer_segmentation_ml', $normalized['tool_name'] );
		$this->assertSame( array( 'k' => 3 ), $normalized['arguments'] );
		$this->assertSame( 11, $normalized['user_id'] );
		$this->assertSame( 'normal', $normalized['priority'] );
	}

	/**
	 * Test class-based handlers are not mistaken for tool slugs.
	 */
	public function test_normalize_job_message_rejects_class_handlers() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$namespaced = WP_MCP_AI_RabbitMQ_Client::normalize_job_message(
			array(
				'handler' => 'Nvoos\\Core\\Jobs\\DatabaseExportHandler',
				'payload' => array(),
			)
		);
		$bare_class = WP_MCP_AI_RabbitMQ_Client::normalize_job_message(
			array(
				'handler' => 'QueueTestHandler',
				'payload' => array(),
			)
		);

		$this->assertNull( $namespaced );
		$this->assertNull( $bare_class );
	}

	/**
	 * Test the ML exchange and queues are declared.
	 */
	public function test_ml_exchange_and_queues_are_declared() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$this->assertArrayHasKey( 'ml', WP_MCP_AI_RabbitMQ_Client::EXCHANGES );
		$this->assertSame( 'topic', WP_MCP_AI_RabbitMQ_Client::EXCHANGES['ml']['type'] );

		foreach ( array( 'ml.train', 'ml.evaluate', 'ml.predict', 'ml.retrain' ) as $queue ) {
			$this->assertArrayHasKey( $queue, WP_MCP_AI_RabbitMQ_Client::QUEUES );
			$this->assertSame( 'ml', WP_MCP_AI_RabbitMQ_Client::QUEUES[ $queue ]['exchange'] );
		}
	}

	/**
	 * Test the default consumer queue set covers every tool priority.
	 */
	public function test_default_consumer_queues_cover_every_priority() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		$this->assertSame(
			array( 'tool.execution', 'tool.execution.priority.high', 'tool.execution.async' ),
			WP_MCP_AI_RabbitMQ_Client::get_default_consumer_queues()
		);

		$consumable = WP_MCP_AI_RabbitMQ_Client::get_consumable_queue_keys();
		$this->assertContains( 'ml.train', $consumable );
		$this->assertNotContains( 'tool.results', $consumable );
		$this->assertNotContains( 'deadletter.queue', $consumable );
	}

	/**
	 * Test get_queue_stats returns unavailable when not connected.
	 */
	public function test_get_queue_stats_returns_unavailable_when_disabled() {
		if ( ! class_exists( 'WP_MCP_AI_RabbitMQ_Client' ) ) {
			$this->markTestSkipped( 'WP_MCP_AI_RabbitMQ_Client class not loaded.' );
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				get_option( 'wp_mcp_ai_settings', array() ),
				array( 'rabbitmq_enabled' => false )
			)
		);

		$client = WP_MCP_AI_RabbitMQ_Client::get_instance();
		$client->refresh_config();
		$stats  = $client->get_queue_stats();

		$this->assertIsArray( $stats );
		$this->assertFalse( $stats['available'] );
		$this->assertArrayHasKey( 'error', $stats );
	}
}
