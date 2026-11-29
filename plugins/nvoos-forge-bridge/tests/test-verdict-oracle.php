<?php
/**
 * The verdict oracle — every conformance row, through the real controller.
 *
 * `lib/forms-core/tests/fixtures/verdicts.php` is the shared contract. This
 * suite dispatches each applicable row at the actual REST route and asserts the
 * controller reached the verdict the table says it should. That is the
 * mechanism that stops the two bridges diverging again: a behaviour change in
 * one product without the other fails CI instead of shipping (Proposal 171
 * §6.4).
 *
 * Only the gates the controller drives today are asserted. The rest are listed
 * in `NOT_YET_DRIVEN` with the phase that will cover them, so a missing row is
 * visible rather than silently absent — and the list shrinks as the ladder is
 * wired.
 *
 * Evidence used to classify a response:
 *
 *   501 `nvoos_forge_no_form_handler`  every gate passed (no handler in tests)
 *   200                                discarded silently (bot)
 *   4xx                                rejected, with the mapped code
 *
 * @package NvoosForgeBridge
 */

/**
 * Oracle suite.
 */
final class Test_Verdict_Oracle extends WP_UnitTestCase {

	/**
	 * Allowlisted origin.
	 */
	private const ORIGIN = 'https://store.example.com';

	/**
	 * The REST server.
	 *
	 * @var WP_REST_Server
	 */
	private $server;

	/**
	 * Gates asserted here, mapped to the reason code the plugin emits.
	 *
	 * @var array<string,string>
	 */
	private const DRIVEN = array(
		'origin'         => 'nvoos_forge_bad_origin',
		'fetch-metadata' => 'nvoos_forge_bad_origin',
	);

	/**
	 * Gates implemented in the controller but not driven by this suite yet.
	 *
	 * @var string[]
	 */
	private const NOT_YET_DRIVEN = array(
		'rate-limit'    => 'needs the transient counter seeded from prior_state; lands with the RateLimitStore port',
		'payload-caps'  => 'lands with the CapGate wiring',
		'captcha'       => 'needs a mocked siteverify transport; lands with CaptchaTransport',
		'idempotency'   => 'lands with the IdempotencyStore port',
		'redirect'      => 'lands with the RedirectGate wiring',
	);

	/**
	 * Boot the REST surface.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;

		do_action( 'rest_api_init' );

		update_option( \NvoosForgeBridge\Settings::OPTION_FORMS_ENABLED, '1' );
		update_option( \NvoosForgeBridge\Settings::OPTION_FORMS_ORIGINS, self::ORIGIN );

		$_SERVER['REMOTE_ADDR'] = '203.0.113.7';
	}

	/**
	 * Reset globals.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;

		delete_option( \NvoosForgeBridge\Settings::OPTION_FORMS_ENABLED );
		delete_option( \NvoosForgeBridge\Settings::OPTION_FORMS_ORIGINS );

		parent::tearDown();
	}

	/**
	 * The conformance rows this suite drives.
	 *
	 * Honeypot and timestamp are driven here too: both are inline in the
	 * controller today and both must already agree with the table.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows(): array {
		$path = dirname( __DIR__, 3 ) . '/lib/forms-core/tests/fixtures/verdicts.php';
		if ( ! is_readable( $path ) ) {
			return array();
		}

		$driven = array( 'origin', 'fetch-metadata', 'honeypot', 'timestamp' );

		return array_values(
			array_filter(
				(array) require $path,
				static function ( $row ) use ( $driven ) {
					// The JSON path only: the no-JS floor needs a form-encoded
					// request builder, which this suite does not have yet.
					if ( 'timestamp' === $row['gate'] && empty( $row['request']['is_json'] ) ) {
						return false;
					}

					return in_array( $row['gate'], $driven, true );
				}
			)
		);
	}

	/**
	 * One case per row.
	 *
	 * @return array<string,array{0:array<string,mixed>}>
	 */
	public static function rows_provider(): array {
		$cases = [];
		foreach ( self::rows() as $row ) {
			$cases[ $row['name'] ] = array( $row );
		}

		return $cases;
	}

