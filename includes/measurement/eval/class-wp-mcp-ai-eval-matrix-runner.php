<?php
/**
 * Eval Matrix Runner
 *
 * Runs one eval suite across several provider/model targets and produces a
 * single report: per-cell pass/score/cost/latency/error, a per-target pass rate
 * with a Wilson interval, a winner per case, and a baseline comparison.
 *
 * This is deliberately a *report over the existing runner*, not a second
 * harness. {@see WP_MCP_AI_Eval_Runner} remains the execution primitive; the
 * matrix only fans a suite out over targets and aggregates what the runner
 * already records.
 *
 * ## Budget semantics
 *
 * A cost is only counted when the generator returns `cost_usd`. The budget is
 * checked *before* each case, so an in-flight suite stops at the next case
 * boundary rather than after the next paid call. A budget of `0` permits no
 * spend at all. A provider that does not report cost cannot be budgeted; the
 * report says so by leaving `spent_usd` at the reported total.
 *
 * ## Error semantics
 *
 * A generator or verifier error is a counted failure, not a skipped case. The
 * per-target pass rate therefore uses every case in the denominator, which is
 * the conservative reading: an error is not evidence of quality.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Service\Eval\WilsonInterval;

/**
 * Provider-matrix orchestrator and report builder.
 */
class WP_MCP_AI_Eval_Matrix_Runner {

	/**
	 * Report schema identifier.
	 */
	const SCHEMA = 'wp_mcp_ai.eval.matrix.v1';

	/**
	 * Default per-matrix spend ceiling in US dollars.
	 */
	const DEFAULT_BUDGET_USD = 10.0;

	/**
	 * Eval runner.
	 *
	 * @var WP_MCP_AI_Eval_Runner
	 */
	private $runner;

	/**
	 * Run store used when `persist` is requested.
	 *
	 * @var WP_MCP_AI_Eval_Run_Store
	 */
	private $store;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_Eval_Runner|null    $runner Eval runner (optional).
	 * @param WP_MCP_AI_Eval_Run_Store|null $store  Run store (optional).
	 */
	public function __construct( $runner = null, $store = null ) {
		$this->runner = $runner instanceof WP_MCP_AI_Eval_Runner
			? $runner
			: new WP_MCP_AI_Eval_Runner();
		$this->store  = $store instanceof WP_MCP_AI_Eval_Run_Store
			? $store
			: WP_MCP_AI_Eval_Run_Store::get_instance();
	}

