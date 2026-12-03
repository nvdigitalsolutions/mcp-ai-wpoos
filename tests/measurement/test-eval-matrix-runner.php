<?php
/**
 * Tests for `WP_MCP_AI_Eval_Matrix_Runner` (E2-7 and E2-9).
 *
 * The matrix is a report over the existing runner, so these tests use a
 * scripted runner double and assert the aggregation rules that matter:
 * per-target pass rates, Wilson intervals, per-case winners, baseline
 * regressions, the case-granular budget stop, and persistence.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scripted runner double.
 *
 * It still invokes the matrix's wrapped generator, which is what makes the
 * budget test meaningful: the wrapper's refusal is observable as a WP_Error.
 */
class WP_MCP_AI_Eval_Matrix_Fake_Runner extends WP_MCP_AI_Eval_Runner {

	/**
	 * Scripted results: target id => case slug => spec.
	 *
	 * @var array
	 */
	public $scripts = array();

	/**
	 * Target ids the matrix asked to run.
	 *
	 * @var array
	 */
	public $calls = array();

	/**
	 * Run a scripted report.
	 *
	 * @param WP_MCP_AI_Eval_Suite $suite    Suite.
	 * @param callable             $generator Wrapped generator.
	 * @param array                $options  Runner options.
	 * @return array
	 */
	public function run( WP_MCP_AI_Eval_Suite $suite, $generator, array $options = array() ) {
		$target = isset( $options['target'] ) && is_array( $options['target'] ) ? $options['target'] : array();
		$id     = isset( $target['id'] ) ? (string) $target['id'] : 'unknown';

		$this->calls[] = $id;

		$script = isset( $this->scripts[ $id ] ) ? $this->scripts[ $id ] : array();
		$cases  = array();

		foreach ( $suite->get_cases() as $case ) {
			$slug = $case->get_slug();
			$spec = isset( $script[ $slug ] ) ? $script[ $slug ] : array( 'passed' => false );

			$generation = call_user_func(
				$generator,
				$case,
				array( 'suite_slug' => $suite->get_slug() )
			);

			if ( is_wp_error( $generation ) ) {
				$cases[] = array(
					'case'       => $case->to_array(),
					'passed'     => false,
					'abstained'  => false,
					'score'      => 0.0,
					'confidence' => 0.0,
					'latency_ms' => 0,
					'cost_usd'   => 0.0,
					'error'      => array(
						'code'    => $generation->get_error_code(),
						'message' => $generation->get_error_message(),
					),
				);
				continue;
			}

			$cases[] = array(
				'case'              => $case->to_array(),
				'passed'            => ! empty( $spec['passed'] ),
				'abstained'         => ! empty( $spec['abstained'] ),
				'score'             => isset( $spec['score'] ) ? (float) $spec['score'] : ( ! empty( $spec['passed'] ) ? 1.0 : 0.0 ),
				'confidence'        => isset( $spec['confidence'] ) ? (float) $spec['confidence'] : 0.9,
				'stated_confidence' => null,
				'latency_ms'        => isset( $spec['latency_ms'] ) ? (int) $spec['latency_ms'] : 100,
				'cost_usd'          => isset( $generation['cost_usd'] ) ? (float) $generation['cost_usd'] : 0.0,
				'reasons'           => array(),
				'rewards'           => array(),
			);
		}

		return array(
			'suite'       => $suite->to_array(),
			'summary'     => array(),
			'cases'       => $cases,
			'duration_ms' => 1,
			'started_at'  => time(),
		);
	}
}

/**
 * Matrix runner tests.
 */
class Test_WP_MCP_AI_Eval_Matrix_Runner extends WP_UnitTestCase {

	/**
	 * Suite slug used by the fixtures.
	 */
	const SUITE_SLUG = 'pilot_matrix';

	/**
	 * Target slugs written by the persistence test.
	 *
	 * @var array
	 */
	private $persisted_slugs = array(
		'pilot_matrix__openai_gpt-a',
		'pilot_matrix__anthropic_claude-b',
	);

