<?php
/**
 * Tests for the Proposal 177 audit chain (A4-3 / A4-4).
 *
 * Pins the properties the pilot's evidence depends on: a contiguous chain per
 * tenant, a tamper that breaks verification at the modified entry, an export
 * that verifies and a signature that catches a manifest edit, retention that
 * archives without deleting, a bounded local ring, and a dead-letter queue that
 * retries.
 *
 * @package WP_MCP_AI
 */

use Nvoos\Core\Domain\Service\Audit\AuditChainService;

/**
 * Class Test_WP_MCP_AI_Audit_Chain.
 */
class Test_WP_MCP_AI_Audit_Chain extends WP_UnitTestCase {

	/**
	 * Per-test tenant id, so committed rows from a DDL test never interfere.
	 *
	 * @var string
	 */
	private $tenant = '';

	/**
	 * Whether the harness query rewrite is suspended.
	 *
	 * @var bool
	 */
	private $rewrite_suspended = false;

	/**
	 * Install the schema and choose a fresh tenant.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->tenant = 'test-' . strtolower( wp_generate_password( 8, false, false ) );

		$this->suspend_query_rewrite();
		WP_MCP_AI_Audit_Chain_Schema::install();
		$this->resume_query_rewrite();

		delete_option( 'wp_mcp_ai_database_audit' );
		delete_option( WP_MCP_AI_Audit_External_Writer::OPTION_DEAD_LETTER );
		delete_option( WP_MCP_AI_Audit_External_Writer::OPTION_LAST_SHIPPED );
		delete_option( WP_MCP_AI_Audit_Retention::OPTION_COMPLIANCE_YEARS );
		delete_option( WP_MCP_AI_Audit_Retention::OPTION_OPERATIONAL_DAYS );
	}

	/**
	 * Restore the harness rewrite.
	 */
	public function tearDown(): void {
		$this->resume_query_rewrite();

		parent::tearDown();
	}

	/**
	 * Suspend the wp-phpunit CREATE/DROP rewrite (dbDelta cannot parse the
	 * rewritten statement).
	 */
	private function suspend_query_rewrite() {
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$this->rewrite_suspended = true;
	}

	/**
	 * Restore the wp-phpunit rewrite.
	 */
	private function resume_query_rewrite() {
		if ( ! $this->rewrite_suspended ) {
			return;
		}

		add_filter( 'query', array( $this, '_create_temporary_tables' ) );
		add_filter( 'query', array( $this, '_drop_temporary_tables' ) );

		$this->rewrite_suspended = false;
	}

	/**
	 * Build a minimal valid envelope.
	 *
	 * @param array<string, mixed> $overrides Overrides.
	 * @return array<string, mixed>
	 */
	private function envelope( array $overrides = array() ) {
		return array_merge(
			array(
				'schema'              => 'nvoos.audit.v1',
				'hmac_schema_version' => 1,
				'event_id'            => wp_generate_uuid4(),
				'occurred_at'         => gmdate( 'Y-m-d\TH:i:s\Z' ),
				'tenant_id'           => $this->tenant,
				'actor'               => array(
					'type' => 'user',
					'id'   => '7',
				),
				'resource'            => array(
					'type' => 'route',
					'id'   => '/mcp-ai/v1/chat',
				),
				'action'              => 'execute',
				'decision'            => 'allow',
				'reason'              => 'test',
				'risk'                => 'low',
				'trace_id'            => 'trace-' . wp_generate_uuid4(),
				'policy'              => array(
					'decision_id'    => 'dec-1',
					'policy_version' => 1,
					'rule_id'        => 'allow-all',
				),
				'payload_hash'        => 'sha256:' . str_repeat( 'a', 64 ),
				'category'            => 'operational',
			),
			$overrides
		);
	}

	/**
	 * The schema table exists and the version is recorded.
	 */
	public function test_schema_installs() {
		$this->assertTrue( WP_MCP_AI_Audit_Chain_Schema::tables_exist() );
		$this->assertSame(
			WP_MCP_AI_Audit_Chain_Schema::SCHEMA_VERSION,
			(int) get_option( WP_MCP_AI_Audit_Chain_Schema::SCHEMA_OPTION )
		);
	}

