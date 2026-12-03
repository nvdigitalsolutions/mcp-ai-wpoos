<?php
/**
 * Local-mode smoke repeats (Proposal 177, E2-8).
 *
 * The pilot's local mode runs the same suite several times so the eval lead can
 * separate a real regression from run-to-run noise before trusting a
 * comparison. The report answers three questions:
 *
 * - How much does the pass rate move between repeats? (mean, variance, SD, range)
 * - Which cases are flaky, and which are stable pass/fail?
 * - Does the run still describe a local, zero-paid-call setup?
 *
 * The filled manifest carries the smoke block, so a run is not "recorded"
 * until its variance is next to the hardware and model that produced it.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @license GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a suite N times and reports pass-rate variance and per-case stability.
 */
final class WP_MCP_AI_Eval_Smoke_Repeats {

	/**
	 * Runner.
	 *
	 * @var WP_MCP_AI_Eval_Runner
	 */
	private $runner;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_Eval_Runner|null $runner Runner (optional).
	 */
	public function __construct( $runner = null ) {
		$this->runner = $runner instanceof WP_MCP_AI_Eval_Runner ? $runner : new WP_MCP_AI_Eval_Runner();
	}

	/**
	 * Run the smoke repeats.
	 *
	 * Options:
	 * - `manifest`       (array, required) A validated local run manifest.
	 * - `repeats`        (int, optional)   Override the manifest's repeat count (1–10).
	 * - `runner_options` (array, optional) Passed through to the runner.
	 *
	 * @param WP_MCP_AI_Eval_Suite $suite     Suite.
	 * @param callable             $generator Case generator.
	 * @param array                $options   Options.
	 * @return array Report; `error` is '' on success.
	 */
	public function run( WP_MCP_AI_Eval_Suite $suite, $generator, array $options = array() ) {
		if ( ! is_callable( $generator ) ) {
			return self::failure( 'generator_not_callable', __( 'The smoke generator is not callable.', 'mcp-ai-wpoos' ) );
		}

		$manifest = isset( $options['manifest'] ) && is_array( $options['manifest'] ) ? $options['manifest'] : null;
		if ( null === $manifest ) {
			return self::failure( 'manifest_required', __( 'A local run manifest is required.', 'mcp-ai-wpoos' ) );
		}

		$valid = WP_MCP_AI_Eval_Run_Manifest::validate( $manifest );
		if ( is_wp_error( $valid ) ) {
			$data = $valid->get_error_data();
			return self::failure(
				$valid->get_error_code(),
				$valid->get_error_message(),
				isset( $data['fields'] ) ? (array) $data['fields'] : array()
			);
		}

		$repeats = isset( $options['repeats'] ) ? (int) $options['repeats'] : (int) $manifest['execution']['repeats'];
		$repeats = max( 1, min( 10, $repeats ) );

		$runner_options = isset( $options['runner_options'] ) && is_array( $options['runner_options'] )
			? $options['runner_options']
			: array();

		$pass_rates     = array();
		$repeat_reports = array();
		$per_case       = array();
		$items          = 0;
		$paid_calls     = 0;

		for ( $index = 1; $index <= $repeats; $index++ ) {
			$report = $this->runner->run( $suite, $generator, $runner_options );

			if ( ! empty( $report['error'] ) ) {
				return self::failure(
					(string) $report['error'],
					__( 'The eval runner could not complete a smoke repeat.', 'mcp-ai-wpoos' ),
					array(),
					$repeat_reports
				);
			}

			$cases = isset( $report['cases'] ) && is_array( $report['cases'] ) ? $report['cases'] : array();
			if ( 1 === $index ) {
				$items = count( $cases );
			}

			$passed      = 0;
			$errors      = 0;
			$repeat_cost = 0.0;

			foreach ( $cases as $case_report ) {
				$slug = isset( $case_report['case']['slug'] ) ? (string) $case_report['case']['slug'] : '';
				if ( '' === $slug ) {
					continue;
				}

				$ok = ! empty( $case_report['passed'] );
				if ( ! isset( $per_case[ $slug ] ) ) {
					$per_case[ $slug ] = array();
				}
				$per_case[ $slug ][] = $ok;

				$case_cost    = isset( $case_report['cost_usd'] ) ? (float) $case_report['cost_usd'] : 0.0;
				$repeat_cost += $case_cost;
				if ( $case_cost > 0.0 ) {
					++$paid_calls;
				}

				if ( $ok ) {
					++$passed;
				}
				if ( ! empty( $case_report['error'] ) ) {
					++$errors;
				}
			}

			$summary      = isset( $report['summary'] ) && is_array( $report['summary'] ) ? $report['summary'] : array();
			$pass_rate    = isset( $summary['pass_rate'] )
				? (float) $summary['pass_rate']
				: ( $items > 0 ? (float) ( $passed / $items ) : 0.0 );
			$pass_rates[] = $pass_rate;

			$repeat_reports[] = array(
				'index'       => $index,
				'pass_rate'   => $pass_rate,
				'passed'      => isset( $summary['passed'] ) ? (int) $summary['passed'] : $passed,
				'total'       => isset( $summary['total'] ) ? (int) $summary['total'] : $items,
				'errors'      => isset( $summary['errors'] ) ? (int) $summary['errors'] : $errors,
				'cost_usd'    => $repeat_cost,
				'duration_ms' => isset( $report['duration_ms'] ) ? (int) $report['duration_ms'] : 0,
			);
		}

		$stats     = self::statistics( $pass_rates );
		$stability = self::stability( $per_case );

		$smoke = array(
			'items'           => $items,
			'repeats'         => count( $pass_rates ),
			'pass_rates'      => array_map( 'floatval', $pass_rates ),
			'mean_pass_rate'  => round( $stats['mean'], 6 ),
			'variance_pp'     => round( $stats['variance'] * 10000, 4 ),
			'stddev_pp'       => round( $stats['stddev'] * 100, 4 ),
			'range_pp'        => round( $stats['range'] * 100, 4 ),
			'flaky_cases'     => $stability['flaky'],
			'stable_passes'   => $stability['stable_pass'],
			'stable_failures' => $stability['stable_fail'],
		);

		if ( $paid_calls > 0 ) {
			return self::failure(
				'smoke_paid_calls',
				__( 'Local-mode smoke repeats must not make paid calls.', 'mcp-ai-wpoos' ),
				array(),
				$repeat_reports,
				$smoke
			);
		}

		if ( 0 === $items ) {
			return self::failure(
				'smoke_empty_suite',
				__( 'The suite has no cases to repeat.', 'mcp-ai-wpoos' ),
				array(),
				$repeat_reports
			);
		}

		$filled = WP_MCP_AI_Eval_Run_Manifest::with_smoke( $manifest, $smoke );
		if ( is_wp_error( $filled ) ) {
			$data = $filled->get_error_data();
			return self::failure(
				$filled->get_error_code(),
				$filled->get_error_message(),
				isset( $data['fields'] ) ? (array) $data['fields'] : array(),
				$repeat_reports,
				$smoke
			);
		}

		return array(
			'error'    => '',
			'message'  => '',
			'fields'   => array(),
			'manifest' => $filled,
			'smoke'    => $smoke,
			'repeats'  => $repeat_reports,
			'cases'    => $stability['cases'],
		);
	}