	/**
	 * Test fixture.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Eval_Run_Store::reset_instance();

		foreach ( $this->persisted_slugs as $slug ) {
			delete_option( WP_MCP_AI_Eval_Run_Store::option_name( $slug ) );
		}
	}

	/**
	 * Test fixture.
	 */
	public function tearDown(): void {
		foreach ( $this->persisted_slugs as $slug ) {
			delete_option( WP_MCP_AI_Eval_Run_Store::option_name( $slug ) );
		}

		WP_MCP_AI_Eval_Run_Store::reset_instance();

		parent::tearDown();
	}

	/**
	 * Build a two-case suite.
	 *
	 * @param array|null $extra Extra case arrays.
	 * @return WP_MCP_AI_Eval_Suite
	 */
	private function suite( $extra = null ) {
		$cases = array(
			array(
				'slug'          => 'case-a',
				'verifier_slug' => 'exact',
				'input'         => array( 'q' => 'a' ),
				'expected'      => 'a',
			),
			array(
				'slug'          => 'case-b',
				'verifier_slug' => 'exact',
				'input'         => array( 'q' => 'b' ),
				'expected'      => 'b',
			),
		);

		if ( is_array( $extra ) ) {
			$cases = array_merge( $cases, $extra );
		}

		return new WP_MCP_AI_Eval_Suite(
			array(
				'slug'  => self::SUITE_SLUG,
				'label' => 'Pilot matrix',
				'cases' => $cases,
			)
		);
	}

	/**
	 * Build a generator factory.
	 *
	 * @param float $cost Cost reported per case.
	 * @return callable
	 */
	private function make_factory( $cost = 0.0 ) {
		return function ( $target ) use ( $cost ) {
			return function ( $case, $context ) use ( $cost ) {
				return array(
					'output'   => 'ok',
					'cost_usd' => $cost,
				);
			};
		};
	}

	/**
	 * Build the two default targets.
	 *
	 * @return array
	 */
	private function targets() {
		return array(
			array(
				'provider' => 'openai',
				'model'    => 'gpt-a',
			),
			array(
				'provider' => 'anthropic',
				'model'    => 'claude-b',
			),
		);
	}

	/**
	 * The matrix runs every target and aggregates the cells.
	 */
	public function test_matrix_runs_each_target_and_summarizes_cells() {
		$fake           = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts  = array(
			'openai:gpt-a'      => array(
				'case-a' => array(
					'passed'     => true,
					'score'      => 1.0,
					'latency_ms' => 100,
				),
				'case-b' => array(
					'passed'     => true,
					'score'      => 0.9,
					'latency_ms' => 120,
				),
			),
			'anthropic:claude-b' => array(
				'case-a' => array(
					'passed'     => true,
					'score'      => 1.0,
					'latency_ms' => 300,
				),
				'case-b' => array(
					'passed'     => false,
					'score'      => 0.2,
					'latency_ms' => 200,
				),
			),
		);
		$matrix         = new WP_MCP_AI_Eval_Matrix_Runner( $fake, WP_MCP_AI_Eval_Run_Store::get_instance() );
		$report         = $matrix->run( $this->suite(), $this->targets(), $this->make_factory() );

		$this->assertNotWPError( $report );
		$this->assertSame( array( 'openai:gpt-a', 'anthropic:claude-b' ), $fake->calls );
		$this->assertCount( 4, $report['cells'] );
		$this->assertSame( 1.0, $report['targets']['openai:gpt-a']['pass_rate'] );
		$this->assertSame( 0.5, $report['targets']['anthropic:claude-b']['pass_rate'] );
		$this->assertSame( 'openai:gpt-a', $report['winners']['case-a'] );
		$this->assertSame( 'openai:gpt-a', $report['winners']['case-b'] );

		$interval = $report['targets']['openai:gpt-a']['wilson'];
		$this->assertGreaterThanOrEqual( 0.0, $interval['low'] );
		$this->assertLessThanOrEqual( 1.0, $interval['high'] );
		$this->assertLessThanOrEqual( $interval['high'], $interval['estimate'] );
	}