	/**
	 * Sequence and previous-hash linkage are assigned by the service.
	 */
	public function test_chain_links_events() {
		$store   = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$service = new AuditChainService( $store );
		$secret  = WP_MCP_AI_Audit_Recorder::secret();

		$first  = $service->record( $this->envelope(), $secret );
		$second = $service->record( $this->envelope(), $secret );

		$this->assertSame( 1, $first['sequence'] );
		$this->assertNull( $first['prev_hash'] );
		$this->assertSame( 2, $second['sequence'] );
		$this->assertSame( $first['entry_hash'], $second['prev_hash'] );

		$tail = $store->tail( 10 );
		$this->assertCount( 2, $tail );
		$this->assertSame( 1, $tail[0]['sequence'] );
		$this->assertSame( 2, $tail[1]['sequence'] );
	}

	/**
	 * One store cannot append another tenant's event.
	 */
	public function test_store_refuses_a_foreign_tenant() {
		$store = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );

		$this->expectException( InvalidArgumentException::class );
		$store->append(
			array(
				'tenant_id'  => 'other-tenant',
				'sequence'   => 1,
				'event_id'   => 'evt-1',
				'entry_hash' => 'hmac-sha256:' . str_repeat( 'a', 64 ),
			)
		);
	}

	/**
	 * Tenants keep independent chains.
	 */
	public function test_chains_are_per_tenant() {
		$secret = WP_MCP_AI_Audit_Recorder::secret();

		$a = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$b = new WP_MCP_AI_Audit_Chain_Store( $this->tenant . '-b' );

		( new AuditChainService( $a ) )->record( $this->envelope(), $secret );
		( new AuditChainService( $b ) )->record( $this->envelope( array( 'tenant_id' => $this->tenant . '-b' ) ), $secret );

		$this->assertSame( 1, $a->count() );
		$this->assertSame( 1, $b->count() );
		$this->assertSame( 1, $a->tail( 10 )[0]['sequence'] );
		$this->assertSame( 1, $b->tail( 10 )[0]['sequence'] );
	}

	/**
	 * Tampering with a stored envelope breaks verification at that sequence.
	 */
	public function test_tamper_breaks_verification_at_the_modified_index() {
		global $wpdb;

		$store   = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$service = new AuditChainService( $store );
		$secret  = WP_MCP_AI_Audit_Recorder::secret();

		$events = array();

		for ( $i = 1; $i <= 5; $i++ ) {
			$events[] = $service->record( $this->envelope(), $secret );
		}

		$table              = WP_MCP_AI_Audit_Chain_Schema::table();
		$target             = $events[2];
		$tampered           = $target;
		$tampered['reason'] = 'edited after the fact';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct query on a custom plugin table in a test.
		$wpdb->update(
			$table,
			array( 'event_json' => wp_json_encode( $tampered ) ),
			array( 'event_id' => (string) $target['event_id'] )
		);

		$result = $service->verify( $secret );

		$this->assertFalse( $result->valid );
		// phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- matches the lib/core AuditVerificationResult contract.
		$this->assertSame( 3, $result->firstInvalidSequence );
		$this->assertStringContainsString( 'Entry hash', (string) $result->reason );
	}

	/**
	 * The gate seam records a canonical envelope.
	 */
	public function test_policy_decision_seam_records_an_event() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_header( 'X-Trace-Id', 'trace-seam-1' );

		$event = array(
			'effect'         => 'deny',
			'rule_id'        => 'deny-guests',
			'reason'         => 'Guests may not write.',
			'decision_id'    => 'dec-9',
			'policy_version' => 3,
			'profile'        => 'pilot',
			'resource_type'  => 'route',
			'resource_id'    => '/mcp-ai/v1/chat',
			'action'         => 'POST',
			'tenant_id'      => $this->tenant,
		);

		do_action( 'wp_mcp_ai_policy_decision', $event, $request );

		$store  = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$stored = $store->tail( 1 );

		$this->assertCount( 1, $stored );
		$this->assertSame( 'deny', $stored[0]['decision'] );
		$this->assertSame( $this->tenant, $stored[0]['tenant_id'] );
		$this->assertSame( 'trace-seam-1', $stored[0]['trace_id'] );
		$this->assertSame( 'compliance', $stored[0]['category'] );
		$this->assertSame( 'nvoos.audit.v1', $stored[0]['schema'] );
	}

	/**
	 * A W3C traceparent is stored as its 32-hex trace id, not as the whole header.
	 *
	 * The composite string cannot be joined to an OTel trace, so storing it would
	 * make the audit row uncorrelatable with the span the caller logged.
	 */
	public function test_a_traceparent_becomes_the_otel_trace_id() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_header( 'traceparent', '00-4bf92f3577b34da6a3ce929d0e0e4736-00f067aa0ba902b7-01' );

		do_action( 'wp_mcp_ai_policy_decision', $this->decision_event(), $request );

		$stored = ( new WP_MCP_AI_Audit_Chain_Store( $this->tenant ) )->tail( 1 );

		$this->assertSame( '4bf92f3577b34da6a3ce929d0e0e4736', $stored[0]['trace_id'] );
	}

	/**
	 * A malformed traceparent must not shadow a usable X-Trace-Id.
	 */
	public function test_a_malformed_traceparent_falls_back_to_x_trace_id() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_header( 'traceparent', '00-not-hex-00f067aa0ba902b7-01' );
		$request->set_header( 'X-Trace-Id', 'trace-fallback-1' );

		do_action( 'wp_mcp_ai_policy_decision', $this->decision_event(), $request );

		$stored = ( new WP_MCP_AI_Audit_Chain_Store( $this->tenant ) )->tail( 1 );

		$this->assertSame( 'trace-fallback-1', $stored[0]['trace_id'] );
	}

	/**
	 * An all-zero trace id is forbidden by the specification, so it is treated
	 * as malformed rather than recorded.
	 */
	public function test_an_all_zero_traceparent_is_ignored() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_header( 'traceparent', '00-00000000000000000000000000000000-00f067aa0ba902b7-01' );
		$request->set_header( 'X-Trace-Id', 'trace-zero-1' );

		do_action( 'wp_mcp_ai_policy_decision', $this->decision_event(), $request );

		$stored = ( new WP_MCP_AI_Audit_Chain_Store( $this->tenant ) )->tail( 1 );

		$this->assertSame( 'trace-zero-1', $stored[0]['trace_id'] );
	}

	/**
	 * The event shape the policy-decision seam records.
	 *
	 * @return array
	 */
	private function decision_event() {
		return array(
			'effect'         => 'deny',
			'rule_id'        => 'deny-guests',
			'reason'         => 'Guests may not write.',
			'decision_id'    => 'dec-trace',
			'policy_version' => 3,
			'profile'        => 'pilot',
			'resource_type'  => 'route',
			'resource_id'    => '/mcp-ai/v1/chat',
			'action'         => 'POST',
			'tenant_id'      => $this->tenant,
		);
	}

	/**
	 * The export writes four files plus a guard and verifies.
	 */
	public function test_export_writes_a_verifiable_bundle() {
		$store   = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$service = new AuditChainService( $store );
		$secret  = WP_MCP_AI_Audit_Recorder::secret();

		$service->record( $this->envelope(), $secret );
		$service->record( $this->envelope(), $secret );

		$directory = trailingslashit( wp_upload_dir()['basedir'] ) . 'audit-test-' . wp_generate_password( 8, false, false );

		$result = WP_MCP_AI_Audit_Export::export( $this->tenant, $directory );

		$this->assertIsArray( $result );
		$this->assertSame( 2, $result['event_count'] );

		foreach ( array( 'events.jsonl', 'MANIFEST.json', 'chain_proof.json', 'SIGNATURE', 'index.php' ) as $file ) {
			$this->assertFileExists( trailingslashit( $directory ) . $file );
		}

		$verified = WP_MCP_AI_Audit_Export::verify( $directory, $this->tenant );
		$this->assertTrue( $verified->valid );

		$this->remove_directory( $directory );
	}

	/**
	 * An edited manifest fails the signature check.
	 */
	public function test_export_signature_catches_a_manifest_edit() {
		$store   = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$service = new AuditChainService( $store );
		$secret  = WP_MCP_AI_Audit_Recorder::secret();

		$service->record( $this->envelope(), $secret );

		$directory = trailingslashit( wp_upload_dir()['basedir'] ) . 'audit-test-' . wp_generate_password( 8, false, false );

		WP_MCP_AI_Audit_Export::export( $this->tenant, $directory );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading a local export fixture in a test.
		$manifest = (string) file_get_contents( trailingslashit( $directory ) . 'MANIFEST.json' );
		$tampered = str_replace( '"event_count": 1', '"event_count": 99', $manifest );

		$this->assertNotSame( $manifest, $tampered );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- tampering with a local export fixture in a test.
		file_put_contents( trailingslashit( $directory ) . 'MANIFEST.json', $tampered );

		$verified = WP_MCP_AI_Audit_Export::verify( $directory, $this->tenant );

		$this->assertInstanceOf( WP_Error::class, $verified );
		$this->assertSame( 'wp_mcp_ai_audit_export_signature', $verified->get_error_code() );

		$this->remove_directory( $directory );
	}

	/**
	 * Retention marks expired rows archived and never deletes them.
	 */
	public function test_retention_archives_without_deleting() {
		$store   = new WP_MCP_AI_Audit_Chain_Store( $this->tenant );
		$service = new AuditChainService( $store );
		$secret  = WP_MCP_AI_Audit_Recorder::secret();

		$service->record(
			$this->envelope(
				array(
					'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '-7 years' ) ),
					'category'    => 'compliance',
				)
			),
			$secret
		);
		$service->record(
			$this->envelope(
				array(
					'occurred_at' => gmdate( 'Y-m-d\TH:i:s\Z', strtotime( '-3 years' ) ),
					'category'    => 'operational',
				)
			),
			$secret
		);
		$service->record( $this->envelope(), $secret );

		$plan = WP_MCP_AI_Audit_Retention::plan( $this->tenant );

		$this->assertSame( 1, (int) $plan['bands']['compliance']['eligible'] );
		$this->assertSame( 1, (int) $plan['bands']['operational']['eligible'] );

		$applied = WP_MCP_AI_Audit_Retention::apply( $this->tenant );

		$this->assertSame( 2, (int) $applied['archived'] );
		$this->assertSame( 3, $store->count() );
		$this->assertSame( 1, $store->count( false ) );

		$anchors = WP_MCP_AI_Audit_Retention::anchors( $this->tenant );
		$this->assertSame( 1, (int) $anchors['compliance']['sequence'] );
		$this->assertSame( 2, (int) $anchors['operational']['sequence'] );

		$verified = $service->verify( $secret );
		$this->assertTrue( $verified->valid );
	}

	/**
	 * The external writer ships a signed request and dead-letters a failure.
	 */
	public function test_external_writer_signs_and_dead_letters() {
		update_option( WP_MCP_AI_Audit_External_Writer::OPTION_ENABLED, '1' );
		update_option( WP_MCP_AI_Audit_External_Writer::OPTION_URL, 'https://audit.example.test/ingest' );
		update_option( WP_MCP_AI_Audit_External_Writer::OPTION_SECRET, 'sink-secret' );

		$captured = array();

		$ok = static function ( $preempt, $args, $url ) use ( &$captured ) {
			$captured = array(
				'body'    => $args['body'],
				'headers' => $args['headers'],
				'url'     => $url,
			);

			return array(
				'headers'  => array(),
				'body'     => 'ok',
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $ok, 10, 3 );

		$this->assertTrue( WP_MCP_AI_Audit_External_Writer::ship( array( 'event_id' => 'evt-1' ), $this->tenant ) );
		$this->assertSame( 'audit', $captured['headers']['X-NVoOS-Event'] );
		$this->assertStringStartsWith( 'sha256=', $captured['headers']['X-NVoOS-Signature'] );

		$expected = 'sha256=' . hash_hmac( 'sha256', $captured['headers']['X-NVoOS-Timestamp'] . '.' . $captured['body'], 'sink-secret' );
		$this->assertSame( $expected, $captured['headers']['X-NVoOS-Signature'] );

		remove_filter( 'pre_http_request', $ok, 10 );

		$fail = static function () {
			return array(
				'headers'  => array(),
				'body'     => 'no',
				'response' => array(
					'code'    => 500,
					'message' => 'Internal Server Error',
				),
				'cookies'  => array(),
				'filename' => null,
			);
		};

		add_filter( 'pre_http_request', $fail, 10, 3 );

		$this->assertFalse( WP_MCP_AI_Audit_External_Writer::ship( array( 'event_id' => 'evt-2' ), $this->tenant ) );

		$queue = get_option( WP_MCP_AI_Audit_External_Writer::OPTION_DEAD_LETTER );
		$this->assertCount( 1, $queue );
		$this->assertSame( 'evt-2', $queue[0]['event']['event_id'] );

		remove_filter( 'pre_http_request', $fail, 10 );
		add_filter( 'pre_http_request', $ok, 10, 3 );

		// Make the retry due now.
		$queue[0]['next_at'] = 0;
		update_option( WP_MCP_AI_Audit_External_Writer::OPTION_DEAD_LETTER, $queue );

		$flushed = WP_MCP_AI_Audit_External_Writer::flush();

		$this->assertSame( 1, $flushed['sent'] );
		$this->assertSame( 0, $flushed['remaining'] );
		$this->assertSame( array(), get_option( WP_MCP_AI_Audit_External_Writer::OPTION_DEAD_LETTER ) );
	}

	/**
	 * The local ring stays bounded through the composite sink.
	 */
	public function test_composite_sink_keeps_the_local_ring_bounded() {
		$sink = new WP_MCP_AI_Audit_Composite_Sink();

		for ( $i = 0; $i < 505; $i++ ) {
			$sink->append( array( 'id' => 'rec-' . $i ) );
		}

		$this->assertSame( 500, $sink->retained() );
		$this->assertCount( 500, $sink->tail( 1000 ) );
	}

	/**
	 * The reader joins the chain and the local ring by trace id.
	 */
	public function test_tail_by_trace_joins_chain_and_local() {
		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/chat' );
		$request->set_header( 'X-Trace-Id', 'trace-join-1' );

		$event = array(
			'effect'         => 'allow',
			'reason'         => 'Allowed.',
			'policy_version' => 1,
			'profile'        => 'pilot',
			'resource_type'  => 'route',
			'resource_id'    => '/mcp-ai/v1/chat',
			'action'         => 'POST',
			'tenant_id'      => $this->tenant,
		);

		$envelope = WP_MCP_AI_Audit_Recorder::from_policy_decision( $event, $request );
		$this->assertIsArray( $envelope );
		$this->assertNotWPError( WP_MCP_AI_Audit_Recorder::record( $envelope, $this->tenant ) );

		$sink = new WP_MCP_AI_Audit_Composite_Sink();
		$sink->append(
			array(
				'id'       => 'rec-join-1',
				'trace_id' => 'trace-join-1',
			)
		);

		$joined = $sink->tail_by_trace( 'trace-join-1', $this->tenant );

		$this->assertCount( 1, $joined['chain'] );
		$this->assertCount( 1, $joined['local'] );
		$this->assertSame( 'trace-join-1', $joined['chain'][0]['trace_id'] );
		$this->assertSame( 'rec-join-1', $joined['local'][0]['id'] );
	}

	/**
	 * Remove a directory recursively.
	 *
	 * @param string $directory Directory.
	 */
	private function remove_directory( $directory ) {
		$directory = rtrim( $directory, '/\\' );

		if ( ! is_dir( $directory ) ) {
			return;
		}

		foreach ( (array) scandir( $directory ) as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}

			$path = $directory . DIRECTORY_SEPARATOR . $entry;

			if ( is_dir( $path ) ) {
				$this->remove_directory( $path );
			} else {
				wp_delete_file( $path );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- test teardown of a temp directory.
		rmdir( $directory );
	}
}
