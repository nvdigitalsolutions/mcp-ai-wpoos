<?php
/**
 * Tests for the public availability route (Proposal 163 P1 / 183).
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Reservation_Service' ) ) {
	require_once dirname( __DIR__ ) . '/includes/tools/calendar-booking/class-wp-mcp-ai-reservation-service.php';
	require_once dirname( __DIR__ ) . '/includes/tools/calendar-booking/class-wp-mcp-ai-reservation-db.php';
}
if ( ! class_exists( 'WP_MCP_AI_Reservation_REST' ) ) {
	require_once dirname( __DIR__ ) . '/includes/tools/calendar-booking/class-wp-mcp-ai-reservation-rest.php';
}

/**
 * Availability route contract.
 */
class Test_WP_MCP_AI_Reservation_REST extends WP_UnitTestCase {

	/**
	 * Prepare the ledger and the route.
	 */
	public function set_up() {
		parent::set_up();
		WP_MCP_AI_Reservation_DB::maybe_create_tables();
		// register_rest_route() must run on rest_api_init; calling it directly
		// raises a WP "incorrect usage" notice that WP_UnitTestCase turns into a
		// failure (2026-12-05, the route gate was red on every PHPUnit run).
		WP_MCP_AI_Reservation_REST::init();
		do_action( 'rest_api_init' );
	}

	/**
	 * Call the handler with the given params.
	 *
	 * @param array $params Request params.
	 * @return WP_REST_Response|WP_Error
	 */
	private function request( array $params ) {
		$request = new WP_REST_Request( 'GET', '/nvoos-forge/v1/availability' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return WP_MCP_AI_Reservation_REST::get_availability( $request );
	}

	/**
	 * A date inside the booking window.
	 *
	 * @return string
	 */
	private function future_date() {
		return ( new DateTimeImmutable( 'today', new DateTimeZone( 'UTC' ) ) )->modify( '+3 days' )->format( 'Y-m-d' );
	}

	/**
	 * The route is registered under the public bridge namespace.
	 */
	public function test_route_is_registered() {
		$routes = rest_get_server()->get_routes();

		$this->assertArrayHasKey( '/nvoos-forge/v1/availability', $routes );
	}

	/**
	 * Reservation mode requires a date.
	 */
	public function test_reservation_requires_a_date() {
		$result = $this->request( array( 'mode' => 'reservation' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'missing_date', $result->get_error_code() );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * Reservation mode returns open slots and never covers.
	 */
	public function test_reservation_returns_slots_without_covers() {
		$date   = $this->future_date();
		$result = $this->request(
			array(
				'mode'      => 'reservation',
				'date'      => $date,
				'partySize' => 4,
			)
		);

		$this->assertNotWPError( $result );
		$data = $result->get_data();
		$this->assertSame( 'reservation', $data['mode'] );
		$this->assertSame( $date, $data['date'] );
		$this->assertSame( 4, $data['partySize'] );
		$this->assertIsArray( $data['slots'] );
		$this->assertArrayNotHasKey( 'covers', $data );
		$this->assertArrayNotHasKey( 'remaining', $data );
	}

	/**
	 * An out-of-range date is a 400, not a 500.
	 */
	public function test_reservation_rejects_an_out_of_range_date() {
		$result = $this->request(
			array(
				'mode' => 'reservation',
				'date' => '2000-01-01',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 400, $result->get_error_data()['status'] );
	}

	/**
	 * ECA mode requires an activity.
	 */
	public function test_eca_requires_an_activity() {
		$result = $this->request( array( 'mode' => 'eca' ) );

		$this->assertWPError( $result );
		$this->assertSame( 'missing_activity', $result->get_error_code() );
	}

	/**
	 * An unknown activity is a 404.
	 */
	public function test_eca_unknown_activity_is_404() {
		$result = $this->request(
			array(
				'mode'     => 'eca',
				'activity' => 'no-such-activity',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'eca_not_found', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
	}

	/**
	 * Capacity is aggregate-only: max, enrolled, remaining, full/waitlist.
	 */
	public function test_eca_returns_capacity_without_enrollment_records() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_eca',
				'post_status' => 'publish',
				'post_title'  => 'Robotics Club',
				'post_name'   => 'robotics-club',
			)
		);
		update_post_meta( $post_id, '_eca_max_students', 10 );
		update_post_meta( $post_id, '_eca_current_enrollment', 10 );

		$result = $this->request(
			array(
				'mode'     => 'eca',
				'activity' => 'robotics-club',
			)
		);

		$this->assertNotWPError( $result );
		$data = $result->get_data();
		$this->assertSame( 'eca', $data['mode'] );
		$this->assertSame( $post_id, $data['activity']['id'] );
		$this->assertSame( 'robotics-club', $data['activity']['slug'] );
		$this->assertSame( 10, $data['maxStudents'] );
		$this->assertSame( 10, $data['enrolled'] );
		$this->assertSame( 0, $data['remaining'] );
		$this->assertTrue( $data['full'] );
		$this->assertTrue( $data['waitlist'] );
		$this->assertArrayNotHasKey( 'students', $data );
		$this->assertArrayNotHasKey( 'enrollments', $data );
	}

	/**
	 * An unlimited ECA reports a null remaining count.
	 */
	public function test_eca_unlimited_reports_null_remaining() {
		$post_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_eca',
				'post_status' => 'publish',
				'post_name'   => 'chess-club',
			)
		);
		update_post_meta( $post_id, '_eca_max_students', 0 );

		$data = $this->request(
			array(
				'mode'     => 'eca',
				'activity' => (string) $post_id,
			)
		)->get_data();

		$this->assertNull( $data['remaining'] );
		$this->assertFalse( $data['full'] );
	}
}
