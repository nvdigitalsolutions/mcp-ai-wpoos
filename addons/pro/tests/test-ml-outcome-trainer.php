<?php
/**
 * ML outcome training tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

/**
 * Outcome trainer and promotion-gated scorer tests.
 */
class WP_MCP_AI_ML_Outcome_Trainer_Test extends WP_UnitTestCase {

	/**
	 * Load the trainer and bridge.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' ) ? WP_MCP_AI_PRO_PATH . 'includes/ml/' : dirname( __DIR__ ) . '/includes/ml/';

		foreach ( array( 'class-wp-mcp-ai-ml-promotion-gate.php', 'class-wp-mcp-ai-ml-harness-bridge.php', 'class-wp-mcp-ai-ml-outcome-trainer.php' ) as $file ) {
			if ( file_exists( $base . $file ) ) {
				require_once $base . $file;
			}
		}
	}

	/**
	 * Clean options, filters, and scheduled events.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_ml_outcome_training_enabled' );
		remove_all_filters( 'wp_mcp_ai_ml_outcome_training_min_rows' );
		remove_all_filters( 'wp_mcp_ai_ml_enabled' );

		$scheduled = wp_next_scheduled( WP_MCP_AI_ML_Outcome_Trainer::CRON_HOOK );
		if ( false !== $scheduled ) {
			wp_unschedule_event( $scheduled, WP_MCP_AI_ML_Outcome_Trainer::CRON_HOOK );
		}

		delete_option( 'wp_mcp_ai_settings' );
		delete_option( WP_MCP_AI_ML_Outcome_Trainer::LAST_RUN_OPTION );
		delete_option( WP_MCP_AI_Tool_Chain_Acceptance_Tracker::METRIC_KEY );
		delete_option( 'wp_mcp_ai_ml_admitted_aliases' );
		delete_option( 'wp_mcp_ai_ml_promotion_log' );

		parent::tearDown();
	}

	/**
	 * Whether the ML engine can run in this environment.
	 *
	 * @return bool
	 */
	private function engine_available() {
		return PHP_VERSION_ID >= 80200
			&& class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' );
	}

	/**
	 * Outcome training is opt-in.
	 */
	public function test_enabled_defaults_off(): void {
		$this->assertFalse( WP_MCP_AI_ML_Outcome_Trainer::enabled() );

		add_filter( 'wp_mcp_ai_ml_outcome_training_enabled', '__return_true' );

		$this->assertSame( $this->engine_available(), WP_MCP_AI_ML_Outcome_Trainer::enabled() );
	}

	/**
	 * The trainer converts chain outcomes into labelled rows.
	 */
	public function test_collect_rows_builds_labelled_rows(): void {
		if ( ! class_exists( 'WP_MCP_AI_Tool_Registry' ) || ! class_exists( 'WP_MCP_AI_Tool_Chain_Acceptance_Tracker' ) ) {
			$this->markTestSkipped( 'Tool registry or acceptance tracker is not loaded.' );
		}

		$registry = WP_MCP_AI_Tool_Registry::get_instance();
		if ( ! is_object( $registry->get_tool( 'get_post' ) ) || ! is_object( $registry->get_tool( 'delete_post' ) ) ) {
			$this->markTestSkipped( 'Fixture tools are not registered.' );
		}

		update_option(
			WP_MCP_AI_Tool_Chain_Acceptance_Tracker::METRIC_KEY,
			array(
				'history' => array(
					array(
						'task_id'         => 'task_1',
						'task_type'       => 'content',
						'predicted'       => array( 'get_post', 'delete_post' ),
						'executed'        => array( 'get_post' ),
						'acceptance_rate' => 0.5,
						'recorded_at'     => time(),
					),
				),
			),
			false
		);

		$rows = WP_MCP_AI_ML_Outcome_Trainer::collect_rows();

		$this->assertCount( 2, $rows );
		$this->assertSame( 1.0, $rows[0]['accepted'] );
		$this->assertSame( 0.0, $rows[1]['accepted'] );
		$this->assertSame( 0.5, $rows[0]['acceptance_rate'] );

		foreach ( WP_MCP_AI_ML_Harness_Bridge::FEATURES as $feature ) {
			$this->assertArrayHasKey( $feature, $rows[0] );
		}
	}

