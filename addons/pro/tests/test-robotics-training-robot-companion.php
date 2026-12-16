<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixtures, not remote URLs.
/**
 * Tests for Robot Companion (Feature B): CSV/JSON parsing parity, run metric
 * oracle, coverage, idempotency by import hash, compare deltas, sub-toggle
 * gating and the no-raw-payload persistence rule.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Robot_Companion
 */
class Test_Robotics_Training_Robot_Companion extends WP_UnitTestCase {

	/**
	 * Expected values.
	 *
	 * @var array
	 */
	private $expected;

	/**
	 * Fixtures directory.
	 *
	 * @var string
	 */
	private $fixtures;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		$admin = $this->factory->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => true ) );

		$files = array(
			'class-wp-mcp-ai-robotics-training-tool-base.php',
			'class-wp-mcp-ai-tool-robotics-import-run-data.php',
			'class-wp-mcp-ai-tool-robotics-list-runs.php',
			'class-wp-mcp-ai-tool-robotics-summarize-run.php',
			'class-wp-mcp-ai-tool-robotics-compare-runs.php',
			'class-wp-mcp-ai-tool-robotics-pit-report.php',
		);
		foreach ( $files as $file ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/' . $file;
		}

		WP_MCP_AI_Robotics_Training_Run_CPT::register();

		$this->fixtures = WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/tests/fixtures';
		$this->expected = require $this->fixtures . '/expected-values.php';
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		delete_option( 'wp_mcp_ai_robotics_training_settings' );
		parent::tearDown();
	}

	/**
	 * Explicit role map used by the metric oracle tests.
	 *
	 * @return array
	 */
	private function channel_map() {
		return array(
			'voltage'         => 'voltage',
			'loop_time'       => 'loop_time_ms',
			'can_utilization' => 'can_utilization_pct',
			'motor_currents'  => array(
				'drive_left'  => 'motor_current_drive_left',
				'drive_right' => 'motor_current_drive_right',
			),
		);
	}

	/**
	 * CSV and JSON exports of the same run produce identical metrics.
	 */
	public function test_csv_and_json_parse_produce_identical_metrics() {
		$csv_parser  = new WP_MCP_AI_Robotics_Training_Run_Parser_CSV();
		$json_parser = new WP_MCP_AI_Robotics_Training_Run_Parser_JSON( 'advantagescope_json' );

		$csv  = $csv_parser->parse( file_get_contents( $this->fixtures . '/run/base.csv' ) );
		$json = $json_parser->parse( file_get_contents( $this->fixtures . '/run/base.json' ) );

		$this->assertIsArray( $csv );
		$this->assertIsArray( $json );
		$this->assertSame( 5, count( $csv['channels'] ) );

		$thresholds   = array( 'stator_limits_a' => array( 'drive_left' => 25.0 ) );
		$csv_metrics  = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $csv, $this->channel_map(), $thresholds );
		$json_metrics = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $json, $this->channel_map(), $thresholds );

		$this->assertSame(
			WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $csv_metrics['metrics'] ),
			WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $json_metrics['metrics'] )
		);
		$this->assertSame(
			WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $csv_metrics['anomalies'] ),
			WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $json_metrics['anomalies'] )
		);
	}

	/**
	 * Metric oracle values for the 100-sample base fixture.
	 */
	public function test_metric_oracle_values() {
		$csv_parser = new WP_MCP_AI_Robotics_Training_Run_Parser_CSV();
		$parsed     = $csv_parser->parse( file_get_contents( $this->fixtures . '/run/base.csv' ) );
		$computed   = WP_MCP_AI_Robotics_Training_Run_Metrics::compute(
			$parsed,
			$this->channel_map(),
			array( 'stator_limits_a' => array( 'drive_left' => 25.0 ) )
		);
		$exp        = $this->expected['run']['base'];
		$m          = $computed['metrics'];

		$this->assertSame( $exp['duration_s'], $m['duration_s']['value'] );
		$this->assertSame( $exp['sample_count'], $m['sample_count']['value'] );
		$this->assertSame( $exp['voltage_min_v'], $m['voltage_min_v']['value'] );
		$this->assertSame( $exp['voltage_mean_v'], $m['voltage_mean_v']['value'] );
		$this->assertSame( $exp['voltage_dip_count'], $m['voltage_dip_count']['value'] );
		$this->assertSame( $exp['voltage_time_below'], $m['voltage_time_below_threshold_s']['value'] );
		$this->assertSame( $exp['loop_time_p95_ms'], $m['loop_time_p95_ms']['value'] );
		$this->assertSame( $exp['loop_time_p99_ms'], $m['loop_time_p99_ms']['value'] );
		$this->assertSame( $exp['loop_overrun_count'], $m['loop_overrun_count']['value'] );
		$this->assertSame( $exp['can_utilization_max'], $m['can_utilization_max_pct']['value'] );
		$this->assertSame( $exp['can_utilization_mean'], $m['can_utilization_mean_pct']['value'] );
		$this->assertSame( $exp['motor_left_max_a'], $m['motor_current_max_a.drive_left']['value'] );
		$this->assertSame( $exp['motor_right_max_a'], $m['motor_current_max_a.drive_right']['value'] );
		$this->assertTrue( $m['motor_current_over_limit.drive_left']['value'] );

		$codes = array_column( $computed['anomalies'], 'code' );
		$this->assertSame(
			array_merge( $exp['anomalies'], array( 'motor_current_over_limit' ) ),
			$codes
		);
		$this->assertTrue( $computed['coverage']['timestamps'] );
		$this->assertTrue( $computed['coverage']['voltage'] );
		$this->assertTrue( $computed['coverage']['loop_time'] );
		$this->assertTrue( $computed['coverage']['can_utilization'] );
		$this->assertSame( 2, $computed['coverage']['motor_currents'] );
		$this->assertSame( array(), $computed['coverage']['missing_roles'] );
	}

	/**
	 * A CSV without a loop-time channel reports coverage false and a missing_channels anomaly.
	 */
	public function test_missing_loop_channel_coverage() {
		$csv_parser = new WP_MCP_AI_Robotics_Training_Run_Parser_CSV();
		$parsed     = $csv_parser->parse( file_get_contents( $this->fixtures . '/run/missing-loop.csv' ) );
		$computed   = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $parsed );

		$this->assertFalse( $computed['coverage']['loop_time'] );
		$this->assertSame( array( 'loop_time' ), $computed['coverage']['missing_roles'] );
		$this->assertNull( $computed['metrics']['loop_time_p95_ms'] );

		$codes = array_column( $computed['anomalies'], 'code' );
		$this->assertContains( 'missing_channels', $codes );
	}

	/**
	 * Importing the same payload twice is idempotent by hash.
	 */
	public function test_import_run_data_is_idempotent_by_hash() {
		$tool = new WP_MCP_AI_Tool_Robotics_Import_Run_Data();
		$args = array(
			'label'       => 'Pit run 1',
			'format'      => 'advantagescope_csv',
			'data'        => file_get_contents( $this->fixtures . '/run/base.csv' ),
			'channel_map' => $this->channel_map(),
		);

		$first = $tool->execute( $args );
		$this->assertIsArray( $first );
		$this->assertTrue( $first['success'] );
		$this->assertTrue( $first['created'] );
		$this->assertGreaterThan( 0, $first['run_id'] );

		$second = $tool->execute( $args );
		$this->assertIsArray( $second );
		$this->assertTrue( $second['success'] );
		$this->assertFalse( $second['created'] );
		$this->assertSame( $first['run_id'], $second['run_id'] );

		$runs = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Run_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);
		$this->assertCount( 1, $runs, 'The same payload must not create a second run record.' );
	}

	/**
	 * Raw payload rows are never persisted; only derived metrics and metadata.
	 */
	public function test_raw_payload_is_not_persisted() {
		$tool   = new WP_MCP_AI_Tool_Robotics_Import_Run_Data();
		$result = $tool->execute(
			array(
				'label'  => 'Pit run notes',
				'format' => 'advantagescope_csv',
				'data'   => file_get_contents( $this->fixtures . '/run/base.csv' ),
				'notes'  => 'Battery swapped before match.',
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['created'] );
		$run_id = (int) $result['run_id'];

		$all_meta = get_post_meta( $run_id );
		foreach ( $all_meta as $key => $values ) {
			$blob = wp_json_encode( $values );
			$this->assertStringNotContainsString( '12.6,12,40', (string) $blob, "Meta {$key} must not contain raw CSV rows." );
			$this->assertStringNotContainsString( '0.02,12.6', (string) $blob, "Meta {$key} must not contain raw timestamped rows." );
		}
	}

	/**
	 * Compare reports the voltage delta and lists metrics only present in compare.
	 */
	public function test_compare_runs_deltas() {
		$import = new WP_MCP_AI_Tool_Robotics_Import_Run_Data();

		$base    = $import->execute(
			array(
				'label'  => 'Base run',
				'format' => 'advantagescope_csv',
				'data'   => file_get_contents( $this->fixtures . '/run/base.csv' ),
			)
		);
		$compare = $import->execute(
			array(
				'label'  => 'Compare run',
				'format' => 'advantagescope_csv',
				'data'   => file_get_contents( $this->fixtures . '/run/compare.csv' ),
			)
		);

		$this->assertIsArray( $base );
		$this->assertIsArray( $compare );

		$tool   = new WP_MCP_AI_Tool_Robotics_Compare_Runs();
		$result = $tool->execute(
			array(
				'base_run_id'    => $base['run_id'],
				'compare_run_id' => $compare['run_id'],
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );

		$voltage_delta = null;
		foreach ( $result['deltas'] as $delta ) {
			if ( 'voltage_min_v' === $delta['metric'] ) {
				$voltage_delta = $delta;
				break;
			}
		}
		$this->assertNotNull( $voltage_delta );
		$this->assertSame( $this->expected['run']['compare']['voltage_delta'], $voltage_delta['delta'] );
		$this->assertContains(
			$this->expected['run']['compare']['missing_in_base'],
			$result['missing_in_base']
		);
	}

	/**
	 * Turning the Robot Companion sub-toggle off disables Feature B tools.
	 */
	public function test_robot_companion_sub_toggle_disabled() {
		update_option( 'wp_mcp_ai_robotics_training_settings', array( 'enable_robot_companion' => false ) );

		$import = new WP_MCP_AI_Tool_Robotics_Import_Run_Data();
		$result = $import->execute(
			array(
				'label'  => 'Disabled run',
				'format' => 'advantagescope_csv',
				'data'   => file_get_contents( $this->fixtures . '/run/base.csv' ),
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'robotics_robot_companion_disabled', $result->get_error_code() );
	}
}
