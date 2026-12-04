<?php
/**
 * Printful Pro tool helper tests.
 *
 * Covers the pieces the AI-facing actions rely on and that no live API call can
 * prove: the mockup host allowlist, webhook payload construction, and the
 * preconditions that must fail before any network request.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Class WP_MCP_AI_Printful_Tool_Helpers_Tests
 */
class WP_MCP_AI_Printful_Tool_Helpers_Tests extends WP_UnitTestCase {

	/**
	 * Tool under test.
	 *
	 * @var WP_MCP_AI_Pro_Tool_Printful
	 */
	private $tool;

	/**
	 * Stub that records the webhook payload instead of calling Printful.
	 *
	 * @return object
	 */
	private function webhook_stub() {
		return new class() {
			/**
			 * Last payload passed to set_webhooks.
			 *
			 * @var array|null
			 */
			public $payload = null;

			/**
			 * Record the payload.
			 *
			 * @param array $payload Webhook configuration.
			 * @return array
			 */
			public function set_webhooks( $payload ) {
				$this->payload = $payload;

				return array( 'url' => $payload['url'] );
			}
		};
	}

	/**
	 * Stub returning a canned mockup task result.
	 *
	 * @return object
	 */
	private function mockup_stub() {
		return new class() {
			/**
			 * Task status to return.
			 *
			 * @var string
			 */
			public $status = 'pending';

			/**
			 * Mockups to return.
			 *
			 * @var array
			 */
			public $mockups = array();

			/**
			 * Return a canned task result.
			 *
			 * @param string $task_key Task key.
			 * @return array
			 */
			public function get_mockup_task( $task_key ) {
				return array(
					'task_key' => $task_key,
					'status'   => $this->status,
					'mockups'  => $this->mockups,
				);
			}
		};
	}

	/**
	 * Load the tool and the receiver class.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-printful-webhook.php';
		}

		if ( ! class_exists( 'WP_MCP_AI_Pro_Tool_Printful' ) ) {
			$tool_file = defined( 'WP_MCP_AI_PRO_PATH' )
				? WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-printful.php'
				: WP_MCP_AI_PATH . 'addons/pro/includes/tools/ecommerce/class-wp-mcp-ai-pro-tool-printful.php';

			require_once $tool_file;
		}

		$this->tool = new WP_MCP_AI_Pro_Tool_Printful();

		add_filter( 'rest_url', array( $this, 'force_https_rest_url' ) );
	}

	/**
	 * The test install reports an http home URL; production must be https.
	 *
	 * @param string $url REST URL.
	 * @return string
	 */
	public function force_https_rest_url( $url ) {
		return str_replace( 'http://example.org', 'https://shop.example.com', $url );
	}

	/**
	 * Remove the URL filter.
	 */
	public function tear_down() {
		remove_filter( 'rest_url', array( $this, 'force_https_rest_url' ) );

		parent::tear_down();
	}

	/**
	 * Invoke a protected method.
	 *
	 * @param string $method Method name.
	 * @param array  $args   Arguments.
	 * @return mixed
	 */
	private function invoke( $method, $args ) {
		$reflection = new ReflectionMethod( WP_MCP_AI_Pro_Tool_Printful::class, $method );
		$reflection->setAccessible( true );

		return $reflection->invokeArgs( $this->tool, $args );
	}

	/**
	 * Known Printful hosts are accepted.
	 */
	public function test_mockup_url_allowlist_accepts_printful_hosts() {
		$allowed = array(
			'https://files.cdn.printful.com/files/ab/abc_preview.png',
			'https://printful-upload.s3-accelerate.amazonaws.com/tmp/x/unisex-tee.png',
			'https://printful-mockups-dev.s3.amazonaws.com/56-bc3413/front.png',
			'https://s3.staging.printful.com/products/71/4011_1752236284.jpg',
			'https://www.printful.com/dashboard/order.png',
		);

		foreach ( $allowed as $url ) {
			$this->assertTrue( $this->invoke( 'is_printful_asset_url', array( $url ) ), $url );
		}
	}