	/**
	 * Population statistics for the repeat pass rates.
	 *
	 * @param float[] $values Values.
	 * @return array{mean:float,variance:float,stddev:float,range:float}
	 */
	private static function statistics( array $values ) {
		$count = count( $values );
		if ( 0 === $count ) {
			return array(
				'mean'     => 0.0,
				'variance' => 0.0,
				'stddev'   => 0.0,
				'range'    => 0.0,
			);
		}

		$mean = array_sum( $values ) / $count;
		$sum  = 0.0;
		foreach ( $values as $value ) {
			$sum += ( $value - $mean ) * ( $value - $mean );
		}
		$variance = $sum / $count;

		return array(
			'mean'     => (float) $mean,
			'variance' => (float) $variance,
			'stddev'   => (float) sqrt( $variance ),
			'range'    => (float) ( max( $values ) - min( $values ) ),
		);
	}

	/**
	 * Per-case stability across the repeats.
	 *
	 * A case that passes every repeat is stable; a case that passes some and
	 * fails others is flaky. Flaky is the signal a single run hides.
	 *
	 * @param array<string,bool[]> $per_case Case slug to per-repeat results.
	 * @return array{flaky:int,stable_pass:int,stable_fail:int,cases:array<int,array<string,mixed>>}
	 */
	private static function stability( array $per_case ) {
		$cases       = array();
		$flaky       = 0;
		$stable_pass = 0;
		$stable_fail = 0;

		foreach ( $per_case as $slug => $results ) {
			$runs   = count( $results );
			$passes = 0;
			foreach ( $results as $result ) {
				if ( $result ) {
					++$passes;
				}
			}

			$is_flaky = $passes > 0 && $passes < $runs;
			if ( $is_flaky ) {
				++$flaky;
			} elseif ( $passes === $runs ) {
				++$stable_pass;
			} else {
				++$stable_fail;
			}

			$cases[] = array(
				'slug'      => (string) $slug,
				'runs'      => $runs,
				'passes'    => $passes,
				'pass_rate' => $runs > 0 ? (float) ( $passes / $runs ) : 0.0,
				'flaky'     => $is_flaky,
			);
		}

		return array(
			'flaky'       => $flaky,
			'stable_pass' => $stable_pass,
			'stable_fail' => $stable_fail,
			'cases'       => $cases,
		);
	}

	/**
	 * Build an error report.
	 *
	 * @param string $code     Error code.
	 * @param string $message  Message.
	 * @param array  $fields   Invalid manifest paths.
	 * @param array  $repeats  Completed repeat reports.
	 * @param array  $smoke    Smoke block, when computed.
	 * @return array
	 */
	private static function failure( $code, $message, array $fields = array(), array $repeats = array(), array $smoke = array() ) {
		return array(
			'error'    => (string) $code,
			'message'  => (string) $message,
			'fields'   => $fields,
			'manifest' => array(),
			'smoke'    => $smoke,
			'repeats'  => $repeats,
			'cases'    => array(),
		);
	}
}
