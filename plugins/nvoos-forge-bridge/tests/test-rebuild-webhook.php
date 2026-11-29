<?php
/**
 * Rebuild webhook tests — debounce, dedupe, HMAC signing, and the outbound
 * POST contract (via the pre_http_request interception seam).
 *
 * @package NvoosForgeBridge
 */

use NvoosForgeBridge\Rebuild_Webhook;
use NvoosForgeBridge\Settings;

/**
 * Webhook suite.
 */
class Test_Forge_Bridge_Webhook extends WP_UnitTestCase {

	/**
	 * Captured outbound requests.
	 *
	 * @var array<int,array{url:string,args:array}>
	 */
	private $captured = array();

	/**
	 * Reset options, debounce, and the HTTP capture between tests.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		foreach ( Settings::option_keys() as $option ) {
			delete_option( $option );
		}
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );
		Rebuild_Webhook::reset_pending();
		$this->captured = array();

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				$this->captured[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return array(
					'response' => array(
						'code' => 204,
						'message' => 'No Content',
					),
				);
			},
			10,
			3
		);
	}

	/**
	 * Teardown.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		parent::tearDown();
	}

	/**
	 * Helper — configure a fully enabled webhook.
	 *
	 * @return void
	 */
	private function configure(): void {
		update_option( Settings::OPTION_REBUILD_ENABLED, '1' );
		update_option( Settings::OPTION_REBUILD_URL, 'https://api.github.com/repos/o/r/dispatches' );
		update_option( Settings::OPTION_REBUILD_TOKEN, 'gh-token' );
		update_option( Settings::OPTION_REBUILD_SECRET, 'shared-secret' );
	}

