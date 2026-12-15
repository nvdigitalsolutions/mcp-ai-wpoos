<?php
/**
 * ML drift monitor.
 *
 * Compares a current window against the training-time reference window using a
 * selectable core detector, records the result in the measurement store, and
 * raises actions for alerting. It deliberately reuses the existing metric and
 * action surfaces rather than adding a new alert transport.
 *
 * Detector selection:
 *
 *  - `psi` (default) — the population stability index, unchanged.
 *  - `kswin` — the windowed two-sample Kolmogorov–Smirnov test.
 *  - `ensemble` — both, requiring agreement or a signal sustained over two
 *    consecutive checks.
 *
 * The legacy payload keys (`overall_status`, `overall_psi`, `features`,
 * `reference_rows`, `current_rows`, `warnings`) are preserved. With the default
 * detector they carry exactly the values they always have; the detector,
 * statistic, threshold, severity, and metadata keys are additive.
 *
 * Page-Hinkley is intentionally not selectable here: it consumes an ordered
 * error signal, not a pair of row windows. It is available through
 * `PageHinkleyDriftDetector` and the benchmark.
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

use Nvoos\Core\Domain\Ml\Service\Drift\DriftRequest;
use Nvoos\Core\Domain\Ml\Service\Drift\DriftSignal;
use Nvoos\Core\Domain\Ml\Service\Drift\KswinDriftDetector;
use Nvoos\Core\Domain\Ml\Service\Drift\PsiDriftDetector;
use Nvoos\Core\Domain\Ml\ValueObject\DriftReport;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

/**
 * ML drift monitor.
 */
class WP_MCP_AI_ML_Drift_Monitor {

	/**
	 * Default detector.
	 */
	const DEFAULT_DETECTOR = 'psi';

	/**
	 * Selectable detectors.
	 */
	const DETECTORS = array( 'psi', 'kswin', 'ensemble' );

	/**
	 * Transient prefix for the previous check's decision.
	 */
	const PREVIOUS_TRANSIENT_PREFIX = 'wp_mcp_ai_ml_drift_prev_';

	/**
	 * How long the previous decision is remembered.
	 */
	const PREVIOUS_TTL = WEEK_IN_SECONDS;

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

		$detector = $this->detector_key( $artifact );

		try {
			$signal = $this->detect( $detector, $artifact, $reference_rows, $current_rows, (int) $bins );
		} catch ( Throwable $exception ) {
			return new WP_Error( 'wp_mcp_ai_ml_drift_failed', $exception->getMessage() );
		}

		$payload = $this->payload( $signal, $reference_rows, $current_rows );

		$this->remember( $artifact->id(), $signal->detected );
		$this->record( $artifact->id(), $payload );

		/**
		 * Fires after every drift comparison.
		 *
		 * @param string $model_id Model id.
		 * @param array  $payload  Drift report.
		 */
		do_action( 'wp_mcp_ai_ml_drift_detected', $artifact->id(), $payload );