	/**
	 * Run a suite across provider/model targets.
	 *
	 * Each target is an array with `provider` and `model`, and may carry a
	 * `label` and a `generator_context` array. The factory receives the
	 * normalized target and returns the per-case generator callable expected by
	 * {@see WP_MCP_AI_Eval_Runner::run()}.
	 *
	 * Options:
	 *  - `budget_usd` (float)      Spend ceiling; default `DEFAULT_BUDGET_USD`.
	 *  - `baseline`   (array)      Prior matrix report, `target => case => bool`,
	 *                              or a flat `case => bool` map.
	 *  - `rewards`    (string[])   Reward slugs passed to the runner.
	 *  - `persist`    (bool)       Record each target summary in the run store.
	 *  - `artifact`   (array)      Artifact scoping forwarded to the run store.
	 *  - `dataset`    (array|null) Dataset pin metadata (`tag`, `hash`).
	 *
	 * @param WP_MCP_AI_Eval_Suite $suite             Suite.
	 * @param array                $targets           Provider/model targets.
	 * @param callable             $generator_factory Target → generator callable.
	 * @param array                $options           Options.
	 * @return array|WP_Error                         Report, or a WP_Error for invalid input.
	 */
	public function run( WP_MCP_AI_Eval_Suite $suite, array $targets, $generator_factory, array $options = array() ) {
		if ( ! is_callable( $generator_factory ) ) {
			return new WP_Error(
				'matrix_generator_factory_invalid',
				__( 'The generator factory must be callable.', 'mcp-ai-wpoos' )
			);
		}

		$normalized_targets = $this->normalize_targets( $targets );
		if ( is_wp_error( $normalized_targets ) ) {
			return $normalized_targets;
		}

		$budget = isset( $options['budget_usd'] ) ? (float) $options['budget_usd'] : self::DEFAULT_BUDGET_USD;
		if ( ! is_finite( $budget ) || $budget < 0.0 ) {
			return new WP_Error(
				'matrix_budget_invalid',
				__( 'The matrix budget must be a non-negative finite number.', 'mcp-ai-wpoos' )
			);
		}

		$baseline = $this->normalize_baseline( isset( $options['baseline'] ) ? $options['baseline'] : null );
		$rewards  = isset( $options['rewards'] ) && is_array( $options['rewards'] ) ? $options['rewards'] : array();
		$dataset  = isset( $options['dataset'] ) && is_array( $options['dataset'] ) ? $options['dataset'] : null;

		$started_at       = time();
		$started_micro    = microtime( true );
		$spent_usd        = 0.0;
		$budget_exceeded  = false;
		$truncated        = false;
		$cells            = array();
		$target_summaries = array();

		foreach ( $normalized_targets as $target ) {
			if ( $budget_exceeded ) {
				$truncated = true;
				break;
			}

			$generator = call_user_func( $generator_factory, $target );
			if ( ! is_callable( $generator ) ) {
				$target_summaries[ $target['id'] ] = $this->empty_target_summary(
					$target,
					'matrix_generator_factory_invalid'
				);
				continue;
			}

			$target_cells = array();
			$wrapped      = function ( $eval_case, $context ) use ( $generator, &$spent_usd, $budget, &$budget_exceeded ) {
				if ( $spent_usd >= $budget ) {
					$budget_exceeded = true;
					return new WP_Error(
						'matrix_budget_exceeded',
						__( 'The matrix budget was exhausted before this case ran.', 'mcp-ai-wpoos' )
					);
				}

				$result = call_user_func( $generator, $eval_case, $context );

				if ( is_array( $result ) && isset( $result['cost_usd'] ) ) {
					$spent_usd += max( 0.0, (float) $result['cost_usd'] );
				}

				return $result;
			};

			$report = $this->runner->run(
				$suite,
				$wrapped,
				array(
					'rewards' => $rewards,
					'target'  => $target,
				)
			);

			$target_cells = $this->collect_cells( $target, $report );
			$cells        = array_merge( $cells, $target_cells );

			$target_summaries[ $target['id'] ] = $this->summarize_target(
				$target,
				$target_cells,
				isset( $report['error'] ) ? (string) $report['error'] : ''
			);
		}

		$cells        = $this->apply_winners( $cells );
		$comparison   = $this->compare_to_baseline( $cells, $baseline );
		$cells        = $comparison['cells'];
		$regressions  = $comparison['regressions'];
		$improvements = $comparison['improvements'];

		if ( isset( $options['persist'] ) && $options['persist'] ) {
			$this->persist_targets(
				$suite,
				$target_summaries,
				$started_at,
				isset( $options['artifact'] ) && is_array( $options['artifact'] ) ? $options['artifact'] : array()
			);
		}

		$report = array(
			'schema'       => self::SCHEMA,
			'suite'        => $suite->to_array(),
			'dataset'      => $dataset,
			'targets'      => $target_summaries,
			'cells'        => $cells,
			'winners'      => $this->winners_map( $cells ),
			'regressions'  => $regressions,
			'improvements' => $improvements,
			'budget'       => array(
				'limit_usd' => $budget,
				'spent_usd' => $spent_usd,
				'exceeded'  => $budget_exceeded,
				'truncated' => $budget_exceeded || $truncated,
			),
			'summary'      => array(
				'targets'           => count( $normalized_targets ),
				'cases'             => count( $suite->get_cases() ),
				'cells'             => count( $cells ),
				'error_cells'       => $this->count_errors( $cells ),
				'regression_count'  => count( $regressions ),
				'improvement_count' => count( $improvements ),
			),
			'started_at'   => $started_at,
			'duration_ms'  => (int) round( ( microtime( true ) - $started_micro ) * 1000 ),
		);

		/**
		 * Fires when a provider matrix has finished running.
		 *
		 * @since 1.2.29
		 *
		 * @param array                $report Matrix report.
		 * @param WP_MCP_AI_Eval_Suite $suite  Suite.
		 */
		do_action( 'wp_mcp_ai_eval_matrix_completed', $report, $suite );

		return $report;
	}

