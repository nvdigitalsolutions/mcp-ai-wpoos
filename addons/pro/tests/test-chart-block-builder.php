<?php
/**
 * Tests for the chart block builder (Proposal 186 W6).
 *
 * @package WP_MCP_AI_Pro
 * @since   1.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Chart_Block_Builder' ) ) {
	require_once dirname( __DIR__ ) . '/includes/analytics/class-wp-mcp-ai-chart-block-builder.php';
}

/**
 * Chart block builder contract.
 */
class Test_WP_MCP_AI_Chart_Block_Builder extends WP_UnitTestCase {

	/**
	 * Report data becomes one column chart block.
	 */
	public function test_report_data_builds_a_column_chart() {
		$block = WP_MCP_AI_Chart_Block_Builder::from_report_data(
			array(
				'total_revenue' => array( 'value' => 1200.5 ),
				'orders'        => array( 'value' => 30 ),
			),
			array(
				'title' => 'Q4',
				'key'   => 'report_abc',
			)
		);

		$this->assertIsArray( $block );
		$this->assertSame( 'chart', $block['_type'] );
		$this->assertSame( 'column', $block['type'] );
		$this->assertSame( array( 'Total Revenue', 'Orders' ), $block['labels'] );
		$this->assertSame( 'Q4', $block['title'] );
		$this->assertSame( 'report_abc', $block['_key'] );
		$this->assertTrue( $block['table'] );
		$this->assertSame( 1200.5, $block['series'][0]['values'][0] );
		$this->assertSame( 30.0, $block['series'][0]['values'][1] );
	}

	/**
	 * A scalar metric value is accepted; non-numeric entries are skipped.
	 */
	public function test_report_data_accepts_scalars_and_skips_non_numeric() {
		$block = WP_MCP_AI_Chart_Block_Builder::from_report_data(
			array(
				'revenue' => 10,
				'notes'   => 'not a number',
				'orders'  => array( 'note' => 'no value key' ),
			)
		);

		$this->assertSame( array( 'Revenue' ), $block['labels'] );
		$this->assertSame( array( 10.0 ), $block['series'][0]['values'] );
	}

	/**
	 * An empty or non-numeric report yields no block.
	 */
	public function test_report_data_without_numbers_returns_null() {
		$this->assertNull( WP_MCP_AI_Chart_Block_Builder::from_report_data( array() ) );
		$this->assertNull(
			WP_MCP_AI_Chart_Block_Builder::from_report_data( array( 'note' => 'n/a' ) )
		);
	}

	/**
	 * The blocks() wrapper returns a list.
	 */
	public function test_blocks_wrapper_returns_a_list() {
		$blocks = WP_MCP_AI_Chart_Block_Builder::blocks( array( 'revenue' => 5 ) );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'chart', $blocks[0]['_type'] );

		$this->assertSame( array(), WP_MCP_AI_Chart_Block_Builder::blocks( array() ) );
	}

	/**
	 * Chart.js bar is VERTICAL, so it maps to the block schema's column.
	 */
	public function test_chartjs_bar_maps_to_column() {
		$block = WP_MCP_AI_Chart_Block_Builder::from_chartjs(
			array(
				'type' => 'bar',
				'data' => array(
					'labels'   => array( 'Jan', 'Feb' ),
					'datasets' => array(
						array(
							'label' => 'Revenue',
							'data'  => array( 10, 20 ),
						),
					),
				),
			)
		);

		$this->assertSame( 'column', $block['type'] );
		$this->assertSame( array( 'Jan', 'Feb' ), $block['labels'] );
		$this->assertSame( 'Revenue', $block['series'][0]['name'] );
	}

	/**
	 * Chart.js doughnut maps to the block's donut.
	 */
	public function test_chartjs_doughnut_maps_to_donut() {
		$block = WP_MCP_AI_Chart_Block_Builder::from_chartjs(
			array(
				'type' => 'doughnut',
				'data' => array(
					'labels'   => array( 'A', 'B' ),
					'datasets' => array(
						array(
							'label' => 'Share',
							'data'  => array( 70, 30 ),
						),
					),
				),
			)
		);

		$this->assertSame( 'donut', $block['type'] );
	}

	/**
	 * Unsupported Chart.js families are refused, not mangled.
	 */
	public function test_chartjs_unsupported_type_returns_null() {
		$this->assertNull(
			WP_MCP_AI_Chart_Block_Builder::from_chartjs(
				array(
					'type' => 'radar',
					'data' => array(
						'labels'   => array( 'A' ),
						'datasets' => array( array( 'data' => array( 1 ) ) ),
					),
				)
			)
		);
	}

	/**
	 * Missing labels are generated from the longest series.
	 */
	public function test_chartjs_generates_labels_when_absent() {
		$block = WP_MCP_AI_Chart_Block_Builder::from_chartjs(
			array(
				'type' => 'line',
				'data' => array(
					'datasets' => array( array( 'data' => array( 1, 2, 3 ) ) ),
				),
			)
		);

		$this->assertSame( array( 'Item 1', 'Item 2', 'Item 3' ), $block['labels'] );
	}

	/**
	 * Caps mirror the block schema: 40 labels, 12 series, 120 points.
	 */
	public function test_caps_mirror_the_block_schema() {
		$labels   = array();
		$values   = array();
		$datasets = array();
		for ( $index = 0; $index < 50; $index++ ) {
			$labels[] = 'L' . $index;
			$values[] = $index;
		}
		for ( $series = 0; $series < 15; $series++ ) {
			$datasets[] = array(
				'label' => 'S' . $series,
				'data'  => array_slice( range( 0, 139 ), 0, 120 ),
			);
		}

		$block = WP_MCP_AI_Chart_Block_Builder::from_chartjs(
			array(
				'type' => 'line',
				'data' => array(
					'labels'   => $labels,
					'datasets' => $datasets,
				),
			)
		);

		$this->assertCount( 40, $block['labels'] );
		$this->assertCount( 12, $block['series'] );
		$this->assertCount( 40, $block['series'][0]['values'] );
	}

	/**
	 * Labels are bounded to 60 characters.
	 */
	public function test_text_is_bounded() {
		$long = str_repeat( 'a', 100 );
		$this->assertSame( 60, strlen( WP_MCP_AI_Chart_Block_Builder::text( $long ) ) );
	}
}
