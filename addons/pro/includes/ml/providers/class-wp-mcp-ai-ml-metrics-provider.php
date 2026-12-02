<?php
/**
 * Metric-event training-data provider.
 *
 * Builds a spike-detection dataset from the measurement event store: each row
 * compares an event value with the preceding value for the same metric, so the
 * label never looks at future data.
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

use Nvoos\Core\Domain\Contract\TrainingDataProviderInterface;
use Nvoos\Core\Domain\Ml\ValueObject\FeatureSpec;

/**
 * Metric-event provider.
 */
class WP_MCP_AI_ML_Metrics_Provider implements TrainingDataProviderInterface {

	/**
	 * Feature specification.
	 *
	 * @return FeatureSpec
	 */
	public function getFeatureSpec(): FeatureSpec {
		$features = array( 'value', 'previous_value', 'hour_of_day', 'day_of_week' );

		return new FeatureSpec(
			$features,
			array_fill_keys( $features, 'numeric' ),
			array(),
			null,
			null,
			'is_spike'
		);
	}

	/**
	 * Load metric rows.
	 *
	 * @param int         $limit Row limit.
	 * @param string|null $since Optional ISO date lower bound.
	 * @return list<array<string,mixed>>
	 */
	public function getRows( int $limit = 10000, ?string $since = null ): array {
		if ( ! class_exists( 'WP_MCP_AI_Metric_Event_Store' ) ) {
			return array();
		}

		$store = WP_MCP_AI_Metric_Event_Store::get_instance();
		if ( ! $store instanceof WP_MCP_AI_Metric_Event_Store || ! $store->table_exists() ) {
			return array();
		}

		$metric_id = (string) apply_filters( 'wp_mcp_ai_ml_metric_source_id', 'ml.predict' );
		if ( '' === $metric_id ) {
			return array();
		}

		$since_ts = null;
		if ( null !== $since && '' !== $since ) {
			$parsed = strtotime( $since );
			if ( false !== $parsed ) {
				$since_ts = $parsed;
			}
		}

		$events = $store->query_by_metric( $metric_id, $since_ts, null, max( 1, min( 500, $limit + 1 ) ) );
		if ( ! is_array( $events ) || array() === $events ) {
			return array();
		}

		usort(
			$events,
			static function ( $left, $right ) {
				return strcmp(
					(string) ( $left['recorded_at'] ?? '' ),
					(string) ( $right['recorded_at'] ?? '' )
				);
			}
		);

		$multiplier = (float) apply_filters( 'wp_mcp_ai_ml_metric_spike_multiplier', 2.0 );
		$rows       = array();
		$previous   = null;
		$timestamp  = null;

		foreach ( $events as $event ) {
			if ( ! is_array( $event ) || ! isset( $event['metric_value'] ) || ! is_numeric( $event['metric_value'] ) ) {
				continue;
			}

			$value = (float) $event['metric_value'];

			if ( null !== $previous && $previous > 0.0 ) {
				$recorded_at = isset( $event['recorded_at'] ) ? (string) $event['recorded_at'] : '';
				$timestamp   = '' !== $recorded_at ? strtotime( $recorded_at ) : false;
				if ( false === $timestamp ) {
					$timestamp = time();
				}

				$rows[] = array(
					'value'          => $value,
					'previous_value' => $previous,
					'hour_of_day'    => (float) gmdate( 'G', $timestamp ),
					'day_of_week'    => (float) gmdate( 'N', $timestamp ),
					'is_spike'       => $value > $previous * $multiplier ? 1 : 0,
				);
			}

			$previous = $value;
		}

		return $rows;
	}
}
