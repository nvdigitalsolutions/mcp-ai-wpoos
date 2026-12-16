<?php
/**
 * FlowHub Order Ahead payload builder/validator tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';

/**
 * Payload tests.
 */
class Test_FlowHub_Order_Payload extends WP_UnitTestCase {

	/**
	 * Base valid pickup input.
	 *
	 * @return array
	 */
	protected function pickup_input() {
		return array(
			'external_ref'  => 'KP-261216-AB12',
			'order_type'    => 'pickup',
			'customer'      => array(
				'name'            => 'Jane Smith',
				'phone'           => '876-555-1234',
				'email'           => 'jane@example.com',
				'med_rec_or_both' => 'rec',
			),
			'items'         => array(
				array(
					'product_id' => '6f1c2d0e-0000-0000-0000-000000000001',
					'quantity'   => 1,
				),
				array(
					'product_id' => '6f1c2d0e-0000-0000-0000-000000000002',
					'quantity'   => 2,
				),
			),
			'customer_note' => 'Please call on arrival',
		);
	}

	/**
	 * Valid pickup input builds a canonical payload that validates.
	 */
	public function test_valid_pickup_payload() {
		$payload = WP_MCP_AI_FlowHub_Order_Payload::from_input( $this->pickup_input() );
		$this->assertIsArray( $payload );
		$this->assertSame( 'pickup', $payload['orderType'] );
		$this->assertSame( 'Jane', $payload['customer']['firstName'] );
		$this->assertSame( 'Smith', $payload['customer']['lastName'] );
		$this->assertSame( '+18765551234', $payload['customer']['phone'] );
		$this->assertSame( 'KP-261216-AB12', $payload['customer']['externalId'] );
		$this->assertSame( 1, $payload['orderItems'][0]['quantityPurchased'] );
		$this->assertSame( '6f1c2d0e-0000-0000-0000-000000000002', $payload['orderItems'][1]['productId'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Order_Payload::is_iso8601( $payload['externalCreatedAt'] ) );
		$this->assertStringContainsString( '+00:00', $payload['externalCreatedAt'] );

		// Deterministic top-level key order.
		$this->assertSame(
			array( 'externalCreatedAt', 'orderType', 'customer', 'orderItems', 'customerNote' ),
			array_keys( $payload )
		);
		$this->assertTrue( WP_MCP_AI_FlowHub_Order_Payload::validate( $payload ) );
	}

	/**
	 * Delivery requires a complete address.
	 */
	public function test_delivery_requires_address() {
		$input               = $this->pickup_input();
		$input['order_type'] = 'delivery';

		$missing = WP_MCP_AI_FlowHub_Order_Payload::from_input( $input );
		$this->assertWPError( $missing );
		$this->assertSame( 'wp_mcp_ai_flowhub_missing_address', $missing->get_error_code() );

		$input['address'] = array(
			'street1' => '1 Example Avenue',
			'city'    => 'Kingston',
			'state'   => 'JA',
			'zip'     => '00000',
		);
		$payload          = WP_MCP_AI_FlowHub_Order_Payload::from_input( $input );
		$this->assertIsArray( $payload );
		$this->assertSame( 'Kingston', $payload['address']['city'] );
	}

	/**
	 * Each required address field is enforced.
	 */
	public function test_address_field_matrix() {
		$base = array(
			'externalCreatedAt' => '2026-12-16T15:04:05+00:00',
			'orderType'         => 'delivery',
			'customer'          => array(
				'firstName' => 'Mark',
				'phone'     => '+18765559876',
			),
			'orderItems'        => array(
				array(
					'productId'         => 'abc',
					'quantityPurchased' => 1,
				),
			),
			'address'           => array(
				'street1' => '1 Example Avenue',
				'city'    => 'Kingston',
				'state'   => 'JA',
				'zip'     => '00000',
			),
		);
		foreach ( array( 'street1', 'city', 'state', 'zip' ) as $field ) {
			$payload = $base;
			unset( $payload['address'][ $field ] );
			$result = WP_MCP_AI_FlowHub_Order_Payload::validate( $payload );
			$this->assertWPError( $result, $field );
			$this->assertSame( 'wp_mcp_ai_flowhub_invalid_address', $result->get_error_code() );
		}
	}

	/**
	 * Fields forbidden until Phase 0 confirms units are rejected.
	 */
	public function test_fees_and_loyalty_are_rejected() {
		$payload = WP_MCP_AI_FlowHub_Order_Payload::from_input( $this->pickup_input() );
		foreach ( array( 'fees', 'loyaltyPointsInPennies' ) as $field ) {
			$bad           = $payload;
			$bad[ $field ] = array();
			$result        = WP_MCP_AI_FlowHub_Order_Payload::validate( $bad );
			$this->assertWPError( $result );
			$this->assertSame( 'wp_mcp_ai_flowhub_forbidden_field', $result->get_error_code() );
		}
	}

	/**
	 * Unknown keys fail closed.
	 */
	public function test_unknown_fields_rejected() {
		$payload        = WP_MCP_AI_FlowHub_Order_Payload::from_input( $this->pickup_input() );
		$payload['foo'] = 'bar';
		$result         = WP_MCP_AI_FlowHub_Order_Payload::validate( $payload );
		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_flowhub_unexpected_field', $result->get_error_code() );

		$input             = $this->pickup_input();
		$input['surprise'] = 1;
		$result            = WP_MCP_AI_FlowHub_Order_Payload::from_input( $input );
		$this->assertWPError( $result );
	}

	/**
	 * Phone normalisation matrix.
	 */
	public function test_normalize_phone_jm() {
		$this->assertSame( '+18765551234', WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( '876-555-1234' ) );
		$this->assertSame( '+18765551234', WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( '1 876 555 1234' ) );
		$this->assertSame( '+18765551234', WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( '+1 (876) 555-1234' ) );
		$this->assertSame( '+16585551234', WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( '658-555-1234' ) );
		$this->assertSame( '+18765551234', WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( '555-1234' ) );

		foreach ( array( '', '123', '204-555-1234', '876-55-1234-extra', 'abc-876-555-1234', '+44 20 7946 0958' ) as $bad ) {
			$this->assertWPError( WP_MCP_AI_FlowHub_Order_Payload::normalize_phone_jm( $bad ), $bad );
		}
	}

	/**
	 * Medical ID pairing rules.
	 */
	public function test_med_id_pairing() {
		$base = WP_MCP_AI_FlowHub_Order_Payload::from_input( $this->pickup_input() );

		$no_exp                             = $base;
		$no_exp['customer']['medRecOrBoth'] = 'med';
		$no_exp['customer']['medId']        = 'KAYA-REC-1';
		$this->assertWPError( WP_MCP_AI_FlowHub_Order_Payload::validate( $no_exp ) );

		$exp_only                       = $base;
		$exp_only['customer']['medExp'] = '2027-06-30';
		$this->assertWPError( WP_MCP_AI_FlowHub_Order_Payload::validate( $exp_only ) );

		$ok                             = $base;
		$ok['customer']['medRecOrBoth'] = 'both';
		$ok['customer']['medId']        = 'KAYA-REC-1';
		$ok['customer']['medExp']       = '2027-06-30';
		$this->assertTrue( WP_MCP_AI_FlowHub_Order_Payload::validate( $ok ) );

		// medId without medRecOrBoth=med still requires medExp.
		$pair_only                             = $base;
		$pair_only['customer']['medRecOrBoth'] = 'rec';
		$pair_only['customer']['medId']        = 'KAYA-REC-1';
		$pair_only['customer']['medExp']       = '2027-06-30';
		$this->assertTrue( WP_MCP_AI_FlowHub_Order_Payload::validate( $pair_only ) );
	}

	/**
	 * Product ID field selection.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_id_field_selection() {
		update_option(
			'wp_mcp_ai_flowhub_order_settings',
			array_merge( WP_MCP_AI_FlowHub_Order_Settings::defaults(), array( 'flowhub_product_id_field' => 'variant_id' ) )
		);
		$payload = WP_MCP_AI_FlowHub_Order_Payload::build(
			array(
				'external_created_at' => 1765897445,
				'order_type'          => 'pickup',
				'customer'            => array(
					'firstName' => 'Jane',
					'phone'     => '+18765551234',
				),
				'items'               => array(
					array(
						'product_id' => 'prod-uuid',
						'variant_id' => 'variant-uuid',
						'quantity'   => 1,
					),
				),
			),
			array( 'product_id_field' => 'variant_id' )
		);
		$this->assertSame( 'variant-uuid', $payload['orderItems'][0]['productId'] );
	}

	/**
	 * Quantity validation and item required keys.
	 */
	public function test_item_validation() {
		$base = WP_MCP_AI_FlowHub_Order_Payload::from_input( $this->pickup_input() );
		foreach ( array( 0, -1, '2' ) as $bad_qty ) {
			$p                                       = $base;
			$p['orderItems'][0]['quantityPurchased'] = $bad_qty;
			$this->assertWPError( WP_MCP_AI_FlowHub_Order_Payload::validate( $p ) );
		}
		$p                               = $base;
		$p['orderItems'][0]['productId'] = '';
		$this->assertWPError( WP_MCP_AI_FlowHub_Order_Payload::validate( $p ) );
	}

	/**
	 * Status map covers all ten Flowhub statuses plus unknown.
	 */
	public function test_status_map() {
		$map = array(
			'new'              => 'received',
			'started'          => 'verified',
			'ready'            => 'ready',
			'inQueue'          => 'dispatched',
			'inTransit'        => 'dispatched',
			'delivered'        => 'delivered',
			'sold'             => 'closed',
			'unableToVerify'   => 'unable_to_verify',
			'unableToComplete' => 'unable_to_complete',
			'deleted'          => 'cancelled',
		);
		foreach ( $map as $flowhub => $kaya ) {
			$this->assertSame( $kaya, WP_MCP_AI_FlowHub_Order_Payload::map_status( $flowhub ) );
		}
		$this->assertSame( 'unknown', WP_MCP_AI_FlowHub_Order_Payload::map_status( 'mystery' ) );
	}

	/**
	 * Timezone conversion across the UTC/JM boundary.
	 */
	public function test_requested_time_timezone_conversion() {
		$input                                = $this->pickup_input();
		$input['requested_fulfillment_start'] = '2026-12-16T23:30:00+00:00';
		$input['requested_fulfillment_end']   = '2026-12-17T01:30:00+00:00';
		$payload                              = WP_MCP_AI_FlowHub_Order_Payload::from_input( $input );
		$this->assertIsArray( $payload );
		$this->assertSame( '2026-12-16T23:30:00+00:00', $payload['requestedFulfillmentTimeStart'] );

		$ja = new DateTimeImmutable( $payload['requestedFulfillmentTimeStart'] );
		$this->assertSame( '2026-12-16 18:30', $ja->setTimezone( new DateTimeZone( 'America/Jamaica' ) )->format( 'Y-m-d H:i' ) );

		// Naive local time is interpreted in America/Jamaica.
		$payload2 = WP_MCP_AI_FlowHub_Order_Payload::build(
			array(
				'external_created_at'         => 1765897445,
				'order_type'                  => 'pickup',
				'customer'                    => array(
					'firstName' => 'Jane',
					'phone'     => '+18765551234',
				),
				'items'                       => array(
					array(
						'productId'         => 'p',
						'quantityPurchased' => 1,
					),
				),
				'requested_fulfillment_start' => '2026-12-16 18:30:00',
			)
		);
		$this->assertSame( '2026-12-16T18:30:00-05:00', $payload2['requestedFulfillmentTimeStart'] );
	}

	/**
	 * Canonical hash is stable regardless of key order.
	 */
	public function test_canonical_hash_is_order_independent() {
		$a = array(
			'b' => 1,
			'a' => array(
				'y' => 2,
				'x' => 3,
			),
		);
		$b = array(
			'a' => array(
				'x' => 3,
				'y' => 2,
			),
			'b' => 1,
		);
		$this->assertSame( WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $a ), WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $b ) );
		$this->assertSame( '{"a":{"x":3,"y":2},"b":1}', WP_MCP_AI_FlowHub_Order_Payload::canonical_json( $a ) );
		$this->assertSame( hash( 'sha256', '{"a":{"x":3,"y":2},"b":1}' ), WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $a ) );
	}

	/**
	 * Name splitting.
	 */
	public function test_split_name() {
		$this->assertSame(
			array(
				'first' => 'Jane',
				'last'  => 'Smith',
			),
			WP_MCP_AI_FlowHub_Order_Payload::split_name( 'Jane Smith' )
		);
		$this->assertSame(
			array(
				'first' => 'Madonna',
				'last'  => '',
			),
			WP_MCP_AI_FlowHub_Order_Payload::split_name( 'Madonna' )
		);
		$this->assertSame(
			array(
				'first' => 'Jane',
				'last'  => 'van der Berg',
			),
			WP_MCP_AI_FlowHub_Order_Payload::split_name( '  Jane   van der Berg ' )
		);
	}
}