	/**
	 * Build the run-store slug for one target.
	 *
	 * @param string $suite_slug Suite slug.
	 * @param array  $target     Normalized target.
	 * @return string
	 */
	public static function target_slug( $suite_slug, array $target ) {
		$target_id = isset( $target['id'] ) ? (string) $target['id'] : (string) $target['provider'] . ':' . (string) $target['model'];

		return sanitize_key( (string) $suite_slug . '__' . str_replace( ':', '_', $target_id ) );
	}

	/**
	 * Validate and normalize targets.
	 *
	 * @param array $targets Raw targets.
	 * @return array|WP_Error
	 */
	private function normalize_targets( array $targets ) {
		if ( array() === $targets ) {
			return new WP_Error(
				'matrix_targets_empty',
				__( 'At least one provider/model target is required.', 'mcp-ai-wpoos' )
			);
		}

		$normalized = array();
		$seen       = array();

		foreach ( $targets as $target ) {
			if ( ! is_array( $target ) ) {
				return new WP_Error(
					'matrix_target_invalid',
					__( 'Each matrix target must be an array.', 'mcp-ai-wpoos' )
				);
			}

			$provider = isset( $target['provider'] ) ? trim( (string) $target['provider'] ) : '';
			$model    = isset( $target['model'] ) ? trim( (string) $target['model'] ) : '';

			if ( '' === $provider || '' === $model ) {
				return new WP_Error(
					'matrix_target_invalid',
					__( 'Each matrix target needs a provider and a model.', 'mcp-ai-wpoos' )
				);
			}

			$id = $provider . ':' . $model;

			if ( isset( $seen[ $id ] ) ) {
				return new WP_Error(
					'matrix_target_duplicate',
					sprintf(
						/* translators: %s: provider:model target identifier */
						__( 'The matrix target "%s" appears more than once.', 'mcp-ai-wpoos' ),
						$id
					)
				);
			}

			$seen[ $id ] = true;

			$normalized[] = array(
				'id'                => $id,
				'provider'          => $provider,
				'model'             => $model,
				'label'             => isset( $target['label'] ) ? (string) $target['label'] : $id,
				'generator_context' => isset( $target['generator_context'] ) && is_array( $target['generator_context'] )
					? $target['generator_context']
					: array(),
			);
		}

		return $normalized;
	}

