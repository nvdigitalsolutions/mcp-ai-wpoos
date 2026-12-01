<?php
/**
 * Tests for WP_MCP_AI_Pro_Schedule_Manager.
 *
 * Covers:
 * - Creating task, workflow, assistant_run, and channel_broadcast schedules
 * - Validation (missing hook, past timestamp, invalid interval)
 * - Validation of channel_broadcast config (missing message, channels, credentials)
 * - Enabling/disabling schedules
 * - Execution history recording
 * - Run-history ring buffer
 * - Retry counting on failure dispatch
 * - Deleting schedules clears WP cron and history
 * - notify_channels field stored and retrieved
 * - notify_email multi-recipient lists (comma/semicolon separated) on create
 *   and update, with per-address Symfony validation
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// Guard: only run if Pro addon is present.
if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
	return;
}

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-schedule-manager.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/services/class-wp-mcp-ai-result-delivery-service.php';

/**
 * Test suite for Pro Schedule Manager.
 */
class Test_Pro_Schedule_Manager extends WP_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		_set_cron_array( array() );
		delete_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION );
		delete_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION );

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
	}

	/**
	 * Assistant runs get a finite default budget so the host does not kill the
	 * worker without a terminal run record.
	 */
	public function test_assistant_run_gets_a_default_dispatch_timeout() {
		$method = new ReflectionMethod( WP_MCP_AI_Pro_Schedule_Manager::class, 'get_dispatch_timeout' );
		$method->setAccessible( true );

		$this->assertSame(
			WP_MCP_AI_Pro_Schedule_Manager::RUN_STALE_AFTER,
			$method->invoke( null, array(), WP_MCP_AI_Pro_Schedule_Manager::TYPE_ASSISTANT_RUN )
		);
		$this->assertSame( 0, $method->invoke( null, array(), WP_MCP_AI_Pro_Schedule_Manager::TYPE_TASK ) );
		$this->assertSame(
			120,
			$method->invoke( null, array( 'timeout' => 120 ), WP_MCP_AI_Pro_Schedule_Manager::TYPE_ASSISTANT_RUN )
		);
	}

	/**
	 * Sites can raise or disable the assistant-run default.
	 */
	public function test_assistant_run_timeout_is_filterable() {
		$method = new ReflectionMethod( WP_MCP_AI_Pro_Schedule_Manager::class, 'get_dispatch_timeout' );
		$method->setAccessible( true );

		$filter = static function () {
			return 1800;
		};
		add_filter( 'wp_mcp_ai_pro_schedule_assistant_run_timeout', $filter );

		$value = $method->invoke( null, array(), WP_MCP_AI_Pro_Schedule_Manager::TYPE_ASSISTANT_RUN );

		remove_filter( 'wp_mcp_ai_pro_schedule_assistant_run_timeout', $filter );

		$this->assertSame( 1800, $value );
	}

	/**
	 * Workflow digests enrich item titles with budget, contract type, and
	 * recency so delivered reports show decision-driving job details instead
	 * of bare titles.
	 */
	public function test_build_result_envelope_workflow_items_carry_details() {
		$schedule   = array(
			'name'          => 'Upwork scan',
			'schedule_type' => 'workflow',
		);
		$action_log = array(
			'steps' => array(
				array(
					'tool_slug' => 'search_upwork_jobs',
					'label'     => 'Search for new matching jobs',
					'duration'  => 0.94,
					'result'    => array(
						'success'     => true,
						'mode'        => 'fallback',
						'total_count' => 2,
						'count'       => 2,
						'notice'      => 'Results obtained via web search.',
						'jobs'        => array(
							array(
								'title'     => 'WordPress Developer needed',
								'url'       => 'https://www.upwork.com/jobs/wordpress-developer_~01abc/',
								'job_type'  => 'fixed',
								'budget'    => 120.0,
								'published' => '2 days ago',
							),
							array(
								'title'     => 'API integration specialist',
								'url'       => 'https://remoteok.com/api-jobs',
								'job_type'  => 'hourly',
								'budget'    => null,
								'published' => '2026-09-17T10:00:00Z',
							),
						),
					),
				),
			),
		);

		$envelope = WP_MCP_AI_Pro_Schedule_Manager::build_result_envelope( $schedule, $action_log, true, '' );

		$this->assertStringContainsString( 'WordPress Developer needed — $120 · Fixed-price · 2 days ago', $envelope['response'] );
		$this->assertStringContainsString( 'https://www.upwork.com/jobs/wordpress-developer_~01abc/', $envelope['response'] );
		$this->assertStringContainsString( 'API integration specialist — Hourly', $envelope['response'] );
		$this->assertStringNotContainsString( '2026-09-17T10:00:00Z', $envelope['response'] );
	}

	/**
	 * The workflow response must carry the FULL item list (not a five-item
	 * summary) with each listing's URL on an indented line.
	 */
	public function test_build_result_envelope_workflow_lists_all_items_with_urls() {
		$schedule = array(
			'name'          => 'Upwork scan',
			'schedule_type' => 'workflow',
		);

		$jobs = array();
		for ( $i = 1; $i <= 7; $i++ ) {
			$jobs[] = array(
				'title'    => 'Job number ' . $i,
				'url'      => 'https://www.upwork.com/jobs/job-' . $i . '_~0' . $i . 'abc/',
				'job_type' => 'fixed',
			);
		}

		$action_log = array(
			'steps' => array(
				array(
					'tool_slug' => 'search_upwork_jobs',
					'label'     => 'Search for new matching jobs',
					'duration'  => 0.94,
					'result'    => array(
						'success'     => true,
						'mode'        => 'fallback',
						'total_count' => 7,
						'count'       => 7,
						'jobs'        => $jobs,
					),
				),
			),
		);

		$envelope = WP_MCP_AI_Pro_Schedule_Manager::build_result_envelope( $schedule, $action_log, true, '' );

		for ( $i = 1; $i <= 7; $i++ ) {
			$this->assertStringContainsString( $i . '. Job number ' . $i, $envelope['response'] );
			$this->assertStringContainsString( 'https://www.upwork.com/jobs/job-' . $i . '_~0' . $i . 'abc/', $envelope['response'] );
		}
		$this->assertStringNotContainsString( '… and', $envelope['response'] );
	}

	/**
	 * The item cap is filterable — integrators can restore the brief summary
	 * shape by lowering wp_mcp_ai_pro_workflow_response_item_cap.
	 */
	public function test_build_result_envelope_workflow_item_cap_filter() {
		$schedule = array(
			'name'          => 'Upwork scan',
			'schedule_type' => 'workflow',
		);

		$jobs = array();
		for ( $i = 1; $i <= 6; $i++ ) {
			$jobs[] = array(
				'title' => 'Job number ' . $i,
				'url'   => 'https://www.upwork.com/jobs/job-' . $i . '_~0' . $i . 'abc/',
			);
		}

		$action_log = array(
			'steps' => array(
				array(
					'tool_slug' => 'search_upwork_jobs',
					'label'     => 'Search for new matching jobs',
					'duration'  => 0.94,
					'result'    => array(
						'success'     => true,
						'total_count' => 6,
						'count'       => 6,
						'jobs'        => $jobs,
					),
				),
			),
		);

		add_filter(
			'wp_mcp_ai_pro_workflow_response_item_cap',
			function () {
				return 3;
			}
		);

		$envelope = WP_MCP_AI_Pro_Schedule_Manager::build_result_envelope( $schedule, $action_log, true, '' );

		remove_all_filters( 'wp_mcp_ai_pro_workflow_response_item_cap' );

		$this->assertStringContainsString( '3. Job number 3', $envelope['response'] );
		$this->assertStringNotContainsString( '4. Job number 4', $envelope['response'] );
		$this->assertStringContainsString( '… and 3 more.', $envelope['response'] );
	}

	/**
	 * Tear down test environment.
	 */
	public function tearDown(): void {
		_set_cron_array( array() );
		delete_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION );
		delete_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION );
		parent::tearDown();
	}

	// -------------------------------------------------------------------------
	// Task schedule creation
	// -------------------------------------------------------------------------

	/**
	 * Test creating a minimal task schedule.
	 */
	public function test_create_task_schedule_returns_id() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_test_hook',
				'name'          => 'Test Task',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$this->assertNotEmpty( $id );
	}

	/**
	 * Test that the stored schedule record has expected fields.
	 */
	public function test_create_task_schedule_stores_record() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'     => 'task',
				'hook'              => 'my_test_hook',
				'name'              => 'Test Task',
				'description'       => 'Does something',
				'schedule'          => 'single',
				'timestamp'         => time() + 120,
				'priority'          => 3,
				'tags'              => array( 'cleanup', 'daily' ),
				'notify_on_failure' => true,
				'max_retries'       => 2,
				'retry_delay'       => 120,
			),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );

		$this->assertIsArray( $schedule );
		$this->assertSame( 'my_test_hook', $schedule['hook'] );
		$this->assertSame( 'Test Task', $schedule['name'] );
		$this->assertSame( 'Does something', $schedule['description'] );
		$this->assertSame( 'task', $schedule['schedule_type'] );
		$this->assertSame( 3, $schedule['priority'] );
		$this->assertContains( 'cleanup', $schedule['tags'] );
		$this->assertTrue( $schedule['notify_on_failure'] );
		$this->assertSame( 2, $schedule['max_retries'] );
		$this->assertSame( 120, $schedule['retry_delay'] );
		$this->assertSame( 'never', $schedule['last_run_status'] );
		$this->assertSame( 0, $schedule['run_count'] );
	}

	/**
	 * Test that task schedule schedules a WP cron event.
	 */
	public function test_create_task_schedule_registers_wp_cron() {
		$ts = time() + 300;

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_cron_hook',
				'schedule'      => 'single',
				'timestamp'     => $ts,
			),
			$this->admin_id
		);

		$next = WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id );
		$this->assertNotFalse( $next );
		$this->assertEqualsWithDelta( $ts, $next, 1 );
	}

	// -------------------------------------------------------------------------
	// Workflow schedule creation
	// -------------------------------------------------------------------------

	/**
	 * Test creating a workflow schedule.
	 */
	public function test_create_workflow_schedule() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'  => 'workflow',
				'name'           => 'Daily SEO Audit',
				'schedule'       => 'single',
				'timestamp'      => time() + 120,
				'workflow_steps' => array(
					array(
						'tool_slug' => 'web_search',
						'arguments' => array( 'query' => 'test' ),
						'label'     => 'Search',
					),
					array(
						'tool_slug' => 'create_post',
						'arguments' => array(),
						'label'     => 'Publish',
					),
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'workflow', $schedule['schedule_type'] );
		$this->assertCount( 2, $schedule['workflow_steps'] );
		$this->assertSame( 'web_search', $schedule['workflow_steps'][0]['tool_slug'] );
	}

	/**
	 * Test that a workflow schedule with no steps returns an error.
	 */
	public function test_create_workflow_schedule_no_steps_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'  => 'workflow',
				'name'           => 'Empty Workflow',
				'schedule'       => 'single',
				'timestamp'      => time() + 120,
				'workflow_steps' => array(),
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_workflow_steps', $result->get_error_code() );
	}

	// -------------------------------------------------------------------------
	// Assistant run schedule creation
	// -------------------------------------------------------------------------

	/**
	 * Test creating an assistant_run schedule.
	 */
	public function test_create_assistant_run_schedule() {
		$assistant_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Weekly Summary',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => 'Generate the weekly report.',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'assistant_run', $schedule['schedule_type'] );
		$this->assertSame( $assistant_id, $schedule['assistant_config']['assistant_id'] );
		$this->assertSame( 'Generate the weekly report.', $schedule['assistant_config']['message'] );
	}

	/**
	 * Test that an assistant_run schedule without a message returns an error.
	 */
	public function test_create_assistant_run_missing_message_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Bad Config',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array( 'assistant_id' => 5 ),
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_assistant_message', $result->get_error_code() );
	}

	// -------------------------------------------------------------------------
	// Validation
	// -------------------------------------------------------------------------

	/**
	 * Test that a task with no hook returns an error.
	 */
	public function test_create_task_missing_hook_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'name'          => 'No Hook',
				'schedule'      => 'single',
				'timestamp'     => time() + 60,
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_hook', $result->get_error_code() );
	}

	/**
	 * Test that a past timestamp returns an error.
	 */
	public function test_create_schedule_past_timestamp_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'single',
				'timestamp'     => time() - 60,
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'past_timestamp', $result->get_error_code() );
	}

	/**
	 * Test that an invalid interval returns an error.
	 */
	public function test_create_schedule_invalid_interval_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'every_99_years',
				'timestamp'     => time() + 60,
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_schedule', $result->get_error_code() );
	}

	// -------------------------------------------------------------------------
	// Update
	// -------------------------------------------------------------------------

	/**
	 * Test updating a schedule's name and priority.
	 */
	public function test_update_schedule_changes_fields() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'name'          => 'Original',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'priority'      => 5,
			),
			$this->admin_id
		);

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'name'     => 'Updated',
				'priority' => 2,
			),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'Updated', $schedule['name'] );
		$this->assertSame( 2, $schedule['priority'] );
	}

	/**
	 * Test that updating a non-existent schedule returns a WP_Error.
	 */
	public function test_update_nonexistent_schedule_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			'nonexistent_id',
			array( 'name' => 'Test' ),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'not_found', $result->get_error_code() );
	}

	/**
	 * Updating with an explicit future timestamp (the edit-modal delivery
	 * date & time) re-schedules the cron event at the new time.
	 */
	public function test_update_schedule_explicit_timestamp_rearms_cron() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_rearm_ts',
				'name'          => 'Delivery',
				'schedule'      => 'daily',
				'timestamp'     => time() + DAY_IN_SECONDS,
			),
			$this->admin_id
		);

		$new_ts = time() + 2 * DAY_IN_SECONDS;

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'timestamp' => $new_ts ),
			$this->admin_id
		);

		$this->assertNotWPError( $result );
		$this->assertSame( $new_ts, WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id ) );
	}

	/**
	 * Updating with a past timestamp is rejected.
	 */
	public function test_update_schedule_past_timestamp_returns_error() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_past_ts',
				'name'          => 'Delivery',
				'schedule'      => 'single',
				'timestamp'     => time() + 3600,
			),
			$this->admin_id
		);

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'timestamp' => time() - 60 ),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'past_timestamp', $result->get_error_code() );
	}

	// -------------------------------------------------------------------------
	// Cron re-scheduling regressions (create/save must not trigger a run)
	// -------------------------------------------------------------------------

	/**
	 * A recurring schedule created without an explicit timestamp must start one
	 * full interval from now — not 60 seconds after creation.
	 */
	public function test_create_recurring_schedule_without_timestamp_starts_next_interval() {
		$before = time();

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_recurring_no_ts',
				'name'          => 'Recurring no timestamp',
				'schedule'      => 'daily',
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$next = wp_next_scheduled( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$this->assertNotFalse( $next );
		$this->assertGreaterThanOrEqual( $before + DAY_IN_SECONDS - 5, $next );
	}

	/**
	 * Saving metadata (name/priority) on an armed recurring schedule must not
	 * re-schedule the cron event — the event keeps its original next-run time
	 * instead of being re-armed at the stale stored timestamp (which WP cron
	 * would fire immediately on the next spawn).
	 */
	public function test_update_schedule_metadata_only_keeps_existing_cron_event() {
		$original_ts = time() + HOUR_IN_SECONDS;

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_keep_event',
				'name'          => 'Original name',
				'schedule'      => 'daily',
				'timestamp'     => $original_ts,
			),
			$this->admin_id
		);

		// Simulate a schedule that has been running for a while: its stored
		// first-run timestamp is now in the past.
		$schedules                     = get_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, array() );
		$schedules[ $id ]['timestamp'] = time() - HOUR_IN_SECONDS;
		update_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, $schedules );
		if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
			WP_MCP_AI_Cache_Helper::delete( 'pro_schedules' );
		}

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'name' => 'Renamed only' ),
			$this->admin_id
		);

		$next = wp_next_scheduled( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$this->assertSame( $original_ts, $next );
		$this->assertSame( 'daily', wp_get_schedule( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) ) );
	}

	/**
	 * Saving a one-shot schedule that has already run must not re-arm it.
	 */
	public function test_update_schedule_does_not_rearm_consumed_single_schedule() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_consumed_single',
				'name'          => 'One-shot',
				'schedule'      => 'single',
				'timestamp'     => time() + 3600,
			),
			$this->admin_id
		);

		// Simulate the post-run state: cron consumed the single event, the
		// stored first-run timestamp is in the past, and the run counter moved.
		wp_clear_scheduled_hook( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$schedules                           = get_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, array() );
		$schedules[ $id ]['timestamp']       = time() - 3600;
		$schedules[ $id ]['run_count']       = 1;
		$schedules[ $id ]['last_run_status'] = 'success';
		update_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, $schedules );
		if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
			WP_MCP_AI_Cache_Helper::delete( 'pro_schedules' );
		}

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'name' => 'Renamed one-shot' ),
			$this->admin_id
		);

		$this->assertFalse( wp_next_scheduled( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) ) );
	}

	/**
	 * Providing an explicit future timestamp on update still reschedules.
	 */
	public function test_update_schedule_explicit_timestamp_reschedules() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_explicit_ts',
				'name'          => 'Explicit ts',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$new_ts = time() + 900;

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'timestamp' => $new_ts ),
			$this->admin_id
		);

		$next = wp_next_scheduled( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$this->assertSame( $new_ts, $next );
	}

	/**
	 * Re-enabling a disabled schedule must schedule a future run, not fire
	 * immediately via a stale past timestamp.
	 */
	public function test_toggle_on_consumed_single_schedules_future_run() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_toggle_on',
				'name'          => 'Toggle on',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		// Simulate a consumed, then disabled, one-shot.
		wp_clear_scheduled_hook( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$schedules                     = get_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, array() );
		$schedules[ $id ]['timestamp'] = time() - 3600;
		$schedules[ $id ]['run_count'] = 1;
		$schedules[ $id ]['enabled']   = false;
		update_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, $schedules );
		if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
			WP_MCP_AI_Cache_Helper::delete( 'pro_schedules' );
		}

		$before = time();
		WP_MCP_AI_Pro_Schedule_Manager::toggle_schedule( $id, true, $this->admin_id );

		$next = wp_next_scheduled( WP_MCP_AI_Pro_Schedule_Manager::DISPATCH_HOOK, array( $id ) );
		$this->assertNotFalse( $next );
		$this->assertGreaterThanOrEqual( $before + 55, $next );
	}

	/**
	 * Test that workflow_steps replace the existing tool chain on workflow
	 * schedules, with per-step sanitisation.
	 */
	public function test_update_schedule_workflow_steps_replaces_steps() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'  => 'workflow',
				'name'           => 'Discovery Scan',
				'schedule'       => 'single',
				'timestamp'      => time() + 120,
				'workflow_steps' => array(
					array(
						'tool_slug' => 'search_upwork_jobs',
						'arguments' => array(
							'query' => '',
							'limit' => 20,
						),
						'label'     => 'Search jobs',
					),
				),
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'workflow_steps' => array(
					array(
						'tool_slug' => 'search_upwork_jobs',
						'arguments' => array(
							'query' => 'WordPress developer',
							'sort'  => 'recency',
							'limit' => 20,
						),
						'label'     => 'Search for matching jobs <b>bold</b>',
					),
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $result );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertCount( 1, $schedule['workflow_steps'] );
		$this->assertSame( 'search_upwork_jobs', $schedule['workflow_steps'][0]['tool_slug'] );
		$this->assertSame( 'WordPress developer', $schedule['workflow_steps'][0]['arguments']['query'] );
		$this->assertSame( 'Search for matching jobs bold', $schedule['workflow_steps'][0]['label'] );
	}

	/**
	 * Test that workflow_steps without any valid tool_slug are rejected.
	 */
	public function test_update_schedule_workflow_steps_rejects_invalid_steps() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'  => 'workflow',
				'name'           => 'Discovery Scan',
				'schedule'       => 'single',
				'timestamp'      => time() + 120,
				'workflow_steps' => array(
					array(
						'tool_slug' => 'search_upwork_jobs',
						'arguments' => array(),
					),
				),
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'workflow_steps' => array(
					array( 'label' => 'Step without a tool slug' ),
					'not-an-array',
				),
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_workflow_steps', $result->get_error_code() );
	}

	/**
	 * Test that workflow_steps are rejected for non-workflow schedule types.
	 */
	public function test_update_schedule_workflow_steps_rejected_for_task_type() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'workflow_steps' => array(
					array( 'tool_slug' => 'search_upwork_jobs' ),
				),
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_schedule_type', $result->get_error_code() );
	}

	/**
	 * Test updating an assistant_run schedule's message via assistant_config.
	 */
	public function test_update_assistant_run_schedule_changes_message() {
		$assistant_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Weekly Summary',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id'           => $assistant_id,
					'message'                => 'Original prompt.',
					'context'                => array( 'source' => 'test' ),
					'max_agentic_iterations' => 7,
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => 'Updated prompt.',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $result );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'Updated prompt.', $schedule['assistant_config']['message'] );
		// Fields not included in the partial update are preserved.
		$this->assertSame( array( 'source' => 'test' ), $schedule['assistant_config']['context'] );
		$this->assertSame( 7, $schedule['assistant_config']['max_agentic_iterations'] );
	}

	/**
	 * Test that updating an assistant_run schedule with an empty message returns an error.
	 */
	public function test_update_assistant_run_schedule_missing_message_returns_error() {
		$assistant_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Weekly Summary',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => 'Original prompt.',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => '',
				),
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_assistant_message', $result->get_error_code() );

		// The stored message is left untouched.
		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'Original prompt.', $schedule['assistant_config']['message'] );
	}

	// -------------------------------------------------------------------------
	// Toggle
	// -------------------------------------------------------------------------

	/**
	 * Test disabling a schedule removes its WP cron event.
	 */
	public function test_disable_schedule_removes_wp_cron() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$before = WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id );
		$this->assertNotFalse( $before );

		WP_MCP_AI_Pro_Schedule_Manager::toggle_schedule( $id, false, $this->admin_id );

		$after = WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id );
		$this->assertFalse( $after );
	}

	// -------------------------------------------------------------------------
	// Delete
	// -------------------------------------------------------------------------

	/**
	 * Test deleting a schedule removes it and its WP cron event.
	 */
	public function test_delete_schedule_removes_record_and_cron() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertNotFalse( WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id ) );

		$deleted = WP_MCP_AI_Pro_Schedule_Manager::delete_schedule( $id );

		$this->assertTrue( $deleted );
		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id ) );
		$this->assertFalse( WP_MCP_AI_Pro_Schedule_Manager::get_next_run_time( $id ) );
	}

	/**
	 * Test deleting a non-existent schedule returns false.
	 */
	public function test_delete_nonexistent_schedule_returns_false() {
		$this->assertFalse( WP_MCP_AI_Pro_Schedule_Manager::delete_schedule( 'does_not_exist' ) );
	}

	// -------------------------------------------------------------------------
	// Run history
	// -------------------------------------------------------------------------

	/**
	 * Test that dispatch records a successful run in history.
	 */
	public function test_dispatch_task_records_success_in_history() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'wp_mcp_ai_test_dispatch_hook_' . uniqid(),
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		// Dispatch (no listener on hook → runs silently, no exception).
		$result = WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertTrue( $result );

		$history = WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id );
		$this->assertCount( 1, $history );
		$this->assertSame( 'success', $history[0]['status'] );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'success', $schedule['last_run_status'] );
		$this->assertSame( 1, $schedule['run_count'] );
	}

	/**
	 * Test that dispatch on a disabled schedule does nothing.
	 */
	public function test_dispatch_disabled_schedule_returns_false() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'enabled'       => false,
			),
			$this->admin_id
		);

		$result = WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertFalse( $result );
	}

	/**
	 * Test history ring buffer prunes to MAX_HISTORY_PER_SCHEDULE.
	 */
	public function test_history_ring_buffer_trims_at_limit() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'ring_buffer_test_hook_' . uniqid(),
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$limit = WP_MCP_AI_Pro_Schedule_Manager::MAX_HISTORY_PER_SCHEDULE;

		// Dispatch more than the limit.
		for ( $i = 0; $i < $limit + 5; $i++ ) {
			WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		}

		$history = WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id, $limit + 10 );
		$this->assertLessThanOrEqual( $limit, count( $history ) );
	}

	/**
	 * Test clearing run history works.
	 */
	public function test_clear_run_history() {
		$hook = 'clear_history_test_' . uniqid();
		$id   = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => $hook,
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertNotEmpty( WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id ) );

		WP_MCP_AI_Pro_Schedule_Manager::clear_run_history( $id );
		$this->assertEmpty( WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id ) );
	}

	// -------------------------------------------------------------------------
	// Run lifecycle (pending → running → terminal) and stale-run reaping
	// -------------------------------------------------------------------------

	/**
	 * Create a minimal enabled task schedule.
	 *
	 * @param string $prefix Hook-name prefix, to keep schedules independent.
	 * @return string Schedule ID.
	 */
	private function make_task_schedule( $prefix = 'lifecycle' ) {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => $prefix . '_' . uniqid(),
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id, 'Fixture schedule could not be created.' );

		return $id;
	}

	/**
	 * Move the newest history entry back in time.
	 *
	 * Leases are evaluated before `start_time`, so the lease has to move with the
	 * clock — otherwise the run would look fresh no matter how old it is.
	 *
	 * @param string $id     Schedule ID.
	 * @param int    $offset Seconds to subtract from the run's timestamps.
	 */
	private function backdate_newest_run( $id, $offset ) {
		$history = get_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, array() );
		$last    = count( $history[ $id ] ) - 1;

		$history[ $id ][ $last ]['start_time'] = time() - $offset;

		if ( isset( $history[ $id ][ $last ]['lease_until'] ) ) {
			$history[ $id ][ $last ]['lease_until'] = time() - $offset;
		}

		update_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, $history );
		$this->flush_history_cache();
	}

	/**
	 * Overwrite the newest run's lease expiry.
	 *
	 * @param string $id    Schedule ID.
	 * @param int    $lease Unix timestamp the lease should expire at.
	 */
	private function set_newest_lease( $id, $lease ) {
		$history = get_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, array() );
		$last    = count( $history[ $id ] ) - 1;

		$history[ $id ][ $last ]['lease_until'] = (int) $lease;
		update_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, $history );
		$this->flush_history_cache();
	}

	/**
	 * Drop lease fields so the record looks like it predates leases.
	 *
	 * @param string $id Schedule ID.
	 */
	private function strip_newest_lease( $id ) {
		$history = get_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, array() );
		$last    = count( $history[ $id ] ) - 1;

		unset( $history[ $id ][ $last ]['lease_until'], $history[ $id ][ $last ]['heartbeat_at'] );
		update_option( WP_MCP_AI_Pro_Schedule_Manager::HISTORY_OPTION, $history );
		$this->flush_history_cache();
	}

	/**
	 * Drop the cached history so the next read sees the option as written.
	 *
	 * The history is cached for 60 s; without this a test would evaluate the
	 * copy cached before it edited the option.
	 */
	private function flush_history_cache() {
		if ( class_exists( 'WP_MCP_AI_Cache_Helper' ) ) {
			WP_MCP_AI_Cache_Helper::delete( 'pro_schedule_history' );
		}
	}

	/**
	 * Invoke a protected static method on the manager.
	 *
	 * @param string $method_name Method to call.
	 * @param mixed  ...$args     Arguments to pass.
	 * @return mixed Return value of the method.
	 */
	private function invoke_manager_method( $method_name, ...$args ) {
		$method = new ReflectionMethod( WP_MCP_AI_Pro_Schedule_Manager::class, $method_name );
		$method->setAccessible( true );

		return $method->invokeArgs( null, $args );
	}

	/**
	 * Opens an observable `pending` record before execution starts.
	 */
	public function test_begin_run_creates_pending_record() {
		$id = $this->make_task_schedule( 'begin_run' );

		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->assertNotEmpty( $run_id );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );
		$this->assertIsArray( $run );
		$this->assertSame( 'pending', $run['status'] );
		$this->assertSame( 'manual', $run['trigger'] );
		$this->assertSame( $this->admin_id, $run['user_id'] );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'pending', $schedule['last_run_status'] );
		$this->assertSame( $run_id, $schedule['last_run_id'] );

		$this->assertNotNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );
	}

	/**
	 * Completes the record opened by begin_run() in place.
	 *
	 * A duplicate history entry would double-count the run and lose the
	 * original trigger/user provenance the UI shows in the history modal.
	 */
	public function test_dispatch_closes_open_run_in_place() {
		$id = $this->make_task_schedule( 'close_in_place' );

		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->assertTrue( WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id, $run_id ) );

		$history = WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id, 10 );
		$this->assertCount( 1, $history, 'The opened run must be completed, not duplicated.' );

		$this->assertSame( $run_id, $history[0]['run_id'] );
		$this->assertSame( 'success', $history[0]['status'] );
		$this->assertSame( 'manual', $history[0]['trigger'], 'Trigger provenance must survive completion.' );

		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );
		$this->assertSame( 'success', WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id )['last_run_status'] );
	}

	/**
	 * A plain cron firing opens its own record so it is observable.
	 */
	public function test_dispatch_without_run_id_opens_its_own_record() {
		$id = $this->make_task_schedule( 'cron_record' );

		$this->assertTrue( WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id ) );

		$history = WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id, 10 );
		$this->assertCount( 1, $history );
		$this->assertSame( 'cron', $history[0]['trigger'] );
		$this->assertNotEmpty( $history[0]['run_id'] );
	}

	/**
	 * Closes a run queued before its schedule was disabled.
	 *
	 * The user already received a queue acknowledgement, so the record must
	 * reach a terminal state instead of waiting out the stale-run window.
	 */
	public function test_dispatch_closes_queued_run_when_schedule_disabled() {
		$id = $this->make_task_schedule( 'disabled_after_queue' );

		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		WP_MCP_AI_Pro_Schedule_Manager::toggle_schedule( $id, false, $this->admin_id );

		$this->assertFalse( WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id, $run_id ) );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );
		$this->assertIsArray( $run );
		$this->assertSame( 'failure', $run['status'] );
		$this->assertStringContainsString( 'disabled', strtolower( $run['error'] ) );

		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );
	}

	/**
	 * Closes a run whose worker never reported back.
	 *
	 * Without this, a fatal error or a killed worker leaves an eternal
	 * `pending` record that blocks every later run and never terminates the
	 * UI's status poller.
	 */
	public function test_reap_stale_runs_marks_timeout_and_mirrors_schedule() {
		$id = $this->make_task_schedule( 'reap' );

		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );
		$this->backdate_newest_run( $id, WP_MCP_AI_Pro_Schedule_Manager::RUN_STALE_AFTER + 60 );

		$this->assertSame( 1, WP_MCP_AI_Pro_Schedule_Manager::reap_stale_runs( $id ) );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );
		$this->assertSame( 'timeout', $run['status'] );
		$this->assertNotSame( '', $run['error'] );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'timeout', $schedule['last_run_status'] );
		$this->assertNotSame( '', $schedule['last_error'] );

		// The schedule is unblocked, and reaping again is a no-op.
		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );
		$this->assertSame( 0, WP_MCP_AI_Pro_Schedule_Manager::reap_stale_runs( $id ) );
	}

	/**
	 * A fresh run is never reaped, however often the sweep runs.
	 */
	public function test_reap_stale_runs_leaves_fresh_runs_alone() {
		$id = $this->make_task_schedule( 'reap_fresh' );

		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->assertSame( 0, WP_MCP_AI_Pro_Schedule_Manager::reap_stale_runs( $id ) );
		$this->assertSame( 'pending', WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id )['status'] );
	}

	/**
	 * A queued run gets the long pending lease: waiting for cron is not death.
	 */
	public function test_begin_run_stamps_the_pending_lease() {
		$id = $this->make_task_schedule( 'pending_lease' );

		$before = time();
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );
		$run    = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );

		$this->assertArrayHasKey( 'heartbeat_at', $run );
		$this->assertArrayHasKey( 'lease_until', $run );
		$this->assertGreaterThanOrEqual(
			$before + WP_MCP_AI_Pro_Schedule_Manager::RUN_PENDING_LEASE_TTL,
			(int) $run['lease_until']
		);
	}

	/**
	 * A live lease holds the lock, so a second run cannot start underneath it.
	 */
	public function test_live_lease_keeps_the_run_active() {
		$id     = $this->make_task_schedule( 'live_lease' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->set_newest_lease( $id, time() + 60 );

		$active = WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id );

		$this->assertIsArray( $active );
		$this->assertSame( $run_id, $active['run_id'] );
	}

	/**
	 * The lease, not the clock, decides when a dead worker is presumed gone.
	 *
	 * This run started 60 seconds ago — nowhere near RUN_STALE_AFTER — but its
	 * worker is already dead. Before leases existed the schedule stayed blocked
	 * for the full 900 s window; now the lock must clear immediately.
	 */
	public function test_lapsed_lease_releases_the_lock_early() {
		$id     = $this->make_task_schedule( 'lapsed_lease' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->backdate_newest_run( $id, 60 );

		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );
		$this->assertSame( 'timeout', $run['status'] );
		$this->assertStringContainsString( 'progress', $run['error'] );
	}

	/**
	 * Records written before leases existed keep the legacy freshness clock.
	 */
	public function test_record_without_a_lease_uses_the_stale_clock() {
		$id     = $this->make_task_schedule( 'legacy_clock' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->strip_newest_lease( $id );
		$this->backdate_newest_run( $id, WP_MCP_AI_Pro_Schedule_Manager::RUN_STALE_AFTER - 60 );

		$this->assertIsArray(
			WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ),
			'A record inside the legacy window must still look active.'
		);

		$this->backdate_newest_run( $id, WP_MCP_AI_Pro_Schedule_Manager::RUN_STALE_AFTER + 60 );

		$this->assertNull( WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ) );
		$this->assertSame( 'timeout', WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id )['status'] );
	}

	/**
	 * The loop's per-iteration hook pushes the lease forward.
	 */
	public function test_heartbeat_renews_the_lease() {
		$id     = $this->make_task_schedule( 'heartbeat_renew' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->backdate_newest_run( $id, 200 );

		$expired = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );
		$this->assertLessThan( time(), (int) $expired['lease_until'], 'Fixture must start expired.' );

		$this->invoke_manager_method( 'heartbeat', $id, $run_id );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );

		$this->assertGreaterThanOrEqual( time(), (int) $run['lease_until'], 'The heartbeat must extend the lease.' );
		$this->assertSame( 'pending', $run['status'], 'A heartbeat must not touch the status.' );
	}

	/**
	 * A heartbeat that arrives after the run closed must not reopen it.
	 */
	public function test_heartbeat_ignores_a_terminal_run() {
		$id     = $this->make_task_schedule( 'heartbeat_closed' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$this->assertTrue( WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id, $run_id ) );
		$this->assertSame( 'success', WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id )['status'] );

		$this->invoke_manager_method( 'heartbeat', $id, $run_id );

		$after = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );

		$this->assertSame( 'success', $after['status'], 'A closed run must not be reopened.' );
		$this->assertArrayNotHasKey( 'lease_until', $after, 'A late heartbeat must not write a lease.' );
	}

	/**
	 * Picking up a queued run swaps the long pending lease for the short one.
	 */
	public function test_running_status_swaps_to_the_short_lease() {
		$id     = $this->make_task_schedule( 'running_lease' );
		$run_id = WP_MCP_AI_Pro_Schedule_Manager::begin_run( $id, $this->admin_id, 'manual' );

		$now = time();
		$this->invoke_manager_method( 'set_run_status', $id, $run_id, 'running' );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $run_id );

		$this->assertSame( 'running', $run['status'] );
		$this->assertGreaterThanOrEqual( $now, (int) $run['lease_until'] );
		$this->assertLessThanOrEqual(
			$now + WP_MCP_AI_Pro_Schedule_Manager::RUN_LEASE_TTL + 2,
			(int) $run['lease_until']
		);
		$this->assertLessThan(
			(int) $run['start_time'] + WP_MCP_AI_Pro_Schedule_Manager::RUN_PENDING_LEASE_TTL,
			(int) $run['lease_until'],
			'Starting a run must shorten the lease, not keep the pending one.'
		);
	}

	/**
	 * Queues the run and returns a handle immediately.
	 */
	public function test_trigger_now_async_queues_without_executing() {
		$fired = 0;
		$hook  = 'async_queue_' . uniqid();

		add_action(
			$hook,
			static function () use ( &$fired ) {
				++$fired;
			}
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => $hook,
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$result = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );

		$this->assertIsArray( $result, 'A queueable run must return a handle, not an error.' );
		$this->assertTrue( $result['queued'] );
		$this->assertSame( $id, $result['schedule_id'] );
		$this->assertContains( $result['backend'], array( 'action-scheduler', 'wp-cron' ) );

		$this->assertSame( 0, $fired, 'trigger_now_async() must not execute the schedule inline.' );

		$run = WP_MCP_AI_Pro_Schedule_Manager::get_run( $id, $result['run_id'] );
		$this->assertIsArray( $run );
		$this->assertSame( 'pending', $run['status'] );
	}

	/**
	 * Refuses to stack runs on one schedule.
	 */
	public function test_trigger_now_async_refuses_concurrent_run() {
		$id = $this->make_task_schedule( 'concurrent' );

		$first = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );
		$this->assertIsArray( $first );

		$second = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );

		$this->assertWPError( $second );
		$this->assertSame( 'schedule_already_running', $second->get_error_code() );
		$this->assertSame( 409, $second->get_error_data()['status'] );
	}

	/**
	 * Refuses disabled schedules instead of no-op'ing.
	 */
	public function test_trigger_now_async_refuses_disabled_schedule() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'async_disabled_' . uniqid(),
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'enabled'       => false,
			),
			$this->admin_id
		);

		$result = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );

		$this->assertWPError( $result );
		$this->assertSame( 'schedule_disabled', $result->get_error_code() );
	}

	/**
	 * A run that could not be queued is closed, not left pending forever.
	 */
	public function test_trigger_now_async_closes_record_when_queueing_fails() {
		$id = $this->make_task_schedule( 'queue_fail' );

		$fail = static function () {
			return new WP_Error( 'no_backend', 'No executor available.' );
		};
		add_filter( 'wp_mcp_ai_pro_schedule_run_backend', $fail );

		try {
			$result = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );
		} finally {
			remove_filter( 'wp_mcp_ai_pro_schedule_run_backend', $fail );
		}

		$this->assertWPError( $result );
		$this->assertSame( 'no_backend', $result->get_error_code() );

		$history = WP_MCP_AI_Pro_Schedule_Manager::get_run_history( $id, 10 );
		$this->assertCount( 1, $history, 'The opened record must be closed, not duplicated.' );
		$this->assertSame( 'failure', $history[0]['status'] );
		$this->assertSame( 'No executor available.', $history[0]['error'] );

		$this->assertNull(
			WP_MCP_AI_Pro_Schedule_Manager::get_active_run( $id ),
			'A failed enqueue must not leave the schedule blocked on a pending run.'
		);
		$this->assertSame( 'failure', WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id )['last_run_status'] );
	}

	/**
	 * The queue backend can be forced to WP-Cron.
	 *
	 * Escape hatch for sites whose Action Scheduler tables are missing or whose
	 * queue is backed up.
	 */
	public function test_trigger_now_async_can_force_wp_cron_backend() {
		$id = $this->make_task_schedule( 'force_cron' );

		$force = static function () {
			return 'wp-cron';
		};
		add_filter( 'wp_mcp_ai_pro_schedule_run_backend', $force );

		try {
			$result = WP_MCP_AI_Pro_Schedule_Manager::trigger_now_async( $id, $this->admin_id );
		} finally {
			remove_filter( 'wp_mcp_ai_pro_schedule_run_backend', $force );
		}

		$this->assertIsArray( $result );
		$this->assertSame( 'wp-cron', $result['backend'] );
	}

	// -------------------------------------------------------------------------
	// Get schedules / filtering
	// -------------------------------------------------------------------------

	/**
	 * Test get_schedules returns all schedules.
	 */
	public function test_get_schedules_returns_all() {
		WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'hook_a',
				'schedule'      => 'single',
				'timestamp'     => time() + 100,
				'tags'          => array( 'a' ),
			),
			$this->admin_id
		);
		WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'hook_b',
				'schedule'      => 'single',
				'timestamp'     => time() + 200,
				'tags'          => array( 'b' ),
			),
			$this->admin_id
		);

		$schedules = WP_MCP_AI_Pro_Schedule_Manager::get_schedules();
		$this->assertCount( 2, $schedules );
	}

	/**
	 * Test tag filtering.
	 */
	public function test_get_schedules_filters_by_tag() {
		WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'hook_a',
				'schedule'      => 'single',
				'timestamp'     => time() + 100,
				'tags'          => array( 'report' ),
			),
			$this->admin_id
		);
		WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'hook_b',
				'schedule'      => 'single',
				'timestamp'     => time() + 200,
				'tags'          => array( 'cleanup' ),
			),
			$this->admin_id
		);

		$filtered = WP_MCP_AI_Pro_Schedule_Manager::get_schedules( array( 'tag' => 'report' ) );
		$this->assertCount( 1, $filtered );
		$first = reset( $filtered );
		$this->assertSame( 'hook_a', $first['hook'] );
	}

	// -------------------------------------------------------------------------
	// Custom intervals
	// -------------------------------------------------------------------------

	/**
	 * Test custom intervals are registered.
	 */
	public function test_custom_intervals_registered() {
		$schedules = wp_get_schedules();
		$this->assertArrayHasKey( 'wp_mcp_ai_every_15_minutes', $schedules );
		$this->assertArrayHasKey( 'wp_mcp_ai_every_30_minutes', $schedules );
		$this->assertArrayHasKey( 'wp_mcp_ai_weekly', $schedules );
		$this->assertArrayHasKey( 'wp_mcp_ai_monthly', $schedules );
	}

	// -------------------------------------------------------------------------
	// Channel Broadcast schedule
	// -------------------------------------------------------------------------

	/**
	 * Test creating a valid channel_broadcast schedule.
	 */
	public function test_create_channel_broadcast_schedule_returns_id() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'channel_broadcast',
				'name'             => 'Daily Telegram Digest',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'broadcast_config' => array(
					'message'     => 'Good morning team!',
					'channels'    => array( 'telegram' ),
					'credentials' => array(
						'telegram' => array(
							'token'   => 'BOT',
							'chat_id' => '123',
						),
					),
				),
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$this->assertNotEmpty( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'channel_broadcast', $schedule['schedule_type'] );
		$this->assertSame( 'Good morning team!', $schedule['broadcast_config']['message'] );
		$this->assertContains( 'telegram', $schedule['broadcast_config']['channels'] );
	}

	/**
	 * Test that missing message in broadcast_config returns WP_Error.
	 */
	public function test_create_channel_broadcast_missing_message_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'channel_broadcast',
				'timestamp'        => time() + 120,
				'broadcast_config' => array(
					'channels'    => array( 'telegram' ),
					'credentials' => array(
						'telegram' => array(
							'token'   => 'BOT',
							'chat_id' => '123',
						),
					),
				),
			),
			$this->admin_id
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'missing_broadcast_message', $result->get_error_code() );
	}

	/**
	 * Test that missing channels returns WP_Error.
	 */
	public function test_create_channel_broadcast_missing_channels_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'channel_broadcast',
				'timestamp'        => time() + 120,
				'broadcast_config' => array(
					'message'     => 'Hello',
					'credentials' => array(
						'telegram' => array(
							'token'   => 'BOT',
							'chat_id' => '123',
						),
					),
				),
			),
			$this->admin_id
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'missing_broadcast_channels', $result->get_error_code() );
	}

	/**
	 * Test that only valid channel slugs are accepted.
	 */
	public function test_create_channel_broadcast_invalid_channels_only_returns_error() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'channel_broadcast',
				'timestamp'        => time() + 120,
				'broadcast_config' => array(
					'message'     => 'Hello',
					'channels'    => array( 'invalid_channel', 'another_bad_one' ),
					'credentials' => array( 'invalid_channel' => array() ),
				),
			),
			$this->admin_id
		);

		$this->assertInstanceOf( 'WP_Error', $result );
		$this->assertSame( 'invalid_broadcast_channels', $result->get_error_code() );
	}

	/**
	 * Test that mixed valid and invalid channels are sanitized to only valid ones.
	 */
	public function test_create_channel_broadcast_mixed_channels_filters_invalid() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'channel_broadcast',
				'timestamp'        => time() + 120,
				'broadcast_config' => array(
					'message'     => 'Hi',
					'channels'    => array( 'slack', 'invalid_xyz', 'discord' ),
					'credentials' => array(
						'slack'   => array(
							'token'   => 'T',
							'channel' => '#general',
						),
						'discord' => array( 'webhook_url' => 'https://discord.com/api/webhooks/test' ),
					),
				),
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertCount( 2, $schedule['broadcast_config']['channels'] );
		$this->assertContains( 'slack', $schedule['broadcast_config']['channels'] );
		$this->assertContains( 'discord', $schedule['broadcast_config']['channels'] );
		$this->assertNotContains( 'invalid_xyz', $schedule['broadcast_config']['channels'] );
	}

	/**
	 * Test that notify_channels and notify_channel_credentials are stored.
	 */
	public function test_notify_channels_stored_on_create() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'              => 'task',
				'hook'                       => 'my_hook',
				'timestamp'                  => time() + 120,
				'notify_on_failure'          => true,
				'notify_channels'            => array( 'telegram', 'slack' ),
				'notify_channel_credentials' => array(
					'telegram' => array(
						'token'   => 'T',
						'chat_id' => '1',
					),
					'slack'    => array(
						'token'   => 'S',
						'channel' => '#alerts',
					),
				),
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertContains( 'telegram', $schedule['notify_channels'] );
		$this->assertContains( 'slack', $schedule['notify_channels'] );
		$this->assertArrayHasKey( 'telegram', $schedule['notify_channel_credentials'] );
	}

	/**
	 * Test that notify_channels can be updated via update_schedule.
	 */
	public function test_notify_channels_updated_via_update_schedule() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'my_hook2',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'notify_channels' => array( 'discord' ),
			),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertContains( 'discord', $schedule['notify_channels'] );
	}

	/**
	 * Test that notify_email accepts a comma-separated recipient list on create.
	 */
	public function test_create_schedule_accepts_multiple_notify_emails() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'     => 'task',
				'hook'              => 'multi_email_hook',
				'timestamp'         => time() + 120,
				'notify_on_failure' => true,
				'notify_email'      => 'a@x.com, b@y.com',
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'a@x.com, b@y.com', $schedule['notify_email'] );
	}

	/**
	 * Test that a single notify_email address keeps the legacy behavior.
	 */
	public function test_create_schedule_keeps_single_notify_email_behavior() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'     => 'task',
				'hook'              => 'single_email_hook',
				'timestamp'         => time() + 120,
				'notify_on_failure' => true,
				'notify_email'      => 'single@x.com',
			),
			$this->admin_id
		);

		$this->assertIsString( $id );
		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'single@x.com', $schedule['notify_email'] );
	}

	/**
	 * Test that an invalid address anywhere in a notify_email list is rejected.
	 */
	public function test_create_schedule_rejects_invalid_notify_email_in_list() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'     => 'task',
				'hook'              => 'bad_email_hook',
				'timestamp'         => time() + 120,
				'notify_on_failure' => true,
				'notify_email'      => 'a@x.com, not-an-email',
			),
			$this->admin_id
		);

		$this->assertWPError( $result );
		$this->assertSame( 'invalid_notify_email', $result->get_error_code() );
	}

	/**
	 * Test that notify_email accepts a comma-separated recipient list on update.
	 */
	public function test_update_schedule_accepts_multiple_notify_emails() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'multi_email_update_hook',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array(
				'notify_email' => 'c@x.com; d@y.com',
			),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'c@x.com, d@y.com', $schedule['notify_email'] );
	}

	/**
	 * Test TYPE_CHANNEL_BROADCAST constant is defined.
	 */
	public function test_type_channel_broadcast_constant_is_defined() {
		$this->assertSame( 'channel_broadcast', WP_MCP_AI_Pro_Schedule_Manager::TYPE_CHANNEL_BROADCAST );
	}

	// -------------------------------------------------------------------------
	// Timeout field
	// -------------------------------------------------------------------------

	/**
	 * Test that timeout field is stored on schedule creation.
	 */
	public function test_create_schedule_stores_timeout() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'timeout_hook',
				'name'          => 'Timeout Test',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'timeout'       => 60,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 60, $schedule['timeout'] );
	}

	/**
	 * Test that timeout defaults to zero when not provided.
	 */
	public function test_create_schedule_timeout_defaults_to_zero() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'no_timeout_hook',
				'name'          => 'No Timeout',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 0, $schedule['timeout'] );
	}

	/**
	 * Test that timeout can be updated.
	 */
	public function test_update_schedule_timeout() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'upd_timeout_hook',
				'name'          => 'Update Timeout',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'timeout' => 120 ),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 120, $schedule['timeout'] );
	}

	/**
	 * Test that negative timeout is clamped to zero.
	 */
	public function test_negative_timeout_clamped_to_zero() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'neg_timeout_hook',
				'name'          => 'Neg Timeout',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'timeout'       => -10,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 0, $schedule['timeout'] );
	}

	// -------------------------------------------------------------------------
	// Callback URL field
	// -------------------------------------------------------------------------

	/**
	 * Test that callback_url is stored on schedule creation.
	 */
	public function test_create_schedule_stores_callback_url() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'cb_hook',
				'name'          => 'Callback Test',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
				'callback_url'  => 'https://example.com/webhook',
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'https://example.com/webhook', $schedule['callback_url'] );
	}

	/**
	 * Test that callback_url defaults to empty string when not provided.
	 */
	public function test_create_schedule_callback_url_defaults_to_empty() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'no_cb_hook',
				'name'          => 'No Callback',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( '', $schedule['callback_url'] );
	}

	/**
	 * Test that callback_url can be updated.
	 */
	public function test_update_schedule_callback_url() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type' => 'task',
				'hook'          => 'upd_cb_hook',
				'name'          => 'Update CB',
				'schedule'      => 'single',
				'timestamp'     => time() + 120,
			),
			$this->admin_id
		);

		$this->assertIsString( $id );

		WP_MCP_AI_Pro_Schedule_Manager::update_schedule(
			$id,
			array( 'callback_url' => 'https://hooks.example.com/run' ),
			$this->admin_id
		);

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'https://hooks.example.com/run', $schedule['callback_url'] );
	}

	// -------------------------------------------------------------------------
	// dispatch_assistant_run calls chat endpoint
	// -------------------------------------------------------------------------

	/**
	 * Test that assistant_run dispatch requires both assistant_id and message.
	 */
	public function test_dispatch_assistant_run_missing_config_returns_error() {
		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Incomplete AR',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id' => 99,
					'message'      => 'Test',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		// Now manually corrupt the config to test validation.
		$schedules                            = get_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, array() );
		$schedules[ $id ]['assistant_config'] = array();
		update_option( WP_MCP_AI_Pro_Schedule_Manager::SCHEDULES_OPTION, $schedules );

		// Dispatch should fail due to missing assistant_id/message.
		$result = WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertFalse( $result );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'failure', $schedule['last_run_status'] );
	}

	/**
	 * Test that assistant_run fires the do_action hook on dispatch.
	 */
	public function test_dispatch_assistant_run_fires_action_hook() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Action Hook Test',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => 'Run the report.',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$fired = false;
		add_action(
			'wp_mcp_ai_pro_scheduled_assistant_run',
			function ( $aid, $msg, $ctx ) use ( &$fired, $assistant_id ) {
				$fired = true;
				$this->assertSame( $assistant_id, $aid );
				$this->assertSame( 'Run the report.', $msg );
				$this->assertArrayHasKey( 'schedule_id', $ctx );
				$this->assertArrayHasKey( 'response', $ctx );
			},
			10,
			3
		);

		WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertTrue( $fired, 'The wp_mcp_ai_pro_scheduled_assistant_run action should fire.' );
	}

	// -------------------------------------------------------------------------
	// extract_content_from_chat_response
	// -------------------------------------------------------------------------

	/**
	 * Test that extract_content_from_chat_response returns the assistant message
	 * from the standard /mcp-ai/v1/chat response structure (data.choices[0].message.content).
	 */
	public function test_extract_content_from_chat_response_data_choices() {
		$response_data = array(
			'assistant_id' => 1,
			'data'         => array(
				'choices' => array(
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => 'Hello from the scheduler!',
						),
						'finish_reason' => 'stop',
					),
				),
			),
		);

		$content = WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data );
		$this->assertSame( 'Hello from the scheduler!', $content );
	}

	/**
	 * Test extraction falls back to top-level choices when 'data' key is absent.
	 */
	public function test_extract_content_from_chat_response_fallback_choices() {
		$response_data = array(
			'choices' => array(
				array(
					'message' => array(
						'role'    => 'assistant',
						'content' => 'Fallback reply.',
					),
				),
			),
		);

		$content = WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data );
		$this->assertSame( 'Fallback reply.', $content );
	}

	/**
	 * Test that extraction returns empty string for non-array input.
	 */
	public function test_extract_content_from_chat_response_non_array() {
		$this->assertSame( '', WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( 'string' ) );
		$this->assertSame( '', WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( null ) );
	}

	/**
	 * Test that extraction returns empty string when choices are empty.
	 */
	public function test_extract_content_from_chat_response_empty_choices() {
		$response_data = array(
			'data' => array(
				'choices' => array(),
			),
		);

		$this->assertSame( '', WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data ) );
	}

	/**
	 * Test that extraction returns empty string when content is null (tool_calls loop).
	 */
	public function test_extract_content_from_chat_response_null_content() {
		$response_data = array(
			'data' => array(
				'choices' => array(
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => null,
						),
						'finish_reason' => 'tool_calls',
					),
				),
			),
		);

		$this->assertSame( '', WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data ) );
	}

	// -------------------------------------------------------------------------
	// extract_content — agentic workflow support
	// -------------------------------------------------------------------------

	/**
	 * Test that extraction falls back to agentic_tool_messages when choices content is null.
	 *
	 * This is the key agentic workflow scenario: the assistant used tools but
	 * the iteration cap was reached before a final text reply was produced.
	 */
	public function test_extract_content_falls_back_to_agentic_tool_messages() {
		$response_data = array(
			'data' => array(
				'choices'               => array(
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => null,
						),
						'finish_reason' => 'tool_calls',
					),
				),
				'agentic_tool_messages' => array(
					array(
						'role'    => 'assistant',
						'content' => 'Searching for data…',
					),
					array(
						'role'    => 'assistant',
						'content' => 'Here is the report summary.',
					),
				),
			),
		);

		$content = WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data );
		$this->assertSame( 'Here is the report summary.', $content, 'Should return the last agentic_tool_message with content' );
	}

	/**
	 * Test that a choice with finish_reason=stop is preferred over tool_calls.
	 */
	public function test_extract_content_prefers_stop_finish_reason() {
		$response_data = array(
			'data' => array(
				'choices' => array(
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => 'Partial tool response.',
						),
						'finish_reason' => 'tool_calls',
					),
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => 'Final answer here.',
						),
						'finish_reason' => 'stop',
					),
				),
			),
		);

		$content = WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data );
		$this->assertSame( 'Final answer here.', $content, 'Should prefer the stop choice over tool_calls' );
	}

	/**
	 * Test extraction with Gemini/Ollama array content format.
	 */
	public function test_extract_content_handles_gemini_array_content() {
		$response_data = array(
			'data' => array(
				'choices' => array(
					array(
						'message'       => array(
							'role'    => 'assistant',
							'content' => array(
								array(
									'type' => 'text',
									'text' => 'Hello from Gemini!',
								),
							),
						),
						'finish_reason' => 'stop',
					),
				),
			),
		);

		$content = WP_MCP_AI_Pro_Schedule_Manager::extract_content_from_chat_response( $response_data );
		$this->assertSame( 'Hello from Gemini!', $content );
	}

	// -------------------------------------------------------------------------
	// resolve_content_to_string
	// -------------------------------------------------------------------------

	/**
	 * Test resolve_content_to_string with a plain string.
	 */
	public function test_resolve_content_to_string_plain_string() {
		$this->assertSame( 'Hello', WP_MCP_AI_Pro_Schedule_Manager::resolve_content_to_string( 'Hello' ) );
	}

	/**
	 * Test resolve_content_to_string with null returns empty string.
	 */
	public function test_resolve_content_to_string_null() {
		$this->assertSame( '', WP_MCP_AI_Pro_Schedule_Manager::resolve_content_to_string( null ) );
	}

	/**
	 * Test resolve_content_to_string with Gemini-style array content.
	 */
	public function test_resolve_content_to_string_array_segments() {
		$content = array(
			array(
				'type' => 'text',
				'text' => 'Part one.',
			),
			array(
				'type' => 'text',
				'text' => 'Part two.',
			),
		);
		$this->assertSame( "Part one.\nPart two.", WP_MCP_AI_Pro_Schedule_Manager::resolve_content_to_string( $content ) );
	}

	/**
	 * Test resolve_content_to_string ignores non-text segments.
	 */
	public function test_resolve_content_to_string_ignores_non_text() {
		$content = array(
			array(
				'type' => 'image',
				'url'  => 'https://example.com/img.png',
			),
			array(
				'type' => 'text',
				'text' => 'Caption.',
			),
		);
		$this->assertSame( 'Caption.', WP_MCP_AI_Pro_Schedule_Manager::resolve_content_to_string( $content ) );
	}

	// -------------------------------------------------------------------------
	// max_agentic_iterations stored in assistant_config
	// -------------------------------------------------------------------------

	/**
	 * Test that max_agentic_iterations is stored in assistant_config.
	 */
	public function test_create_assistant_run_stores_max_agentic_iterations() {
		$assistant_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'Agentic Test',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id'           => $assistant_id,
					'message'                => 'Run the report.',
					'max_agentic_iterations' => 20,
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 20, $schedule['assistant_config']['max_agentic_iterations'] );
	}

	/**
	 * Test that max_agentic_iterations defaults to 0 when not provided.
	 */
	public function test_create_assistant_run_max_agentic_iterations_defaults_to_zero() {
		$assistant_id = self::factory()->post->create( array( 'post_type' => 'post' ) );

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'    => 'assistant_run',
				'name'             => 'No Iterations',
				'schedule'         => 'single',
				'timestamp'        => time() + 120,
				'assistant_config' => array(
					'assistant_id' => $assistant_id,
					'message'      => 'Run the report.',
				),
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 0, $schedule['assistant_config']['max_agentic_iterations'] );
	}

	// -------------------------------------------------------------------------
	// get_scheduled_run_max_agentic_iterations
	// -------------------------------------------------------------------------

	/**
	 * Test default iteration cap is DEFAULT_MAX_AGENTIC_ITERATIONS when base default of 5 is passed.
	 */
	public function test_scheduled_run_max_agentic_iterations_default() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::get_scheduled_run_max_agentic_iterations( 5 );
		$this->assertSame( WP_MCP_AI_Pro_Schedule_Manager::DEFAULT_MAX_AGENTIC_ITERATIONS, $result );
	}

	/**
	 * Test that per-assistant config overrides the default.
	 */
	public function test_scheduled_run_max_agentic_iterations_per_assistant() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::get_scheduled_run_max_agentic_iterations(
			5,
			array( 'max_agentic_iterations' => 25 )
		);
		$this->assertSame( 25, $result );
	}

	/**
	 * Test that an admin setting (higher than base 5) is honoured.
	 */
	public function test_scheduled_run_max_agentic_iterations_admin_setting() {
		$result = WP_MCP_AI_Pro_Schedule_Manager::get_scheduled_run_max_agentic_iterations( 15 );
		$this->assertSame( 15, $result );
	}

	// -------------------------------------------------------------------------
	// Init / hook registration
	// -------------------------------------------------------------------------

	/**
	 * Test that the dispatch hook is registered after init() runs.
	 *
	 * This verifies the root-cause fix: init() must be called (outside is_admin)
	 * so that wp_mcp_ai_pro_schedule_exec is handled during WP cron.
	 */
	public function test_dispatch_hook_is_registered() {
		$this->assertNotFalse(
			has_action( 'wp_mcp_ai_pro_schedule_exec', array( 'WP_MCP_AI_Pro_Schedule_Manager', 'dispatch' ) ),
			'The wp_mcp_ai_pro_schedule_exec action should be registered by init().'
		);
	}

	/**
	 * Test that custom cron intervals are registered after init().
	 */
	public function test_custom_cron_intervals_registered_filter() {
		$this->assertNotFalse(
			has_filter( 'cron_schedules', array( 'WP_MCP_AI_Pro_Schedule_Manager', 'register_custom_intervals' ) ),
			'The cron_schedules filter should be registered by init().'
		);
	}

	// -------------------------------------------------------------------------
	// Workflow Builder schedule type
	// -------------------------------------------------------------------------

	/**
	 * Test creating a workflow_builder schedule.
	 */
	public function test_create_workflow_builder_schedule() {
		// Seed a workflow in the option store.
		update_option(
			'wp_mcp_ai_pro_workflows',
			array(
				'my_wf' => array(
					'id'    => 'my_wf',
					'name'  => 'My Workflow',
					'nodes' => array(
						array(
							'id'       => 'trigger-1',
							'type'     => 'trigger',
							'position' => array(
								'x' => 0,
								'y' => 0,
							),
							'data'     => array(
								'label'  => 'Start',
								'config' => array(),
							),
						),
					),
					'edges' => array(),
				),
			)
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'       => 'workflow_builder',
				'name'                => 'WB Test',
				'schedule'            => 'single',
				'timestamp'           => time() + 120,
				'workflow_builder_id' => 'my_wf',
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'workflow_builder', $schedule['schedule_type'] );
		$this->assertSame( 'my_wf', $schedule['workflow_builder_id'] );

		delete_option( 'wp_mcp_ai_pro_workflows' );
	}

	/**
	 * Test that workflow_builder dispatch works with a simple trigger-only workflow.
	 */
	public function test_dispatch_workflow_builder_trigger_only() {
		// Seed a minimal workflow.
		update_option(
			'wp_mcp_ai_pro_workflows',
			array(
				'simple_wf' => array(
					'id'    => 'simple_wf',
					'name'  => 'Simple WF',
					'nodes' => array(
						array(
							'id'       => 'trigger-1',
							'type'     => 'trigger',
							'position' => array(
								'x' => 0,
								'y' => 0,
							),
							'data'     => array(
								'label'  => 'Start',
								'config' => array(),
							),
						),
					),
					'edges' => array(),
				),
			)
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'       => 'workflow_builder',
				'name'                => 'Dispatch WB Test',
				'schedule'            => 'single',
				'timestamp'           => time() + 120,
				'workflow_builder_id' => 'simple_wf',
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$result = WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertTrue( $result );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'success', $schedule['last_run_status'] );

		delete_option( 'wp_mcp_ai_pro_workflows' );
	}

	/**
	 * Test that workflow_builder dispatch fails when workflow is missing.
	 */
	public function test_dispatch_workflow_builder_missing_workflow_returns_failure() {
		// Create schedule pointing to a workflow that doesn't exist.
		// We need to seed the workflow first to pass validation, then delete it.
		update_option(
			'wp_mcp_ai_pro_workflows',
			array(
				'temp_wf' => array(
					'id'    => 'temp_wf',
					'name'  => 'Temp WF',
					'nodes' => array(
						array(
							'id'       => 'trigger-1',
							'type'     => 'trigger',
							'position' => array(
								'x' => 0,
								'y' => 0,
							),
							'data'     => array(
								'label'  => 'Start',
								'config' => array(),
							),
						),
					),
					'edges' => array(),
				),
			)
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'       => 'workflow_builder',
				'name'                => 'Missing WF',
				'schedule'            => 'single',
				'timestamp'           => time() + 120,
				'workflow_builder_id' => 'temp_wf',
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		// Delete the workflow so dispatch can't find it.
		delete_option( 'wp_mcp_ai_pro_workflows' );

		$result = WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertFalse( $result );

		$schedule = WP_MCP_AI_Pro_Schedule_Manager::get_schedule( $id );
		$this->assertSame( 'failure', $schedule['last_run_status'] );
	}

	/**
	 * Test that workflow_builder dispatch fires completion action hook.
	 */
	public function test_dispatch_workflow_builder_fires_completion_action() {
		update_option(
			'wp_mcp_ai_pro_workflows',
			array(
				'action_wf' => array(
					'id'    => 'action_wf',
					'name'  => 'Action WF',
					'nodes' => array(
						array(
							'id'       => 'trigger-1',
							'type'     => 'trigger',
							'position' => array(
								'x' => 0,
								'y' => 0,
							),
							'data'     => array(
								'label'  => 'Start',
								'config' => array(),
							),
						),
					),
					'edges' => array(),
				),
			)
		);

		$id = WP_MCP_AI_Pro_Schedule_Manager::create_schedule(
			array(
				'schedule_type'       => 'workflow_builder',
				'name'                => 'Action Hook WB',
				'schedule'            => 'single',
				'timestamp'           => time() + 120,
				'workflow_builder_id' => 'action_wf',
			),
			$this->admin_id
		);

		$this->assertNotWPError( $id );

		$fired            = false;
		$captured_wf_id   = null;
		$captured_results = null;
		add_action(
			'wp_mcp_ai_pro_workflow_builder_completed',
			function ( $sid, $sched, $wf_id, $results ) use ( &$fired, &$captured_wf_id, &$captured_results ) {
				$fired            = true;
				$captured_wf_id   = $wf_id;
				$captured_results = $results;
			},
			10,
			4
		);

		WP_MCP_AI_Pro_Schedule_Manager::dispatch( $id );
		$this->assertTrue( $fired, 'The wp_mcp_ai_pro_workflow_builder_completed action should fire.' );
		$this->assertSame( 'action_wf', $captured_wf_id );
		$this->assertArrayHasKey( 'trigger-1', $captured_results );

		delete_option( 'wp_mcp_ai_pro_workflows' );
	}

	/**
	 * Test TYPE_WORKFLOW_BUILDER constant is defined.
	 */
	public function test_type_workflow_builder_constant_is_defined() {
		$this->assertSame( 'workflow_builder', WP_MCP_AI_Pro_Schedule_Manager::TYPE_WORKFLOW_BUILDER );
	}

	/**
	 * The scheduled-run loop budget resolves to unbounded outside a run, so
	 * interactive chat is unaffected by the filter.
	 */
	public function test_loop_budget_is_unbounded_outside_a_scheduled_run() {
		$this->assertSame( 0.0, (float) WP_MCP_AI_Pro_Schedule_Manager::get_scheduled_run_loop_budget( 0 ) );
		$this->assertSame( 42.0, (float) WP_MCP_AI_Pro_Schedule_Manager::get_scheduled_run_loop_budget( 42.0 ) );
	}

	/**
	 * The budget keeps headroom inside the run timeout so one final LLM call
	 * still fits before the reaper would mark the run `timeout`.
	 */
	public function test_assistant_run_budget_margin_fits_inside_the_stale_window() {
		$this->assertGreaterThan( 0, WP_MCP_AI_Pro_Schedule_Manager::ASSISTANT_RUN_BUDGET_MARGIN );
		$this->assertLessThan(
			WP_MCP_AI_Pro_Schedule_Manager::RUN_STALE_AFTER,
			WP_MCP_AI_Pro_Schedule_Manager::ASSISTANT_RUN_BUDGET_MARGIN
		);
	}

	/**
	 * The manager registers the agentic-loop budget filter during bootstrap.
	 */
	public function test_loop_budget_filter_is_registered() {
		WP_MCP_AI_Pro_Schedule_Manager::init();

		$this->assertNotFalse( has_filter( 'wp_mcp_ai_max_agentic_loop_seconds' ) );
	}
}
