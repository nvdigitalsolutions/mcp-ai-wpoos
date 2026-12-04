<?php
/**
 * Printful webhook receiver tests.
 *
 * Pins the delivery contract: the URL secret is the only authentication,
 * deliveries are idempotent across Printful's retries, a shipment reaches the
 * WooCommerce order, and every event is forwarded on the public action.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Class WP_MCP_AI_Printful_Webhook_Tests
 */
class WP_MCP_AI_Printful_Webhook_Tests extends WP_UnitTestCase {

	/**
	 * Load the receiver.
	 */
	public function set_up() {
		parent::set_up();

		if ( ! class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-printful-webhook.php';
		}

		$_SERVER['REMOTE_ADDR'] = '127.0.0.1';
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
	 * Clear queued actions.
	 */
	public function tear_down() {
		remove_filter( 'rest_url', array( $this, 'force_https_rest_url' ) );

		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( WP_MCP_AI_Printful_Webhook::EVENT_HOOK );
		}
		wp_clear_scheduled_hook( WP_MCP_AI_Printful_Webhook::EVENT_HOOK );

		parent::tear_down();
	}

	/**
	 * Build a delivery request.
	 *
	 * @param array  $payload Event payload.
	 * @param string $token   Optional token override.
	 * @return WP_REST_Request
	 */
	private function request( $payload, $token = null ) {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/printful/webhook' );
		$request->set_query_params(
			array( 'token' => null === $token ? WP_MCP_AI_Printful_Webhook::get_secret() : $token )
		);
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( wp_json_encode( $payload ) );

		return $request;
	}

	/**
	 * Whether the event hook is queued, via Action Scheduler or WP-Cron.
	 *
	 * @return bool
	 */
	private function is_queued() {
		if ( function_exists( 'as_has_scheduled_action' ) ) {
			return as_has_scheduled_action( WP_MCP_AI_Printful_Webhook::EVENT_HOOK );
		}

		return false !== wp_next_scheduled( WP_MCP_AI_Printful_Webhook::EVENT_HOOK );
	}

	/**
	 * A delivery without the secret is rejected and not queued.
	 */
	public function test_rejects_a_wrong_token() {
		$result = WP_MCP_AI_Printful_Webhook::handle(
			$this->request(
				array(
					'type'    => 'package_shipped',
					'created' => 1700000001,
					'store'   => 1,
					'data'    => array(),
				),
				'not-the-secret'
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 403, $result->get_error_data()['status'] );
		$this->assertFalse( $this->is_queued() );
	}

	/**
	 * A malformed body is rejected.
	 */
	public function test_rejects_a_malformed_payload() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/printful/webhook' );
		$request->set_query_params( array( 'token' => WP_MCP_AI_Printful_Webhook::get_secret() ) );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( '{"not":"an event"}' );

		$result = WP_MCP_AI_Printful_Webhook::handle( $request );

		$this->assertWPError( $result );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * A valid delivery is acknowledged and queued once.
	 */
	public function test_accepts_and_queues_a_valid_delivery() {
		$result = WP_MCP_AI_Printful_Webhook::handle(
			$this->request(
				array(
					'type'    => 'package_shipped',
					'created' => 1700000010,
					'store'   => 12,
					'data'    => array(
						'order'    => array( 'id' => 55 ),
						'shipment' => array( 'id' => 9 ),
					),
				)
			)
		);

		$this->assertNotWPError( $result );
		$this->assertSame( 200, $result->get_status() );
		$this->assertTrue( $this->is_queued() );
	}

	/**
	 * Printful retries with an incrementing `retries` field; the retry must be
	 * acknowledged as a duplicate, not applied twice.
	 */
	public function test_duplicate_delivery_is_acknowledged_without_requeueing() {
		$payload = array(
			'type'    => 'order_failed',
			'created' => 1700000020,
			'store'   => 12,
			'data'    => array( 'order' => array( 'id' => 77 ) ),
		);

		$first = WP_MCP_AI_Printful_Webhook::handle( $this->request( $payload ) );
		$this->assertNotWPError( $first );

		$payload['retries'] = 3;
		$second             = WP_MCP_AI_Printful_Webhook::handle( $this->request( $payload ) );

		$this->assertNotWPError( $second );
		$this->assertTrue( $second->get_data()['duplicate'] );
	}

	/**
	 * A shipment event writes tracking to the order referenced by external_id.
	 */
	public function test_shipment_event_writes_tracking_to_the_order() {
		$order = wc_create_order();
		$this->assertInstanceOf( WC_Order::class, $order );

		WP_MCP_AI_Printful_Webhook::dispatch_event(
			'package_shipped',
			array(
				'order'    => array(
					'id'          => 9001,
					'external_id' => (string) $order->get_id(),
				),
				'shipment' => array(
					'id'              => 31,
					'carrier'         => 'FEDEX',
					'service'         => 'FedEx SmartPost',
					'tracking_number' => '1234567890',
					'tracking_url'    => 'https://www.fedex.com/fedextrack/?tracknumbers=1234567890',
					'shipped_at'      => 1700000030,
				),
			)
		);

		$fresh = wc_get_order( $order->get_id() );

		$this->assertSame( '1234567890', $fresh->get_meta( '_printful_tracking_number' ) );
		$this->assertSame( 'FEDEX', $fresh->get_meta( '_printful_carrier' ) );
		$this->assertArrayHasKey( 31, $fresh->get_meta( '_printful_shipments' ) );

		$notes = wc_get_order_notes( array( 'order_id' => $fresh->get_id() ) );
		$this->assertStringContainsString( 'Printful shipment', $notes[0]->content );
	}

	/**
	 * An event without a resolvable order is a no-op, not a fatal.
	 */
	public function test_shipment_event_without_an_order_is_a_no_op() {
		WP_MCP_AI_Printful_Webhook::dispatch_event(
			'package_shipped',
			array(
				'order'    => array(
					'id'          => 123456,
					'external_id' => 'not-numeric',
				),
				'shipment' => array( 'id' => 1 ),
			)
		);

		$this->assertTrue( true );
	}

	/**
	 * Every verified event is forwarded on the public action.
	 */
	public function test_every_event_is_forwarded() {
		$seen      = array();
		$seen_data = array();
		$hook      = static function ( $type, $data ) use ( &$seen, &$seen_data ) {
			$seen[]      = $type;
			$seen_data[] = is_array( $data );
		};
		add_action( 'wp_mcp_ai_printful_webhook', $hook, 10, 2 );

		WP_MCP_AI_Printful_Webhook::dispatch_event( 'stock_updated', array( 'product_id' => 9001 ) );
		WP_MCP_AI_Printful_Webhook::dispatch_event( 'product_updated', array( 'sync_product' => array( 'id' => 5 ) ) );

		remove_action( 'wp_mcp_ai_printful_webhook', $hook, 10 );

		$this->assertSame( array( 'stock_updated', 'product_updated' ), $seen );
		$this->assertSame( array( true, true ), $seen_data );
	}

	/**
	 * The endpoint URL carries the secret.
	 */
	public function test_endpoint_url_carries_the_secret() {
		$url = WP_MCP_AI_Printful_Webhook::get_endpoint_url();

		$this->assertStringStartsWith( 'https://', $url );
		$this->assertMatchesRegularExpression( '#printful(?:/|%2F)webhook#', $url );
		$this->assertStringContainsString( 'token=' . WP_MCP_AI_Printful_Webhook::get_secret(), $url );
	}
}