	/**
	 * A baseline comparison marks regressions and improvements per target.
	 */
	public function test_matrix_marks_regressions_against_a_baseline() {
		$fake          = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts = array(
			'openai:gpt-a'      => array(
				'case-a' => array( 'passed' => false ),
				'case-b' => array( 'passed' => true ),
			),
			'anthropic:claude-b' => array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => true ),
			),
		);
		$matrix        = new WP_MCP_AI_Eval_Matrix_Runner( $fake, WP_MCP_AI_Eval_Run_Store::get_instance() );

		$report = $matrix->run(
			$this->suite(),
			$this->targets(),
			$this->make_factory(),
			array(
				'baseline' => array(
					'openai:gpt-a' => array(
						'case-a' => true,
						'case-b' => false,
					),
				),
			)
		);

		$this->assertNotWPError( $report );
		$this->assertSame( 1, $report['summary']['regression_count'] );
		$this->assertSame( 1, $report['summary']['improvement_count'] );
		$this->assertSame( 'openai:gpt-a', $report['regressions'][0]['target'] );
		$this->assertSame( 'case-a', $report['regressions'][0]['case'] );
		$this->assertSame( 'case-b', $report['improvements'][0]['case'] );

		$anthropic_a = $this->find_cell( $report['cells'], 'anthropic:claude-b', 'case-a' );
		$this->assertNull( $anthropic_a['baseline_passed'] );
		$this->assertFalse( $anthropic_a['regressed'] );
	}

	/**
	 * The budget stops at the next case boundary, not after the next paid call.
	 */
	public function test_matrix_enforces_the_budget_at_a_case_boundary() {
		$fake          = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts = array(
			'openai:gpt-a' => array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => true ),
				'case-c' => array( 'passed' => true ),
			),
		);
		$matrix        = new WP_MCP_AI_Eval_Matrix_Runner( $fake, WP_MCP_AI_Eval_Run_Store::get_instance() );

		$suite = $this->suite(
			array(
				array(
					'slug'          => 'case-c',
					'verifier_slug' => 'exact',
					'input'         => array( 'q' => 'c' ),
					'expected'      => 'c',
				),
			)
		);

		$report = $matrix->run(
			$suite,
			array(
				array(
					'provider' => 'openai',
					'model'    => 'gpt-a',
				),
			),
			$this->make_factory( 0.4 ),
			array( 'budget_usd' => 0.5 )
		);

		$this->assertNotWPError( $report );
		$this->assertTrue( $report['budget']['exceeded'] );
		$this->assertTrue( $report['budget']['truncated'] );
		$this->assertEqualsWithDelta( 0.8, $report['budget']['spent_usd'], 0.0001 );
		$this->assertSame( 1, $report['summary']['error_cells'] );

		$refused = $this->find_cell( $report['cells'], 'openai:gpt-a', 'case-c' );
		$this->assertSame( 'matrix_budget_exceeded', $refused['error']['code'] );
	}

	/**
	 * An error is a counted failure, not a skipped case, and has no winner.
	 */
	public function test_matrix_counts_errors_as_failures() {
		$fake          = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts = array(
			'openai:gpt-a' => array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => true ),
			),
		);
		$matrix        = new WP_MCP_AI_Eval_Matrix_Runner( $fake, WP_MCP_AI_Eval_Run_Store::get_instance() );

		$factory = function ( $target ) {
			return function ( $case, $context ) {
				if ( 'case-b' === $case->get_slug() ) {
					return new WP_Error( 'boom', 'Generator failed.' );
				}

				return array( 'output' => 'ok' );
			};
		};

		$report = $matrix->run( $this->suite(), array( array( 'provider' => 'openai', 'model' => 'gpt-a' ) ), $factory );

		$this->assertNotWPError( $report );
		$this->assertSame( 1, $report['summary']['error_cells'] );
		$this->assertSame( 0.5, $report['targets']['openai:gpt-a']['pass_rate'] );
		$this->assertNull( $report['winners']['case-b'] );
	}

	/**
	 * The 95th percentile uses the nearest-rank rule.
	 */
	public function test_matrix_reports_p95_latency() {
		$fake          = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts = array(
			'openai:gpt-a' => array(
				'case-a' => array(
					'passed'     => true,
					'latency_ms' => 100,
				),
				'case-b' => array(
					'passed'     => true,
					'latency_ms' => 200,
				),
				'case-c' => array(
					'passed'     => true,
					'latency_ms' => 300,
				),
				'case-d' => array(
					'passed'     => true,
					'latency_ms' => 400,
				),
			),
		);
		$matrix        = new WP_MCP_AI_Eval_Matrix_Runner( $fake, WP_MCP_AI_Eval_Run_Store::get_instance() );

		$suite = $this->suite(
			array(
				array(
					'slug'          => 'case-c',
					'verifier_slug' => 'exact',
					'input'         => array( 'q' => 'c' ),
				),
				array(
					'slug'          => 'case-d',
					'verifier_slug' => 'exact',
					'input'         => array( 'q' => 'd' ),
				),
			)
		);

		$report = $matrix->run(
			$suite,
			array(
				array(
					'provider' => 'openai',
					'model'    => 'gpt-a',
				),
			),
			$this->make_factory()
		);

		$this->assertNotWPError( $report );
		$this->assertSame( 400.0, $report['targets']['openai:gpt-a']['p95_latency_ms'] );
	}

	/**
	 * Persistence writes one run-store record per target.
	 */
	public function test_matrix_persists_one_record_per_target() {
		$fake          = new WP_MCP_AI_Eval_Matrix_Fake_Runner();
		$fake->scripts = array(
			'openai:gpt-a'      => array( 'case-a' => array( 'passed' => true ) ),
			'anthropic:claude-b' => array( 'case-a' => array( 'passed' => true ) ),
		);
		$store         = WP_MCP_AI_Eval_Run_Store::get_instance();
		$matrix        = new WP_MCP_AI_Eval_Matrix_Runner( $fake, $store );

		$report = $matrix->run(
			$this->suite(),
			$this->targets(),
			$this->make_factory(),
			array( 'persist' => true )
		);

		$this->assertNotWPError( $report );

		foreach ( $this->persisted_slugs as $slug ) {
			$runs = $store->get_all( $slug );
			$this->assertCount( 1, $runs, $slug );
			$this->assertSame( $slug, $runs[0]['slug'] );
		}

		$openai = $store->get_all( 'pilot_matrix__openai_gpt-a' );
		$this->assertSame( 'openai', $openai[0]['summary']['provider'] );
		$this->assertSame( 'gpt-a', $openai[0]['summary']['model'] );
	}

	/**
	 * Invalid input fails closed with a specific code.
	 */
	public function test_matrix_rejects_invalid_input() {
		$matrix = new WP_MCP_AI_Eval_Matrix_Runner(
			new WP_MCP_AI_Eval_Matrix_Fake_Runner(),
			WP_MCP_AI_Eval_Run_Store::get_instance()
		);

		$empty = $matrix->run( $this->suite(), array(), $this->make_factory() );
		$this->assertWPError( $empty );
		$this->assertSame( 'matrix_targets_empty', $empty->get_error_code() );

		$missing = $matrix->run(
			$this->suite(),
			array( array( 'model' => 'gpt-a' ) ),
			$this->make_factory()
		);
		$this->assertWPError( $missing );
		$this->assertSame( 'matrix_target_invalid', $missing->get_error_code() );

		$duplicate = $matrix->run(
			$this->suite(),
			array(
				array(
					'provider' => 'openai',
					'model'    => 'gpt-a',
				),
				array(
					'provider' => 'openai',
					'model'    => 'gpt-a',
				),
			),
			$this->make_factory()
		);
		$this->assertWPError( $duplicate );
		$this->assertSame( 'matrix_target_duplicate', $duplicate->get_error_code() );

		$non_callable = $matrix->run( $this->suite(), $this->targets(), 'not-a-callable' );
		$this->assertWPError( $non_callable );
		$this->assertSame( 'matrix_generator_factory_invalid', $non_callable->get_error_code() );

		$budget = $matrix->run(
			$this->suite(),
			$this->targets(),
			$this->make_factory(),
			array( 'budget_usd' => -1.0 )
		);
		$this->assertWPError( $budget );
		$this->assertSame( 'matrix_budget_invalid', $budget->get_error_code() );
	}

	/**
	 * Find one cell by target and case.
	 *
	 * @param array  $cells  Cells.
	 * @param string $target Target id.
	 * @param string $case   Case slug.
	 * @return array|null
	 */
	private function find_cell( array $cells, $target, $case ) {
		foreach ( $cells as $cell ) {
			if ( $target === $cell['target'] && $case === $cell['case'] ) {
				return $cell;
			}
		}

		return null;
	}
}