		if ( $signal->isAlert() ) {
			/**
			 * Fires when the selected detector reports significant drift.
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
	 * Resolve the selected detector.
	 *
	 * The setting is the primary control; the filter is the programmatic
	 * override. Both are validated against the supported list, so a typo or a
	 * filter that returns junk falls back to PSI rather than disabling the
	 * check.
	 *
	 * @param mixed $artifact Model artifact.
	 * @return string
	 */
	private function detector_key( $artifact ) {
		$settings = get_option( 'wp_mcp_ai_settings', array() );
		$key      = is_array( $settings ) && isset( $settings['ml_drift_detector'] )
			? sanitize_key( (string) $settings['ml_drift_detector'] )
			: self::DEFAULT_DETECTOR;

		/**
		 * Filter the drift detector used for model monitoring.
		 *
		 * @param string $key      Detector key (`psi`, `kswin`, `ensemble`).
		 * @param mixed  $artifact Model artifact.
		 */
		$key = (string) apply_filters( 'wp_mcp_ai_ml_drift_detector', $key, $artifact );
		$key = sanitize_key( $key );

		return in_array( $key, self::DETECTORS, true ) ? $key : self::DEFAULT_DETECTOR;
	}

	/**
	 * Run the selected detector.
	 *
	 * @param string $key            Detector key.
	 * @param mixed  $artifact       Model artifact.
	 * @param array  $reference_rows Reference rows.
	 * @param array  $current_rows   Current rows.
	 * @param int    $bins           Numeric bin count.
	 * @return DriftSignal
	 */
	private function detect( $key, $artifact, array $reference_rows, array $current_rows, $bins ) {
		$spec  = $artifact->featureSpec();
		$psi   = new PsiDriftDetector();
		$kswin = new KswinDriftDetector();

		if ( 'kswin' === $key ) {
			return $kswin->detect( $this->request( $spec, $reference_rows, $current_rows, $bins ) );
		}

		if ( 'ensemble' !== $key ) {
			return $psi->detect( $this->request( $spec, $reference_rows, $current_rows, $bins ) );
		}

		$request    = $this->request( $spec, $reference_rows, $current_rows, $bins );
		$psi_signal = $psi->detect( $request );
		$ks_signal  = $kswin->detect( $request );

		$agreement = $psi_signal->detected && $ks_signal->detected;
		$sustained = $this->previous_detection( $artifact->id() )
			&& ( $psi_signal->detected || $ks_signal->detected );

		$detected = $agreement || $sustained;
		$severity = DriftSignal::SEVERITY_STABLE;

		if ( $detected ) {
			$severity = DriftSignal::SEVERITY_SIGNIFICANT;
		} elseif (
			DriftSignal::SEVERITY_MODERATE === $psi_signal->severity
			|| DriftSignal::SEVERITY_MODERATE === $ks_signal->severity
		) {
			$severity = DriftSignal::SEVERITY_MODERATE;
		}

		return new DriftSignal(
			'ensemble',
			$detected,
			null !== $psi_signal->statistic ? $psi_signal->statistic : $ks_signal->statistic,
			null !== $psi_signal->threshold ? $psi_signal->threshold : $ks_signal->threshold,
			$severity,
			$psi_signal->features,
			array(
				'agreement' => $agreement,
				'sustained' => $sustained,
				'signals'   => array(
					PsiDriftDetector::NAME   => $psi_signal->toArray(),
					KswinDriftDetector::NAME => $ks_signal->toArray(),
				),
			)
		);
	}

	/**
	 * Build a detector request.
	 *
	 * @param FeatureSpec $spec           Fitted feature spec.
	 * @param array       $reference_rows Reference rows.
	 * @param array       $current_rows   Current rows.
	 * @param int         $bins           Numeric bin count.
	 * @return DriftRequest
	 */
	private function request( FeatureSpec $spec, array $reference_rows, array $current_rows, $bins ) {
		return new DriftRequest(
			featureSpec: $spec,
			referenceRows: $reference_rows,
			currentRows: $current_rows,
			bins: $bins
		);
	}

	/**
	 * Build the payload shared by the action hooks and the tool response.
	 *
	 * @param DriftSignal $signal         Detector signal.
	 * @param array       $reference_rows Reference rows.
	 * @param array       $current_rows   Current rows.
	 * @return array
	 */
	private function payload( DriftSignal $signal, array $reference_rows, array $current_rows ) {
		$warnings = isset( $signal->metadata['warnings'] ) && is_array( $signal->metadata['warnings'] )
			? array_values( array_map( 'strval', $signal->metadata['warnings'] ) )
			: array();

		$overall_psi = null;
		if ( PsiDriftDetector::NAME === $signal->detector ) {
			$overall_psi = $signal->statistic;
		} elseif (
			isset( $signal->metadata['signals'][ PsiDriftDetector::NAME ]['statistic'] )
			&& is_numeric( $signal->metadata['signals'][ PsiDriftDetector::NAME ]['statistic'] )
		) {
			$overall_psi = (float) $signal->metadata['signals'][ PsiDriftDetector::NAME ]['statistic'];
		}

		return array(
			// Legacy keys — unchanged for the default PSI detector.
			'overall_status' => $signal->severity,
			'overall_psi'    => $overall_psi,
			'features'       => $signal->features,
			'reference_rows' => count( $reference_rows ),
			'current_rows'   => count( $current_rows ),
			'warnings'       => $warnings,

			// Additive keys.
			'detector'       => $signal->detector,
			'detected'       => $signal->detected,
			'statistic'      => $signal->statistic,
			'threshold'      => $signal->threshold,
			'severity'       => $signal->severity,
			'metadata'       => $signal->metadata,
		);
	}

	/**
	 * Remember this check's decision for the ensemble's sustained rule.
	 *
	 * @param string $model_id Model id.
	 * @param bool   $detected Whether the detector fired.
	 * @return void
	 */
	private function remember( $model_id, $detected ) {
		set_transient( $this->previous_key( $model_id ), $detected ? 1 : 0, self::PREVIOUS_TTL );
	}

	/**
	 * Read the previous check's decision.
	 *
	 * @param string $model_id Model id.
	 * @return bool
	 */
	private function previous_detection( $model_id ) {
		return 1 === (int) get_transient( $this->previous_key( $model_id ) );
	}

	/**
	 * Transient key for a model.
	 *
	 * @param string $model_id Model id.
	 * @return string
	 */
	private function previous_key( $model_id ) {
		return self::PREVIOUS_TRANSIENT_PREFIX . md5( (string) $model_id );
	}

	/**
	 * Record drift samples in the measurement store.
	 *
	 * `ml.drift.psi` keeps its original id and unit. The three additions are a
	 * gauge for the selected detector's statistic, a 0/1 gauge for the
	 * decision, and a per-run counter carrying the detector name as a
	 * dimension.
	 *
	 * @param string $model_id Model id.
	 * @param array  $payload  Drift payload.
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
		if ( isset( $payload['features'] ) && is_array( $payload['features'] ) ) {
			foreach ( $payload['features'] as $name => $record ) {
				if ( ! is_array( $record ) ) {
					continue;
				}

				$is_significant = DriftReport::STATUS_SIGNIFICANT === ( $record['status'] ?? '' )
					|| ! empty( $record['detected'] );

				if ( $is_significant ) {
					$significant[] = (string) $name;
				}
			}
		}

		$gauge    = class_exists( 'WP_MCP_AI_Measurement_Registry' ) ? WP_MCP_AI_Measurement_Registry::TYPE_GAUGE : 'gauge';
		$counter  = class_exists( 'WP_MCP_AI_Measurement_Registry' ) ? WP_MCP_AI_Measurement_Registry::TYPE_COUNTER : 'counter';
		$privacy  = class_exists( 'WP_MCP_AI_Measurement_Registry' ) ? WP_MCP_AI_Measurement_Registry::PRIVACY_INTERNAL : 'internal';
		$now      = time();
		$detector = isset( $payload['detector'] ) ? (string) $payload['detector'] : self::DEFAULT_DETECTOR;
		$severity = isset( $payload['severity'] ) ? (string) $payload['severity'] : 'stable';

		$rows = array();

		// PSI is only recorded when a PSI value exists. Writing 0.0 for a
		// KSWIN-only run would read as "PSI is zero" on a dashboard, which is
		// a measurement nobody took.
		if ( null !== $payload['overall_psi'] ) {
			$rows[] = array(
				'id'        => 'ml.drift.psi',
				'value'     => (float) $payload['overall_psi'],
				'type'      => $gauge,
				'unit'      => 'psi',
				'privacy'   => $privacy,
				'timestamp' => $now,
				'context'   => array(
					'model_id'             => (string) $model_id,
					'status'               => $payload['overall_status'],
					'significant_features' => $significant,
					'detector'             => $detector,
				),
			);
		}

		$rows[] = array(
			'id'        => 'ml.drift.statistic',
			'value'     => null === $payload['statistic'] ? 0.0 : (float) $payload['statistic'],
			'type'      => $gauge,
			'unit'      => 'statistic',
			'privacy'   => $privacy,
			'timestamp' => $now,
			'context'   => array(
				'model_id'  => (string) $model_id,
				'detector'  => $detector,
				'threshold' => $payload['threshold'],
				'severity'  => $severity,
			),
		);

		$rows[] = array(
			'id'        => 'ml.drift.detected',
			'value'     => ! empty( $payload['detected'] ) ? 1.0 : 0.0,
			'type'      => $gauge,
			'unit'      => 'boolean',
			'privacy'   => $privacy,
			'timestamp' => $now,
			'context'   => array(
				'model_id' => (string) $model_id,
				'detector' => $detector,
				'severity' => $severity,
			),
		);

		$rows[] = array(
			'id'        => 'ml.drift.detector',
			'value'     => 1.0,
			'type'      => $counter,
			'unit'      => 'run',
			'privacy'   => $privacy,
			'timestamp' => $now,
			'context'   => array(
				'model_id' => (string) $model_id,
				'detector' => $detector,
			),
		);

		$store->insert_batch( $rows );
	}
}
