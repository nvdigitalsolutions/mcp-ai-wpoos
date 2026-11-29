<?php
/**
 * PHPUnit tests for the public form submission endpoint (Proposal 138 bridge
 * mode): route registration, the gate ladder, native storage, idempotency,
 * the no-JS redirect and the optional notification/captcha seams.
 *
 * @package NvoosAstroBridge\Tests
 */

use NvoosAstroBridge\REST\FormsController;
use NvoosAstroBridge\Schema;

/**
 * Form submission REST tests.
 *
 * @covers \NvoosAstroBridge\REST\FormsController
 * @covers \NvoosAstroBridge\PostTypes\FormSubmission
 * @covers \NvoosAstroBridge\Admin\FormSubmissionsAdmin
 * @group nvoos-astro-bridge
 */
class TestFormsController extends WP_Test_REST_TestCase {

	/**
	 * Fixed client IP for deterministic rate-limit keys.
	 */
	private const TEST_IP = '203.0.113.77';

	/**
	 * Address a trusted proxy may forward for the visitor.
	 */
	private const FORWARDED_IP = '198.51.100.20';

	/**
	 * A second forwarded visitor address (a different rate-limit bucket).
	 */
	private const OTHER_IP = '198.51.100.21';

	/**
	 * Set up: routes, enabled forms, a storefront origin, no ambient user.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		do_action( 'rest_api_init' );

		update_option( Schema::OPTION_FORMS_ENABLED, 'yes' );
		update_option( Schema::OPTION_FORMS_ORIGINS, 'https://store.example.com' );
		// Explicitly disabled: deleting the option would fall back to the
		// site admin address and make every accepted submission call wp_mail().
		update_option( Schema::OPTION_FORMS_NOTIFY_EMAIL, '' );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_PROVIDER );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_SITE_KEY );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_SECRET );
		delete_option( Schema::OPTION_PUBLIC_ORIGIN );

		// phpcs:ignore WordPressVIPMinimum.Variables.RestrictedVariables.cache_constraints___SERVER__REMOTE_ADDR
		$_SERVER['REMOTE_ADDR'] = self::TEST_IP;
		$this->reset_rate_buckets();

		wp_set_current_user( 0 );
	}

	/**
	 * Clean options, submissions and the rate-limit transient.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		foreach ( $this->submission_ids() as $post_id ) {
			wp_delete_post( $post_id, true );
		}

		delete_option( Schema::OPTION_FORMS_ENABLED );
		delete_option( Schema::OPTION_FORMS_ORIGINS );
		delete_option( Schema::OPTION_FORMS_NOTIFY_EMAIL );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_PROVIDER );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_SITE_KEY );
		delete_option( Schema::OPTION_FORMS_CAPTCHA_SECRET );
		delete_option( Schema::OPTION_PUBLIC_ORIGIN );
		delete_option( Schema::OPTION_FORMS_TRUSTED_PROXIES );

		$this->reset_rate_buckets();

		parent::tearDown();
	}

	/**
	 * Clear every rate-limit bucket the form tests can touch.
	 *
	 * @return void
	 */
	private function reset_rate_buckets(): void {
		foreach ( array( self::TEST_IP, self::FORWARDED_IP, self::OTHER_IP ) as $ip ) {
			delete_transient( 'nvoos_bridge_forms_rate_' . md5( $ip ) );
		}
	}

