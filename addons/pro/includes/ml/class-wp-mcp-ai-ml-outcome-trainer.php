<?php
/**
 * Automatic ML outcome training.
 *
 * Converts the tool-chain acceptance history into labelled rows for the
 * learned tool scorer and retrains it on a weekly schedule. The loop is
 * opt-in, runs behind a lock, and reuses the promotion gate before moving the
 * `tool-scorer` alias.
 *
 * Labels come from recorded chain outcomes: a predicted tool is `accepted`
 * when it appears in the executed chain. Eval outcomes feed the promotion
 * verification gate rather than per-tool labels.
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

/**
 * Tool-scorer outcome trainer.
 */
class WP_MCP_AI_ML_Outcome_Trainer {

	/**
	 * Weekly cron hook.
	 */
	const CRON_HOOK = 'wp_mcp_ai_ml_outcome_training_tick';

	/**
	 * Last-run report option.
	 */
	const LAST_RUN_OPTION = 'wp_mcp_ai_ml_outcome_training_last';

	/**
	 * Re-entrancy lock transient.
	 */
	const LOCK_TRANSIENT = 'wp_mcp_ai_ml_outcome_training_lock';

	/**
	 * Default minimum labelled rows before training.
	 */
	const MIN_ROWS = 50;

	/**
	 * Default maximum rows collected per run.
	 */
	const MAX_ROWS = 1000;

	/**
	 * Register the cron callback and the schedule guard.
	 *
	 * @return void
	 */
	public static function register() {
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule' ) );
	}

	/**
	 * Whether outcome training is enabled.
	 *
	 * @return bool
	 */
	public static function enabled() {
		if ( PHP_VERSION_ID < 80200 ) {
			return false;
		}

		if ( ! class_exists( 'Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			return false;
		}

		if ( ! apply_filters( 'wp_mcp_ai_ml_enabled', true ) ) {
			return false;
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$default  = ! empty( $settings['enable_ml_outcome_training'] );

		return (bool) apply_filters( 'wp_mcp_ai_ml_outcome_training_enabled', $default );
	}

	/**
	 * Schedule or unschedule the weekly tick to match the setting.
	 *
	 * @return void
	 */
	public static function maybe_schedule() {
		$scheduled = wp_next_scheduled( self::CRON_HOOK );

		if ( ! self::enabled() ) {
			if ( false !== $scheduled ) {
				wp_unschedule_event( $scheduled, self::CRON_HOOK );
			}

			return;
		}

		if ( false === $scheduled ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', self::CRON_HOOK );
		}
	}

	/**
	 * Collect labelled rows from the acceptance history.
	 *
	 * @param int $limit Maximum rows.
	 * @return array<int,array<string,float>>
	 */
	public static function collect_rows( $limit = self::MAX_ROWS ) {
		if ( ! class_exists( 'WP_MCP_AI_Tool_Chain_Acceptance_Tracker' ) ) {
			return array();
		}

		$limit  = max( 1, min( self::MAX_ROWS, (int) $limit ) );
		$stored = get_option( WP_MCP_AI_Tool_Chain_Acceptance_Tracker::METRIC_KEY, array() );
		$rows   = array();

		if ( ! is_array( $stored ) || empty( $stored['history'] ) || ! is_array( $stored['history'] ) ) {
			return $rows;
		}

		if ( ! class_exists( 'WP_MCP_AI_ML_Harness_Bridge' ) ) {
			require_once __DIR__ . '/class-wp-mcp-ai-ml-harness-bridge.php';
		}

		$registry = class_exists( 'WP_MCP_AI_Tool_Registry' ) ? WP_MCP_AI_Tool_Registry::get_instance() : null;

		foreach ( $stored['history'] as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$predicted = isset( $entry['predicted'] ) && is_array( $entry['predicted'] ) ? $entry['predicted'] : array();
			$executed  = isset( $entry['executed'] ) && is_array( $entry['executed'] ) ? $entry['executed'] : array();
			$task_type = isset( $entry['task_type'] ) ? sanitize_key( (string) $entry['task_type'] ) : 'general';
			$rate      = isset( $entry['acceptance_rate'] ) ? (float) $entry['acceptance_rate'] : 0.5;
			$rate      = max( 0.0, min( 1.0, $rate ) );

			foreach ( $predicted as $slug ) {
				$slug = sanitize_key( (string) $slug );
				if ( '' === $slug || ! $registry instanceof WP_MCP_AI_Tool_Registry ) {
					continue;
				}

				$tool = $registry->get_tool( $slug );
				if ( ! is_object( $tool ) ) {
					continue;
				}

				$features                    = WP_MCP_AI_ML_Harness_Bridge::features_for_tool( 1.0, $tool, $task_type, null );
				$features['acceptance_rate'] = $rate;
				$features['accepted']        = in_array( $slug, $executed, true ) ? 1.0 : 0.0;
				$rows[]                      = $features;

				if ( count( $rows ) >= $limit ) {
					return $rows;
				}
			}
		}

		return $rows;
	}

	/**
	 * Run one outcome-training cycle.
	 *
	 * @return array Report.
	 */
	public static function run() {
		$report = array(
			'status'  => 'disabled',
			'rows'    => 0,
			'minimum' => (int) apply_filters( 'wp_mcp_ai_ml_outcome_training_min_rows', self::MIN_ROWS ),
			'at'      => time(),
		);

		if ( ! self::enabled() ) {
			return $report;
		}

		if ( false !== get_transient( self::LOCK_TRANSIENT ) ) {
			$report['status'] = 'locked';

			return $report;
		}

		set_transient( self::LOCK_TRANSIENT, 1, HOUR_IN_SECONDS );

		try {
			$rows           = self::collect_rows();
			$report['rows'] = count( $rows );

			if ( count( $rows ) < $report['minimum'] ) {
				$report['status'] = 'insufficient_data';
				self::record_last( $report );

				return $report;
			}

			if ( ! class_exists( 'WP_MCP_AI_ML_Harness_Bridge' ) ) {
				require_once __DIR__ . '/class-wp-mcp-ai-ml-harness-bridge.php';
			}

			$result = WP_MCP_AI_ML_Harness_Bridge::train_scorer( $rows );

			if ( is_wp_error( $result ) ) {
				$report['status'] = 'failed';
				$report['error']  = $result->get_error_code();
				self::record_last( $report );

				return $report;
			}

			$report['status']   = 'promoted';
			$report['model_id'] = isset( $result['model']['id'] ) ? (string) $result['model']['id'] : '';

			self::record_last( $report );

			/**
			 * Fires after a successful automatic outcome-training cycle.
			 *
			 * @param array $report Run report.
			 * @param array $result Training result.
			 */
			do_action( 'wp_mcp_ai_ml_outcome_training_completed', $report, $result );

			return $report;
		} catch ( Throwable $exception ) {
			$report['status'] = 'failed';
			$report['error']  = get_class( $exception );
			self::record_last( $report );

			return $report;
		} finally {
			delete_transient( self::LOCK_TRANSIENT );
		}
	}

	/**
	 * Persist the last run report.
	 *
	 * @param array $report Report.
	 * @return void
	 */
	private static function record_last( array $report ) {
		update_option( self::LAST_RUN_OPTION, $report, false );
	}
}
