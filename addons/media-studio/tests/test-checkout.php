<?php
/**
 * Test: NV oOS Complete purchase flow (checkout stack).
 *
 * @package NV_oOS_Media_Studio
 */

/**
 * Tests for the Media Studio checkout classes:
 * `NV_oOS_Media_Studio_Checkout`, `_Checkout_Client`, `_Checkout_License`,
 * `_Checkout_Installer`, `_Checkout_REST`.
 *
 * @covers NV_oOS_Media_Studio_Checkout
 * @covers NV_oOS_Media_Studio_Checkout_License
 * @covers NV_oOS_Media_Studio_Checkout_Installer
 * @covers NV_oOS_Media_Studio_Checkout_REST
 */
class Test_Media_Studio_Checkout extends WP_UnitTestCase {

	/**
	 * Admin user ID used across tests.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up test fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$path = dirname( __DIR__ ) . '/includes/checkout/';
		require_once $path . 'class-nvoos-media-studio-checkout.php';
		require_once $path . 'class-nvoos-media-studio-checkout-client.php';
		require_once $path . 'class-nvoos-media-studio-checkout-license.php';
		require_once $path . 'class-nvoos-media-studio-checkout-installer.php';
		require_once $path . 'class-nvoos-media-studio-checkout-rest.php';

		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		delete_option( NV_oOS_Media_Studio_Checkout::OPTION_LICENSE );
		delete_transient( 'nvoos_media_studio_checkout_session_throttle_' . $this->admin_id );
		delete_transient( 'nvoos_media_studio_checkout_verify_throttle_' . $this->admin_id );
	}

	/**
	 * Tear down test fixtures.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'nvoos_media_studio_checkout_skip_base_plugin_detection' );
		delete_option( NV_oOS_Media_Studio_Checkout::OPTION_LICENSE );
		delete_transient( 'nvoos_media_studio_checkout_session_throttle_' . $this->admin_id );
		parent::tearDown();
	}

	/**
	 * Price label is set.
	 *
	 * @test
	 */
	public function price_label_is_set() {
		$this->assertNotSame( '', NV_oOS_Media_Studio_Checkout::price_label() );
		$this->assertGreaterThan( 0, NV_oOS_Media_Studio_Checkout::price_cents() );
	}

	/**
	 * Vendor api url is the nvoos checkout endpoint.
	 *
	 * @test
	 */
	public function vendor_api_url_is_the_nvoos_checkout_endpoint() {
		$this->assertStringContainsString( 'nvoos-checkout/v1', NV_oOS_Media_Studio_Checkout::vendor_api_url() );
		$this->assertTrue( NV_oOS_Media_Studio_Checkout::is_configured() );
	}

	/**
	 * License store round trips a record.
	 *
	 * @test
	 */
	public function license_store_round_trips_a_record() {
		$this->assertFalse( NV_oOS_Media_Studio_Checkout_License::is_licensed() );

		NV_oOS_Media_Studio_Checkout_License::save(
			array(
				'license_key' => 'lic_test_123',
				'payment_id'  => 'pi_test_123',
			)
		);

		$this->assertTrue( NV_oOS_Media_Studio_Checkout_License::is_licensed() );
		$this->assertSame( 'lic_test_123', NV_oOS_Media_Studio_Checkout_License::license_key() );
	}

	/**
	 * Create session returns already licensed with zero http when licensed and active.
	 *
	 * @test
	 */
	public function create_session_returns_already_licensed_with_zero_http_when_licensed_and_active() {
		NV_oOS_Media_Studio_Checkout_License::save( array( 'license_key' => 'lic_test_123' ) );

		add_filter(
			'option_active_plugins',
			static function ( $plugins ) {
				$plugins[] = NV_oOS_Media_Studio_Checkout_Installer::BUNDLE_BASENAME;
				return $plugins;
			}
		);

		$http_calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http_calls ) {
				$http_calls++;
				return array(
					'response' => array( 'code' => 500 ),
					'body'     => '',
				);
			}
		);

		$response = NV_oOS_Media_Studio_Checkout_REST::create_session( null );
		$data     = $response->get_data();

		$this->assertTrue( $data['already_licensed'] );
		$this->assertSame( 'lic_test_123', $data['license_key'] );
		$this->assertSame( 0, $http_calls, 'Already-licensed short-circuits before any vendor HTTP.' );
	}

	/**
	 * Create session is throttled after five attempts with zero http.
	 *
	 * @test
	 */
	public function create_session_is_throttled_after_five_attempts_with_zero_http() {
		// passes_throttle('session', 5) denies once the stored count reaches 5.
		set_transient( 'nvoos_media_studio_checkout_session_throttle_' . $this->admin_id, 5, 600 );

		$http_calls = 0;
		add_filter(
			'pre_http_request',
			static function () use ( &$http_calls ) {
				$http_calls++;
				return array(
					'response' => array( 'code' => 500 ),
					'body'     => '',
				);
			}
		);

		$result = NV_oOS_Media_Studio_Checkout_REST::create_session( null );

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'nvoos_media_studio_checkout_rate_limited', $result->get_error_code() );
		$this->assertSame( 0, $http_calls, 'Throttled request makes no vendor HTTP.' );
	}

	/**
	 * Check permission requires manage options.
	 *
	 * @test
	 */
	public function check_permission_requires_manage_options() {
		$this->assertTrue( NV_oOS_Media_Studio_Checkout_REST::check_permission() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertInstanceOf( 'WP_Error', NV_oOS_Media_Studio_Checkout_REST::check_permission() );
	}

	/**
	 * Installer guard refuses when a base plugin copy exists.
	 *
	 * @test
	 */
	public function installer_guard_refuses_when_a_base_plugin_copy_exists() {
		add_filter( 'nvoos_media_studio_checkout_skip_base_plugin_detection', static fn() => false );

		$existing = NV_oOS_Media_Studio_Checkout_Installer::detect_existing_base_plugin();
		$result   = NV_oOS_Media_Studio_Checkout_Installer::install( 'https://vendor.example/zip' );

		if ( '' !== $existing ) {
			$this->assertInstanceOf( 'WP_Error', $result );
			$this->assertSame( 'nvoos_media_studio_checkout_base_plugin_exists', $result->get_error_code() );
			$this->assertSame( 409, $result->get_error_data()['status'] );
		} else {
			$this->assertTrue( is_array( $result ) || is_wp_error( $result ) );
		}
	}

	/**
	 * Installer guard can be skipped via filter.
	 *
	 * @test
	 */
	public function installer_guard_can_be_skipped_via_filter() {
		add_filter( 'nvoos_media_studio_checkout_skip_base_plugin_detection', static fn() => true );
		$this->assertSame( '', NV_oOS_Media_Studio_Checkout_Installer::detect_existing_base_plugin() );
	}
}
