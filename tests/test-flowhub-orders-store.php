<?php
/**
 * Flowhub orders store + event ledger tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-settings.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-order-payload.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-flowhub-orders-store.php';

/**
 * Store tests.
 */
class Test_FlowHub_Orders_Store extends WP_UnitTestCase {

	/**
	 * Set up schema.
	 */
	public function setUp(): void {
		parent::setUp();
		WP_MCP_AI_FlowHub_Orders_Store::install();
		$prefix = $GLOBALS['wpdb']->prefix;
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_order_events" );
		$GLOBALS['wpdb']->query( "DELETE FROM {$prefix}mcp_ai_flowhub_orders" );
	}

	/**
	 * Build a minimal payload.
	 *
	 * @param string $ref External ref marker.
	 * @return array
	 */
	protected function payload( $ref = 'KP-TEST-1' ) {
		return array(
			'externalCreatedAt' => '2026-12-16T15:04:05+00:00',
			'orderType'         => 'pickup',
			'customer'          => array(
				'externalId' => $ref,
				'firstName'  => 'Test',
				'phone'      => '+18765550100',
			),
			'orderItems'        => array(
				array(
					'productId'         => 'prod-1',
					'quantityPurchased' => 1,
				),
			),
		);
	}

	/**
	 * Install is idempotent and sets the schema version.
	 */
	public function test_schema_install_idempotent() {
		$this->assertSame( WP_MCP_AI_FlowHub_Orders_Store::DB_VERSION, get_option( WP_MCP_AI_FlowHub_Orders_Store::DB_VERSION_OPTION ) );
		WP_MCP_AI_FlowHub_Orders_Store::install();
		$table   = WP_MCP_AI_FlowHub_Orders_Store::orders_table();
		$columns = $GLOBALS['wpdb']->get_results( 'DESCRIBE ' . $table, ARRAY_A );
		$this->assertNotEmpty( $columns );
	}

