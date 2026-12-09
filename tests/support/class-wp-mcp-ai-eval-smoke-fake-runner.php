<?php
/**
 * Scripted runner double for the eval smoke-repeat tests.
 *
 * One script per repeat, so the repeat runner can be tested without a live
 * model. Kept under `tests/support` so it is not discovered as a test file
 * and the class name matches the file name.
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
