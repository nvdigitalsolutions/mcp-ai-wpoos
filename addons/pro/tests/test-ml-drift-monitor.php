<?php
/**
 * ML drift monitor tests.
 *
 * Proposal 198 Epic 3: detector selection, ensemble agreement/sustain, the
 * additive payload keys, and the measurement ids.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;
use Nvoos\Core\Domain\Ml\ValueObject\ModelArtifact;

require_once __DIR__ . '/class-wp-mcp-ai-test-counting-model-store.php';

/**
 * Drift monitor tests.
 */
class WP_MCP_AI_ML_Drift_Monitor_Test extends WP_UnitTestCase {

	/**
	 * Load dependencies, install the metric table, enable the toolkit.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-drift-monitor.php';

		if ( ! class_exists( 'WP_MCP_AI_Metric_Event_Store' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/measurement/class-wp-mcp-ai-metric-event-store.php';
		}

		if ( class_exists( 'WP_MCP_AI_Metric_Event_Store' ) ) {
			WP_MCP_AI_Metric_Event_Store::get_instance()->install();
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_advanced_analytics_toolkit' => true ) );
	}

	/**
	 * Reset filters.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_ml_drift_detector' );
		remove_all_actions( 'wp_mcp_ai_ml_drift_detected' );
		remove_all_actions( 'wp_mcp_ai_ml_drift_alert' );

		parent::tearDown();
	}

	/**
	 * The default detector is PSI and the legacy payload is unchanged.
	 */
	public function test_the_default_detector_preserves_the_legacy_payload(): void {
		$result = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$this->assertNotWPError( $result );

		$drift = $result['drift'];

		$this->assertSame( 'psi', $drift['detector'] );
		$this->assertSame( 'significant', $drift['overall_status'] );
		$this->assertNotNull( $drift['overall_psi'] );
		$this->assertSame( 'significant', $drift['features']['x']['status'] );
		$this->assertSame( 60, $drift['reference_rows'] );
		$this->assertSame( 60, $drift['current_rows'] );
		$this->assertTrue( $drift['detected'] );
		$this->assertSame( 'significant', $drift['severity'] );
		$this->assertSame( 0.1, $drift['threshold'] );
	}

	/**
	 * A stable window reports stable and raises no alert.
	 */
	public function test_a_stable_window_does_not_alert(): void {
		$alerts = 0;
		add_action(
			'wp_mcp_ai_ml_drift_alert',
			static function () use ( &$alerts ) {
				++$alerts;
			}
		);

		$rows   = $this->rows( 1.0 );
		$result = $this->check( $rows, $rows );
		$this->assertNotWPError( $result );

		$this->assertSame( 'stable', $result['drift']['overall_status'] );
		$this->assertFalse( $result['drift']['detected'] );
		$this->assertSame( 0, $alerts );
	}