	/**
	 * Create_or_get deduplicates by connection + external_ref and detects payload conflicts.
	 */
	public function test_create_or_get_dedupe_and_conflict() {
		$payload = $this->payload();
		$first   = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-TEST-1',
			array(
				'payload'      => $payload,
				'payload_hash' => WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload ),
				'order_type'   => 'pickup',
			),
			''
		);
		$this->assertIsArray( $first );
		$this->assertTrue( $first['created'] );

		$second = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-TEST-1',
			array(
				'payload'      => $payload,
				'payload_hash' => WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload ),
			),
			''
		);
		$this->assertFalse( $second['created'] );
		$this->assertSame( $first['id'], $second['id'] );

		$different                                       = $payload;
		$different['orderItems'][0]['quantityPurchased'] = 2;
		$conflict                                        = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-TEST-1',
			array(
				'payload'      => $different,
				'payload_hash' => WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $different ),
			),
			''
		);
		$this->assertWPError( $conflict );
		$this->assertSame( 'wp_mcp_ai_flowhub_ref_conflict', $conflict->get_error_code() );

		// Same ref on a different connection is allowed.
		$other = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-TEST-1',
			array(
				'payload'      => $payload,
				'payload_hash' => WP_MCP_AI_FlowHub_Order_Payload::canonical_hash( $payload ),
			),
			'conn_other'
		);
		$this->assertTrue( $other['created'] );
		$this->assertNotSame( $first['id'], $other['id'] );
	}

	/**
	 * Claim is exclusive, release frees it, stale leases can be reclaimed.
	 */
	public function test_claim_exclusivity_and_stale_reclaim() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get( 'KP-CLAIM', array( 'payload' => $this->payload( 'KP-CLAIM' ) ) );
		$id      = (int) $created['id'];

		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $id, '11111111-1111-1111-1111-111111111111' ) );
		$this->assertFalse( WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $id, '22222222-2222-2222-2222-222222222222' ) );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'submitting', $row['sync_status'] );
		$this->assertSame( 1, $row['attempts'] );

		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::release_claim( $id, '11111111-1111-1111-1111-111111111111' ) );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $id, '22222222-2222-2222-2222-222222222222' ) );

		// Make the lease stale.
		$GLOBALS['wpdb']->update(
			WP_MCP_AI_FlowHub_Orders_Store::orders_table(),
			array( 'locked_until' => gmdate( 'Y-m-d H:i:s', time() - 600 ) ),
			array( 'id' => $id )
		);
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $id, '33333333-3333-3333-3333-333333333333' ) );
	}

	/**
	 * Event hash chain matches the known vector and verification detects tampering.
	 */
	public function test_event_chain_vector_and_tamper_detection() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get( 'KP-CHAIN', array( 'payload' => $this->payload( 'KP-CHAIN' ) ) );
		$id      = (int) $created['id'];

		$first = WP_MCP_AI_FlowHub_Orders_Store::append_event(
			$id,
			'queued',
			array(
				'status' => 'queued',
				'source' => 'api',
				'data'   => array(
					'payload_hash' => 'abc123',
					'order_type'   => 'pickup',
				),
			)
		);
		$this->assertIsArray( $first );

		$canonical = WP_MCP_AI_FlowHub_Order_Payload::canonical_json(
			array(
				'payload_hash' => 'abc123',
				'order_type'   => 'pickup',
			)
		);
		$this->assertSame( $canonical, $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( 'SELECT data FROM ' . WP_MCP_AI_FlowHub_Orders_Store::events_table() . ' WHERE id = %d', $first['id'] ) ) );
		$expected_data_hash = hash( 'sha256', $canonical );
		$this->assertSame( $expected_data_hash, $first['data_hash'] );
		$this->assertSame(
			WP_MCP_AI_FlowHub_Orders_Store::event_hash( '', $first['occurred_at'], 'queued', 'queued', $expected_data_hash ),
			$first['hash']
		);

		$second = WP_MCP_AI_FlowHub_Orders_Store::append_event(
			$id,
			'created',
			array(
				'status' => 'new',
				'source' => 'worker',
				'data'   => array( 'order_id' => 'fh-1' ),
			)
		);
		$this->assertSame( $first['hash'], $second['prev_hash'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );

		// Tamper with the first event's data.
		$GLOBALS['wpdb']->update(
			WP_MCP_AI_FlowHub_Orders_Store::events_table(),
			array( 'data' => '{"tampered":true}' ),
			array( 'id' => $first['id'] )
		);
		$verify = WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id );
		$this->assertWPError( $verify );
		$this->assertSame( 'wp_mcp_ai_flowhub_chain_invalid', $verify->get_error_code() );
	}

	/**
	 * Status updates never regress terminal statuses.
	 */
	public function test_status_update_non_regression() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
			'KP-STATUS',
			array(
				'payload'          => $this->payload( 'KP-STATUS' ),
				'status'           => 'new',
				'flowhub_order_id' => 'fh-status-1',
				'sync_status'      => 'created',
			)
		);
		$id      = (int) $created['id'];

		$to_ready = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( $id, 'ready', 'poll' );
		$this->assertTrue( $to_ready['changed'] );
		$this->assertSame( 'ready', $to_ready['new'] );

		$same = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( $id, 'ready', 'poll' );
		$this->assertFalse( $same['changed'] );

		$sold = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( $id, 'sold', 'poll' );
		$this->assertTrue( $sold['changed'] );

		$regress = WP_MCP_AI_FlowHub_Orders_Store::update_status_from_flowhub( $id, 'new', 'poll' );
		$this->assertFalse( $regress['changed'] );
		$this->assertTrue( ! empty( $regress['terminal'] ) );
		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'sold', $row['status'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );
	}

	/**
	 * Record_attempt_result updates the row and appends an event atomically.
	 */
	public function test_record_attempt_result() {
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get( 'KP-RESULT', array( 'payload' => $this->payload( 'KP-RESULT' ) ) );
		$id      = (int) $created['id'];
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::claim_for_submission( $id, 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa' ) );

		$result = WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result(
			$id,
			array(
				'sync_status'      => 'created',
				'status'           => 'new',
				'flowhub_order_id' => 'fh-result-1',
				'last_error'       => null,
				'synced_at'        => WP_MCP_AI_FlowHub_Orders_Store::now(),
				'event_name'       => 'created',
				'event_status'     => 'new',
				'event_data'       => array(
					'order_id' => 'fh-result-1',
					'attempt'  => 1,
				),
				'source'           => 'worker',
			)
		);
		$this->assertIsArray( $result );

		$row = WP_MCP_AI_FlowHub_Orders_Store::get( $id );
		$this->assertSame( 'created', $row['sync_status'] );
		$this->assertSame( 'new', $row['status'] );
		$this->assertSame( 'fh-result-1', $row['flowhub_order_id'] );
		$this->assertNull( $row['lock_token'] );
		$this->assertNull( $row['locked_until'] );
		$this->assertNotEmpty( $row['synced_at'] );

		$events = WP_MCP_AI_FlowHub_Orders_Store::get_events( $id );
		$this->assertCount( 1, $events );
		$this->assertSame( 'created', $events[0]['event_name'] );
		$this->assertTrue( WP_MCP_AI_FlowHub_Orders_Store::verify_chain( $id ) );

		$invalid = WP_MCP_AI_FlowHub_Orders_Store::record_attempt_result( $id, array( 'sync_status' => 'bogus' ) );
		$this->assertWPError( $invalid );
	}

	/**
	 * List filters, pagination and summary counts.
	 */
	public function test_list_and_summary_counts() {
		for ( $i = 1; $i <= 3; $i++ ) {
			WP_MCP_AI_FlowHub_Orders_Store::create_or_get(
				'KP-LIST-' . $i,
				array(
					'payload'      => $this->payload( 'KP-LIST-' . $i ),
					'order_type'   => 'pickup',
					'location_ref' => 1 === $i ? 'loc-a' : 'loc-b',
				)
			);
		}
		$created = WP_MCP_AI_FlowHub_Orders_Store::create_or_get( 'KP-LIST-4', array( 'payload' => $this->payload( 'KP-LIST-4' ) ) );
		WP_MCP_AI_FlowHub_Orders_Store::update_row(
			(int) $created['id'],
			array(
				'sync_status'     => 'needs_review',
				'reconcile_state' => 'pending',
			)
		);

		$all = WP_MCP_AI_FlowHub_Orders_Store::list_rows( array() );
		$this->assertCount( 4, $all );

		$page = WP_MCP_AI_FlowHub_Orders_Store::list_rows(
			array(
				'limit'  => 2,
				'offset' => 0,
			)
		);
		$this->assertCount( 2, $page );

		$location = WP_MCP_AI_FlowHub_Orders_Store::list_rows( array( 'location_ref' => 'loc-a' ) );
		$this->assertCount( 1, $location );

		$needs = WP_MCP_AI_FlowHub_Orders_Store::list_rows( array( 'sync_status' => 'needs_review' ) );
		$this->assertCount( 1, $needs );

		$summary = WP_MCP_AI_FlowHub_Orders_Store::summary_counts();
		$this->assertSame( 4, $summary['total'] );
		$this->assertSame( 3, $summary['by_sync']['queued'] );
		$this->assertSame( 1, $summary['needs_review'] );
	}
}