	/**
	 * Every stored submission ID.
	 *
	 * @return int[]
	 */
	private function submission_ids(): array {
		return get_posts(
			array(
				'post_type'      => Schema::CPT_FORM_SUBMISSION,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
	}

	/**
	 * Build a JSON submission request.
	 *
	 * @param array<string, mixed> $body    Request body.
	 * @param array<string, mixed> $headers Extra headers.
	 * @return WP_REST_Request
	 */
	private function json_request( array $body, array $headers = array() ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/nvoos-commerce/v1/forms/submit' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_header( 'origin', 'https://store.example.com' );
		$request->set_body( wp_json_encode( $body ) );

		foreach ( $headers as $name => $value ) {
			$request->set_header( (string) $name, (string) $value );
		}

		return $request;
	}

	/**
	 * Build a form-encoded submission request.
	 *
	 * @param array<string, mixed> $body    Request body.
	 * @param array<string, mixed> $headers Extra headers.
	 * @return WP_REST_Request
	 */
	private function encoded_request( array $body, array $headers = array() ): WP_REST_Request {
		$request = new WP_REST_Request( 'POST', '/nvoos-commerce/v1/forms/submit' );
		$request->set_header( 'content-type', 'application/x-www-form-urlencoded' );
		$request->set_header( 'origin', 'https://store.example.com' );
		$request->set_body_params( $body );

		foreach ( $headers as $name => $value ) {
			$request->set_header( (string) $name, (string) $value );
		}

		return $request;
	}

	/**
	 * A valid JSON payload.
	 *
	 * @param array<string, mixed> $overrides Overrides.
	 * @return array<string, mixed>
	 */
	private function valid_body( array $overrides = array() ): array {
		return array_merge(
			array(
				'form'      => 'contact',
				'fields'    => array(
					'name'    => 'Ada Lovelace',
					'email'   => 'ada@example.com',
					'message' => 'Hello from the storefront.',
				),
				'honeypot'  => '',
				'timestamp' => (int) round( microtime( true ) * 1000 ),
				'page'      => 'https://store.example.com/contact/',
			),
			$overrides
		);
	}

	/**
	 * Dispatch a JSON submission.
	 *
	 * @param array<string, mixed> $body    Body.
	 * @param array<string, mixed> $headers Headers.
	 * @return WP_REST_Response|WP_Error
	 */
	private function submit( array $body, array $headers = array() ) {
		return rest_get_server()->dispatch( $this->json_request( $body, $headers ) );
	}

	/**
	 * The route is registered on both contract namespaces.
	 */
	public function test_route_registered_on_both_namespaces(): void {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/funiq/v1/forms/submit', $routes );
		$this->assertArrayHasKey( '/nvoos-commerce/v1/forms/submit', $routes );
	}

	/**
	 * The CPT is private, admin-visible and not a wp/v2 surface.
	 */
	public function test_cpt_is_registered_private_with_admin_ui(): void {
		$object = get_post_type_object( Schema::CPT_FORM_SUBMISSION );

		$this->assertNotNull( $object );
		$this->assertFalse( $object->public );
		$this->assertFalse( $object->show_in_rest );
		$this->assertTrue( $object->show_ui );
		$this->assertSame( Schema::ADMIN_PAGE_SLUG, $object->show_in_menu );
		$this->assertSame( 'do_not_allow', $object->cap->create_posts );
	}

	/**
	 * A disabled endpoint does not exist.
	 */
	public function test_disabled_returns_404(): void {
		update_option( Schema::OPTION_FORMS_ENABLED, 'no' );

		$response = $this->submit( $this->valid_body() );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_disabled', $response->as_error()->get_error_code() );
	}

	/**
	 * An origin outside the allowlist is rejected with 403.
	 */
	public function test_bad_origin_returns_403(): void {
		$response = $this->submit(
			$this->valid_body(),
			array( 'origin' => 'https://evil.example' )
		);

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_bad_origin', $response->as_error()->get_error_code() );
		$this->assertSame( array(), $this->submission_ids() );
	}

	/**
	 * The server-side proxy header stands in for Origin on a server-to-server
	 * request (the managed storefront's path).
	 */
	public function test_proxy_origin_header_is_accepted(): void {
		$request = $this->json_request( $this->valid_body() );
		$request->set_header( 'origin', '' );
		$request->set_header( 'x-nvoos-form-origin', 'https://store.example.com' );

		$response = rest_get_server()->dispatch( $request );
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['ok'] );
	}

	/**
	 * The public origin is the default allowlist when no origins are stored.
	 */
	public function test_empty_allowlist_falls_back_to_public_origin(): void {
		delete_option( Schema::OPTION_FORMS_ORIGINS );
		update_option( Schema::OPTION_PUBLIC_ORIGIN, 'https://store.example.com' );

		$response = $this->submit( $this->valid_body() );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * A valid submission is stored as a private CPT entry with its metadata.
	 */
	public function test_accepts_and_stores_submission(): void {
		$response = $this->submit(
			$this->valid_body(
				array(
					'fields'          => array(
						'name'    => 'Ada Lovelace',
						'email'   => 'ada@example.com',
						'message' => 'Hello from the storefront.',
						'subject' => 'Order question',
					),
					'idempotency_key' => 'abc123',
				)
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['ok'] );
		$this->assertGreaterThan( 0, $data['id'] );

		$post = get_post( $data['id'] );
		$this->assertSame( Schema::CPT_FORM_SUBMISSION, $post->post_type );
		$this->assertSame( 'private', $post->post_status );
		$this->assertStringContainsString( 'Ada Lovelace', $post->post_title );
		$this->assertStringContainsString( 'ada@example.com', $post->post_title );
		$this->assertStringContainsString( 'Order question', $post->post_title );

		$fields = get_post_meta( $data['id'], Schema::META_FORM_FIELDS, true );
		$this->assertSame( 'Ada Lovelace', $fields['name'] );
		$this->assertSame( 'ada@example.com', $fields['email'] );
		$this->assertSame( 'contact', get_post_meta( $data['id'], Schema::META_FORM_NAME, true ) );
		$this->assertSame( 'ada@example.com', get_post_meta( $data['id'], Schema::META_FORM_EMAIL, true ) );
		$this->assertSame( 'https://store.example.com/contact/', get_post_meta( $data['id'], Schema::META_FORM_PAGE, true ) );
		$this->assertSame( 'https://store.example.com', get_post_meta( $data['id'], Schema::META_FORM_ORIGIN, true ) );
		$this->assertSame( 'abc123', get_post_meta( $data['id'], Schema::META_FORM_IDEMPOTENCY, true ) );
		$this->assertNotSame( self::TEST_IP, get_post_meta( $data['id'], Schema::META_FORM_IP_HASH, true ) );
	}

	/**
	 * A filled honeypot is accepted silently and stores nothing.
	 */
	public function test_honeypot_is_discarded_silently(): void {
		$response = $this->submit(
			$this->valid_body(
				array( 'honeypot' => 'http://spam.example' )
			)
		);
		$data     = $response->get_data();

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $data['ok'] );
		$this->assertArrayNotHasKey( 'id', $data );
		$this->assertSame( array(), $this->submission_ids() );
	}

	/**
	 * A stale timestamp is discarded silently.
	 */
	public function test_stale_timestamp_is_discarded(): void {
		$response = $this->submit(
			$this->valid_body(
				array( 'timestamp' => (int) round( microtime( true ) * 1000 ) - ( 3 * HOUR_IN_SECONDS * 1000 ) )
			)
		);

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->submission_ids() );
	}

	/**
	 * The JSON path must carry a timestamp (the enhanced form always does).
	 */
	public function test_missing_json_timestamp_is_discarded(): void {
		$body = $this->valid_body();
		unset( $body['timestamp'] );

		$response = $this->submit( $body );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array(), $this->submission_ids() );
	}

