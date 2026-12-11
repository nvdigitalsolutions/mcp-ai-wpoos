<?php
/**
 * ML evaluation evidence store.
 *
 * Evidence lives with the eval run that produced it: `record_model_run()`
 * writes `summary.evidence`, so a run and the evidence about it can never
 * drift apart and no second history exists for the regression detector to
 * read. This class is the read facade over that convention, plus a backfill
 * path for evidence produced outside the training flow.
 *
 * There is deliberately no append path here. Appending an evidence-only run
 * would make the regression detector treat it as a scored sample and report a
 * phantom regression, so `record()` can only rewrite an existing run.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.1.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Ml\ValueObject\EvalEvidence;

/**
 * Read/write facade for frozen evaluation evidence.
 */
class WP_MCP_AI_ML_Evidence_Store {

	/**
	 * Artifact type used by the ML eval suite.
	 */
	const ARTIFACT_TYPE = 'ml_model';

	/**
	 * Return the newest evidence recorded for an artifact.
	 *
	 * Runs are returned newest-first by the run store, so the first run that
	 * carries a hydratable evidence block wins. A malformed block is skipped
	 * rather than thrown: one corrupt history entry must not hide a valid
	 * later one.
	 *
	 * @param string $artifact_id Model artifact id.
	 * @return EvalEvidence|null
	 */
	public static function latest_for_artifact( $artifact_id ) {
		$artifact_id = sanitize_key( (string) $artifact_id );
		if ( '' === $artifact_id ) {
			return null;
		}

		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) ) {
			return null;
		}

		$runs = WP_MCP_AI_Eval_Run_Store::get_instance()->get_runs_for_artifact( self::ARTIFACT_TYPE, $artifact_id );

		foreach ( $runs as $run ) {
			$raw = self::evidence_from_run( $run );
			if ( null === $raw ) {
				continue;
			}

			try {
				return EvalEvidence::fromArray( $raw );
			} catch ( InvalidArgumentException $exception ) {
				unset( $exception );
				continue;
			}
		}

		return null;
	}

	/**
	 * Attach evidence to the newest run for its artifact.
	 *
	 * This is a backfill path for evidence produced outside `train()`. The
	 * normal write happens inside `record_model_run()`, which embeds the
	 * evidence in the summary it is already writing. Calling this method when
	 * the run already carries the same evidence `run_id` is a no-op.
	 *
	 * @param EvalEvidence $evidence Frozen evidence.
	 * @return bool True when the evidence is stored.
	 */
	public static function record( EvalEvidence $evidence ) {
		if ( ! class_exists( 'WP_MCP_AI_Eval_Run_Store' ) ) {
			return false;
		}

		$suite = self::suite_slug();
		if ( '' === $suite ) {
			return false;
		}

		$store = WP_MCP_AI_Eval_Run_Store::get_instance();
		$runs  = $store->get_all( $suite );
		$index = self::newest_run_index( $runs, $evidence->modelId() );

		if ( null === $index ) {
			return false;
		}

		$existing = self::evidence_from_run( $runs[ $index ] );
		if ( null !== $existing && isset( $existing['run_id'] ) && $evidence->runId() === (string) $existing['run_id'] ) {
			return true;
		}

		$summary                   = isset( $runs[ $index ]['summary'] ) && is_array( $runs[ $index ]['summary'] )
			? $runs[ $index ]['summary']
			: array();
		$summary['evidence']       = $evidence->toArray();
		$runs[ $index ]['summary'] = $summary;

		update_option( WP_MCP_AI_Eval_Run_Store::option_name( $suite ), wp_json_encode( array_values( $runs ) ), false );

		return true;
	}

	/**
	 * Whether an evidence record exists for an artifact.
	 *
	 * @param string $artifact_id Model artifact id.
	 * @return bool
	 */
	public static function has_evidence( $artifact_id ) {
		return null !== self::latest_for_artifact( $artifact_id );
	}

	/**
	 * Read the raw evidence block from a stored run.
	 *
	 * @param array $run Stored run envelope.
	 * @return array|null
	 */
	private static function evidence_from_run( $run ) {
		if ( ! is_array( $run ) || ! isset( $run['summary'] ) || ! is_array( $run['summary'] ) ) {
			return null;
		}

		$evidence = $run['summary']['evidence'] ?? null;

		return is_array( $evidence ) ? $evidence : null;
	}

	/**
	 * Find the newest run belonging to an artifact.
	 *
	 * @param array  $runs        Runs oldest → newest.
	 * @param string $artifact_id Model artifact id.
	 * @return int|null Index into `$runs`, or null.
	 */
	private static function newest_run_index( array $runs, $artifact_id ) {
		$artifact_id = sanitize_key( (string) $artifact_id );

		for ( $index = count( $runs ) - 1; $index >= 0; --$index ) {
			$run = $runs[ $index ];
			if ( ! is_array( $run ) || ! isset( $run['artifact_id'] ) ) {
				continue;
			}

			if ( sanitize_key( (string) $run['artifact_id'] ) === $artifact_id ) {
				return $index;
			}
		}

		return null;
	}

	/**
	 * Resolve the suite slug without hard-coding a dependency on the suite.
	 *
	 * @return string
	 */
	private static function suite_slug() {
		if ( class_exists( 'WP_MCP_AI_ML_Eval_Suite' ) ) {
			return (string) WP_MCP_AI_ML_Eval_Suite::SLUG;
		}

		return 'ml-model-quality';
	}
}
