<?php
/**
 * Tests for `WP_MCP_AI_Eval_Smoke_Repeats` and `WP_MCP_AI_Eval_Run_Manifest`
 * (Proposal 177, E2-8).
 *
 * The properties that matter: the manifest is refused when it cannot describe a
 * reproducible local run, variance is reported in percentage points next to the
 * mean, a case that flips between repeats is named as flaky, and a run that
 * reports any cost is not a local run.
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
 * Scripted runner double: one script per repeat.
 */
class WP_MCP_AI_Eval_Smoke_Fake_Runner extends WP_MCP_AI_Eval_Runner {

	/**
	 * Repeat scripts: repeat index => case slug => spec.
	 *
	 * @var array
	 */
	public $scripts = array();

	/**
	 * Number of repeats requested.
	 *
	 * @var int
	 */
	public $calls = 0;

	/**
	 * Return a scripted report.
	 *
	 * @param WP_MCP_AI_Eval_Suite $suite     Suite.
	 * @param callable             $generator Generator.
	 * @param array                $options   Options.
	 * @return array
	 */
	public function run( WP_MCP_AI_Eval_Suite $suite, $generator, array $options = array() ) {
		$script = isset( $this->scripts[ $this->calls ] ) ? $this->scripts[ $this->calls ] : array();
		++$this->calls;

		$cases       = array();
		$passed      = 0;
		$total       = 0;
		$repeat_cost = 0.0;

		foreach ( $suite->get_cases() as $case ) {
			$slug = $case->get_slug();
			$spec = isset( $script[ $slug ] ) ? $script[ $slug ] : array();
			$ok   = ! empty( $spec['passed'] );
			$cost = isset( $spec['cost_usd'] ) ? (float) $spec['cost_usd'] : 0.0;

			$cases[] = array(
				'case'       => $case->to_array(),
				'passed'     => $ok,
				'abstained'  => false,
				'score'      => $ok ? 1.0 : 0.0,
				'confidence' => 1.0,
				'latency_ms' => 1,
				'cost_usd'   => $cost,
			);

			$repeat_cost += $cost;
			++$total;
			if ( $ok ) {
				++$passed;
			}
		}

		return array(
			'suite'       => $suite->to_array(),
			'summary'     => array(
				'total'     => $total,
				'passed'    => $passed,
				'errors'    => 0,
				'pass_rate' => $total > 0 ? $passed / $total : 0.0,
				'cost_usd'  => $repeat_cost,
			),
			'cases'       => $cases,
			'duration_ms' => 1,
			'started_at'  => time(),
		);
	}
}

/**
 * Class Test_WP_MCP_AI_Eval_Smoke_Repeats.
 */
class Test_WP_MCP_AI_Eval_Smoke_Repeats extends WP_UnitTestCase {

	/**
	 * Build a suite with four cases.
	 *
	 * @return WP_MCP_AI_Eval_Suite
	 */
	private function suite() {
		return new WP_MCP_AI_Eval_Suite(
			array(
				'slug'  => 'pilot-smoke',
				'label' => 'Pilot smoke',
				'cases' => array(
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
					array(
						'slug'          => 'case-c',
						'verifier_slug' => 'exact',
						'input'         => array( 'q' => 'c' ),
						'expected'      => 'c',
					),
					array(
						'slug'          => 'case-d',
						'verifier_slug' => 'exact',
						'input'         => array( 'q' => 'd' ),
						'expected'      => 'd',
					),
				),
			)
		);
	}

