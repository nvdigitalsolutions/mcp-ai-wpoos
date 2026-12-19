<?php
/**
 * Robotics Training — Deterministic Run Metrics.
 *
 * Pure PHP metric engine for Robot Companion run records. Every metric is
 * described with a value, a unit and an availability flag; role channels are
 * discovered deterministically from channel names/units unless an explicit
 * channel map is supplied.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-robotics-training-settings.php';

/**
 * Metric computation and comparison for run records.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Run_Metrics {

	/**
	 * Infer a channel unit from its name, or normalise an explicit unit.
	 *
	 * @param string $name     Channel name.
	 * @param string $explicit Explicit unit from the header/payload.
	 * @return string
	 */
	public static function infer_unit( $name, $explicit = '' ) {
		$unit = strtolower( trim( (string) $explicit ) );
		$unit = trim( $unit, '()[] ' );

		$map = array(
			'volts'        => 'V',
			'volt'         => 'V',
			'v'            => 'V',
			'ms'           => 'ms',
			'millis'       => 'ms',
			'milliseconds' => 'ms',
			'%'            => '%',
			'percent'      => '%',
			'amps'         => 'A',
			'amp'          => 'A',
			'a'            => 'A',
			's'            => 's',
			'sec'          => 's',
			'seconds'      => 's',
		);
		if ( '' !== $unit && isset( $map[ $unit ] ) ) {
			return $map[ $unit ];
		}

		if ( '' !== $unit && in_array( $unit, array( 'V', 'ms', '%', 'A', 's' ), true ) ) {
			return $unit;
		}

		$name = (string) $name;
		if ( preg_match( '/loop.?time/i', $name ) ) {
			return 'ms';
		}
		if ( preg_match( '/can.*util/i', $name ) ) {
			return '%';
		}
		if ( preg_match( '/voltage|battery/i', $name ) ) {
			return 'V';
		}
		if ( preg_match( '/current/i', $name ) ) {
			return 'A';
		}

		return '' === $explicit ? '' : (string) $explicit;
	}

	/**
	 * Build a metric entry.
	 *
	 * @param mixed  $value     Metric value.
	 * @param string $unit      Unit string.
	 * @param bool   $available Availability flag.
	 * @return array<string,mixed>
	 */
	private static function metric( $value, $unit, $available = true ) {
		return array(
			'value'     => $value,
			'unit'      => $unit,
			'available' => (bool) $available,
		);
	}

	/**
	 * Resolve role channels from the normalised channel map.
	 *
	 * @param array $channels    Normalised channels.
	 * @param array $channel_map Optional explicit role map.
	 * @return array<string,mixed> `roles` and `resolved` (role => channel name).
	 */
	public static function resolve_roles( array $channels, array $channel_map = array() ) {
		$names    = array_keys( $channels );
		$lower    = array();
		$by_lower = array();
		foreach ( $names as $name ) {
			$key = strtolower( (string) $name );
			if ( ! isset( $by_lower[ $key ] ) ) {
				$by_lower[ $key ] = (string) $name;
			}
		}

		$find = static function ( $name ) use ( $channels, $by_lower ) {
			if ( ! is_string( $name ) || '' === $name ) {
				return null;
			}
			if ( isset( $channels[ $name ] ) ) {
				return $name;
			}
			$key = strtolower( $name );
			return isset( $by_lower[ $key ] ) ? $by_lower[ $key ] : null;
		};

		$resolved = array(
			'voltage'         => null,
			'loop_time'       => null,
			'can_utilization' => null,
			'motor_currents'  => array(),
		);

		// Explicit mappings win for roles they name.
		if ( isset( $channel_map['voltage'] ) ) {
			$found = $find( $channel_map['voltage'] );
			if ( null !== $found ) {
				$resolved['voltage'] = $found;
			}
		}
		if ( isset( $channel_map['loop_time'] ) ) {
			$found = $find( $channel_map['loop_time'] );
			if ( null !== $found ) {
				$resolved['loop_time'] = $found;
			}
		}
		if ( isset( $channel_map['can_utilization'] ) ) {
			$found = $find( $channel_map['can_utilization'] );
			if ( null !== $found ) {
				$resolved['can_utilization'] = $found;
			}
		}
		if ( isset( $channel_map['motor_currents'] ) && is_array( $channel_map['motor_currents'] ) ) {
			foreach ( $channel_map['motor_currents'] as $label => $channel_name ) {
				$found = $find( $channel_name );
				if ( null !== $found ) {
					$resolved['motor_currents'][ (string) $label ] = $found;
				}
			}
		}

		// Deterministic heuristics fill any roles the map did not cover.
		foreach ( $names as $name ) {
			$name = (string) $name;
			$unit = isset( $channels[ $name ]['unit'] ) ? (string) $channels[ $name ]['unit'] : '';

			if ( null === $resolved['voltage'] && preg_match( '/voltage|battery/i', $name ) && in_array( $unit, array( 'V', '' ), true ) ) {
				$resolved['voltage'] = $name;
				continue;
			}
			if ( null === $resolved['loop_time'] && preg_match( '/loop.?time/i', $name ) && in_array( $unit, array( 'ms', '' ), true ) ) {
				$resolved['loop_time'] = $name;
				continue;
			}
			if ( null === $resolved['can_utilization'] && preg_match( '/can.*util/i', $name ) && in_array( $unit, array( '%', '' ), true ) ) {
				$resolved['can_utilization'] = $name;
				continue;
			}
			if ( preg_match( '/current/i', $name ) && in_array( $unit, array( 'A', '' ), true ) ) {
				$already = in_array( $name, $resolved['motor_currents'], true );
				if ( ! $already ) {
					$resolved['motor_currents'][ $name ] = $name;
				}
			}
		}

		$roles = array();
		foreach ( array( 'voltage', 'loop_time', 'can_utilization' ) as $role ) {
			$roles[ $role ] = null !== $resolved[ $role ] && isset( $channels[ $resolved[ $role ] ] ) ? $channels[ $resolved[ $role ] ] : null;
		}
		$roles['motor_currents'] = array();
		foreach ( $resolved['motor_currents'] as $label => $channel_name ) {
			if ( isset( $channels[ $channel_name ] ) ) {
				$roles['motor_currents'][ $label ] = $channels[ $channel_name ];
			}
		}

		return array(
			'roles'    => $roles,
			'resolved' => $resolved,
		);
	}

	/**
	 * Compute deterministic metrics and anomalies.
	 *
	 * @param array $normalised  Normalised payload (`channels` + optional `warnings`).
	 * @param array $channel_map Optional explicit role map.
	 * @param array $thresholds  Optional threshold overrides.
	 * @return array<string,mixed>
	 */
	public static function compute( array $normalised, array $channel_map = array(), array $thresholds = array() ) {
		$channels = isset( $normalised['channels'] ) && is_array( $normalised['channels'] ) ? $normalised['channels'] : array();

		$settings   = WP_MCP_AI_Robotics_Training_Settings::defaults();
		$thresholds = wp_parse_args(
			$thresholds,
			array(
				'voltage_dip_threshold_v'   => $settings['voltage_dip_threshold_v'],
				'loop_overrun_threshold_ms' => $settings['loop_overrun_threshold_ms'],
				'can_util_threshold_pct'    => $settings['can_util_threshold_pct'],
				'stator_limits_a'           => $settings['stator_limits_a'],
			)
		);

		$resolved = self::resolve_roles( $channels, $channel_map );
		$roles    = $resolved['roles'];

		$metrics = array();

		// Duration across every channel that carries timestamps.
		$min_ts = null;
		$max_ts = null;
		$any_ts = false;
		foreach ( $channels as $channel ) {
			$ts = isset( $channel['timestamps_s'] ) && is_array( $channel['timestamps_s'] ) ? $channel['timestamps_s'] : array();
			if ( ! empty( $ts ) ) {
				$any_ts    = true;
				$local_min = min( $ts );
				$local_max = max( $ts );
				$min_ts    = null === $min_ts ? $local_min : min( $min_ts, $local_min );
				$max_ts    = null === $max_ts ? $local_max : max( $max_ts, $local_max );
			}
		}
		$metrics['duration_s'] = ( null !== $min_ts && null !== $max_ts && $max_ts >= $min_ts )
			? self::metric( round( (float) ( $max_ts - $min_ts ), 6 ), 's', true )
			: self::metric( null, 's', false );

		// Sample count from the primary channel (voltage, else loop time, else first channel).
		$primary_channel = null;
		if ( null !== $roles['voltage'] ) {
			$primary_channel = $roles['voltage'];
		} elseif ( null !== $roles['loop_time'] ) {
			$primary_channel = $roles['loop_time'];
		} elseif ( ! empty( $channels ) ) {
			$first           = reset( $channels );
			$primary_channel = is_array( $first ) ? $first : null;
		}
		$metrics['sample_count'] = null !== $primary_channel && isset( $primary_channel['values'] ) && is_array( $primary_channel['values'] )
			? self::metric( count( $primary_channel['values'] ), 'samples', true )
			: self::metric( 0, 'samples', true );

		$anomalies = array();
		$missing   = array();

		// Voltage metrics.
		if ( null === $roles['voltage'] ) {
			$missing[]                                 = 'voltage';
			$metrics['voltage_min_v']                  = null;
			$metrics['voltage_mean_v']                 = null;
			$metrics['voltage_dip_count']              = null;
			$metrics['voltage_time_below_threshold_s'] = null;
		} else {
			$values = isset( $roles['voltage']['values'] ) && is_array( $roles['voltage']['values'] ) ? $roles['voltage']['values'] : array();
			$ts     = isset( $roles['voltage']['timestamps_s'] ) && is_array( $roles['voltage']['timestamps_s'] ) ? $roles['voltage']['timestamps_s'] : array();
			$limit  = (float) $thresholds['voltage_dip_threshold_v'];

			if ( empty( $values ) ) {
				$metrics['voltage_min_v']                  = self::metric( null, 'V', false );
				$metrics['voltage_mean_v']                 = self::metric( null, 'V', false );
				$metrics['voltage_dip_count']              = self::metric( 0, 'count', true );
				$metrics['voltage_time_below_threshold_s'] = self::metric( null, 's', false );
			} else {
				$count                     = count( $values );
				$metrics['voltage_min_v']  = self::metric( min( $values ), 'V', true );
				$metrics['voltage_mean_v'] = self::metric( round( array_sum( $values ) / $count, 6 ), 'V', true );

				// Count contiguous runs below threshold.
				$dips   = 0;
				$in_dip = false;
				$below  = array();
				foreach ( $values as $index => $value ) {
					if ( $value < $limit ) {
						$below[ $index ] = true;
						if ( ! $in_dip ) {
							++$dips;
							$in_dip = true;
						}
					} else {
						$in_dip = false;
					}
				}
				$metrics['voltage_dip_count'] = self::metric( $dips, 'count', true );

				if ( count( $ts ) === count( $values ) && count( $values ) >= 2 ) {
					$time_below = 0.0;
					$last_index = count( $values ) - 1;
					foreach ( array_keys( $below ) as $index ) {
						if ( $index < $last_index ) {
							$time_below += (float) $ts[ $index + 1 ] - (float) $ts[ $index ];
						}
					}
					$metrics['voltage_time_below_threshold_s'] = self::metric( round( $time_below, 6 ), 's', true );
				} else {
					$metrics['voltage_time_below_threshold_s'] = self::metric( null, 's', false );
				}

				if ( $dips > 0 ) {
					$anomalies[] = array(
						'code'    => 'voltage_below_threshold',
						'metric'  => 'voltage_dip_count',
						'value'   => $dips,
						'unit'    => 'count',
						/* translators: 1: dip count, 2: threshold voltage */
						'message' => sprintf( __( '%1$d voltage dip(s) below %2$s V.', 'mcp-ai-wpoos-pro' ), $dips, $limit ),
					);
				}
			}
		}

		// Loop time metrics.
		if ( null === $roles['loop_time'] ) {
			$missing[]                     = 'loop_time';
			$metrics['loop_time_p95_ms']   = null;
			$metrics['loop_time_p99_ms']   = null;
			$metrics['loop_time_max_ms']   = null;
			$metrics['loop_overrun_count'] = null;
		} else {
			$values = isset( $roles['loop_time']['values'] ) && is_array( $roles['loop_time']['values'] ) ? $roles['loop_time']['values'] : array();
			$limit  = (float) $thresholds['loop_overrun_threshold_ms'];
			if ( empty( $values ) ) {
				$metrics['loop_time_p95_ms']   = self::metric( null, 'ms', false );
				$metrics['loop_time_p99_ms']   = self::metric( null, 'ms', false );
				$metrics['loop_time_max_ms']   = self::metric( null, 'ms', false );
				$metrics['loop_overrun_count'] = self::metric( 0, 'count', true );
			} else {
				$metrics['loop_time_p95_ms'] = self::metric( self::nearest_rank( $values, 95 ), 'ms', true );
				$metrics['loop_time_p99_ms'] = self::metric( self::nearest_rank( $values, 99 ), 'ms', true );
				$metrics['loop_time_max_ms'] = self::metric( max( $values ), 'ms', true );

				$overruns = 0;
				foreach ( $values as $value ) {
					if ( $value > $limit ) {
						++$overruns;
					}
				}
				$metrics['loop_overrun_count'] = self::metric( $overruns, 'count', true );

				if ( $overruns > 0 ) {
					$anomalies[] = array(
						'code'    => 'loop_overrun',
						'metric'  => 'loop_overrun_count',
						'value'   => $overruns,
						'unit'    => 'count',
						/* translators: 1: overrun count, 2: threshold ms */
						'message' => sprintf( __( '%1$d loop overrun(s) above %2$s ms.', 'mcp-ai-wpoos-pro' ), $overruns, $limit ),
					);
				}
			}
		}

		// CAN utilisation metrics.
		if ( null === $roles['can_utilization'] ) {
			$missing[]                           = 'can_utilization';
			$metrics['can_utilization_mean_pct'] = null;
			$metrics['can_utilization_max_pct']  = null;
		} else {
			$values = isset( $roles['can_utilization']['values'] ) && is_array( $roles['can_utilization']['values'] ) ? $roles['can_utilization']['values'] : array();
			$limit  = (float) $thresholds['can_util_threshold_pct'];
			if ( empty( $values ) ) {
				$metrics['can_utilization_mean_pct'] = self::metric( null, '%', false );
				$metrics['can_utilization_max_pct']  = self::metric( null, '%', false );
			} else {
				$max                                 = max( $values );
				$metrics['can_utilization_mean_pct'] = self::metric( round( array_sum( $values ) / count( $values ), 6 ), '%', true );
				$metrics['can_utilization_max_pct']  = self::metric( $max, '%', true );

				if ( $max >= $limit ) {
					$anomalies[] = array(
						'code'    => 'can_utilization_high',
						'metric'  => 'can_utilization_max_pct',
						'value'   => $max,
						'unit'    => '%',
						/* translators: 1: max utilisation, 2: threshold */
						'message' => sprintf( __( 'CAN utilisation peaked at %1$s%%, at or above the %2$s%% threshold.', 'mcp-ai-wpoos-pro' ), $max, $limit ),
					);
				}
			}
		}

		// Motor current metrics.
		$motor_roles = $roles['motor_currents'];
		if ( empty( $motor_roles ) ) {
			$missing[] = 'motor_currents';
		} else {
			$stator_limits = is_array( $thresholds['stator_limits_a'] ) ? $thresholds['stator_limits_a'] : array();
			foreach ( $motor_roles as $label => $channel ) {
				$values = isset( $channel['values'] ) && is_array( $channel['values'] ) ? $channel['values'] : array();
				$key    = 'motor_current_max_a.' . $label;
				if ( empty( $values ) ) {
					$metrics[ $key ] = self::metric( null, 'A', false );
					continue;
				}
				$max             = max( $values );
				$metrics[ $key ] = self::metric( $max, 'A', true );

				if ( array_key_exists( $label, $stator_limits ) ) {
					$limit                = (float) $stator_limits[ $label ];
					$over                 = $max > $limit;
					$over_key             = 'motor_current_over_limit.' . $label;
					$metrics[ $over_key ] = self::metric( $over, 'bool', true );
					if ( $over ) {
						$anomalies[] = array(
							'code'    => 'motor_current_over_limit',
							'metric'  => $key,
							'value'   => $max,
							'unit'    => 'A',
							/* translators: 1: motor label, 2: max current, 3: stator limit */
							'message' => sprintf( __( 'Motor "%1$s" peaked at %2$s A, above its %3$s A stator limit.', 'mcp-ai-wpoos-pro' ), $label, $max, $limit ),
						);
					}
				}
			}
		}

		if ( ! empty( $missing ) ) {
			$anomalies[] = array(
				'code'    => 'missing_channels',
				'metric'  => 'channels',
				'value'   => $missing,
				'unit'    => '',
				/* translators: %s: comma-separated role list */
				'message' => sprintf( __( 'Missing role channels: %s.', 'mcp-ai-wpoos-pro' ), implode( ', ', $missing ) ),
			);
		}

		$coverage = array(
			'timestamps'      => (bool) $any_ts,
			'voltage'         => null !== $roles['voltage'],
			'loop_time'       => null !== $roles['loop_time'],
			'can_utilization' => null !== $roles['can_utilization'],
			'motor_currents'  => count( $motor_roles ),
			'missing_roles'   => $missing,
		);

		return array(
			'metrics'     => $metrics,
			'anomalies'   => $anomalies,
			'coverage'    => $coverage,
			'channel_map' => $resolved['resolved'],
			'warnings'    => isset( $normalised['warnings'] ) && is_array( $normalised['warnings'] ) ? $normalised['warnings'] : array(),
		);
	}

	/**
	 * Nearest-rank percentile.
	 *
	 * @param array $values Values.
	 * @param float $p      Percentile (0-100).
	 * @return float
	 */
	public static function nearest_rank( array $values, $p ) {
		$sorted = array_values( $values );
		sort( $sorted, SORT_NUMERIC );
		$n   = count( $sorted );
		$idx = (int) max( 0, (int) ceil( ( (float) $p / 100 ) * $n ) - 1 );
		if ( $idx >= $n ) {
			$idx = $n - 1;
		}

		return (float) $sorted[ $idx ];
	}

	/**
	 * Compare two metric maps.
	 *
	 * @param array $base_metrics    Base metrics map.
	 * @param array $compare_metrics Compare metrics map.
	 * @return array<string,mixed>
	 */
	public static function compare( array $base_metrics, array $compare_metrics ) {
		$numeric = static function ( $metric ) {
			return is_array( $metric )
				&& ! empty( $metric['available'] )
				&& isset( $metric['value'] )
				&& ! is_bool( $metric['value'] )
				&& is_numeric( $metric['value'] );
		};

		$base_keys    = array_keys( $base_metrics );
		$compare_keys = array_keys( $compare_metrics );
		$all_keys     = array_values( array_unique( array_merge( $base_keys, $compare_keys ) ) );
		sort( $all_keys );

		$deltas             = array();
		$shared             = array();
		$missing_in_base    = array();
		$missing_in_compare = array();

		foreach ( $all_keys as $key ) {
			$base_val    = isset( $base_metrics[ $key ] ) ? $base_metrics[ $key ] : null;
			$compare_val = isset( $compare_metrics[ $key ] ) ? $compare_metrics[ $key ] : null;

			$in_base    = $numeric( $base_val );
			$in_compare = $numeric( $compare_val );

			if ( $in_base && $in_compare ) {
				$shared[] = $key;
				$deltas[] = array(
					'metric'  => $key,
					'base'    => (float) $base_val['value'],
					'compare' => (float) $compare_val['value'],
					'delta'   => round( (float) $compare_val['value'] - (float) $base_val['value'], 6 ),
					'unit'    => isset( $compare_val['unit'] ) ? (string) $compare_val['unit'] : '',
				);
			} elseif ( $in_compare && ! $in_base ) {
				$missing_in_base[] = $key;
			} elseif ( $in_base && ! $in_compare ) {
				$missing_in_compare[] = $key;
			}
		}

		return array(
			'deltas'             => $deltas,
			'shared_metrics'     => $shared,
			'missing_in_base'    => $missing_in_base,
			'missing_in_compare' => $missing_in_compare,
		);
	}

	/**
	 * Canonical JSON encoding (recursively sorted associative keys).
	 *
	 * @param mixed $data Data to encode.
	 * @return string
	 */
	public static function canonical_json( $data ) {
		$normalize = static function ( $value ) use ( &$normalize ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			$is_list = array_keys( $value ) === range( 0, count( $value ) - 1 );
			if ( $is_list ) {
				return array_map( $normalize, $value );
			}
			ksort( $value );
			foreach ( $value as $key => $item ) {
				$value[ $key ] = $normalize( $item );
			}
			return $value;
		};

		$encoded = wp_json_encode( $normalize( $data ) );

		return false === $encoded ? '' : $encoded;
	}
}
