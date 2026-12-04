<?php
/**
 * JetAppointment adapter regression suite.
 *
 * The Ayuwanna audit (2026-12-04) found the adapter was inert on a live
 * JetAppointment 2.5.3 site because it looked for `wp_jet_appointment` /
 * `jet_appointment_settings` / `provider_post_type` while the plugin exposes
 * `wp_jet_appointments` / `jet-apb-settings` / `providers_cpt`. It also sent
 * get/update/delete to prefixed endpoints that do not exist, and its slot
 * generator ignored the plugin's working hours, step duration and zero-length
 * excluded-day rows (6,463 on the live site).
 *
 * These tests pin the corrected contract:
 *  - availability detects the plural table + current option name;
 *  - providers/services resolve the configured CPTs (`providers_cpt` /
 *    `services_cpt`) and fall back to the legacy keys;
 *  - get/update by path ID, delete by POST items[], add by
 *    appointment-add-appointment;
 *  - slots follow working_hours/default_slot/max_duration/step_duration and
 *    respect zero-length excluded days.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group calendar-booking
 * @group pro
 */

require_once __DIR__ . '/jetappointment-stubs.php';
require_once dirname( __DIR__, 2 ) . '/includes/adapters/interface-wp-mcp-ai-booking-adapter.php';
require_once dirname( __DIR__, 2 ) . '/includes/adapters/class-wp-mcp-ai-jetappointment-adapter.php';

/**
 * JetAppointment adapter tests.
 */
class Test_JetAppointment_Adapter extends WP_UnitTestCase {

	/**
	 * Adapter under test.
	 *
	 * @var WP_MCP_AI_JetAppointment_Adapter
	 */
	private $adapter;

	/**
	 * Captured HTTP requests.
	 *
	 * @var array
	 */
	private $requests = array();

	/**
	 * Appointment table name.
	 *
	 * @var string
	 */
	private $table;

