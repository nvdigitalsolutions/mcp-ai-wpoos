<?php
/**
 * ML Models admin screen trust-signal formatting tests.
 *
 * Proposal 198 §4.4: the read-only model list must show the signals the
 * admission gate reads (baseline gain, worst robustness case, runtime), and
 * must distinguish "no measurement" from zero.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group   pro
 * @group   ml
 */

/**
 * Trust-signal formatter tests.
 */
class WP_MCP_AI_ML_Models_Page_Signals_Test extends WP_UnitTestCase {

	/**
	 * Load the admin page.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		$base = defined( 'WP_MCP_AI_PRO_PATH' )
			? WP_MCP_AI_PRO_PATH
			: dirname( __DIR__ ) . '/';

		$files = array(
			$base . 'includes/ml/class-wp-mcp-ai-ml-service.php',
			$base . 'includes/admin/class-wp-mcp-ai-ml-models-page.php',
		);

		foreach ( $files as $file ) {
			if ( file_exists( $file ) ) {
				require_once $file;
			}
		}
	}

	/**
	 * All three signals render when the card carries them.
	 */
	public function test_all_signals_render(): void {
		$lines = $this->invoke(
			array(
				'model_card' => array(
					'evaluation_data' => array(
						'model_baseline' => array( 'gain' => 0.061 ),
						'degradation'    => array(
							'worst_case'  => 'gaussian_0.10',
							'worst_delta' => 0.21,
						),
						'runtime_ms'     => 1240,
					),
				),
			)
		);

		$this->assertCount( 3, $lines );
		$this->assertSame( 'Baseline gain: +0.061', $lines[0] );
		$this->assertSame( 'Worst case: gaussian_0.10 (+0.210)', $lines[1] );
		$this->assertStringStartsWith( 'Runtime: ', $lines[2] );
		$this->assertStringContainsString( '1,240', $lines[2] );
	}

	/**
	 * A negative gain keeps its sign.
	 */
	public function test_a_negative_gain_keeps_its_sign(): void {
		$lines = $this->invoke(
			array(
				'model_card' => array(
					'evaluation_data' => array(
						'model_baseline' => array( 'gain' => -0.2 ),
					),
				),
			)
		);

		$this->assertSame( array( 'Baseline gain: -0.200' ), $lines );
	}

	/**
	 * A failed baseline is reported, not shown as zero.
	 */
	public function test_a_failed_baseline_is_reported(): void {
		$lines = $this->invoke(
			array(
				'model_card' => array(
					'evaluation_data' => array(
						'model_baseline' => array(
							'gain'  => null,
							'error' => 'baseline_failed',
						),
					),
				),
			)
		);

		$this->assertSame( array( 'Baseline: unavailable' ), $lines );
	}

	/**
	 * A missing measurement is omitted; a measured zero is shown.
	 */
	public function test_a_measured_zero_is_not_confused_with_a_missing_value(): void {
		$this->assertSame( array(), $this->invoke( array() ) );

		$lines = $this->invoke(
			array(
				'model_card' => array(
					'evaluation_data' => array( 'runtime_ms' => 0 ),
				),
			)
		);

		$this->assertCount( 1, $lines );
		$this->assertStringStartsWith( 'Runtime: ', $lines[0] );
	}

	/**
	 * Invoke the private formatter.
	 *
	 * @param array $model Model summary fixture.
	 * @return array
	 */
	private function invoke( array $model ) {
		$method = new ReflectionMethod( 'WP_MCP_AI_ML_Models_Page', 'trust_signals' );
		$method->setAccessible( true );

		return $method->invoke( new WP_MCP_AI_ML_Models_Page(), $model );
	}
}
