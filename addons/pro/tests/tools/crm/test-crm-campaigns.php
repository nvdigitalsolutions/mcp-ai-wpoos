<?php
/**
 * Tests for CRM segments and campaigns (Proposal 194, P0-C).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Segment store, campaign store and tool wrapper tests.
 */
class Test_CRM_Campaigns extends WP_UnitTestCase {

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Subscriber user id.
	 *
	 * @var int
	 */
	private $subscriber_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\SegmentStoreInterface' ) ) {
			$this->markTestSkipped( 'The shared lib/core segment contract is not loaded.' );
		}

		if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\CampaignStoreInterface' ) ) {
			$this->markTestSkipped( 'The shared lib/core campaign contract is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-segment-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-store.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-segment.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-manage-crm-campaign.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-tool-get-crm-campaign-performance.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/campaigns/class-wp-mcp-ai-crm-campaign-runner.php';

		update_option( 'wp_mcp_ai_settings', array( 'enable_crm_toolkit' => true ) );
		delete_option( WP_MCP_AI_CRM_Segment_Store::OPTION );

		if ( ! post_type_exists( 'mcp_ai_lead' ) ) {
			register_post_type( 'mcp_ai_lead', array( 'public' => false ) );
		}

		if ( ! post_type_exists( 'mcp_ai_deal' ) ) {
			register_post_type( 'mcp_ai_deal', array( 'public' => false ) );
		}

		if ( ! post_type_exists( 'mcp_ai_crm_activity' ) ) {
			register_post_type( 'mcp_ai_crm_activity', array( 'public' => false ) );
		}

		WP_MCP_AI_CRM_Campaign_Store::register_post_type();

		$this->admin_id      = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->subscriber_id = $this->factory->user->create( array( 'role' => 'subscriber' ) );
	}

	/**
	 * Create a lead.
	 *
	 * @param array $meta Lead meta.
	 * @return int
	 */
	private function lead( array $meta = array() ) {
		$id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Lead ' . wp_rand(),
			)
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * A valid high-score rule.
	 *
	 * @return array
	 */
	private function high_score_rule() {
		return array(
			'match'  => 'all',
			'groups' => array(
				array(
					'match'      => 'all',
					'conditions' => array(
						array(
							'field'    => 'lead_score',
							'operator' => 'gte',
							'value'    => 50,
						),
					),
				),
			),
		);
	}

	/**
	 * Load the engine files the consent check needs.
	 *
	 * @return void
	 */
	private function require_engine() {
		$files = array(
			'class-wp-mcp-ai-crm-engine.php',
			'class-wp-mcp-ai-crm-codes.php',
			'class-wp-mcp-ai-crm-consent.php',
		);

		foreach ( $files as $file ) {
			$path = WP_MCP_AI_PRO_PATH . 'includes/tools/crm/' . $file;

			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}
	}

	/**
	 * Segment save, get, list and delete round-trip.
	 */
	public function test_segment_save_get_list_delete() {
		$store = new WP_MCP_AI_CRM_Segment_Store();

		$saved = $store->saveSegment(
			array(
				'id'   => 'hot-leads',
				'name' => 'Hot leads',
				'rule' => $this->high_score_rule(),
			)
		);

		$this->assertIsArray( $saved );
		$this->assertSame( 'hot-leads', $saved['id'] );
		$this->assertSame( 'all', $saved['rule']['match'] );

		$this->assertSame( 'hot-leads', $store->getSegment( 'hot-leads' )['id'] );
		$this->assertCount( 1, $store->listSegments() );

		$this->assertTrue( $store->deleteSegment( 'hot-leads' ) );
		$this->assertNull( $store->getSegment( 'hot-leads' ) );
		$this->assertFalse( $store->deleteSegment( 'hot-leads' ) );
	}

	/**
	 * A segment with an empty rule is rejected.
	 */
	public function test_segment_refuses_an_empty_rule() {
		$store = new WP_MCP_AI_CRM_Segment_Store();

		$this->assertNull(
			$store->saveSegment(
				array(
					'id'   => 'everyone',
					'name' => 'Everyone',
					'rule' => array(
						'match'  => 'all',
						'groups' => array(),
					),
				)
			)
		);
	}

	/**
	 * Preview counts the leads matching the rule.
	 */
	public function test_preview_counts_matching_leads() {
		$this->lead(
			array(
				'lead_score'      => 80,
				'lifecycle_stage' => 'lead',
			)
		);
		$this->lead(
			array(
				'lead_score'      => 20,
				'lifecycle_stage' => 'lead',
			)
		);
		$this->lead(
			array(
				'lead_score'      => 90,
				'lifecycle_stage' => 'customer',
			)
		);

		$store = new WP_MCP_AI_CRM_Segment_Store();
		$store->saveSegment(
			array(
				'id'   => 'hot',
				'name' => 'Hot',
				'rule' => $this->high_score_rule(),
			)
		);

		$preview = $store->previewSegment( 'hot', 5, 50 );

		$this->assertSame( 2, $preview['count'] );
		$this->assertSame( 3, $preview['scanned'] );
		$this->assertFalse( $preview['truncated'] );
		$this->assertCount( 2, $preview['sample'] );
	}

	/**
	 * Preview reports when the scan was truncated.
	 */
	public function test_preview_reports_a_truncated_scan() {
		$this->lead( array( 'lead_score' => 80 ) );
		$this->lead( array( 'lead_score' => 80 ) );
		$this->lead( array( 'lead_score' => 80 ) );

		$store = new WP_MCP_AI_CRM_Segment_Store();
		$store->saveSegment(
			array(
				'id'   => 'hot',
				'name' => 'Hot',
				'rule' => $this->high_score_rule(),
			)
		);

		$preview = $store->previewSegment( 'hot', 5, 2 );

		$this->assertSame( 2, $preview['scanned'] );
		$this->assertTrue( $preview['truncated'] );
	}

	/**
	 * Deal stage and recency fields feed the preview.
	 */
	public function test_deal_stage_and_recency_fields() {
		$lead_id = $this->lead(
			array(
				'lead_score' => 80,
				'timezone'   => 'Europe/Rome',
			)
		);

		$deal_id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_deal',
				'post_status' => 'publish',
				'post_title'  => 'Deal',
			)
		);
		update_post_meta( $deal_id, 'lead_id', $lead_id );
		update_post_meta( $deal_id, 'deal_stage', 'proposal' );

		$store = new WP_MCP_AI_CRM_Segment_Store();
		$store->saveSegment(
			array(
				'id'   => 'proposal',
				'name' => 'Proposal',
				'rule' => array(
					'match'  => 'all',
					'groups' => array(
						array(
							'match'      => 'all',
							'conditions' => array(
								array(
									'field'    => 'pipeline_stage',
									'operator' => 'equals',
									'value'    => 'proposal',
								),
							),
						),
					),
				),
			)
		);

		$preview = $store->previewSegment( 'proposal', 1, 50 );

		$this->assertSame( 1, $preview['count'] );
		$this->assertSame( 'proposal', $preview['sample'][0]['pipeline_stage'] );
		$this->assertSame( 'Europe/Rome', $preview['sample'][0]['timezone'] );
	}

	/**
	 * A snapshot records the segment's rule hash.
	 */
	public function test_snapshot_records_the_rule_hash() {
		$this->lead( array( 'lead_score' => 80 ) );

		$store = new WP_MCP_AI_CRM_Segment_Store();
		$store->saveSegment(
			array(
				'id'   => 'hot',
				'name' => 'Hot',
				'rule' => $this->high_score_rule(),
			)
		);

		$snapshot = $store->snapshotSegment( 'hot', 5, 50 );

		$this->assertNotNull( $snapshot );
		$this->assertSame( 'hot', $snapshot->segmentId ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Snapshot value object comes from lib/core (camelCase).
		$this->assertSame( 1, $snapshot->count );
		$this->assertSame( 64, strlen( $snapshot->ruleHash ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Snapshot value object comes from lib/core (camelCase).

		$ids = $store->matching_ids( 'hot', 50 );
		$this->assertCount( 1, $ids );
		$this->assertSame( $snapshot->count, count( $ids ) );
	}

	/**
	 * Campaign save and lifecycle transitions.
	 */
	public function test_campaign_save_and_lifecycle() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();

		$saved = $store->saveCampaign(
			array(
				'id'       => 'spring',
				'name'     => 'Spring launch',
				'channels' => array( 'email' ),
			)
		);

		$this->assertIsArray( $saved );
		$this->assertSame( 'draft', $saved['status'] );

		$scheduled = $store->transitionCampaign( 'spring', 'scheduled' );
		$this->assertSame( 'scheduled', $scheduled['status'] );

		$running = $store->transitionCampaign( 'spring', 'running' );
		$this->assertSame( 'running', $running['status'] );

		$done = $store->transitionCampaign( 'spring', 'completed' );
		$this->assertSame( 'completed', $done['status'] );
	}

	/**
	 * A cached id for a deleted campaign is re-resolved, not reused.
	 */
	public function test_cached_id_for_a_deleted_campaign_is_re_resolved() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();
		$saved = $store->saveCampaign(
			array(
				'id'       => 'zombie',
				'name'     => 'Zombie',
				'channels' => array( 'email' ),
			)
		);

		$old_id = (int) $saved['post_id'];
		$stale  = get_post( $old_id );

		wp_delete_post( $old_id, true );

		// Simulate a persistent worker still holding the deleted object.
		wp_cache_set( $old_id, $stale, 'posts' );

		$again = $store->saveCampaign(
			array(
				'id'       => 'zombie',
				'name'     => 'Zombie again',
				'channels' => array( 'email' ),
			)
		);

		$this->assertIsArray( $again );
		$this->assertSame( 'Zombie again', $again['name'] );
	}

	/**
	 * The runner dispatches to the frozen audience only.
	 */
	public function test_runner_sends_to_the_frozen_audience() {
		$this->require_engine();

		$lead_a = $this->lead(
			array(
				'lead_score' => 80,
				'email'      => 'a@example.test',
			)
		);
		$lead_b = $this->lead(
			array(
				'lead_score' => 90,
				'email'      => 'b@example.test',
			)
		);

		WP_MCP_AI_CRM_Consent::record( $lead_a, 'email' );
		WP_MCP_AI_CRM_Consent::record( $lead_b, 'email' );

		$segments = new WP_MCP_AI_CRM_Segment_Store();
		$segments->saveSegment(
			array(
				'id'   => 'hot',
				'name' => 'Hot',
				'rule' => $this->high_score_rule(),
			)
		);

		$campaigns = new WP_MCP_AI_CRM_Campaign_Store();
		$campaigns->saveCampaign(
			array(
				'id'         => 'spring',
				'name'       => 'Spring',
				'segment_id' => 'hot',
				'channels'   => array( 'email' ),
				'subject'    => 'Hello',
				'body'       => 'Body',
			)
		);
		$campaigns->transitionCampaign( 'spring', 'scheduled' );

		$calls = array();
		add_filter(
			'wp_mcp_ai_crm_campaign_dispatch',
			static function ( $pre, $channel, $arguments ) use ( &$calls ) {
				$calls[] = array( $channel, $arguments['lead_id'] );

				return array( 'success' => true );
			},
			10,
			3
		);

		$summary = ( new WP_MCP_AI_CRM_Campaign_Runner( $campaigns, $segments ) )->run( 'spring' );

		remove_all_filters( 'wp_mcp_ai_crm_campaign_dispatch' );

		$this->assertIsArray( $summary );
		$this->assertSame( 2, $summary['sent'], wp_json_encode( $summary ) );
		$this->assertCount( 2, $calls );
		$this->assertSame( 'completed', $campaigns->getCampaign( 'spring' )['status'] );
		$this->assertSame( 2, $campaigns->performance( 'spring' )['sent'] );
		$this->assertContains( $lead_a, array_column( $calls, 1 ) );
		$this->assertContains( $lead_b, array_column( $calls, 1 ) );
	}

	/**
	 * The runner skips recipients who have not consented.
	 */
	public function test_runner_skips_recipients_without_consent() {
		$this->require_engine();

		$this->lead(
			array(
				'lead_score' => 80,
				'phone'      => '+15550001111',
			)
		);

		$segments = new WP_MCP_AI_CRM_Segment_Store();
		$segments->saveSegment(
			array(
				'id'   => 'hot',
				'name' => 'Hot',
				'rule' => $this->high_score_rule(),
			)
		);

		$campaigns = new WP_MCP_AI_CRM_Campaign_Store();
		$campaigns->saveCampaign(
			array(
				'id'         => 'sms-campaign',
				'name'       => 'SMS',
				'segment_id' => 'hot',
				'channels'   => array( 'sms' ),
				'body'       => 'Body',
			)
		);
		$campaigns->transitionCampaign( 'sms-campaign', 'scheduled' );

		$sent = false;
		add_filter(
			'wp_mcp_ai_crm_campaign_dispatch',
			static function () use ( &$sent ) {
				$sent = true;

				return array( 'success' => true );
			}
		);

		$summary = ( new WP_MCP_AI_CRM_Campaign_Runner( $campaigns, $segments ) )->run( 'sms-campaign' );

		remove_all_filters( 'wp_mcp_ai_crm_campaign_dispatch' );

		$this->assertIsArray( $summary );
		$this->assertSame( 0, $summary['sent'] );
		$this->assertSame( 1, $summary['skipped'] );
		$this->assertArrayHasKey( 'consent_required', $summary['skip_reasons'] );
		$this->assertFalse( $sent );
	}

	/**
	 * The runner refuses a campaign that is still a draft.
	 */
	public function test_runner_refuses_a_draft() {
		$this->require_engine();

		$campaigns = new WP_MCP_AI_CRM_Campaign_Store();
		$campaigns->saveCampaign(
			array(
				'id'       => 'draft',
				'name'     => 'Draft',
				'channels' => array( 'email' ),
				'subject'  => 'Hi',
				'body'     => 'Body',
			)
		);

		$result = ( new WP_MCP_AI_CRM_Campaign_Runner( $campaigns, new WP_MCP_AI_CRM_Segment_Store() ) )->run( 'draft' );

		$this->assertWPError( $result );
		$this->assertSame( 'campaign_not_runnable', $result->get_error_code() );
	}

	/**
	 * An illegal campaign transition is rejected.
	 */
	public function test_campaign_refuses_an_illegal_transition() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();

		$store->saveCampaign(
			array(
				'id'       => 'done',
				'name'     => 'Done',
				'channels' => array( 'email' ),
			)
		);
		$store->transitionCampaign( 'done', 'cancelled' );

		$this->expectException( InvalidArgumentException::class );
		$store->transitionCampaign( 'done', 'running' );
	}

	/**
	 * Campaign snapshot exposes its counters.
	 */
	public function test_campaign_snapshot_and_counters() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();

		$store->saveCampaign(
			array(
				'id'       => 'spring',
				'name'     => 'Spring',
				'channels' => array( 'email', 'sms' ),
			)
		);

		$rule = \Nvoos\Core\Domain\Crm\SegmentRule::fromArray( $this->high_score_rule() );
		$snap = \Nvoos\Core\Domain\Crm\AudienceSnapshot::fromRule(
			'hot',
			$rule,
			array(
				'count'     => 2,
				'sample'    => array(),
				'scanned'   => 2,
				'truncated' => false,
			)
		);

		$this->assertTrue( $store->storeSnapshot( 'spring', $snap, array( 101, 102 ) ) );
		$this->assertSame( 2, $store->performance( 'spring' )['audience_count'] );

		$store->recordResult(
			'spring',
			array(
				'recipient_id' => 101,
				'channel'      => 'email',
				'outcome'      => 'sent',
			)
		);
		$store->recordResult(
			'spring',
			array(
				'recipient_id' => 102,
				'channel'      => 'email',
				'outcome'      => 'skipped',
				'reason'       => 'do_not_contact',
			)
		);

		$performance = $store->performance( 'spring' );

		$this->assertSame( 1, $performance['sent'] );
		$this->assertSame( 1, $performance['skipped'] );
		$this->assertSame( 1, $performance['by_channel']['email']['sent'] );
		$this->assertNotEmpty( $performance['last_run_at'] );
	}

	/**
	 * The segment tool requires edit_posts.
	 */
	public function test_segment_tool_requires_edit_posts() {
		$tool = new WP_MCP_AI_Tool_Manage_Crm_Segment();

		wp_set_current_user( $this->subscriber_id );

		$result = $tool->execute( array( 'action' => 'list' ), array( 'user_id' => $this->subscriber_id ) );

		$this->assertWPError( $result );
		$this->assertSame( 'forbidden', $result->get_error_code() );
	}

	/**
	 * The segment tool saves and previews.
	 */
	public function test_segment_tool_saves_and_previews() {
		$this->lead( array( 'lead_score' => 80 ) );

		wp_set_current_user( $this->admin_id );

		$tool = new WP_MCP_AI_Tool_Manage_Crm_Segment();

		$saved = $tool->execute(
			array(
				'action'     => 'save',
				'id'         => 'hot',
				'name'       => 'Hot',
				'conditions' => array(
					array(
						'field'    => 'lead_score',
						'operator' => 'gte',
						'value'    => 50,
					),
				),
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $saved );
		$this->assertTrue( $saved['success'] );

		$preview = $tool->execute(
			array(
				'action' => 'preview',
				'id'     => 'hot',
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $preview );
		$this->assertSame( 1, $preview['data']['count'] );
	}

	/**
	 * The campaign tool records transitions.
	 */
	public function test_campaign_tool_records_transitions() {
		wp_set_current_user( $this->admin_id );

		$tool = new WP_MCP_AI_Tool_Manage_Crm_Campaign();

		$saved = $tool->execute(
			array(
				'action'   => 'save',
				'id'       => 'spring',
				'name'     => 'Spring',
				'channels' => array( 'email' ),
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $saved );
		$this->assertTrue( $saved['success'] );

		$moved = $tool->execute(
			array(
				'action' => 'transition',
				'id'     => 'spring',
				'to'     => 'scheduled',
			),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $moved );
		$this->assertSame( 'scheduled', $moved['data']['campaign']['status'] );
	}

	/**
	 * The performance tool reads the campaign snapshot.
	 */
	public function test_performance_tool_reads_the_snapshot() {
		$store = new WP_MCP_AI_CRM_Campaign_Store();
		$store->saveCampaign(
			array(
				'id'       => 'spring',
				'name'     => 'Spring',
				'channels' => array( 'email' ),
			)
		);

		$rule = \Nvoos\Core\Domain\Crm\SegmentRule::fromArray( $this->high_score_rule() );
		$snap = \Nvoos\Core\Domain\Crm\AudienceSnapshot::fromRule(
			'hot',
			$rule,
			array(
				'count'     => 1,
				'sample'    => array(),
				'scanned'   => 1,
				'truncated' => false,
			)
		);
		$store->storeSnapshot( 'spring', $snap, array( 101 ) );

		wp_set_current_user( $this->admin_id );

		$tool = new WP_MCP_AI_Tool_Get_Crm_Campaign_Performance();

		$result = $tool->execute(
			array( 'campaign_id' => 'spring' ),
			array( 'user_id' => $this->admin_id )
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertSame( 1, $result['data']['snapshot']['count'] );
		$this->assertSame( 1, $result['data']['performance']['audience_count'] );
	}
}
