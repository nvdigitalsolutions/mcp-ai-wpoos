<?php
/**
 * Do-not-disturb tests (Proposal 194, P1-D).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * DND store and gate integration.
 */
class Test_CRM_DND extends WP_UnitTestCase {

	/**
	 * Lead post ID.
	 *
	 * @var int
	 */
	private $lead_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-codes.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-engine.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-audit.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-suppression.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-message-log.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/compliance/class-wp-mcp-ai-crm-dnd.php';

		if ( ! class_exists( '\Nvoos\Core\Domain\Crm\DndState' ) ) {
			$this->markTestSkipped( 'lib/core is not autoloaded in this environment.' );
		}

		$this->lead_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Jane Smith',
			)
		);
		update_post_meta( $this->lead_id, 'email', 'jane@acme.test' );

		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION );
		delete_option( 'wp_mcp_ai_crm_dnc_list' );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::VERSION_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		update_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION, array( 'settings_profile' => 'legacy' ), false );
		WP_MCP_AI_CRM_Pre_Send_Gate::flush_cache();
		WP_MCP_AI_CRM_Engine::flush_settings_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION );
		delete_option( 'wp_mcp_ai_crm_dnc_list' );
		delete_option( WP_MCP_AI_CRM_Pre_Send_Gate::VERSION_OPTION );
		delete_option( WP_MCP_AI_CRM_Suppression::INIT_OPTION );
		delete_option( WP_MCP_AI_CRM_Engine::SETTINGS_OPTION );
		delete_post_meta( $this->lead_id, WP_MCP_AI_CRM_DND::META_KEY );
		WP_MCP_AI_CRM_Pre_Send_Gate::flush_cache();
		WP_MCP_AI_CRM_Engine::flush_settings_cache();
		parent::tearDown();
	}

	/**
	 * Build a valid email payload.
	 *
	 * @param array $overrides Overrides.
	 * @return array
	 */
	private function payload( array $overrides = array() ) {
		return array_merge(
			array(
				'lead_id' => $this->lead_id,
				'channel' => 'email',
				'kind'    => 'one_off',
				'to'      => 'jane@acme.test',
				'subject' => 'Your booking page',
				'body'    => 'Jane, I noticed the contact page still asks people to call. Is that intentional?',
				'step'    => 0,
			),
			$overrides
		);
	}

	/**
	 * Assert the gate is blocked with a reason code.
	 *
	 * @param array  $payload Payload.
	 * @param string $code    Reason code.
	 */
	private function assertBlockedWith( array $payload, $code ) {
		$result = WP_MCP_AI_CRM_Pre_Send_Gate::check( $payload );

		$this->assertWPError( $result );

		$data = $result->get_error_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'codes', $data );
		$this->assertContains( $code, $data['codes'] );
	}

	/**
	 * No record is the normal state: it is clear, not unknown.
	 */
	public function test_a_missing_record_is_clear() {
		$state = WP_MCP_AI_CRM_DND::status_for( $this->lead_id );

		$this->assertTrue( $state->isClear() );
		$this->assertFalse( $state->blocksOutbound( 'email' ) );
	}

	/**
	 * A global block stops outbound and is audited.
	 */
	public function test_a_global_block_stops_email() {
		$store = new WP_MCP_AI_CRM_DND();
		$store->save(
			$this->lead_id,
			\Nvoos\Core\Domain\Crm\DndState::blocked( 'global', 'both', array(), 'customer_request' )
		);

		$stored = WP_MCP_AI_CRM_DND::status_for( $this->lead_id );

		$this->assertTrue( $stored->isBlocked() );
		$this->assertTrue( $stored->blocksOutbound( 'email' ) );

		$this->assertBlockedWith( $this->payload(), WP_MCP_AI_CRM_Pre_Send_Gate::REASON_DND_BLOCKED );
	}

	/**
	 * A channel block only stops the named channel.
	 */
	public function test_a_channel_block_only_stops_that_channel() {
		$store = new WP_MCP_AI_CRM_DND();
		$store->save(
			$this->lead_id,
			\Nvoos\Core\Domain\Crm\DndState::blocked( 'channel', 'both', array( 'sms' ), 'manual' )
		);

		$this->assertTrue(
			WP_MCP_AI_CRM_Pre_Send_Gate::check( $this->payload() )
		);

		$this->assertBlockedWith(
			$this->payload(
				array(
					'channel' => 'sms',
					'to'      => '+15550001111',
					'body'    => 'Quick reminder about your booking.',
				)
			),
			WP_MCP_AI_CRM_Pre_Send_Gate::REASON_DND_BLOCKED
		);
	}

	/**
	 * Unknown fails closed under strict.
	 */
	public function test_unknown_blocks_under_strict() {
		// Unknown is a stored record that cannot be read, not a missing record:
		// a missing record is clear (test_a_missing_record_is_clear).
		update_post_meta( $this->lead_id, WP_MCP_AI_CRM_DND::META_KEY, 'not-json' );

		update_option( WP_MCP_AI_CRM_Pre_Send_Gate::OPTION, array( 'settings_profile' => 'strict' ), false );
		WP_MCP_AI_CRM_Pre_Send_Gate::flush_cache();

		$this->assertBlockedWith( $this->payload(), WP_MCP_AI_CRM_Pre_Send_Gate::REASON_DND_UNKNOWN );
	}

	/**
	 * Unknown warns under legacy.
	 */
	public function test_unknown_warns_under_legacy() {
		update_post_meta( $this->lead_id, WP_MCP_AI_CRM_DND::META_KEY, 'not-json' );

		$result = WP_MCP_AI_CRM_Pre_Send_Gate::check( $this->payload() );
		$method = new ReflectionMethod( WP_MCP_AI_CRM_Pre_Send_Gate::class, 'evaluate' );
		$method->setAccessible( true );
		$data = $method->invoke( null, $this->payload() );

		$this->assertTrue( $result );
		$this->assertContains(
			WP_MCP_AI_CRM_Pre_Send_Gate::REASON_DND_UNKNOWN,
			array_column( $data['warnings'], 'code' )
		);
	}

	/**
	 * An inbound block allows outbound but stops auto-replies.
	 */
	public function test_an_inbound_block_allows_outbound() {
		$store = new WP_MCP_AI_CRM_DND();
		$store->save(
			$this->lead_id,
			\Nvoos\Core\Domain\Crm\DndState::blocked( 'global', 'inbound', array(), 'customer_request' )
		);

		$stored = WP_MCP_AI_CRM_DND::status_for( $this->lead_id );

		$this->assertTrue( $stored->blocksInbound() );
		$this->assertFalse( $stored->blocksOutbound( 'email' ) );
		$this->assertTrue( WP_MCP_AI_CRM_Pre_Send_Gate::check( $this->payload() ) );
	}

	/**
	 * A malformed record is unknown, not clear.
	 */
	public function test_a_malformed_record_is_unknown() {
		update_post_meta( $this->lead_id, WP_MCP_AI_CRM_DND::META_KEY, 'not-json' );

		$this->assertTrue( WP_MCP_AI_CRM_DND::status_for( $this->lead_id )->isUnknown() );
	}
}
