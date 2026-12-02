<?php
/**
 * ML drift monitor.
 *
 * Compares a current window against the training-time reference window using
 * the core PSI detector, records the result in the measurement store, and
 * raises actions for alerting. It deliberately reuses the existing metric and
 * action surfaces rather than adding a new alert transport.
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

use Nvoos\Core\Domain\Ml\Service\DriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;

/**
 * ML drift monitor.
 */
class WP_MCP_AI_ML_Drift_Monitor {

	/**
	 * ML service.
	 *
	 * @var WP_MCP_AI_ML_Service
	 */
	private $service;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_ML_Service $service ML service.
	 */
	public function __construct( $service ) {
		$this->service = $service;
	}

	/**
	 * Compare a current window against the model's training reference window.
	 *
	 * @param string $model_id       Model id or alias.
	 * @param array  $reference_rows Training-time rows.
	 * @param array  $current_rows   Current rows.
	 * @param int    $bins           Numeric bin count.
	 * @return array|WP_Error
	 */
	public function check( $model_id, array $reference_rows, array $current_rows, $bins = 10 ) {
		$artifact = $this->service->model( $model_id );
		if ( is_wp_error( $artifact ) ) {
			return $artifact;
		}

		try {
			$report = ( new DriftDetector() )->compare(
				$artifact->featureSpec(),
				$reference_rows,
				$current_rows,
				$bins
			);
		} catch ( Throwable $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_drift_failed', $exception->getMessage() );
		}

		$payload = $report->toArray();
		$this->record( $artifact->id(), $payload );

		/**
		 * Fires after every drift comparison.
		 *
		 * @param string $model_id Model id.
		 * @param array  $payload  Drift report.
		 */
		do_action( 'wp_mcp_ai_ml_drift_detected', $artifact->id(), $payload );

		if ( DriftReport::STATUS_SIGNIFICANT === $payload['overall_status'] ) {
			/**
			 * Fires when at least one feature crosses the significant PSI band.
			 *
			 * Wire this into the existing regression/alerting surface rather
			 * than adding a second transport.
			 *
			 * @param string $model_id Model id.
			 * @param array  $payload  Drift report.
			 */
			do_action( 'wp_mcp_ai_ml_drift_alert', $artifact->id(), $payload );
		}

		return array(
			'success' => true,
			'model'   => array(
				'id'        => $artifact->id(),
				'algorithm' => $artifact->algorithm(),
				'version'   => $artifact->version(),
			),
			'drift'   => $payload,
			'message' => sprintf(
				/* translators: %s: drift status */
				__( 'Drift status: %s.', 'mcp-ai-wpoos-pro' ),
				(string) $payload['overall_status']
			),
		);
	}

	/**
	 * Record PSI samples in the measurement store.
	 *
	 * @param string $model_id Model id.
	 * @param array  $payload  Drift report payload.
	 * @return void
	 */
	private function record( $model_id, array $payload ) {
		if ( ! class_exists( 'WP_MCP_AI_Metric_Event_Store' ) ) {
			return;
		}

		$store = WP_MCP_AI_Metric_Event_Store::get_instance();
		if ( ! $store instanceof WP_MCP_AI_Metric_Event_Store ) {
			return;
		}

		$significant = array();
		foreach ( $payload['features'] as $name => $record ) {
			if ( DriftReport::STATUS_SIGNIFICANT === ( $record['status'] ?? '' ) ) {
				$significant[] = (string) $name;
			}
		}

		$store->insert_batch(
			array(
				array(
					'id'        => 'ml.drift.psi',
					'value'     => null === $payload['overall_psi'] ? 0.0 : $payload['overall_psi'],
					'type'      => class_exists( 'WP_MCP_AI_Measurement_Registry' ) ? WP_MCP_AI_Measurement_Registry::TYPE_GAUGE : 'gauge',
					'unit'      => 'psi',
					'privacy'   => class_exists( 'WP_MCP_AI_Measurement_Registry' ) ? WP_MCP_AI_Measurement_Registry::PRIVACY_INTERNAL : 'internal',
					'timestamp' => time(),
					'context'   => array(
						'model_id'             => (string) $model_id,
						'status'               => $payload['overall_status'],
						'significant_features' => $significant,
					),
				),
			)
		);
	}
}