	/**
	 * Set up each test.
	 */
	public function set_up() {
		parent::set_up();

		global $wpdb;
		$this->table = $wpdb->prefix . 'jet_appointments';
		// The WP test harness rewrites CREATE TABLE to a TEMPORARY table, which
		// SHOW TABLES does not list. Use the raw mysqli handle for this fixture.
		if ( isset( $wpdb->dbh ) && is_object( $wpdb->dbh ) && method_exists( $wpdb->dbh, 'query' ) ) {
			$wpdb->dbh->query( "CREATE TABLE IF NOT EXISTS {$this->table} ( ID bigint unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (ID) )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$wpdb->query( "CREATE TABLE IF NOT EXISTS {$this->table} ( ID bigint unsigned NOT NULL AUTO_INCREMENT, PRIMARY KEY (ID) )" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}

		update_option(
			'jet-apb-settings',
			array(
				'services_cpt'  => 'services',
				'providers_cpt' => 'team',
				'default_slot'  => 1800,
				'max_duration'  => 3600,
				'step_duration' => 300,
				'buffer_before' => 0,
				'buffer_after'  => 0,
				'working_hours' => array(
					'monday' => array(
						array(
							'from' => '9:00',
							'to'   => '19:00',
						),
					),
				),
			)
		);
		update_option( 'wp_mcp_ai_jetappointment_api_credentials', 'user:application-password' );
		update_option( 'timezone_string', 'Asia/Colombo' );

		if ( ! post_type_exists( 'services' ) ) {
			register_post_type( 'services', array( 'public' => true ) );
		}
		if ( ! post_type_exists( 'team' ) ) {
			register_post_type( 'team', array( 'public' => true ) );
		}

		$this->flush_adapter_transients();
		$this->requests = array();
		$this->adapter  = new WP_MCP_AI_JetAppointment_Adapter();
	}

	/**
	 * Tear down each test.
	 */
	public function tear_down() {
		global $wpdb;
		if ( isset( $wpdb->dbh ) && is_object( $wpdb->dbh ) && method_exists( $wpdb->dbh, 'query' ) ) {
			$wpdb->dbh->query( "DROP TABLE IF EXISTS {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		} else {
			$wpdb->query( "DROP TABLE IF EXISTS {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}
		delete_option( 'jet-apb-settings' );
		delete_option( 'jet_appointment_settings' );
		delete_option( 'wp_mcp_ai_jetappointment_api_credentials' );
		delete_option( 'timezone_string' );
		$this->flush_adapter_transients();

		parent::tear_down();
	}

	/**
	 * Remove the adapter's 5-minute provider/service caches between tests.
	 */
	private function flush_adapter_transients() {
		global $wpdb;
		// The adapter's own transient rows; a direct delete is the point of the fixture.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_wp_mcp_ai_ja_cache_%' OR option_name LIKE '_transient_timeout_wp_mcp_ai_ja_cache_%'"
		);
		wp_cache_flush();
	}

	/**
	 * Install a pre_http_request capture that returns a canned JSON body.
	 *
	 * @param array $data Response payload placed under `data`.
	 */
	private function mock_http( array $data = array() ) {
		add_filter(
			'pre_http_request',
			function ( $preempt, $args, $url ) use ( $data ) {
				$this->requests[] = array(
					'url'    => $url,
					'method' => isset( $args['method'] ) ? $args['method'] : 'GET',
					'body'   => isset( $args['body'] ) ? $args['body'] : '',
				);

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( array( 'data' => $data ) ),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	/**
	 * The decoded route from a captured URL.
	 *
	 * @param string $url Captured URL.
	 * @return string
	 */
	private function route_from( $url ) {
		$decoded = urldecode( $url );
		$pos     = strpos( $decoded, 'jet-engine/v2/' );
		$route   = false === $pos ? $decoded : substr( $decoded, $pos + strlen( 'jet-engine/v2/' ) );
		$route   = preg_split( '/[?&]/', $route );

		return $route[0];
	}

	/**
	 * Availability accepts the live table and option names.
	 */
	public function test_is_available_accepts_plural_table_and_current_option() {
		$this->assertTrue( WP_MCP_AI_JetAppointment_Adapter::is_available() );
	}

	/**
	 * Availability rejects a site without the configured option.
	 */
	public function test_is_available_rejects_missing_settings() {
		delete_option( 'jet-apb-settings' );
		$this->assertFalse( WP_MCP_AI_JetAppointment_Adapter::is_available() );
	}

	/**
	 * The legacy option name still works.
	 */
	public function test_is_available_accepts_legacy_option_name() {
		$settings = get_option( 'jet-apb-settings' );
		delete_option( 'jet-apb-settings' );
		update_option( 'jet_appointment_settings', $settings );
		$this->assertTrue( WP_MCP_AI_JetAppointment_Adapter::is_available() );
	}

	/**
	 * Providers resolve the live `providers_cpt` key.
	 */
	public function test_get_providers_uses_providers_cpt() {
		$provider_id = self::factory()->post->create(
			array(
				'post_type'   => 'team',
				'post_title'  => 'Dr Ayu',
				'post_status' => 'publish',
			)
		);

		$result = $this->adapter->get_providers();
		$this->assertIsArray( $result );
		$this->assertSame( 'jetappointment', $result['providers'][0]['source'] );
		$this->assertSame( $provider_id, $result['providers'][0]['id'] );
	}

	/**
	 * Services resolve `services_cpt`, default the duration from default_slot,
	 * and do not fabricate a price when none is stored.
	 */
	public function test_get_services_uses_services_cpt_and_settings_defaults() {
		$service_id = self::factory()->post->create(
			array(
				'post_type'   => 'services',
				'post_title'  => 'Abhyanga',
				'post_status' => 'publish',
			)
		);

		$result = $this->adapter->get_services();
		$this->assertSame( $service_id, $result['services'][0]['id'] );
		$this->assertSame( 30, $result['services'][0]['duration_minutes'] );
		$this->assertNull( $result['services'][0]['price'] );

		update_post_meta( $service_id, '_service_duration', 45 );
		update_post_meta( $service_id, '_service_price', 120 );
		$this->flush_adapter_transients();

		$result = $this->adapter->get_services();
		$this->assertSame( 45, $result['services'][0]['duration_minutes'] );
		$this->assertSame( 120.0, $result['services'][0]['price'] );
	}

	/**
	 * Booking reads use the path-ID route, not a query parameter.
	 */
	public function test_get_booking_uses_path_id_route() {
		$this->mock_http( array( 'ID' => 123 ) );
		$result = $this->adapter->get_booking( 123 );

		$this->assertIsArray( $result );
		$this->assertSame( 'get-appointment/123', $this->route_from( $this->requests[0]['url'] ) );
		$this->assertSame( 'GET', $this->requests[0]['method'] );
	}

	/**
	 * Updates post to the path-ID route and omit the ID from the body.
	 */
	public function test_update_booking_uses_path_id_route() {
		$this->mock_http( array( 'ID' => 123 ) );
		$this->adapter->update_booking( 123, array( 'status' => 'confirmed' ) );

		$this->assertSame( 'update-appointment/123', $this->route_from( $this->requests[0]['url'] ) );
		$this->assertSame( 'POST', $this->requests[0]['method'] );
		$body = json_decode( $this->requests[0]['body'], true );
		$this->assertSame( 'confirmed', $body['status'] );
		$this->assertArrayNotHasKey( 'id', $body );
	}

	/**
	 * Cancellation uses POST items[], which the plugin's endpoint reads.
	 */
	public function test_cancel_booking_posts_items() {
		$this->mock_http();
		$this->adapter->cancel_booking( 123 );

		$this->assertSame( 'delete-appointment', $this->route_from( $this->requests[0]['url'] ) );
		$this->assertSame( 'POST', $this->requests[0]['method'] );
		$body = json_decode( $this->requests[0]['body'], true );
		$this->assertSame( array( 123 ), $body['items'] );
	}

	/**
	 * Creation uses the documented add route.
	 */
	public function test_create_booking_uses_add_route() {
		$this->mock_http( array( array( 'ID' => 321 ) ) );
		$this->adapter->create_booking(
			array(
				'service'            => 75,
				'provider'           => 3,
				'date'               => '07/12/2026',
				'date_timestamp'     => 1796601600,
				'slot'               => '09:00',
				'slot_end'           => '09:30',
				'slot_timestamp'     => 1796601600,
				'slot_end_timestamp' => 1796603400,
				'user_email'         => 'guest@example.com',
			)
		);

		$this->assertSame( 'appointment-add-appointment', $this->route_from( $this->requests[0]['url'] ) );
		$this->assertSame( 'POST', $this->requests[0]['method'] );
		$body = json_decode( $this->requests[0]['body'], true );
		$this->assertSame( 75, $body[0]['service'] );
		$this->assertSame( 3, $body[0]['provider'] );
	}

	/**
	 * Slots follow the plugin's working hours, default duration and step.
	 */
	public function test_slots_follow_working_hours_and_step() {
		$this->mock_http(
			array(
				'excludedDates'     => array(),
				'availableWeekDays' => array( 'monday' ),
			)
		);

		$result = $this->adapter->get_available_slots( '2026-12-07', 30, array( 'service_id' => 75 ) );

		$this->assertSame( 'appointment-refresh-date', $this->route_from( $this->requests[0]['url'] ) );
		$this->assertSame( 115, $result['total'] );
		$this->assertSame( '2026-12-07 09:00:00', $result['slots'][0]['start_time'] );
		$this->assertSame( '2026-12-07 19:00:00', $result['slots'][114]['end_time'] );
	}

	/**
	 * A zero-length excluded day blocks every slot (the live 6,463-row shape).
	 */
	public function test_zero_length_excluded_day_blocks_slots() {
		$midnight = ( new DateTimeImmutable( '2026-12-07 00:00:00', wp_timezone() ) )->getTimestamp();
		$this->mock_http(
			array(
				'excludedDates'     => array(
					array(
						'start'   => $midnight,
						'end'     => $midnight,
						'is_full' => true,
					),
				),
				'availableWeekDays' => array( 'monday' ),
			)
		);

		$result = $this->adapter->get_available_slots( '2026-12-07', 30, array( 'service_id' => 75 ) );
		$this->assertSame( 0, $result['total'] );
	}
}
