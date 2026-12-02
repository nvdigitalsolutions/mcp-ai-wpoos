<?php
/**
 * Harness bridge for the learned tool-scorer pilot.
 *
 * The filter is inert unless a site explicitly enables it AND a model with
 * the `tool-scorer` alias exists. Every failure path returns the incoming
 * score unchanged, so the heuristic remains the authority.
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

use Nvoos\Core\Domain\Contract\ClassifierInterface;
use Nvoos\Core\Infrastructure\Ml\EstimatorFactory;

/**
 * Learned tool scorer bridge.
 */
class WP_MCP_AI_ML_Harness_Bridge {

	public const MODEL_ALIAS = 'tool-scorer';

	public const FEATURES = array(
		'base_score',
		'attention_score',
		'acceptance_rate',
		'risk_level',
		'capability_count',
		'is_write',
	);

	/**
	 * Cached estimator.
	 *
	 * @var ClassifierInterface|null
	 */
	private static $model = null;

	/**
	 * Cached admission result.
	 *
	 * @var bool|null
	 */
	private static $admitted = null;

	/**
	 * Whether the model lookup has run.
	 *
	 * @var bool
	 */
	private static $loaded = false;

	/**
	 * Register the filter.
	 *
	 * @return void
	 */
	public static function register() {
		add_filter( 'wp_mcp_ai_harness_tool_score', array( __CLASS__, 'score_tool' ), 20, 6 );
	}

	/**
	 * Adjust a tool score with the learned model.
	 *
	 * @param float      $score            Base score.
	 * @param mixed      $tool             Tool instance.
	 * @param string     $task_class      Task class.
	 * @param array      $assistant_prefs  Assistant preferences.
	 * @param array      $preset_weights   Preset weights.
	 * @param float|null $attention   Attention score.
	 * @return float
	 */
	public static function score_tool( $score, $tool, $task_class, $assistant_prefs, $preset_weights, $attention ) {
		unset( $assistant_prefs, $preset_weights );

		$score = (float) $score;
		if ( ! self::enabled() || ! is_object( $tool ) ) {
			return $score;
		}

		$model = self::model();
		if ( ! $model instanceof ClassifierInterface ) {
			return $score;
		}

		if ( self::requires_admission() && ! self::admitted() ) {
			return $score;
		}

		try {
			$features      = self::features_for_tool( $score, $tool, (string) $task_class, $attention );
			$probabilities = $model->predictProba( array( $features ) );
			$row           = isset( $probabilities[0] ) && is_array( $probabilities[0] ) ? $probabilities[0] : array();
			$positive      = self::positive_probability( $row );

			// Conservative blend: at p=0.5 the score is unchanged; the model
			// can move a score by at most ±25%.
			return $score * ( 0.75 + 0.5 * $positive );
		} catch ( Throwable $exception ) {
			return $score;
		}
	}