	/**
	 * Oversized field counts are rejected before storage.
	 */
	public function test_too_many_fields_returns_400(): void {
		$fields = array();
		for ( $i = 0; $i < 101; $i++ ) {
			$fields[ 'field_' . $i ] = 'value';
		}

		$response = $this->submit(
			$this->valid_body( array( 'fields' => $fields ) )
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_too_many_fields', $response->as_error()->get_error_code() );
	}

	/**
	 * The per-IP cap rejects the next submission with 429 and reports when to
	 * retry (Retry-After + the IETF RateLimit fields).
	 */
	public function test_rate_limit_returns_429_with_retry_hints(): void {
		set_transient( 'nvoos_bridge_forms_rate_' . md5( self::TEST_IP ), 5, 600 );

		$response = $this->submit( $this->valid_body() );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_rate_limited', $response->get_data()['code'] );

		$headers = $response->get_headers();
		$this->assertArrayHasKey( 'Retry-After', $headers );
		$this->assertGreaterThan( 0, (int) $headers['Retry-After'] );
		$this->assertStringContainsString( 'a=0', (string) $headers['RateLimit'] );
		$this->assertStringContainsString( 'q=5', (string) $headers['RateLimit-Policy'] );
	}

	/**
	 * Proposal 171 F-1: with no trusted proxy configured the peer is the only
	 * trustworthy address, so rotating `X-Nvoos-Client-IP` cannot reset the
	 * bucket. Before the fix this loop never reached 429.
	 */
	public function test_forwarded_header_from_untrusted_peer_cannot_reset_the_bucket(): void {
		$body = $this->valid_body();

		for ( $i = 0; $i < 5; $i++ ) {
			$response = $this->submit(
				$body,
				array( 'x-nvoos-client-ip' => '198.51.100.' . ( 10 + $i ) )
			);
			$this->assertSame( 200, $response->get_status(), 'Request ' . $i . ' should be accepted.' );
		}

		$response = $this->submit( $body, array( 'x-nvoos-client-ip' => '198.51.100.99' ) );

		$this->assertSame( 429, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_rate_limited', $response->get_data()['code'] );
	}

	/**
	 * A cross-site initiator is rejected before the allowlist is consulted,
	 * even when the Origin header was forged to an allowed value.
	 */
	public function test_cross_site_initiator_is_rejected(): void {
		$response = $this->submit( $this->valid_body(), array( 'sec-fetch-site' => 'cross-site' ) );

		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 0, count( $this->submission_ids() ) );
	}

	/**
	 * `same-origin` is not rejected by Fetch Metadata; the allowlist still runs.
	 */
	public function test_same_origin_initiator_passes(): void {
		$response = $this->submit( $this->valid_body(), array( 'sec-fetch-site' => 'same-origin' ) );

		$this->assertSame( 200, $response->get_status() );
	}

	/**
	 * The unified audit hook carries the product context; the legacy hook keeps
	 * its original fourth argument (the submission id, not the IP).
	 */
	public function test_audit_hooks_fire_with_context(): void {
		$unified = array();
		$legacy  = array();

		$capture_unified = static function ( ...$args ) use ( &$unified ) {
			list( $status, $form, $origin, $ip, $context ) = $args;
			$unified                                       = compact( 'status', 'form', 'origin', 'ip', 'context' );
		};
		$capture_legacy  = static function ( ...$args ) use ( &$legacy ) {
			list( $status, $form, $origin, $post_id ) = $args;
			$legacy                                   = compact( 'status', 'form', 'origin', 'post_id' );
		};

		add_action( 'nvoos_bridge_form_submission', $capture_unified, 10, 5 );
		add_action( 'nvoos_astro_bridge_form_submission', $capture_legacy, 10, 4 );

		$response = $this->submit( $this->valid_body() );

		remove_action( 'nvoos_bridge_form_submission', $capture_unified, 10 );
		remove_action( 'nvoos_astro_bridge_form_submission', $capture_legacy, 10 );

		$this->assertSame( 200, $response->get_status() );

		$this->assertSame( 'accepted', $unified['status'] );
		$this->assertSame( 'contact', $unified['form'] );
		$this->assertSame( 'astro', $unified['context']['product'] );
		$this->assertSame( self::TEST_IP, $unified['ip'] );
		$this->assertGreaterThan( 0, $unified['context']['submission_id'] );
		$this->assertSame( 'disabled', $unified['context']['captcha'] );
		$this->assertFalse( $unified['context']['idempotent_replay'] );

		$this->assertSame( $unified['context']['submission_id'], $legacy['post_id'] );
	}

	/**
	 * The same rotation in `X-Forwarded-For` is ignored from an untrusted peer.
	 */
	public function test_forwarded_chain_from_untrusted_peer_is_ignored(): void {
		$body = $this->valid_body();

		for ( $i = 0; $i < 5; $i++ ) {
			$response = $this->submit(
				$body,
				array( 'x-forwarded-for' => '198.51.100.' . ( 10 + $i ) )
			);
			$this->assertSame( 200, $response->get_status(), 'Request ' . $i . ' should be accepted.' );
		}

		$response = $this->submit( $body, array( 'x-forwarded-for' => '198.51.100.99' ) );

		$this->assertSame( 429, $response->get_status() );
	}

	/**
	 * A configured trusted peer may state the visitor address, and each visitor
	 * gets their own bucket.
	 */
	public function test_forwarded_header_from_trusted_peer_is_used(): void {
		update_option( Schema::OPTION_FORMS_TRUSTED_PROXIES, self::TEST_IP );

		$body = $this->valid_body();

		for ( $i = 0; $i < 5; $i++ ) {
			$response = $this->submit( $body, array( 'x-nvoos-client-ip' => self::FORWARDED_IP ) );
			$this->assertSame( 200, $response->get_status(), 'Request ' . $i . ' should be accepted.' );
		}

		$response = $this->submit( $body, array( 'x-nvoos-client-ip' => self::FORWARDED_IP ) );
		$this->assertSame( 429, $response->get_status(), 'The forwarded address should be exhausted.' );

		$response = $this->submit( $body, array( 'x-nvoos-client-ip' => self::OTHER_IP ) );
		$this->assertSame( 200, $response->get_status(), 'Another visitor behind the same proxy is unaffected.' );
	}

	/**
	 * A CIDR entry matches the peer, and the bucket keys on the forwarded
	 * address rather than the proxy.
	 */
	public function test_cidr_trusted_proxy_is_honoured(): void {
		update_option( Schema::OPTION_FORMS_TRUSTED_PROXIES, '203.0.113.0/24' );

		$response = $this->submit( $this->valid_body(), array( 'x-nvoos-client-ip' => self::FORWARDED_IP ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			1,
			(int) get_transient( 'nvoos_bridge_forms_rate_' . md5( self::FORWARDED_IP ) ),
			'The rate bucket should be keyed by the forwarded address.'
		);
	}

	/**
	 * The additive filter seeds the trusted list (managed provisioning, tests).
	 */
	public function test_trusted_proxy_filter_is_additive(): void {
		add_filter( 'nvoos_astro_bridge_trusted_proxies', array( $this, 'filter_test_ip' ) );

		$response = $this->submit( $this->valid_body(), array( 'x-nvoos-client-ip' => self::FORWARDED_IP ) );

		remove_filter( 'nvoos_astro_bridge_trusted_proxies', array( $this, 'filter_test_ip' ) );

		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 1, (int) get_transient( 'nvoos_bridge_forms_rate_' . md5( self::FORWARDED_IP ) ) );
	}

	/**
	 * Filter callback: trust the test peer.
	 *
	 * @return string[]
	 */
	public function filter_test_ip(): array {
		return array( self::TEST_IP );
	}

	/**
	 * The walk skips trusted proxies and stops at the first untrusted hop, so a
	 * client-supplied left-hand prefix cannot win.
	 */
	public function test_forwarded_chain_skips_trusted_proxies(): void {
		update_option( Schema::OPTION_FORMS_TRUSTED_PROXIES, self::TEST_IP );

		$body = $this->valid_body();

		for ( $i = 0; $i < 5; $i++ ) {
			$response = $this->submit(
				$body,
				array(
					'x-forwarded-for' => '198.51.100.' . ( 10 + $i ) . ', ' . self::FORWARDED_IP . ', ' . self::TEST_IP,
				)
			);
			$this->assertSame( 200, $response->get_status(), 'Request ' . $i . ' should be accepted.' );
		}

		// The spoofable leftmost hop varied; the resolved hop did not.
		$response = $this->submit(
			$body,
			array( 'x-forwarded-for' => '198.51.100.99, ' . self::FORWARDED_IP . ', ' . self::TEST_IP )
		);

		$this->assertSame( 429, $response->get_status() );
	}

	/**
	 * A malformed hop means the chain was tampered with, so the peer wins.
	 */
	public function test_malformed_forwarded_hop_falls_back_to_the_peer(): void {
		update_option( Schema::OPTION_FORMS_TRUSTED_PROXIES, self::TEST_IP );

		$body = $this->valid_body();

		for ( $i = 0; $i < 5; $i++ ) {
			$response = $this->submit( $body, array( 'x-forwarded-for' => 'not-an-ip-' . $i ) );
			$this->assertSame( 200, $response->get_status(), 'Request ' . $i . ' should be accepted.' );
		}

		$response = $this->submit( $body, array( 'x-forwarded-for' => 'not-an-ip-final' ) );

		$this->assertSame( 429, $response->get_status() );
	}

	/**
	 * The no-JS floor redirects back with ?sent=1.
	 */
	public function test_no_js_submission_redirects(): void {
		$request = $this->encoded_request(
			array(
				'form'      => 'contact',
				'name'      => 'Ada Lovelace',
				'email'     => 'ada@example.com',
				'message'   => 'Hello.',
				'honeypot'  => '',
				'timestamp' => (string) round( microtime( true ) * 1000 ),
				'_redirect' => '/thanks/',
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 302, $response->get_status() );
		$this->assertSame( 'https://store.example.com/thanks/?sent=1', $response->get_headers()['Location'] );
		$this->assertCount( 1, $this->submission_ids() );
	}

	/**
	 * A no-JS error redirects with ?error=1 instead of leaking a JSON error.
	 */
	public function test_no_js_error_redirects(): void {
		$request = $this->encoded_request(
			array(
				'form'      => 'contact',
				'honeypot'  => '',
				'timestamp' => (string) round( microtime( true ) * 1000 ),
				'_redirect' => '/thanks/',
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 302, $response->get_status() );
		$this->assertSame( 'https://store.example.com/thanks/?error=1', $response->get_headers()['Location'] );
	}

	/**
	 * An off-allowlist redirect target falls back to the origin root.
	 */
	public function test_redirect_target_is_open_redirect_guarded(): void {
		$request = $this->encoded_request(
			array(
				'form'      => 'contact',
				'name'      => 'Ada',
				'email'     => 'ada@example.com',
				'message'   => 'Hello.',
				'honeypot'  => '',
				'timestamp' => (string) round( microtime( true ) * 1000 ),
				'_redirect' => 'https://evil.example/steal',
			)
		);

		$response = rest_get_server()->dispatch( $request );

		$this->assertSame( 302, $response->get_status() );
		$this->assertSame( 'https://store.example.com/?sent=1', $response->get_headers()['Location'] );
	}

	/**
	 * A retried idempotency key resolves to the existing submission.
	 */
	public function test_idempotency_prevents_duplicate_storage(): void {
		$body = $this->valid_body( array( 'idempotency_key' => 'retry-key' ) );

		$first  = $this->submit( $body );
		$second = $this->submit( $body );

		$this->assertSame( $first->get_data()['id'], $second->get_data()['id'] );
		$this->assertCount( 1, $this->submission_ids() );
	}

	/**
	 * The idempotency window is bounded: the same key after ten minutes is a
	 * new enquiry, not a retry.
	 */
	public function test_idempotency_window_allows_a_later_submission(): void {
		$body     = $this->valid_body( array( 'idempotency_key' => 'old-key' ) );
		$first    = $this->submit( $body );
		$first_id = $first->get_data()['id'];
		$old_date = gmdate( 'Y-m-d H:i:s', time() - ( 20 * MINUTE_IN_SECONDS ) );

		wp_update_post(
			array(
				'ID'            => $first_id,
				'post_date'     => $old_date,
				'post_date_gmt' => $old_date,
			)
		);

		$second = $this->submit( $body );

		$this->assertNotSame( $first_id, $second->get_data()['id'] );
		$this->assertCount( 2, $this->submission_ids() );
	}

	/**
	 * Reserved keys submitted inside `fields` are never stored.
	 */
	public function test_reserved_fields_are_stripped(): void {
		$response = $this->submit(
			$this->valid_body(
				array(
					'fields' => array(
						'name'            => 'Ada',
						'email'           => 'ada@example.com',
						'form'            => 'hijack',
						'honeypot'        => 'bot',
						'timestamp'       => '0',
						'idempotency_key' => 'hijack',
					),
				)
			)
		);

		$this->assertSame( 200, $response->get_status() );

		$fields = get_post_meta( $response->get_data()['id'], Schema::META_FORM_FIELDS, true );
		$this->assertArrayNotHasKey( 'form', $fields );
		$this->assertArrayNotHasKey( 'honeypot', $fields );
		$this->assertArrayNotHasKey( 'timestamp', $fields );
		$this->assertArrayNotHasKey( 'idempotency_key', $fields );
	}

	/**
	 * A configured notification address receives one wp_mail() call.
	 */
	public function test_notification_email_is_sent(): void {
		update_option( Schema::OPTION_FORMS_NOTIFY_EMAIL, 'owner@example.com' );

		$captured = null;
		$filter   = static function ( $preempt, $atts ) use ( &$captured ) {
			$captured = $atts;
			return true;
		};
		add_filter( 'pre_wp_mail', $filter, 10, 2 );

		$response = $this->submit( $this->valid_body() );

		remove_filter( 'pre_wp_mail', $filter, 10 );

		$this->assertSame( 200, $response->get_status() );
		$this->assertIsArray( $captured );
		$this->assertSame( 'owner@example.com', $captured['to'] );
		$this->assertStringContainsString( 'Contact', $captured['subject'] );
		$this->assertContains( 'Reply-To: ada@example.com', $captured['headers'] );
	}

	/**
	 * Turnstile failures reject the submission; a verified token passes.
	 */
	public function test_captcha_is_required_when_configured(): void {
		update_option( Schema::OPTION_FORMS_CAPTCHA_PROVIDER, 'turnstile' );
		update_option( Schema::OPTION_FORMS_CAPTCHA_SECRET, 'secret' );

		$fail = static function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'success' => false ) ),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $fail );

		$response = $this->submit( $this->valid_body( array( 'token' => 'bad' ) ) );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( 'nvoos_bridge_forms_captcha_failed', $response->as_error()->get_error_code() );

		remove_filter( 'pre_http_request', $fail );

		$pass = static function () {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode(
					array(
						'success'  => true,
						'action'   => 'nvoos_astro_form',
						'hostname' => 'store.example.com',
					)
				),
				'response' => array(
					'code'    => 200,
					'message' => 'OK',
				),
				'cookies'  => array(),
			);
		};
		add_filter( 'pre_http_request', $pass );

		$response = $this->submit( $this->valid_body( array( 'token' => 'good' ) ) );
		remove_filter( 'pre_http_request', $pass );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['ok'] );
	}
}