	/**
	 * Flatten one runner report into matrix cells.
	 *
	 * @param array $target Normalized target.
	 * @param array $report Runner report.
	 * @return array
	 */
	private function collect_cells( array $target, array $report ) {
		$cells = array();

		if ( ! isset( $report['cases'] ) || ! is_array( $report['cases'] ) ) {
			return $cells;
		}

		foreach ( $report['cases'] as $case_report ) {
			if ( ! is_array( $case_report ) || ! isset( $case_report['case']['slug'] ) ) {
				continue;
			}

			$error = null;
			if ( isset( $case_report['error'] ) && is_array( $case_report['error'] ) ) {
				$error = array(
					'code'    => isset( $case_report['error']['code'] ) ? (string) $case_report['error']['code'] : 'error',
					'message' => isset( $case_report['error']['message'] ) ? (string) $case_report['error']['message'] : '',
				);
			}

			$cells[] = array(
				'target'          => $target['id'],
				'provider'        => $target['provider'],
				'model'           => $target['model'],
				'label'           => $target['label'],
				'case'            => (string) $case_report['case']['slug'],
				'passed'          => ! empty( $case_report['passed'] ),
				'abstained'       => ! empty( $case_report['abstained'] ),
				'score'           => isset( $case_report['score'] ) ? (float) $case_report['score'] : 0.0,
				'confidence'      => isset( $case_report['confidence'] ) ? (float) $case_report['confidence'] : 0.0,
				'latency_ms'      => isset( $case_report['latency_ms'] ) ? (int) $case_report['latency_ms'] : 0,
				'cost_usd'        => isset( $case_report['cost_usd'] ) ? (float) $case_report['cost_usd'] : 0.0,
				'error'           => $error,
				'winner'          => false,
				'baseline_passed' => null,
				'regressed'       => false,
				'improved'        => false,
			);
		}

		return $cells;
	}

	/**
	 * Summarize one target's cells.
	 *
	 * @param array  $target      Normalized target.
	 * @param array  $cells       Target cells.
	 * @param string $report_error Runner-level error, if any.
	 * @return array
	 */
	private function summarize_target( array $target, array $cells, $report_error = '' ) {
		$total     = count( $cells );
		$passed    = 0;
		$abstained = 0;
		$errors    = 0;
		$scores    = array();
		$conf      = array();
		$latency   = array();
		$cost      = 0.0;

		foreach ( $cells as $cell ) {
			$cost += (float) $cell['cost_usd'];

			if ( null !== $cell['error'] ) {
				++$errors;
				continue;
			}

			if ( $cell['passed'] ) {
				++$passed;
			}
			if ( $cell['abstained'] ) {
				++$abstained;
			}

			$scores[]  = (float) $cell['score'];
			$conf[]    = (float) $cell['confidence'];
			$latency[] = (int) $cell['latency_ms'];
		}

		$interval = class_exists( WilsonInterval::class )
			? WilsonInterval::score( $passed, $total )
			: array(
				'low'      => 0.0,
				'high'     => 1.0,
				'estimate' => $total > 0 ? (float) ( $passed / $total ) : 0.0,
			);

		return array(
			'id'              => $target['id'],
			'provider'        => $target['provider'],
			'model'           => $target['model'],
			'label'           => $target['label'],
			'total'           => $total,
			'passed'          => $passed,
			'errors'          => $errors,
			'abstained'       => $abstained,
			'pass_rate'       => $total > 0 ? (float) ( $passed / $total ) : 0.0,
			'error_rate'      => $total > 0 ? (float) ( $errors / $total ) : 0.0,
			'wilson'          => $interval,
			'mean_score'      => $this->mean( $scores ),
			'mean_confidence' => $this->mean( $conf ),
			'mean_latency_ms' => $this->mean( $latency ),
			'p95_latency_ms'  => $this->percentile( $latency, 0.95 ),
			'total_cost_usd'  => $cost,
			'report_error'    => (string) $report_error,
		);
	}

	/**
	 * Empty summary for a target whose factory failed.
	 *
	 * @param array  $target Normalized target.
	 * @param string $error  Error code.
	 * @return array
	 */
	private function empty_target_summary( array $target, $error ) {
		return array(
			'id'              => $target['id'],
			'provider'        => $target['provider'],
			'model'           => $target['model'],
			'label'           => $target['label'],
			'total'           => 0,
			'passed'          => 0,
			'errors'          => 0,
			'abstained'       => 0,
			'pass_rate'       => 0.0,
			'error_rate'      => 0.0,
			'wilson'          => array(
				'low'      => 0.0,
				'high'     => 1.0,
				'estimate' => 0.0,
			),
			'mean_score'      => 0.0,
			'mean_confidence' => 0.0,
			'mean_latency_ms' => 0.0,
			'p95_latency_ms'  => 0.0,
			'total_cost_usd'  => 0.0,
			'report_error'    => (string) $error,
		);
	}