	/**
	 * Build a valid local run manifest.
	 *
	 * @return array
	 */
	private function manifest() {
		return array(
			'schema'     => WP_MCP_AI_Eval_Run_Manifest::SCHEMA,
			'run_id'     => 'pilot-1-smoke',
			'dataset'    => array(
				'tag'  => 'pilot-1',
				'hash' => 'sha256:' . str_repeat( 'a', 64 ),
			),
			'hardware'   => array(
				'cpu'     => 'Ryzen 9 7950X',
				'ram_gb'  => 128,
				'gpu'     => 'RTX 4090',
				'vram_gb' => 24,
				'driver'  => '550.54',
				'os'      => 'Ubuntu 24.04',
			),
			'runtime'    => array(
				'backend'      => 'vllm',
				'version'      => '0.6.3',
				'image_digest' => 'sha256:' . str_repeat( 'b', 64 ),
			),
			'model'      => array(
				'repo'           => 'meta-llama/Llama-3.1-8B-Instruct',
				'revision'       => 'main@abc123',
				'quantization'   => 'fp16',
				'context_length' => 8192,
			),
			'decoding'   => array(
				'temperature' => 0,
				'top_p'       => 1,
				'seed'        => 42,
				'max_tokens'  => 1024,
			),
			'execution'  => array(
				'batch_size'  => 1,
				'parallelism' => 1,
				'repeats'     => 3,
			),
			'paid_calls' => 0,
		);
	}

	/**
	 * A valid manifest validates.
	 */
	public function test_a_valid_manifest_passes() {
		$this->assertTrue( WP_MCP_AI_Eval_Run_Manifest::validate( $this->manifest() ) );
	}

	/**
	 * Missing and malformed fields are named, not guessed.
	 */
	public function test_an_invalid_manifest_lists_every_field() {
		$manifest = $this->manifest();
		unset( $manifest['hardware']['cpu'] );
		$manifest['dataset']['hash']      = 'not-a-hash';
		$manifest['decoding']['top_p']    = 1.5;
		$manifest['execution']['repeats'] = 0;
		$manifest['paid_calls']           = 3;

		$result = WP_MCP_AI_Eval_Run_Manifest::validate( $manifest );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_run_manifest_invalid', $result->get_error_code() );

		$data   = $result->get_error_data();
		$fields = $data['fields'];

		$this->assertContains( 'hardware.cpu', $fields );
		$this->assertContains( 'dataset.hash', $fields );
		$this->assertContains( 'decoding.top_p', $fields );
		$this->assertContains( 'execution.repeats', $fields );
		$this->assertContains( 'paid_calls', $fields );
	}

