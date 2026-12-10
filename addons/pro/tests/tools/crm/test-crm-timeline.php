<?php
/**
 * Tests for the unified contact timeline (Proposal 194, P0-A).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Timeline source and tool tests.
 */
class Test_CRM_Timeline extends WP_UnitTestCase {

	/**
	 * Lead id.
	 *
	 * @var int
	 */
	private $lead_id;

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\TimelineSourceInterface' ) ) {
			$this->markTestSkipped( 'The shared lib/core timeline engine is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-message-log.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/timeline/class-wp-mcp-ai-crm-timeline-sources.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/timeline/class-wp-mcp-ai-tool-get-contact-timeline.php';

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ) );

		if ( ! post_type_exists( 'mcp_ai_crm_activity' ) ) {
			register_post_type( 'mcp_ai_crm_activity', array( 'public' => false ) );
		}

		if ( ! post_type_exists( 'mcp_ai_deal' ) ) {
			register_post_type( 'mcp_ai_deal', array( 'public' => false ) );
		}

		WP_MCP_AI_CRM_Message_Log::register_post_type();

		$this->admin_id = $this->factory->user->create( array( 'role' => 'administrator' ) );

		$this->lead_id = $this->factory->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
				'post_title'  => 'Jane Smith',
			)
		);
	}

	/**
	 * Create an activity.
	 *
	 * @param string $type Activity type.
	 * @param int    $age  Age in seconds.
	 * @return int
	 */
	private function activity( $type, $age = 3600 ) {
		$when = gmdate( 'Y-m-d H:i:s', time() - $age );

		return $this->factory->post->create(
			array(
				'post_type'     => 'mcp_ai_crm_activity',
				'post_status'   => 'publish',
				'post_title'    => 'Activity ' . $type,
				'post_content'  => 'Activity body.',
				'post_date'     => $when,
				'post_date_gmt' => $when,
			)
		);
	}

	/**
	 * Create a deal with one stage transition.
	 *
	 * @param int $age Age in seconds.
	 * @return int
	 */
	private function deal_with_stage( $age = 7200 ) {
		$deal_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_deal',
				'post_status' => 'publish',
				'post_title'  => 'Acme retainer',
			)
		);

		update_post_meta( $deal_id, 'lead_id', $this->lead_id );
		update_post_meta(
			$deal_id,
			'stage_history',
			array(
				array(
					'from'   => 'new',
					'to'     => 'qualified',
					'at'     => gmdate( 'c', time() - $age ),
					'source' => 'tool',
				),
			)
		);

		return $deal_id;
	}

	/**
	 * Log an inbound message.
	 *
	 * @param int $age Age in seconds.
	 * @return int
	 */
	private function message( $age = 1800 ) {
		$post_id = WP_MCP_AI_CRM_Message_Log::log(
			array(
				'message_id' => 'msg-' . $age,
				'channel'    => 'email',
				'contact_id' => $this->lead_id,
				'subject'    => 'Re: booking page',
				'body'       => 'Yes, that is intentional.',
				'source'     => 'test',
			)
		);

		$when = gmdate( 'Y-m-d H:i:s', time() - $age );

		wp_update_post(
			array(
				'ID'            => $post_id,
				'post_date'     => $when,
				'post_date_gmt' => $when,
			)
		);

		update_post_meta( $post_id, '_logged_at', $when );

		return $post_id;
	}

	/**
	 * The tool merges activity, message and stage entries.
	 */
	public function test_it_merges_activity_message_and_stage() {
		$activity_id = $this->activity( 'call' );
		update_post_meta( $activity_id, 'activity_type', 'call' );
		update_post_meta( $activity_id, 'related_id', $this->lead_id );
		update_post_meta( $activity_id, 'related_type', 'lead' );

		$this->message();
		$this->deal_with_stage();

		$tool   = new WP_MCP_AI_Tool_Get_Contact_Timeline();
		$result = $tool->execute(
			array(
				'contact_id' => $this->lead_id,
				'limit'      => 50,
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertTrue( $result['success'] );
		$this->assertSame( $this->lead_id, $result['data']['contact_id'] );

		$types = wp_list_pluck( $result['data']['entries'], 'type' );
		$this->assertContains( 'call', $types );
		$this->assertContains( 'email', $types );
		$this->assertContains( 'stage', $types );

		$this->assertArrayHasKey( 'activity', $result['data']['source_counts'] );
		$this->assertArrayHasKey( 'message', $result['data']['source_counts'] );
		$this->assertArrayHasKey( 'stage', $result['data']['source_counts'] );
	}

	/**
	 * The type filter narrows the merged page.
	 */
	public function test_it_filters_by_type() {
		$activity_id = $this->activity( 'call' );
		update_post_meta( $activity_id, 'activity_type', 'call' );
		update_post_meta( $activity_id, 'related_id', $this->lead_id );
		update_post_meta( $activity_id, 'related_type', 'lead' );

		$this->message();
		$this->deal_with_stage();

		$tool   = new WP_MCP_AI_Tool_Get_Contact_Timeline();
		$result = $tool->execute(
			array(
				'contact_id' => $this->lead_id,
				'types'      => array( 'stage' ),
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertTrue( $result['success'] );
		$this->assertNotEmpty( $result['data']['entries'] );

		foreach ( $result['data']['entries'] as $entry ) {
			$this->assertSame( 'stage', $entry['type'] );
		}
	}

	/**
	 * The cursor returns the next page.
	 */
	public function test_it_paginates() {
		foreach ( array( 9000, 8000, 7000 ) as $age ) {
			$activity_id = $this->activity( 'note', $age );
			update_post_meta( $activity_id, 'activity_type', 'note' );
			update_post_meta( $activity_id, 'related_id', $this->lead_id );
			update_post_meta( $activity_id, 'related_type', 'lead' );
		}

		$tool = new WP_MCP_AI_Tool_Get_Contact_Timeline();

		$first = $tool->execute(
			array(
				'contact_id' => $this->lead_id,
				'limit'      => 1,
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertTrue( $first['success'] );
		$this->assertCount( 1, $first['data']['entries'] );
		$this->assertNotNull( $first['data']['next_cursor'] );

		$second = $tool->execute(
			array(
				'contact_id' => $this->lead_id,
				'limit'      => 1,
				'cursor'     => $first['data']['next_cursor'],
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertTrue( $second['success'] );
		$this->assertCount( 1, $second['data']['entries'] );
		$this->assertNotSame(
			$first['data']['entries'][0]['source_id'],
			$second['data']['entries'][0]['source_id']
		);
	}

	/**
	 * A contact id is required.
	 */
	public function test_it_requires_a_valid_contact() {
		$tool   = new WP_MCP_AI_Tool_Get_Contact_Timeline();
		$result = $tool->execute( array( 'contact_id' => 0 ), array( 'user_id' => $this->admin_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_contact', $result->get_error_code() );
	}
}