	/**
	 * The setting selects KSWIN.
	 */
	public function test_the_setting_selects_kswin(): void {
		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_advanced_analytics_toolkit' => true,
				'ml_drift_detector'                 => 'kswin',
			)
		);

		$result = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$this->assertNotWPError( $result );

		$drift = $result['drift'];

		$this->assertSame( 'kswin', $drift['detector'] );
		$this->assertSame( 'significant', $drift['overall_status'] );
		$this->assertNull( $drift['overall_psi'] );
		$this->assertTrue( $drift['features']['x']['detected'] );
	}

	/**
	 * The filter overrides the setting.
	 */
	public function test_the_filter_overrides_the_setting(): void {
		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_advanced_analytics_toolkit' => true,
				'ml_drift_detector'                 => 'kswin',
			)
		);

		add_filter(
			'wp_mcp_ai_ml_drift_detector',
			static function () {
				return 'psi';
			}
		);

		$result = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$this->assertNotWPError( $result );
		$this->assertSame( 'psi', $result['drift']['detector'] );
	}

	/**
	 * An unknown detector falls back to PSI rather than disabling the check.
	 */
	public function test_an_unknown_detector_falls_back_to_psi(): void {
		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_advanced_analytics_toolkit' => true,
				'ml_drift_detector'                 => 'not-a-detector',
			)
		);

		$result = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$this->assertNotWPError( $result );
		$this->assertSame( 'psi', $result['drift']['detector'] );
	}

	/**
	 * The ensemble fires on agreement and records the sub-signals.
	 */
	public function test_the_ensemble_requires_agreement(): void {
		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_advanced_analytics_toolkit' => true,
				'ml_drift_detector'                 => 'ensemble',
			)
		);

		$result = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$this->assertNotWPError( $result );

		$drift = $result['drift'];

		$this->assertSame( 'ensemble', $drift['detector'] );
		$this->assertTrue( $drift['metadata']['agreement'] );
		$this->assertFalse( $drift['metadata']['sustained'] );
		$this->assertTrue( $drift['detected'] );
		$this->assertSame( 'significant', $drift['severity'] );
		$this->assertArrayHasKey( 'psi', $drift['metadata']['signals'] );
		$this->assertArrayHasKey( 'kswin', $drift['metadata']['signals'] );
		$this->assertNotNull( $drift['overall_psi'] );
	}

	/**
	 * A second consecutive detection is recorded as sustained.
	 */
	public function test_the_ensemble_remembers_the_previous_check(): void {
		update_option(
			'wp_mcp_ai_settings',
			array(
				'enable_advanced_analytics_toolkit' => true,
				'ml_drift_detector'                 => 'ensemble',
			)
		);

		$this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );
		$second = $this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );

		$this->assertNotWPError( $second );
		$this->assertTrue( $second['drift']['metadata']['sustained'] );
		$this->assertTrue( $second['drift']['detected'] );
	}

	/**
	 * The alert payload carries the detector, threshold, and severity.
	 */
	public function test_the_alert_payload_adds_the_detector_keys(): void {
		$captured = array();
		add_action(
			'wp_mcp_ai_ml_drift_alert',
			static function ( $model_id, $payload ) use ( &$captured ) {
				$captured = $payload;
			},
			10,
			2
		);

		$this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );

		$this->assertSame( 'psi', $captured['detector'] );
		$this->assertSame( 0.1, $captured['threshold'] );
		$this->assertSame( 'significant', $captured['severity'] );
		$this->assertArrayHasKey( 'overall_status', $captured );
		$this->assertArrayHasKey( 'overall_psi', $captured );
	}

	/**
	 * Every drift measurement id is written.
	 */
	public function test_the_measurement_ids_are_recorded(): void {
		$this->check( $this->rows( 1.0 ), $this->rows( 1001.0 ) );

		$store = WP_MCP_AI_Metric_Event_Store::get_instance();
		$since = time() - 10;

		foreach ( array( 'ml.drift.psi', 'ml.drift.statistic', 'ml.drift.detected', 'ml.drift.detector' ) as $metric ) {
			$rows = $store->query_by_metric( $metric, $since );
			$this->assertNotSame( array(), $rows, 'No measurement recorded for ' . $metric );
		}

		$detected = $store->query_by_metric( 'ml.drift.detected', $since );
		$this->assertSame( 1.0, (float) $detected[0]['metric_value'] );
	}

	/**
	 * Run a drift check against a fresh artifact.
	 *
	 * @param array $reference Reference rows.
	 * @param array $current   Current rows.
	 * @return array|WP_Error
	 */
	private function check( array $reference, array $current ) {
		$store    = new WP_MCP_AI_Test_Counting_Model_Store();
		$artifact = new ModelArtifact(
			'm1',
			'linear_regression',
			1,
			array(),
			null,
			new FeatureSpec( array( 'x' ), array( 'x' => 'numeric' ) ),
			array(),
			array( 'weights' => array( 1.0 ) ),
			'2026-01-01'
		);
		$store->save( $artifact );

		$service = new WP_MCP_AI_ML_Service( $store );
		if ( ! $service->is_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+ and an enabled service.' );
		}

		return $service->drift_check( 'm1', $reference, $current, 5 );
	}

	/**
	 * Build a numeric column.
	 *
	 * @param float $start First value.
	 * @return array
	 */
	private function rows( $start ) {
		$rows = array();
		for ( $index = 0; $index < 60; $index++ ) {
			$rows[] = array( 'x' => $start + $index );
		}

		return $rows;
	}
}