	/**
	 * Three repeats report the mean, variance, SD, range, and the flaky case.
	 */
	public function test_repeats_report_variance_and_flakiness() {
		$runner          = new WP_MCP_AI_Eval_Smoke_Fake_Runner();
		$runner->scripts = array(
			array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => true ),
				'case-c' => array( 'passed' => false ),
				'case-d' => array( 'passed' => true ),
			),
			array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => false ),
				'case-c' => array( 'passed' => false ),
				'case-d' => array( 'passed' => true ),
			),
			array(
				'case-a' => array( 'passed' => true ),
				'case-b' => array( 'passed' => false ),
				'case-c' => array( 'passed' => false ),
				'case-d' => array( 'passed' => true ),
			),
		);

		$smoke  = new WP_MCP_AI_Eval_Smoke_Repeats( $runner );
		$report = $smoke->run(
			$this->suite(),
			static function () {
				return array( 'output' => 'ok' );
			},
			array( 'manifest' => $this->manifest() )
		);

		$this->assertSame( '', $report['error'] );
		$this->assertSame( 3, $report['smoke']['repeats'] );
		$this->assertSame( 4, $report['smoke']['items'] );
		$this->assertEqualsWithDelta( 0.75, $report['smoke']['pass_rates'][0], 0.0001 );
		$this->assertEqualsWithDelta( 0.5, $report['smoke']['pass_rates'][1], 0.0001 );
		$this->assertEqualsWithDelta( 0.5, $report['smoke']['pass_rates'][2], 0.0001 );

		$this->assertEqualsWithDelta( 0.583333, $report['smoke']['mean_pass_rate'], 0.0001 );
		$this->assertEqualsWithDelta( 138.8889, $report['smoke']['variance_pp'], 0.01 );
		$this->assertEqualsWithDelta( 11.7851, $report['smoke']['stddev_pp'], 0.01 );
		$this->assertEqualsWithDelta( 25.0, $report['smoke']['range_pp'], 0.01 );

		$this->assertSame( 1, $report['smoke']['flaky_cases'] );
		$this->assertSame( 2, $report['smoke']['stable_passes'] );
		$this->assertSame( 1, $report['smoke']['stable_failures'] );

		$flaky = array_values(
			array_filter(
				$report['cases'],
				static function ( $row ) {
					return $row['flaky'];
				}
			)
		);
		$this->assertCount( 1, $flaky );
		$this->assertSame( 'case-b', $flaky[0]['slug'] );

		$this->assertSame( 3, $report['manifest']['execution']['repeats'] );
		$this->assertSame( $report['smoke'], $report['manifest']['smoke'] );
	}

	/**
	 * A cost-reporting generator is not local mode.
	 */
	public function test_a_paid_call_is_refused() {
		$runner          = new WP_MCP_AI_Eval_Smoke_Fake_Runner();
		$runner->scripts = array(
			array(
				'case-a' => array(
					'passed'   => true,
					'cost_usd' => 0.02,
				),
			),
		);

		$smoke  = new WP_MCP_AI_Eval_Smoke_Repeats( $runner );
		$report = $smoke->run(
			$this->suite(),
			static function () {
				return array( 'output' => 'ok' );
			},
			array(
				'manifest' => $this->manifest(),
				'repeats'  => 1,
			)
		);

		$this->assertSame( 'smoke_paid_calls', $report['error'] );
		$this->assertSame( 1, $report['smoke']['repeats'] );
	}

	/**
	 * The repeat count can be lowered for a quick check without editing the manifest.
	 */
	public function test_the_repeat_count_can_be_overridden() {
		$runner          = new WP_MCP_AI_Eval_Smoke_Fake_Runner();
		$runner->scripts = array(
			array( 'case-a' => array( 'passed' => true ) ),
			array( 'case-a' => array( 'passed' => true ) ),
		);

		$smoke  = new WP_MCP_AI_Eval_Smoke_Repeats( $runner );
		$report = $smoke->run(
			$this->suite(),
			static function () {
				return array( 'output' => 'ok' );
			},
			array(
				'manifest' => $this->manifest(),
				'repeats'  => 2,
			)
		);

		$this->assertSame( '', $report['error'] );
		$this->assertSame( 2, count( $report['repeats'] ) );
		$this->assertSame( 2, $report['manifest']['execution']['repeats'] );
	}

	/**
	 * A manifest is required.
	 */
	public function test_a_manifest_is_required() {
		$smoke  = new WP_MCP_AI_Eval_Smoke_Repeats( new WP_MCP_AI_Eval_Smoke_Fake_Runner() );
		$report = $smoke->run(
			$this->suite(),
			static function () {
				return array( 'output' => 'ok' );
			}
		);

		$this->assertSame( 'manifest_required', $report['error'] );
	}

	/**
	 * A smoke block whose rate count does not match its repeat count is refused.
	 */
	public function test_with_smoke_rejects_an_inconsistent_block() {
		$smoke = array(
			'items'           => 4,
			'repeats'         => 3,
			'pass_rates'      => array( 0.75, 0.5 ),
			'mean_pass_rate'  => 0.625,
			'variance_pp'     => 156.25,
			'stddev_pp'       => 12.5,
			'range_pp'        => 25.0,
			'flaky_cases'     => 1,
			'stable_passes'   => 2,
			'stable_failures' => 1,
		);

		$result = WP_MCP_AI_Eval_Run_Manifest::with_smoke( $this->manifest(), $smoke );

		$this->assertWPError( $result );
		$data = $result->get_error_data();
		$this->assertContains( 'smoke.pass_rates', $data['fields'] );
	}
}