	/**
	 * Train a scorer from explicit labelled rows.
	 *
	 * Rows must contain the FEATURES keys plus an `accepted` label (0/1).
	 * This is a manual/ops entry point; the automatic outcome pipeline is a
	 * separate follow-up.
	 *
	 * @param array $rows Labelled rows.
	 * @return array|WP_Error
	 */
	public static function train_scorer( array $rows ) {
		if ( ! class_exists( 'WP_MCP_AI_ML_Service' ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_unavailable', __( 'The ML service is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$service = new WP_MCP_AI_ML_Service();
		$result  = $service->train(
			$rows,
			'accepted',
			EstimatorFactory::LOGISTIC_REGRESSION,
			array(
				'max_iter' => 300,
				'l2'       => 0.1,
			),
			self::FEATURES
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( ! class_exists( 'WP_MCP_AI_ML_Promotion_Gate' ) ) {
			$gate_file = defined( 'WP_MCP_AI_PRO_PATH' )
				? WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-promotion-gate.php'
				: __DIR__ . '/class-wp-mcp-ai-ml-promotion-gate.php';

			if ( file_exists( $gate_file ) ) {
				require_once $gate_file;
			}
		}

		if ( ! class_exists( 'WP_MCP_AI_ML_Promotion_Gate' ) ) {
			return new WP_Error( 'wp_mcp_ai_ml_promotion_unavailable', __( 'The ML promotion gate is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$promotion = WP_MCP_AI_ML_Promotion_Gate::promote(
			(string) $result['model']['id'],
			self::MODEL_ALIAS,
			array(
				'metric'   => 'accuracy',
				'min_gain' => (float) apply_filters( 'wp_mcp_ai_ml_tool_scorer_min_gain', 0.0 ),
				'actor_id' => get_current_user_id(),
				'system'   => 0 === get_current_user_id(),
				'reason'   => 'tool_scorer_training',
			)
		);

		if ( is_wp_error( $promotion ) ) {
			return $promotion;
		}

		$result['promotion'] = $promotion;

		return $result;
	}

	/**
	 * Whether the learned scorer must have passed the promotion gate.
	 *
	 * @return bool
	 */
	private static function requires_admission() {
		return (bool) apply_filters( 'wp_mcp_ai_ml_tool_scorer_require_admission', true );
	}

	/**
	 * Whether the active scorer alias holds an admitted model.
	 *
	 * @return bool
	 */
	private static function admitted() {
		if ( null !== self::$admitted ) {
			return self::$admitted;
		}

		self::$admitted = false;

		if ( ! class_exists( 'WP_MCP_AI_ML_Promotion_Gate' ) ) {
			$gate_file = defined( 'WP_MCP_AI_PRO_PATH' )
				? WP_MCP_AI_PRO_PATH . 'includes/ml/class-wp-mcp-ai-ml-promotion-gate.php'
				: __DIR__ . '/class-wp-mcp-ai-ml-promotion-gate.php';

			if ( file_exists( $gate_file ) ) {
				require_once $gate_file;
			}
		}

		if ( ! class_exists( 'WP_MCP_AI_ML_Promotion_Gate' ) || ! class_exists( 'Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			return false;
		}

		try {
			$model_id = ( new \Nvoos\WordPress\Adapter\MlModelStore() )->resolveAlias( self::MODEL_ALIAS );
		} catch ( Throwable $exception ) {
			return false;
		}

		if ( null === $model_id ) {
			return false;
		}

		self::$admitted = WP_MCP_AI_ML_Promotion_Gate::is_approved( self::MODEL_ALIAS, $model_id );

		return self::$admitted;
	}

	/**
	 * Whether the pilot is enabled.
	 *
	 * @return bool
	 */
	private static function enabled() {
		if ( ! class_exists( 'Nvoos\\Core\\Infrastructure\\Ml\\EstimatorFactory' ) ) {
			return false;
		}

		$enabled = (bool) apply_filters( 'wp_mcp_ai_ml_tool_scorer_enabled', false );
		if ( $enabled ) {
			return true;
		}

		$settings = get_option( 'wp_mcp_ai_settings', array() );

		return ! empty( $settings['enable_ml_tool_scorer'] );
	}

	/**
	 * Load and cache the scorer.
	 *
	 * @return ClassifierInterface|null
	 */
	private static function model() {
		if ( self::$loaded ) {
			return self::$model;
		}
		self::$loaded = true;

		if ( ! class_exists( 'Nvoos\\WordPress\\Adapter\\MlModelStore' ) ) {
			return null;
		}

		try {
			$store    = new \Nvoos\WordPress\Adapter\MlModelStore();
			$model_id = $store->resolveAlias( self::MODEL_ALIAS );
			if ( null === $model_id ) {
				return null;
			}

			$artifact = $store->load( $model_id );
			if ( null === $artifact ) {
				return null;
			}

			$estimator = EstimatorFactory::import( $artifact->algorithm(), $artifact->payload() );
			if ( $estimator instanceof ClassifierInterface ) {
				self::$model = $estimator;
			}
		} catch ( Throwable $exception ) {
			self::$model = null;
		}

		return self::$model;
	}

	/**
	 * Build the fixed feature vector.
	 *
	 * @param float      $base_score Base score.
	 * @param object     $tool       Tool.
	 * @param string     $task_class Task class.
	 * @param float|null $attention  Attention score.
	 * @return array<string,float>
	 */
	public static function features_for_tool( $base_score, $tool, $task_class, $attention ) {
		$definition = method_exists( $tool, 'get_definition' ) ? $tool->get_definition() : array();
		$flags      = method_exists( $tool, 'get_capability_flags' ) ? $tool->get_capability_flags() : array();
		$risk       = isset( $definition['risk_level'] ) ? (string) $definition['risk_level'] : 'info';
		$risk_map   = array(
			'info'     => 0.0,
			'standard' => 1.0,
			'elevated' => 2.0,
			'high'     => 3.0,
			'critical' => 4.0,
		);

		$acceptance = 0.5;
		if ( class_exists( 'WP_MCP_AI_Tool_Chain_Acceptance_Tracker' ) ) {
			$tracker = new WP_MCP_AI_Tool_Chain_Acceptance_Tracker();
			$stats   = $tracker->get_acceptance_stats( $task_class );
			if ( is_array( $stats ) ) {
				if ( isset( $stats['by_task_type'][ $task_class ]['rate'] ) ) {
					$acceptance = (float) $stats['by_task_type'][ $task_class ]['rate'];
				} elseif ( isset( $stats['overall_rate'] ) ) {
					$acceptance = (float) $stats['overall_rate'];
				}
			}
		}

		return array(
			'base_score'       => (float) $base_score,
			'attention_score'  => null === $attention ? 0.5 : max( 0.0, min( 1.0, (float) $attention ) ),
			'acceptance_rate'  => max( 0.0, min( 1.0, $acceptance ) ),
			'risk_level'       => $risk_map[ $risk ] ?? 0.0,
			'capability_count' => (float) count( is_array( $flags ) ? $flags : array() ),
			'is_write'         => ! empty( $flags['write'] ) ? 1.0 : 0.0,
		);
	}

	/**
	 * Extract the positive-class probability.
	 *
	 * @param array<string,float> $row Probability row.
	 * @return float
	 */
	private static function positive_probability( array $row ) {
		if ( isset( $row['1'] ) ) {
			return (float) $row['1'];
		}

		if ( isset( $row[1] ) ) {
			return (float) $row[1];
		}

		if ( count( $row ) === 2 ) {
			$values = array_values( $row );

			return (float) $values[1];
		}

		return 0.5;
	}
}
