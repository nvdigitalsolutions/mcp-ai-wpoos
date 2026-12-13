<?php
/**
 * Tests for the client-IP and `rate_limit_by` handling in the REST rate limiter.
 *
 * Two defects are pinned here:
 *
 *  1. Guest buckets were keyed on raw `$_SERVER['REMOTE_ADDR']`. Behind
 *     Cloudflare or Varnish that address is the edge, so every visitor shared a
 *     bucket — a per-client limit that behaved as an aggregate ceiling
 *     (OWASP API4:2023).
 *  2. `rate_limit_by` was declared, validated and scored, but read by zero lines
 *     of the enforcement code.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Tests the rate limiter's client-IP resolution.
 *
 * @covers WP_MCP_AI_REST::resolve_rate_limit_keys
 * @covers WP_MCP_AI_REST::resolve_client_ip
 */
class Test_Rate_Limit_Client_Ip extends WP_UnitTestCase {

	/**
	 * REST controller.
	 *
	 * @var WP_MCP_AI_REST
	 */
	protected $rest;

	/**
	 * Reflection handle for resolve_rate_limit_keys().
	 *
	 * @var ReflectionMethod
	 */
	protected $resolve_keys;

	/**
	 * Original $_SERVER values touched by these tests.
	 *
	 * @var array
	 */
	protected $server_backup = array();

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->rest = WP_MCP_AI_REST::get_instance();

		$this->resolve_keys = new ReflectionMethod( 'WP_MCP_AI_REST', 'resolve_rate_limit_keys' );
		$this->resolve_keys->setAccessible( true );

		foreach ( array( 'REMOTE_ADDR', 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP' ) as $key ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Snapshotting the original test-environment value.
			$this->server_backup[ $key ] = isset( $_SERVER[ $key ] ) ? $_SERVER[ $key ] : null;
			unset( $_SERVER[ $key ] );
		}
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		foreach ( $this->server_backup as $key => $value ) {
			if ( null === $value ) {
				unset( $_SERVER[ $key ] );
			} else {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Restoring the original test-environment value verbatim.
				$_SERVER[ $key ] = $value;
			}
		}

		remove_all_filters( 'wp_mcp_ai_trusted_proxies' );

		parent::tearDown();
	}

	/**
	 * Invoke the protected key resolver.
	 *
	 * @param int   $user_id  User ID.
	 * @param array $settings Settings.
	 * @return string[]
	 */
	protected function keys_for( $user_id, array $settings ) {
		return $this->resolve_keys->invoke(
			$this->rest,
			$user_id,
			$settings,
			'wp_mcp_ai_rate_limit_user_',
			'wp_mcp_ai_rate_limit_ip_'
		);
	}

	/**
	 * A guest is keyed on the client IP.
	 */
	public function test_guest_is_keyed_on_ip() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		$this->assertCount( 1, $keys );
		$this->assertStringStartsWith( 'wp_mcp_ai_rate_limit_ip_', $keys[0] );
	}

	/**
	 * An authenticated caller is keyed on the user ID.
	 */
	public function test_authenticated_user_is_keyed_on_user_id() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 77, array( 'rate_limit_by' => 'user_id' ) );

		$this->assertSame( array( 'wp_mcp_ai_rate_limit_user_77' ), $keys );
	}

	/**
	 * `ip` mode keys authenticated traffic on the IP too.
	 */
	public function test_ip_mode_overrides_the_user_bucket() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 77, array( 'rate_limit_by' => 'ip' ) );

		$this->assertCount( 1, $keys );
		$this->assertStringStartsWith( 'wp_mcp_ai_rate_limit_ip_', $keys[0] );
	}

	/**
	 * `both` returns the user bucket and the IP bucket.
	 */
	public function test_both_mode_returns_two_buckets_for_authenticated_users() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 77, array( 'rate_limit_by' => 'both' ) );

		$this->assertCount( 2, $keys );
		$this->assertSame( 'wp_mcp_ai_rate_limit_user_77', $keys[0] );
		$this->assertStringStartsWith( 'wp_mcp_ai_rate_limit_ip_', $keys[1] );
	}

	/**
	 * `both` collapses to one bucket for a guest — there is no user record to spend.
	 */
	public function test_both_mode_degrades_to_one_bucket_for_guests() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 0, array( 'rate_limit_by' => 'both' ) );

		$this->assertCount( 1, $keys );
		$this->assertStringStartsWith( 'wp_mcp_ai_rate_limit_ip_', $keys[0] );
	}

	/**
	 * An unknown value falls back to the documented default.
	 */
	public function test_unknown_mode_falls_back_to_user_id_semantics() {
		$_SERVER['REMOTE_ADDR'] = '203.0.113.10';

		$keys = $this->keys_for( 77, array( 'rate_limit_by' => 'nonsense' ) );

		$this->assertSame( array( 'wp_mcp_ai_rate_limit_user_77' ), $keys );
	}

	/**
	 * A trusted proxy makes the forwarding header authoritative.
	 *
	 * Without the trusted-proxies filter the header is client-supplied and must
	 * be ignored; with it, two visitors behind the same edge get two buckets.
	 */
	public function test_trusted_proxy_header_separates_visitors() {
		$_SERVER['REMOTE_ADDR']           = '198.51.100.7';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.10';

		$untrusted = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		add_filter(
			'wp_mcp_ai_trusted_proxies',
			static function () {
				return array( '198.51.100.7' );
			}
		);

		$first = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.11';
		$second                           = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		$this->assertNotSame( $untrusted[0], $first[0], 'A trusted proxy header must change the bucket.' );
		$this->assertNotSame( $first[0], $second[0], 'Two visitors behind one edge must not share a bucket.' );
	}

	/**
	 * A spoofed header from an untrusted peer cannot escape the shared bucket.
	 */
	public function test_untrusted_forwarding_header_is_ignored() {
		$_SERVER['REMOTE_ADDR']           = '198.51.100.7';
		$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.10';

		$first = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		$_SERVER['HTTP_CF_CONNECTING_IP'] = '203.0.113.99';
		$second                           = $this->keys_for( 0, array( 'rate_limit_by' => 'user_id' ) );

		$this->assertSame( $first[0], $second[0], 'An untrusted header must not shift the bucket.' );
	}
}