	/**
	 * Unconfigured = hooks no-op and nothing fires.
	 */
	public function test_noop_when_unconfigured(): void {
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * Disabled (but otherwise configured) = still a no-op.
	 */
	public function test_noop_when_disabled(): void {
		update_option( Settings::OPTION_REBUILD_URL, 'https://api.github.com/repos/o/r/dispatches' );
		update_option( Settings::OPTION_REBUILD_TOKEN, 'gh-token' );
		update_option( Settings::OPTION_REBUILD_SECRET, 'shared-secret' );
		update_option( Settings::OPTION_REBUILD_ENABLED, '0' );

		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * One content change produces one signed dispatch POST.
	 */
	public function test_sends_signed_dispatch(): void {
		$this->configure();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();

		$this->assertCount( 1, $this->captured );
		$request = $this->captured[0];
		$this->assertSame( 'https://api.github.com/repos/o/r/dispatches', $request['url'] );
		$this->assertSame( 'POST', $request['args']['method'] );
		$this->assertSame( 'Bearer gh-token', $request['args']['headers']['Authorization'] );

		$body = json_decode( $request['args']['body'], true );
		$this->assertSame( 'nvoos-forge-content-changed', $body['event_type'] );
		$this->assertArrayHasKey( 'site', $body['client_payload'] );
		$this->assertSame( 'content', $body['client_payload']['type'] );

		// The signature is a valid HMAC over the exact body.
		$signature = $request['args']['headers']['X-Forge-Signature'];
		$this->assertStringStartsWith( 'sha256=', $signature );
		$this->assertTrue( Rebuild_Webhook::verify( $request['args']['body'], $signature ) );

		// The payload carries its own proof (Phase 3.3 contract): HMAC over
		// "<time>.<nonce>" — GitHub's dispatch delivery re-serializes the body,
		// so the generated pipeline re-verifies this value.
		$payload = $body['client_payload'];
		$this->assertArrayHasKey( 'time', $payload );
		$this->assertArrayHasKey( 'nonce', $payload );
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{24}$/', $payload['nonce'] );
		$this->assertSame(
			hash_hmac( 'sha256', $payload['time'] . '.' . $payload['nonce'], 'shared-secret' ),
			$payload['signature']
		);
	}

	/**
	 * Multiple change hooks in one request = exactly one send (dedupe).
	 */
	public function test_in_request_dedupe(): void {
		$this->configure();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
		$this->assertCount( 1, $this->captured );
	}

	/**
	 * The debounce transient blocks a second send within the window.
	 */
	public function test_debounce_transient_blocks_resend(): void {
		$this->configure();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
		$this->assertCount( 1, $this->captured );

		// A second change inside the window schedules but must not send.
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
		$this->assertCount( 1, $this->captured );
		$this->assertNotEmpty( get_transient( 'nvoos_forge_bridge_webhook_sent' ) );
	}

	/**
	 * send_pending without a pending flag never fires.
	 */
	public function test_send_pending_without_schedule(): void {
		$this->configure();
		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * A failed HTTP request returns a WP_Error without raising a TypeError
	 * (regression: send() declared `: array`, which fataled at shutdown when
	 * the transport failed after configuration).
	 */
	public function test_failed_request_returns_wp_error_without_typeerror(): void {
		$this->configure();
		remove_all_filters( 'pre_http_request' );
		add_filter(
			'pre_http_request',
			function () {
				return new WP_Error( 'nvoos_forge_bridge_test_transport', 'transport down' );
			},
			10,
			3
		);

		$result = Rebuild_Webhook::send( 'content' );
		$this->assertWPError( $result );
		$this->assertSame( 'nvoos_forge_bridge_test_transport', $result->get_error_code() );

		// The shutdown path must survive a failed send without a fatal error.
		Rebuild_Webhook::reset_pending();
		Rebuild_Webhook::on_content_changed();
		Rebuild_Webhook::send_pending();
	}

	/**
	 * Revisions never schedule a dispatch (the revision insert fires the
	 * real save_post hook; the handler must skip it).
	 */
	public function test_revision_is_skipped(): void {
		$this->configure();
		$post_id = self::factory()->post->create();

		// The parent publish scheduled a pending send — clear it so only the
		// revision's own hook outcome is observed.
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		$this->assertNotFalse( wp_save_post_revision( $post_id ) );
		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * Autosaves never schedule a dispatch (the autosave insert fires the
	 * real save_post hook; the handler must skip it).
	 */
	public function test_autosave_is_skipped(): void {
		$this->configure();
		$post_id = self::factory()->post->create();

		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		$this->assertNotFalse(
			wp_create_post_autosave(
				array(
					'post_ID'      => $post_id,
					'post_type'    => 'post',
					'post_content' => 'drafting',
				)
			)
		);
		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * Auto-drafts never schedule a dispatch (the insert fires the real
	 * save_post hook; the handler must skip it).
	 */
	public function test_auto_draft_is_skipped(): void {
		$this->configure();
		self::factory()->post->create( array( 'post_status' => 'auto-draft' ) );

		Rebuild_Webhook::send_pending();
		$this->assertSame( array(), $this->captured );
	}

	/**
	 * A publish schedules exactly one dispatch via the real save_post hook.
	 */
	public function test_publish_schedules_dispatch(): void {
		$this->configure();
		self::factory()->post->create( array( 'post_status' => 'publish' ) );

		Rebuild_Webhook::send_pending();
		$this->assertCount( 1, $this->captured );
	}

	/**
	 * Trashing a post schedules a dispatch (content visibly changed) via the
	 * real trashed_post hook.
	 */
	public function test_trash_schedules_dispatch(): void {
		$this->configure();
		$post_id = self::factory()->post->create( array( 'post_status' => 'publish' ) );

		// The publish scheduled a pending send — clear it so the trash hook
		// is observed in isolation.
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		wp_trash_post( $post_id );
		Rebuild_Webhook::send_pending();
		$this->assertCount( 1, $this->captured );
	}

	/**
	 * HMAC verification fails closed on tampered payloads and junk.
	 */
	public function test_verify_fails_closed(): void {
		update_option( Settings::OPTION_REBUILD_SECRET, 'shared-secret' );
		$payload   = '{"x":1}';
		$signature = Rebuild_Webhook::sign( $payload );

		$this->assertTrue( Rebuild_Webhook::verify( $payload, $signature ) );
		$this->assertFalse( Rebuild_Webhook::verify( '{"x":2}', $signature ) );
		$this->assertFalse( Rebuild_Webhook::verify( $payload, 'sha256=' . str_repeat( '0', 64 ) ) );
		$this->assertFalse( Rebuild_Webhook::verify( $payload, '' ) );
		$this->assertFalse( Rebuild_Webhook::verify( $payload, 'garbage' ) );
	}

	/**
	 * The payload signature is the documented canonical string and fails
	 * closed without a secret.
	 */
	public function test_payload_signature_contract(): void {
		update_option( Settings::OPTION_REBUILD_SECRET, 'shared-secret' );
		$this->assertSame(
			hash_hmac( 'sha256', '1700000000.deadbeef', 'shared-secret' ),
			Rebuild_Webhook::payload_signature( '1700000000', 'deadbeef' )
		);
		delete_option( Settings::OPTION_REBUILD_SECRET );
		$this->assertSame( '', Rebuild_Webhook::payload_signature( '1700000000', 'deadbeef' ) );
	}

	/**
	 * Without a secret, sign() is empty and everything fails closed.
	 */
	public function test_sign_empty_without_secret(): void {
		$this->assertSame( '', Rebuild_Webhook::sign( 'payload' ) );
		$this->assertFalse( Rebuild_Webhook::verify( 'payload', '' ) );
	}

	// -----------------------------------------------------------------------
	// Proposal 135 — the direct invalidation hop (managed frontends).
	// -----------------------------------------------------------------------

	/**
	 * Configure the revalidate endpoint alongside the dispatch.
	 *
	 * @return void
	 */
	private function configure_revalidate(): void {
		update_option( Settings::OPTION_REVALIDATE_URL, 'https://www.example.com/api/revalidate' );
		update_option( Settings::OPTION_REVALIDATE_TOKEN, 'revalidate-token' );
	}

	/**
	 * A content change posts the collection + document tags to the frontend.
	 */
	public function test_revalidate_posts_tags_for_a_post_change(): void {
		$this->configure();
		$this->configure_revalidate();

		$post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		Rebuild_Webhook::on_post_changed( $post_id );
		Rebuild_Webhook::send_pending();

		$this->assertCount( 2, $this->captured );

		$revalidate = $this->captured[1];
		$this->assertSame( 'https://www.example.com/api/revalidate', $revalidate['url'] );
		$this->assertSame( 'Bearer revalidate-token', $revalidate['args']['headers']['Authorization'] );

		$body = json_decode( (string) $revalidate['args']['body'], true );
		$this->assertSame( array( 'posts', 'posts:' . $post_id ), $body['tags'] );

		// The dispatch still carried exactly one body (unchanged contract).
		$this->assertStringContainsString( 'dispatches', $this->captured[0]['url'] );
	}

	/**
	 * A product post type maps to the products collection.
	 */
	public function test_revalidate_tags_products_for_a_product_change(): void {
		$this->configure();
		$this->configure_revalidate();

		$product_id = self::factory()->post->create( array( 'post_type' => 'product' ) );
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		Rebuild_Webhook::on_post_changed( $product_id );
		Rebuild_Webhook::send_pending();

		$body = json_decode( (string) $this->captured[1]['args']['body'], true );
		$this->assertSame( array( 'products', 'products:' . $product_id ), $body['tags'] );
	}

	/**
	 * Revalidate works with no GitHub dispatch configured at all.
	 */
	public function test_revalidate_runs_without_the_dispatch(): void {
		$this->configure_revalidate();

		$post_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		Rebuild_Webhook::on_post_changed( $post_id );
		Rebuild_Webhook::send_pending();

		$this->assertCount( 1, $this->captured );
		$this->assertSame( 'https://www.example.com/api/revalidate', $this->captured[0]['url'] );
	}

	/**
	 * A revalidation transport failure never suppresses the dispatch.
	 */
	public function test_revalidate_failure_does_not_block_the_dispatch(): void {
		$this->configure();
		$this->configure_revalidate();

		remove_all_filters( 'pre_http_request' );
		$calls = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$calls ) {
				$calls[] = $url;
				if ( false !== strpos( $url, '/api/revalidate' ) ) {
					return new WP_Error( 'nvoos_forge_bridge_test_revalidate', 'revalidate down' );
				}
				return array(
					'response' => array(
						'code' => 204,
						'message' => 'No Content',
					),
				);
			},
			10,
			3
		);

		$post_id = self::factory()->post->create( array( 'post_type' => 'post' ) );
		Rebuild_Webhook::reset_pending();
		delete_transient( 'nvoos_forge_bridge_webhook_sent' );

		Rebuild_Webhook::on_post_changed( $post_id );
		Rebuild_Webhook::send_pending();

		$this->assertCount( 2, $calls );
		$this->assertStringContainsString( 'dispatches', $calls[0] );
		$this->assertStringContainsString( '/api/revalidate', $calls[1] );
	}
}
