<?php

/**
 * ML harness and migration tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group tools
 * @group pro
 * @group ml
 */

/**
 * ML harness integration and migrated analytics tools.
 */
class Test_WP_MCP_AI_ML_Harness extends WP_UnitTestCase {

	/**
	 * Set up test dependencies.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-eval-suite.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-harness-bridge.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-revenue-forecast.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-churn-prediction.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/analytics/class-wp-mcp-ai-tool-customer-segmentation-ml.php';
	}

	/**
	 * The ML suite is registered with the ml_model artifact type.
	 */
	public function test_ml_eval_suite_registers_with_ml_model_artifact_type(): void {
		$registry = WP_MCP_AI_Eval_Suite_Registry::get_instance();
		$registry->boot();

		$suite = $registry->get( WP_MCP_AI_ML_Eval_Suite::SLUG );

		$this->assertNotNull( $suite );
		$this->assertSame( 'ml_model', $suite->get_artifact_type() );
	}

	/**
	 * The learned scorer returns the incoming score when no model exists.
	 */
	public function test_tool_scorer_is_inert_without_a_model(): void {
		$score = WP_MCP_AI_ML_Harness_Bridge::score_tool( 1.25, new stdClass(), 'general', array(), array(), null );

		$this->assertSame( 1.25, $score );
	}

	/**
	 * Linear forecasting uses the engine and reports metrics.
	 */
	public function test_revenue_linear_forecast_uses_engine_and_reports_metrics(): void {
		if ( ! class_exists( '\Nvoos\Core\Infrastructure\Ml\Algorithm\LinearRegression' ) ) {
			$this->markTestSkipped( 'ML engine is not loaded.' );
		}

		$tool   = new WP_MCP_AI_Tool_Revenue_Forecast();
		$method = new ReflectionMethod( $tool, 'forecast_linear_regression' );
		$method->setAccessible( true );

		$data = array();
		for ( $i = 1; $i <= 12; ++$i ) {
			$data[] = array( 'revenue' => 100.0 * $i );
		}

		$forecast = $method->invoke( $tool, $data, 3, 0.95 );
		$this->assertIsArray( $forecast );
		$this->assertCount( 3, $forecast );

		$property = new ReflectionProperty( $tool, 'last_model' );
		$property->setAccessible( true );
		$model = $property->getValue( $tool );

		$this->assertSame( 'linear_regression', $model['algorithm'] );
		$this->assertTrue( $model['engine'] );
		$this->assertEqualsWithDelta( 1.0, $model['metrics']['r2'], 1.0e-9 );
		$this->assertGreaterThanOrEqual( 0.0, $forecast[0]['lower_bound'] );
		$this->assertGreaterThanOrEqual( $forecast[0]['lower_bound'], $forecast[0]['upper_bound'] );
	}

	/**
	 * Segmentation uses the engine and records diagnostics.
	 */
	public function test_segmentation_engine_clustering_reports_diagnostics(): void {
		if ( ! class_exists( '\Nvoos\Core\Infrastructure\Ml\Algorithm\KMeans' ) ) {
			$this->markTestSkipped( 'ML engine is not loaded.' );
		}

		$tool     = new WP_MCP_AI_Tool_Customer_Segmentation_ML();
		$method   = new ReflectionMethod( $tool, 'perform_engine_clustering' );
		$method->setAccessible( true );
		$features = array(
			1 => array( 0.0, 1.0, 10.0 ),
			2 => array( 1.0, 1.0, 12.0 ),
			3 => array( 10.0, 20.0, 500.0 ),
			4 => array( 11.0, 20.0, 520.0 ),
		);

		$assignments = $method->invoke( $tool, $features, 2, 'rfm', 42 );
		$this->assertCount( 4, $assignments );
		$this->assertSame( $assignments[1], $assignments[2] );
		$this->assertSame( $assignments[3], $assignments[4] );
		$this->assertNotSame( $assignments[1], $assignments[3] );

		$property = new ReflectionProperty( $tool, 'last_diagnostics' );
		$property->setAccessible( true );
		$diagnostics = $property->getValue( $tool );

		$this->assertSame( 'kmeans++', $diagnostics['algorithm'] );
		$this->assertGreaterThan( 0.0, $diagnostics['inertia'] );
	}

	/**
	 * Scorecard probabilities increase monotonically with the risk score.
	 */
	public function test_churn_scorecard_probability_is_monotonic(): void {
		$tool   = new WP_MCP_AI_Tool_Churn_Prediction();
		$method = new ReflectionMethod( $tool, 'scorecard_probability' );
		$method->setAccessible( true );

		$low  = $method->invoke( $tool, 20 );
		$mid  = $method->invoke( $tool, 50 );
		$high = $method->invoke( $tool, 80 );

		$this->assertLessThan( $mid, $low );
		$this->assertLessThan( $high, $mid );
		$this->assertEqualsWithDelta( 0.5, $mid, 1.0e-9 );
	}
}