	/**
	 * Mark one winner per case.
	 *
	 * A winner is chosen among non-error cells by pass, then score, then lower
	 * latency, then target id for determinism.
	 *
	 * @param array $cells Matrix cells.
	 * @return array
	 */
	private function apply_winners( array $cells ) {
		$by_case = array();

		foreach ( $cells as $index => $cell ) {
			$by_case[ $cell['case'] ][] = $index;
		}

		foreach ( $by_case as $indexes ) {
			$best_index = null;

			foreach ( $indexes as $index ) {
				if ( null !== $cells[ $index ]['error'] ) {
					continue;
				}

				if ( null === $best_index || $this->compare_cells( $cells[ $index ], $cells[ $best_index ] ) > 0 ) {
					$best_index = $index;
				}
			}

			if ( null !== $best_index ) {
				$cells[ $best_index ]['winner'] = true;
			}
		}

		return $cells;
	}

	/**
	 * Compare two non-error cells; positive means the first wins.
	 *
	 * @param array $a First cell.
	 * @param array $b Second cell.
	 * @return int
	 */
	private function compare_cells( array $a, array $b ) {
		if ( $a['passed'] !== $b['passed'] ) {
			return $a['passed'] ? 1 : -1;
		}

		if ( $a['score'] !== $b['score'] ) {
			return $a['score'] > $b['score'] ? 1 : -1;
		}

		if ( $a['latency_ms'] !== $b['latency_ms'] ) {
			return $a['latency_ms'] < $b['latency_ms'] ? 1 : -1;
		}

		return strcmp( (string) $a['target'], (string) $b['target'] ) * -1;
	}

	/**
	 * Build the case → winning target map.
	 *
	 * @param array $cells Matrix cells.
	 * @return array<string,string|null>
	 */
	private function winners_map( array $cells ) {
		$winners = array();

		foreach ( $cells as $cell ) {
			if ( ! isset( $winners[ $cell['case'] ] ) ) {
				$winners[ $cell['case'] ] = null;
			}
			if ( $cell['winner'] ) {
				$winners[ $cell['case'] ] = (string) $cell['target'];
			}
		}

		return $winners;
	}

	/**
	 * Normalize a baseline into `target => case => bool` plus a `*` wildcard.
	 *
	 * @param mixed $baseline Baseline report, nested map, or flat map.
	 * @return array<string,array<string,bool>>
	 */
	private function normalize_baseline( $baseline ) {
		$map = array();

		if ( ! is_array( $baseline ) ) {
			return $map;
		}

		if ( isset( $baseline['cells'] ) && is_array( $baseline['cells'] ) ) {
			foreach ( $baseline['cells'] as $cell ) {
				if ( ! is_array( $cell ) || ! isset( $cell['target'], $cell['case'] ) ) {
					continue;
				}
				$map[ (string) $cell['target'] ][ (string) $cell['case'] ] = ! empty( $cell['passed'] );
			}
			return $map;
		}

		foreach ( $baseline as $key => $value ) {
			if ( is_array( $value ) ) {
				foreach ( $value as $case => $passed ) {
					if ( is_scalar( $passed ) ) {
						$map[ (string) $key ][ (string) $case ] = (bool) $passed;
					}
				}
			} elseif ( is_scalar( $value ) ) {
				$map['*'][ (string) $key ] = (bool) $value;
			}
		}

		return $map;
	}