	/**
	 * Insufficient history fails closed without training.
	 */
	public function test_run_reports_insufficient_data(): void {
		if ( ! $this->engine_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+.' );
		}

		add_filter( 'wp_mcp_ai_ml_outcome_training_enabled', '__return_true' );
		add_filter(
			'wp_mcp_ai_ml_outcome_training_min_rows',
			static function () {
				return 1000;
			}
		);

		$report = WP_MCP_AI_ML_Outcome_Trainer::run();

		$this->assertSame( 'insufficient_data', $report['status'] );
		$this->assertSame( 1000, $report['minimum'] );

		$last = get_option( WP_MCP_AI_ML_Outcome_Trainer::LAST_RUN_OPTION, array() );
		$this->assertSame( 'insufficient_data', $last['status'] );
	}

	/**
	 * Disabled sites report disabled and never train.
	 */
	public function test_run_reports_disabled(): void {
		$report = WP_MCP_AI_ML_Outcome_Trainer::run();

		$this->assertSame( 'disabled', $report['status'] );
	}

	/**
	 * Enabling the loop schedules the weekly tick and disabling removes it.
	 */
	public function test_maybe_schedule_tracks_the_setting(): void {
		if ( ! $this->engine_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+.' );
		}

		add_filter( 'wp_mcp_ai_ml_outcome_training_enabled', '__return_true' );
		WP_MCP_AI_ML_Outcome_Trainer::maybe_schedule();
		$this->assertNotFalse( wp_next_scheduled( WP_MCP_AI_ML_Outcome_Trainer::CRON_HOOK ) );

		remove_all_filters( 'wp_mcp_ai_ml_outcome_training_enabled' );
		WP_MCP_AI_ML_Outcome_Trainer::maybe_schedule();
		$this->assertFalse( wp_next_scheduled( WP_MCP_AI_ML_Outcome_Trainer::CRON_HOOK ) );
	}

	/**
	 * Scorer training passes the promotion gate before moving the alias.
	 */
	public function test_train_scorer_promotes_through_the_gate(): void {
		if ( ! $this->engine_available() || ! class_exists( 'WP_MCP_AI_ML_Service' ) || ! class_exists( '\\Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			$this->markTestSkipped( 'ML service, store, or engine is not loaded.' );
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_advanced_analytics_toolkit' => true ) );

		$service = new WP_MCP_AI_ML_Service();
		if ( ! $service->is_available() ) {
			$this->markTestSkipped( 'ML service is unavailable.' );
		}

		$rows = array();
		for ( $index = 0; $index < 80; $index++ ) {
			$signal = $index / 80;
			$rows[] = array(
				'base_score'       => 1.0,
				'attention_score'  => ( ( $index * 7 ) % 11 ) / 10,
				'acceptance_rate'  => $signal,
				'risk_level'       => (float) ( $index % 3 ),
				'capability_count' => (float) ( $index % 5 ),
				'is_write'         => 0.0 === $index % 3 ? 1.0 : 0.0,
				'accepted'         => $signal >= 0.5 ? 1 : 0,
			);
		}

		$result = WP_MCP_AI_ML_Harness_Bridge::train_scorer( $rows );

		$this->assertNotWPError( $result );
		$this->assertArrayHasKey( 'promotion', $result );
		$this->assertTrue( $result['promotion']['promoted'] );

		$store = new \Nvoos\WordPress\Adapter\MlModelStore();
		$this->assertSame( $result['model']['id'], $store->resolveAlias( WP_MCP_AI_ML_Harness_Bridge::MODEL_ALIAS ) );
		$this->assertTrue( WP_MCP_AI_ML_Promotion_Gate::is_approved( WP_MCP_AI_ML_Harness_Bridge::MODEL_ALIAS ) );
	}
}