	/**
	 * The controller reaches the verdict the table specifies.
	 *
	 * @dataProvider rows_provider
	 *
	 * @param array<string,mixed> $row Conformance row.
	 * @return void
	 */
	public function test_row( array $row ): void {
		self::assertNotEmpty( self::rows(), 'conformance table not found' );

		update_option( \NvoosForgeBridge\Settings::OPTION_FORMS_ORIGINS, (string) ( $row['config']['origins'][0] ?? self::ORIGIN ) );

		$request = new WP_REST_Request( 'POST', '/nvoos-forge/v1/forms/submit' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $this->payload( $row ) ) );

		if ( ! empty( $row['request']['origin'] ) ) {
			$request->set_header( 'Origin', (string) $row['request']['origin'] );
		} elseif ( ! in_array( $row['gate'], array( 'origin', 'fetch-metadata' ), true ) ) {
			// Honeypot and timestamp rows assume the request already cleared
			// the origin gate; the table leaves that implicit.
			$request->set_header( 'Origin', self::ORIGIN );
		}
		if ( ! empty( $row['request']['referer'] ) ) {
			$request->set_header( 'Referer', (string) $row['request']['referer'] );
		}
		if ( ! empty( $row['request']['sec_fetch_site'] ) ) {
			$request->set_header( 'Sec-Fetch-Site', (string) $row['request']['sec_fetch_site'] );
		}

		$response = $this->server->dispatch( $request );
		$status   = $response->get_status();
		$data     = $response->get_data();
		$code     = is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '';

		$expected = $row['expect']['verdict'];

		if ( 'allow' === $expected ) {
			// 501 is the test environment's "no native handler": the request
			// reached dispatch, so every gate let it through.
			self::assertSame( 501, $status, $row['name'] . ': expected to pass every gate' );
			self::assertSame( 'nvoos_forge_no_form_handler', $code, $row['name'] );

			return;
		}

		if ( 'discard' === $expected ) {
			self::assertSame( 200, $status, $row['name'] . ': expected a silent discard' );

			return;
		}

		self::assertSame(
			$row['expect']['status'],
			$status,
			$row['name'] . ': unexpected status'
		);

		$map = array(
			'bad_origin' => 'nvoos_forge_bad_origin',
		);
		$reason = (string) ( $row['expect']['reason'] ?? '' );
		if ( isset( $map[ $reason ] ) ) {
			self::assertSame( $map[ $reason ], $code, $row['name'] . ': unexpected error code' );
		}
	}

	/**
	 * Build a body that clears every gate except the one under test.
	 *
	 * Timestamps are rebased onto the real clock: the table's `now_ms` is a
	 * fixed instant, so the row's *offset* is what matters, not its value.
	 *
	 * @param array<string,mixed> $row Conformance row.
	 * @return array<string,mixed>
	 */
	private function payload( array $row ): array {
		$now = (int) round( microtime( true ) * 1000 );
		$ts  = $now;

		if ( isset( $row['request']['timestamp_ms'], $row['request']['now_ms'] ) ) {
			$ts = $now + ( (int) $row['request']['timestamp_ms'] - (int) $row['request']['now_ms'] );
		}

		$payload = array(
			'form'      => '7',
			'fields'    => array( 'email' => 'jane@example.com' ),
			'honeypot'  => '',
			'timestamp' => $ts,
			'page'      => self::ORIGIN . '/contact/',
		);

		if ( array_key_exists( 'honeypot', $row['request'] ) ) {
			$payload['honeypot'] = (string) $row['request']['honeypot'];
		}

		if ( 'timestamp' === $row['gate'] && ! isset( $row['request']['timestamp_ms'] ) ) {
			unset( $payload['timestamp'] );
		}

		return $payload;
	}

	/**
	 * The suite must not silently drive nothing.
	 *
	 * @return void
	 */
	public function test_the_table_is_reachable(): void {
		self::assertNotEmpty( self::rows(), 'the shared conformance table was not found or matched no driven gate' );
	}
}
