<?php
/**
 * Inventory forecast model_based block tests.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   tools
 * @group   pro
 * @group   ml
 */

/**
 * Inventory forecast model_based block tests.
 */
class WP_MCP_AI_Inventory_Forecast_Model_Test extends WP_UnitTestCase {

	/**
	 * Load the tool file.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$tool_path = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH . 'includes/tools/ecommerce/class-wp-mcp-ai-tool-inventory-forecast.php'
			: dirname( __DIR__ ) . '/includes/tools/ecommerce/class-wp-mcp-ai-tool-inventory-forecast.php';

		if ( file_exists( $tool_path ) ) {
			require_once $tool_path;
		}
	}

	/**
	 * Reset the opt-in filter.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_inventory_forecast_model' );
		parent::tearDown();
	}

	/**
	 * Build a contiguous daily history.
	 *
	 * @param int      $days Number of days.
	 * @param callable $qty  Quantity factory receiving the day index and weekday.
	 * @return array
	 */
	private function history( $days, $qty ) {
		$history = array();
		$start   = strtotime( '2026-01-05' );

		for ( $index = 0; $index < $days; $index++ ) {
			$date      = gmdate( 'Y-m-d', strtotime( '+' . $index . ' days', $start ) );
			$weekday   = (int) gmdate( 'N', strtotime( $date ) );
			$history[] = array(
				'date'     => $date,
				'quantity' => (int) call_user_func( $qty, $index, $weekday ),
			);
		}

		return $history;
	}

	/**
	 * Invoke the protected model-based helper.
	 *
	 * @param array $sales_history   Sales history.
	 * @param int   $forecast_period Forecast period.
	 * @return array|null
	 */
	private function model_based( $sales_history, $forecast_period ) {
		$method = new ReflectionMethod( WP_MCP_AI_Tool_Inventory_Forecast::class, 'model_based_demand' );
		$method->setAccessible( true );

		return $method->invoke( new WP_MCP_AI_Tool_Inventory_Forecast(), $sales_history, $forecast_period );
	}

	/**
	 * The block is opt-in and absent by default.
	 */
	public function test_model_block_is_opt_in(): void {
		$history = $this->history(
			60,
			static function () {
				return 0;
			}
		);

		$this->assertNull( $this->model_based( $history, 30 ) );
	}

	/**
	 * Short history is reported without attempting a fit.
	 */
	public function test_model_block_requires_contiguous_history(): void {
		if ( ! $this->engine_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+.' );
		}

		add_filter( 'wp_mcp_ai_inventory_forecast_model', '__return_true' );

		$history = $this->history(
			10,
			static function () {
				return 0;
			}
		);
		$block   = $this->model_based( $history, 14 );

		$this->assertFalse( $block['available'] );
		$this->assertSame( 'insufficient_data', $block['reason'] );
		$this->assertSame( 28, $block['minimum_days'] );
	}

	/**
	 * Flat sales agree with the deterministic average-based forecast.
	 *
	 * This is the golden migration case: when demand is constant and every day
	 * has a sale, both paths must land on the same total.
	 */
	public function test_model_block_matches_deterministic_forecast_on_flat_sales(): void {
		if ( ! $this->engine_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+.' );
		}

		add_filter( 'wp_mcp_ai_inventory_forecast_model', '__return_true' );

		$history = $this->history(
			90,
			static function () {
				return 5;
			}
		);
		$block   = $this->model_based( $history, 30 );

		$this->assertTrue( $block['available'] );
		$this->assertSame( 'linear_regression', $block['algorithm'] );
		$this->assertSame( 90, $block['sample_days'] );
		$this->assertArrayHasKey( 'r2', $block['holdout'] );

		// Deterministic: 5 units/day * 30 days * stable multiplier = 150.
		$this->assertEqualsWithDelta( 150.0, $block['forecasted_demand'], 15.0 );
	}

	/**
	 * Weekly seasonality is captured by the sine/cosine features.
	 */
	public function test_model_block_captures_weekly_seasonality(): void {
		if ( ! $this->engine_available() ) {
			$this->markTestSkipped( 'ML engine requires PHP 8.2+.' );
		}

		add_filter( 'wp_mcp_ai_inventory_forecast_model', '__return_true' );

		$history = $this->history(
			56,
			static function ( $index, $weekday ) {
				return $weekday >= 6 ? 10 : 2;
			}
		);
		$block   = $this->model_based( $history, 14 );

		$this->assertTrue( $block['available'] );

		// Two weeks at 5*2 + 2*10 = 30 units per week.
		$this->assertEqualsWithDelta( 60.0, $block['forecasted_demand'], 12.0 );
	}

	/**
	 * Whether the core engine can be loaded in this environment.
	 *
	 * @return bool
	 */
	private function engine_available() {
		return PHP_VERSION_ID >= 80200
			&& class_exists( '\\Nvoos\\Core\\Infrastructure\\Ml\\Algorithm\\LinearRegression' )
			&& class_exists( '\\Nvoos\\Core\\Domain\\Ml\\Service\\RegressionMetrics' );
	}
}
