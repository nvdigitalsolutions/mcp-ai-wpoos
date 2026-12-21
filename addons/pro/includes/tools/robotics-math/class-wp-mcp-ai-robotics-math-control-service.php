<?php
/**
 * Robotics Mathematics Pro Toolkit — Control & Learning Evaluation Service.
 *
 * Discrete PID control (feedforward + anti-windup), closed-loop step-response
 * metrics, and reinforcement-learning policy/reward evaluation (no training).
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

require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-standards.php';

/**
 * Control and learning-evaluation mathematics.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Control_Service {

	/**
	 * One discrete PID step.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function pid_step( array $args ) {
		$config = isset( $args['config'] ) && is_array( $args['config'] ) ? $args['config'] : array();
		$kp     = isset( $config['kp'] ) ? (float) $config['kp'] : 1.0;
		$ki     = isset( $config['ki'] ) ? (float) $config['ki'] : 0.0;
		$kd     = isset( $config['kd'] ) ? (float) $config['kd'] : 0.0;
		$dt     = isset( $args['dt'] ) ? (float) $args['dt'] : 0.01;
		if ( $dt <= 0.0 ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'dt must be positive.', 'mcp-ai-wpoos-pro' ) );
		}

		$setpoint    = isset( $args['setpoint'] ) ? (float) $args['setpoint'] : 1.0;
		$measurement = isset( $args['measurement'] ) ? (float) $args['measurement'] : 0.0;
		$error       = $setpoint - $measurement;

		$state      = isset( $args['state'] ) && is_array( $args['state'] ) ? $args['state'] : array();
		$prev_error = isset( $state['prev_error'] ) ? (float) $state['prev_error'] : 0.0;
		$integral   = isset( $state['integral'] ) ? (float) $state['integral'] : 0.0;
		$prev_meas  = isset( $state['prev_measurement'] ) ? (float) $state['prev_measurement'] : $measurement;

		// Derivative on measurement (avoids setpoint kick) or on error.
		$derivative = isset( $state['prev_error'] ) ? ( $error - $prev_error ) / $dt : 0.0;
		$integral  += $error * $dt;

		$p_term = $kp * $error;
		$i_term = $ki * $integral;
		$d_term = $kd * $derivative;

		$ff_term = 0.0;
		if ( isset( $config['feedforward'] ) && is_array( $config['feedforward'] ) ) {
			$ff      = $config['feedforward'];
			$ks      = isset( $ff['ks'] ) ? (float) $ff['ks'] : 0.0;
			$kv      = isset( $ff['kv'] ) ? (float) $ff['kv'] : 0.0;
			$ka      = isset( $ff['ka'] ) ? (float) $ff['ka'] : 0.0;
			$v       = isset( $args['velocity'] ) ? (float) $args['velocity'] : 0.0;
			$a       = isset( $args['acceleration'] ) ? (float) $args['acceleration'] : 0.0;
			$ff_term = $ks * ( $v >= 0.0 ? 1.0 : -1.0 ) + $kv * $v + $ka * $a;
		}

		$u = $p_term + $i_term + $d_term + $ff_term;

		$out_min = isset( $config['limits']['out_min'] ) ? (float) $config['limits']['out_min'] : -INF;
		$out_max = isset( $config['limits']['out_max'] ) ? (float) $config['limits']['out_max'] : INF;

		$mode    = isset( $config['anti_windup'] ) ? (string) $config['anti_windup'] : 'none';
		$clamped = max( $out_min, min( $out_max, $u ) );
		if ( $clamped !== $u ) {
			if ( 'clamp' === $mode ) {
				// Do not accumulate the integral when saturated.
				$integral -= $error * $dt;
				$i_term    = $ki * $integral;
				$u         = $p_term + $i_term + $d_term + $ff_term;
			} elseif ( 'back_calc' === $mode ) {
				// Subtract a correction proportional to the saturation excess.
				$excess    = $u - $clamped;
				$integral -= $excess / max( 1.0e-9, $ki );
				$i_term    = $ki * $integral;
				$u         = $p_term + $i_term + $d_term + $ff_term;
			}
			$u = max( $out_min, min( $out_max, $u ) );
		}

		return array(
			'success'     => true,
			'output'      => $u,
			'terms'       => array(
				'p'  => $p_term,
				'i'  => $i_term,
				'd'  => $d_term,
				'ff' => $ff_term,
			),
			'state'       => array(
				'prev_error'       => $error,
				'integral'         => $integral,
				'prev_measurement' => $measurement,
			),
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Closed-loop step response of a first-order plant with a PID controller.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function simulate_step_response( array $args ) {
		$plant = isset( $args['plant'] ) && is_array( $args['plant'] ) ? $args['plant'] : array();
		$gain  = isset( $plant['gain'] ) ? (float) $plant['gain'] : 1.0;
		$tau   = isset( $plant['time_constant'] ) ? (float) $plant['time_constant'] : 1.0;
		if ( $tau <= 0.0 ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'time_constant must be positive.', 'mcp-ai-wpoos-pro' ) );
		}
		$config   = isset( $args['config'] ) && is_array( $args['config'] ) ? $args['config'] : array();
		$setpoint = isset( $args['setpoint'] ) ? (float) $args['setpoint'] : 1.0;
		$duration = isset( $args['duration'] ) ? (float) $args['duration'] : 5.0;
		$dt       = isset( $args['dt'] ) ? (float) $args['dt'] : 0.01;
		$band     = isset( $args['band'] ) ? (float) $args['band'] : 0.02;
		if ( $duration <= 0.0 || $dt <= 0.0 ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'duration and dt must be positive.', 'mcp-ai-wpoos-pro' ) );
		}
		$steps = (int) ceil( $duration / $dt );
		if ( $steps > 100000 ) {
			return new WP_Error( 'robo_math_oversize', __( 'Simulation horizon too long (steps exceeds the cap).', 'mcp-ai-wpoos-pro' ) );
		}

		$y            = 0.0;
		$state        = array();
		$samples      = array();
		$peak         = 0.0;
		$rise_start   = null;
		$rise_end     = null;
		$settle_at    = null;
		$last_outside = null;
		for ( $i = 0; $i <= $steps; $i++ ) {
			$t = $i * $dt;
			if ( $i > 0 ) {
				$ctrl = self::pid_step(
					array(
						'config'      => $config,
						'setpoint'    => $setpoint,
						'measurement' => $y,
						'state'       => $state,
						'dt'          => $dt,
					)
				);
				if ( is_wp_error( $ctrl ) ) {
					return $ctrl;
				}
				$state = $ctrl['state'];
				$u     = $ctrl['output'];
				// Exact discretisation of first-order plant: y += (K·u − y)/τ · dt.
				$y = $y + ( $gain * $u - $y ) / $tau * $dt;
			}
			$samples[] = array(
				't' => $t,
				'y' => $y,
				'u' => isset( $u ) ? $u : 0.0,
			);
			if ( $y > $peak ) {
				$peak = $y;
			}
			$lo = 0.1 * $setpoint;
			$hi = 0.9 * $setpoint;
			if ( null === $rise_start && 0.0 !== $setpoint && abs( $y ) >= abs( $lo ) ) {
				$rise_start = $t;
			}
			if ( null === $rise_end && 0.0 !== $setpoint && abs( $y ) >= abs( $hi ) ) {
				$rise_end = $t;
			}
			if ( abs( $setpoint ) > 0.0 && abs( $y - $setpoint ) > $band * abs( $setpoint ) ) {
				$last_outside = $t;
			}
		}

		$overshoot_pct = 0.0;
		if ( abs( $setpoint ) > 1.0e-12 && $peak > $setpoint ) {
			$overshoot_pct = ( $peak - $setpoint ) / abs( $setpoint ) * 100.0;
		}
		$rise_time = ( null !== $rise_start && null !== $rise_end ) ? ( $rise_end - $rise_start ) : null;
		$settle_at = ( null !== $last_outside ) ? $last_outside + $dt : 0.0;
		$converged = ( null !== $last_outside ) ? ( $settle_at <= $duration ) : true;
		$steady    = abs( $setpoint - $y );

		return array(
			'success'            => true,
			'samples'            => $samples,
			'overshoot_pct'      => $overshoot_pct,
			'rise_time'          => $rise_time,
			'settling_time'      => $converged ? $settle_at : null,
			'steady_state_error' => $steady,
			'converged'          => $converged,
			'diagnostics'        => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'converged' => $converged,
					'residual'  => $steady,
				)
			),
		);
	}

	/**
	 * Evaluate a policy against a Q-table (or episode) without training.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function evaluate_policy( array $args ) {
		$q_table     = isset( $args['q_table'] ) && is_array( $args['q_table'] ) ? $args['q_table'] : array();
		$policy_type = isset( $args['policy'] ) ? ( is_string( $args['policy'] ) ? $args['policy'] : 'greedy' ) : 'greedy';
		$discount    = isset( $args['discount'] ) ? (float) $args['discount'] : 1.0;

		if ( empty( $q_table ) ) {
			// Episode-based valuation.
			$rewards = isset( $args['rewards'] ) && is_array( $args['rewards'] ) ? $args['rewards'] : array();
			$agg     = self::reward_aggregate(
				array(
					'rewards'  => $rewards,
					'discount' => $discount,
				)
			);
			if ( is_wp_error( $agg ) ) {
				return $agg;
			}
			return array(
				'success'     => true,
				'value'       => $agg['discounted_return'],
				'return'      => $agg['return'],
				'q_values'    => array(),
				'terminated'  => true,
				'converged'   => true,
				'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
			);
		}

		// Q-table: rows = states, cols = actions.
		$values = array();
		foreach ( $q_table as $state_q ) {
			if ( ! is_array( $state_q ) || empty( $state_q ) ) {
				$values[] = 0.0;
				continue;
			}
			$values[] = max( array_map( 'floatval', $state_q ) );
		}

		return array(
			'success'     => true,
			'value'       => $values,
			'return'      => null,
			'q_values'    => $q_table,
			'terminated'  => false,
			'converged'   => true,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Aggregate per-step rewards into an episode return.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function reward_aggregate( array $args ) {
		$rewards  = isset( $args['rewards'] ) && is_array( $args['rewards'] ) ? $args['rewards'] : array();
		$discount = isset( $args['discount'] ) ? (float) $args['discount'] : 1.0;
		$truncate = isset( $args['truncate'] ) ? absint( $args['truncate'] ) : 0;

		$vals = array();
		foreach ( $rewards as $r ) {
			if ( ! WP_MCP_AI_Robotics_Math_Standards::is_number( $r ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Rewards must be numeric.', 'mcp-ai-wpoos-pro' ) );
			}
			$vals[] = (float) $r;
		}
		if ( $truncate > 0 && $truncate < count( $vals ) ) {
			$vals = array_slice( $vals, 0, $truncate );
		}

		$return     = array_sum( $vals );
		$discounted = 0.0;
		foreach ( $vals as $t => $r ) {
			$discounted += ( $discount ** $t ) * $r;
		}

		return array(
			'success'           => true,
			'return'            => $return,
			'discounted_return' => $discounted,
			'steps'             => count( $vals ),
			'diagnostics'       => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}
}