	/**
	 * Attach baseline comparisons and collect regressions/improvements.
	 *
	 * @param array $cells    Matrix cells.
	 * @param array $baseline Normalized baseline.
	 * @return array{cells: array, regressions: array, improvements: array}
	 */
	private function compare_to_baseline( array $cells, array $baseline ) {
		$regressions  = array();
		$improvements = array();

		if ( array() === $baseline ) {
			return array(
				'cells'        => $cells,
				'regressions'  => $regressions,
				'improvements' => $improvements,
			);
		}

		foreach ( $cells as $index => $cell ) {
			$target = (string) $cell['target'];
			$case   = (string) $cell['case'];

			if ( isset( $baseline[ $target ][ $case ] ) ) {
				$previous = (bool) $baseline[ $target ][ $case ];
			} elseif ( isset( $baseline['*'][ $case ] ) ) {
				$previous = (bool) $baseline['*'][ $case ];
			} else {
				continue;
			}

			$current = (bool) $cell['passed'];

			$cells[ $index ]['baseline_passed'] = $previous;
			$cells[ $index ]['regressed']       = $previous && ! $current;
			$cells[ $index ]['improved']        = ! $previous && $current;

			if ( $cells[ $index ]['regressed'] ) {
				$regressions[] = $this->comparison_row( $cells[ $index ], $previous, $current );
			}
			if ( $cells[ $index ]['improved'] ) {
				$improvements[] = $this->comparison_row( $cells[ $index ], $previous, $current );
			}
		}

		return array(
			'cells'        => $cells,
			'regressions'  => $regressions,
			'improvements' => $improvements,
		);
	}

	/**
	 * Build one regression/improvement row.
	 *
	 * @param array $cell     Matrix cell.
	 * @param bool  $previous Baseline pass.
	 * @param bool  $current  Current pass.
	 * @return array
	 */
	private function comparison_row( array $cell, $previous, $current ) {
		return array(
			'target'          => (string) $cell['target'],
			'case'            => (string) $cell['case'],
			'baseline_passed' => (bool) $previous,
			'current_passed'  => (bool) $current,
			'error'           => $cell['error'],
		);
	}

	/**
	 * Count error cells.
	 *
	 * @param array $cells Matrix cells.
	 * @return int
	 */
	private function count_errors( array $cells ) {
		$errors = 0;

		foreach ( $cells as $cell ) {
			if ( null !== $cell['error'] ) {
				++$errors;
			}
		}

		return $errors;
	}

	/**
	 * Persist each target summary under a deterministic suite/target slug.
	 *
	 * @param WP_MCP_AI_Eval_Suite $suite     Suite.
	 * @param array                $summaries Target summaries.
	 * @param int                  $started_at Run start.
	 * @param array                $artifact  Artifact scoping.
	 * @return void
	 */
	private function persist_targets( WP_MCP_AI_Eval_Suite $suite, array $summaries, $started_at, array $artifact ) {
		foreach ( $summaries as $target_id => $summary ) {
			$target = array(
				'id'       => (string) $target_id,
				'provider' => isset( $summary['provider'] ) ? (string) $summary['provider'] : '',
				'model'    => isset( $summary['model'] ) ? (string) $summary['model'] : '',
			);

			$this->store->record(
				self::target_slug( $suite->get_slug(), $target ),
				$summary,
				$started_at,
				$artifact
			);
		}
	}

	/**
	 * Arithmetic mean of a numeric list.
	 *
	 * @param array $values Values.
	 * @return float
	 */
	private function mean( array $values ) {
		$count = count( $values );

		if ( 0 === $count ) {
			return 0.0;
		}

		return (float) ( array_sum( $values ) / $count );
	}

	/**
	 * Nearest-rank percentile of a numeric list.
	 *
	 * @param array $values Values.
	 * @param float $p      Percentile in (0, 1].
	 * @return float
	 */
	private function percentile( array $values, $p ) {
		$count = count( $values );

		if ( 0 === $count ) {
			return 0.0;
		}

		sort( $values, SORT_NUMERIC );

		$p     = max( 0.0, min( 1.0, (float) $p ) );
		$index = (int) ceil( $p * $count ) - 1;
		$index = max( 0, min( $count - 1, $index ) );

		return (float) $values[ $index ];
	}
}