	/**
	 * Everything else is refused, including lookalikes and plain http.
	 */
	public function test_mockup_url_allowlist_rejects_other_hosts() {
		$rejected = array(
			'http://files.cdn.printful.com/x.png',
			'https://printful.com.evil.example/x.png',
			'https://evil-printful.com/x.png',
			'https://s3-accelerate.amazonaws.com/attacker-bucket/x.png',
			'https://127.0.0.1/x.png',
			'javascript:alert(1)',
			'',
		);

		foreach ( $rejected as $url ) {
			$this->assertFalse( $this->invoke( 'is_printful_asset_url', array( $url ) ), $url );
		}
	}

	/**
	 * The default webhook registration targets this site's receiver.
	 */
	public function test_register_webhook_defaults_to_the_built_in_receiver() {
		$client  = $this->webhook_stub();
		$payload = $this->invoke( 'register_webhook', array( $client, array() ) );

		$this->assertIsArray( $payload );
		$this->assertSame( WP_MCP_AI_Printful_Webhook::get_endpoint_url(), $client->payload['url'] );
		$this->assertContains( 'package_shipped', $client->payload['types'] );
		$this->assertContains( 'order_failed', $client->payload['types'] );
		$this->assertNotContains( 'stock_updated', $client->payload['types'] );
	}

	/**
	 * Unknown event types are filtered, not forwarded blindly.
	 */
	public function test_register_webhook_filters_unknown_event_types() {
		$client = $this->webhook_stub();

		$this->invoke(
			'register_webhook',
			array(
				$client,
				array(
					'webhook_url'   => 'https://shop.example.com/printful',
					'webhook_types' => array( 'package_shipped', 'drop_tables', '' ),
				),
			)
		);

		$this->assertSame( array( 'package_shipped' ), $client->payload['types'] );
	}

	/**
	 * A stock_updated subscription carries the required product ids.
	 */
	public function test_register_webhook_passes_stock_product_ids() {
		$client = $this->webhook_stub();

		$this->invoke(
			'register_webhook',
			array(
				$client,
				array(
					'webhook_url'    => 'https://shop.example.com/printful',
					'webhook_types'  => array( 'stock_updated' ),
					'webhook_params' => array(
						'stock_updated' => array( 'product_ids' => array( 9001, '9002', 0 ) ),
					),
				),
			)
		);

		$this->assertSame( array( 9001, 9002 ), $client->payload['params']['stock_updated']['product_ids'] );
	}

	/**
	 * A non-https receiver is refused before any API call.
	 */
	public function test_register_webhook_rejects_a_non_https_url() {
		$client = $this->webhook_stub();
		$result = $this->invoke(
			'register_webhook',
			array(
				$client,
				array( 'webhook_url' => 'http://shop.example.com/printful' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertNull( $client->payload );
	}

	/**
	 * A missing task key fails before any API call.
	 */
	public function test_download_mockups_requires_a_task_key() {
		$result = $this->invoke( 'download_mockups', array( $this->mockup_stub(), array() ) );

		$this->assertWPError( $result );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * An unfinished task is reported as a retryable conflict.
	 */
	public function test_download_mockups_rejects_an_unfinished_task() {
		$client = $this->mockup_stub();

		$result = $this->invoke( 'download_mockups', array( $client, array( 'task_key' => 'task-1' ) ) );

		$this->assertWPError( $result );
		$this->assertSame( 409, $result->get_error_data()['status'] );
	}

	/**
	 * A completed task with only foreign hosts downloads nothing.
	 */
	public function test_download_mockups_skips_non_printful_urls() {
		$client          = $this->mockup_stub();
		$client->status  = 'completed';
		$client->mockups = array(
			array(
				'placement'  => 'front',
				'mockup_url' => 'https://evil.example.com/mockup.png',
			),
		);

		$result = $this->invoke( 'download_mockups', array( $client, array( 'task_key' => 'task-2' ) ) );

		$this->assertIsArray( $result );
		$this->assertSame( 0, $result['downloaded'] );
		$this->assertSame( 1, $result['skipped'] );
		$this->assertSame( 'https://evil.example.com/mockup.png', $result['skipped_urls'][0] );
	}
}
