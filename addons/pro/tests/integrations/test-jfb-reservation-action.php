<?php
/**
 * Tests for the JetFormBuilder reservation action.
 *
 * @package WP_MCP_AI_Pro
 * @since 1.0.0
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

/**
 * Covers action registration, field mapping, guest-facing rejection and the
 * success context passed to other JFB actions.
 */
class Test_JFB_Reservation_Action extends WP_UnitTestCase {

	/**
	 * Load the action under test and reset the ledger.
	 */
	public function set_up(): void {
		parent::set_up();

		if ( ! class_exists( '\Jet_Form_Builder\Actions\Types\Base' ) ) {
			$this->markTestSkipped( 'JetFormBuilder is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/calendar-booking/class-wp-mcp-ai-reservation-db.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/calendar-booking/class-wp-mcp-ai-reservation-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-integration.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/integrations/jetformbuilder/class-wp-mcp-ai-jfb-action-reservation.php';

		WP_MCP_AI_Reservation_DB::maybe_create_tables();

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::HOLDS_TABLE ) ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', WP_MCP_AI_Reservation_DB::table( WP_MCP_AI_Reservation_DB::LOCKS_TABLE ) ) );

		add_filter( 'pre_wp_mail', '__return_true' );
	}

	/**
	 * Remove filters.
	 */
	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', '__return_true' );
		parent::tear_down();
	}

	/**
	 * Future date helper.
	 *
	 * @return string
	 */
	private function future_date(): string {
		return wp_date( 'Y-m-d', strtotime( '+3 days' ) );
	}

	/**
	 * Action instance with a mapped form.
	 *
	 * @return WP_MCP_AI_JFB_Action_Nvoos_Reservation
	 */
	private function action() {
		$action           = new WP_MCP_AI_JFB_Action_Nvoos_Reservation();
		$action->settings = array(
			'fields_map' => array(
				'date'       => 'f_date',
				'slot'       => 'f_slot',
				'party_size' => 'f_party',
				'name'       => 'f_name',
				'email'      => 'f_email',
				'phone'      => 'f_phone',
				'notes'      => 'f_notes',
				'occasion'   => 'f_occasion',
				'venue'      => 'f_venue',
				'consent'    => 'f_consent',
				'hold_key'   => 'f_hold_key',
				'hold_token' => 'f_hold_token',
			),
		);

		return $action;
	}

	/**
	 * Submission values for the mapped form.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function request( array $overrides = array() ): array {
		return array_merge(
			array(
				'f_date'     => $this->future_date(),
				'f_slot'     => '19:00',
				'f_party'    => '2',
				'f_name'     => 'Ada Lovelace',
				'f_email'    => 'ada-' . wp_generate_password( 8, false ) . '@example.test',
				'f_phone'    => '+1 555 0100',
				'f_notes'    => 'Window seat if possible',
				'f_occasion' => 'Anniversary',
				'f_venue'    => '',
				'f_consent'  => '1',
			),
			$overrides
		);
	}

	/**
	 * Both actions register with the JFB manager.
	 */
	public function test_actions_register_with_the_manager(): void {
		$manager = new class() {
			/**
			 * Registered action types.
			 *
			 * @var array
			 */
			public $types = array();

			/**
			 * Capture a registered action.
			 *
			 * @param object $type Action type.
			 * @return void
			 */
			public function register_action_type( $type ) {
				$this->types[] = $type;
			}
		};

		WP_MCP_AI_JFB_Integration::register_actions( $manager );

		$ids = array();
		foreach ( $manager->types as $type ) {
			$ids[] = $type->get_id();
		}

		$this->assertContains( 'nvoos_sync', $ids );
		$this->assertContains( 'nvoos_reservation', $ids );
	}

	/**
	 * A mapped submission creates a pending reservation and exposes the id.
	 */
	public function test_do_action_creates_a_reservation(): void {
		$handler = new \Jet_Form_Builder\Actions\Action_Handler();

		$this->action()->do_action( $this->request(), $handler );

		$context = $handler->get_context( 'nvoos_reservation' );
		$this->assertArrayHasKey( 'nvoos_reservation_id', $context );
		$this->assertGreaterThan( 0, $context['nvoos_reservation_id'] );
		$this->assertSame( 'pending', $context['nvoos_reservation_status'] );
		$this->assertStringContainsString( 'reservation=', $context['nvoos_cancel_url'] );

		$id = (int) $context['nvoos_reservation_id'];
		$this->assertSame( 'reservation', get_post_meta( $id, '_appointment_type', true ) );
		$this->assertSame( 'jfb', get_post_meta( $id, self::source_meta(), true ) );
		$this->assertSame( '19:00', get_post_meta( $id, '_reservation_slot', true ) );
	}

	/**
	 * A rejection aborts the submission with the service message.
	 */
	public function test_do_action_throws_on_rejection(): void {
		$this->expectException( \Jet_Form_Builder\Exceptions\Action_Exception::class );
		$this->expectExceptionMessage( 'Please accept the reservation and privacy terms.' );

		$handler = new \Jet_Form_Builder\Actions\Action_Handler();
		$this->action()->do_action( $this->request( array( 'f_consent' => '' ) ), $handler );
	}

	/**
	 * Unmapped optional fields are simply absent, not empty strings from other
	 * request keys.
	 */
	public function test_unmapped_fields_are_ignored(): void {
		$action           = new WP_MCP_AI_JFB_Action_Nvoos_Reservation();
		$action->settings = array(
			'fields_map' => array(
				'date'    => 'f_date',
				'slot'    => 'f_slot',
				'name'    => 'f_name',
				'email'   => 'f_email',
				'consent' => 'f_consent',
			),
		);

		$handler = new \Jet_Form_Builder\Actions\Action_Handler();
		$action->do_action(
			array(
				'f_date'    => $this->future_date(),
				'f_slot'    => '20:00',
				'f_name'    => 'Grace Hopper',
				'f_email'   => 'grace-' . wp_generate_password( 8, false ) . '@example.test',
				'f_consent' => 'on',
				// Not mapped: must not leak into notes/occasion.
				'f_notes'   => 'ignored',
			),
			$handler
		);

		$context = $handler->get_context( 'nvoos_reservation' );
		$id      = (int) $context['nvoos_reservation_id'];
		$this->assertSame( '', get_post_meta( $id, '_notes', true ) );
		$this->assertSame( 1, (int) get_post_meta( $id, '_party_size', true ) );
	}

	/**
	 * Source meta key used by the service.
	 *
	 * @return string
	 */
	private static function source_meta(): string {
		return '_reservation_source';
	}
}
