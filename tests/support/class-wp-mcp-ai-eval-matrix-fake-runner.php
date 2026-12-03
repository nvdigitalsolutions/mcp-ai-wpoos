<?php
/**
 * Scripted runner double for the eval matrix tests.
 *
 * It still invokes the matrix's wrapped generator, which is what makes the
 * budget test meaningful: the wrapper's refusal is observable as a WP_Error.
 * Kept under `tests/support` so it is not discovered as a test file and the
 * class name matches the file name.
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
