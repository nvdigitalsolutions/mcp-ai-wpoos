<?php
/**
 * Robotics Mathematics Pro Toolkit — Sensing Service.
 *
 * Triangulation from bearing rays, LiDAR scan → Cartesian points, inverse-
 * variance sensor fusion, and the Kalman filter (predict/update) with the
 * Joseph-form covariance update.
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
require_once __DIR__ . '/class-wp-mcp-ai-robotics-math-geometry-service.php';

// Kalman filter notation uses single-letter matrix names ($F, $H, $Q, $R, $P, $K, $S)
// from the textbook definition.
// phpcs:disable WordPress.NamingConventions.ValidVariableName

/**
 * Sensing and state-estimation mathematics.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Sensing_Service {

	/**
	 * Triangulation from bearing rays.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function triangulate( array $args ) {
		$rays = isset( $args['rays'] ) && is_array( $args['rays'] ) ? $args['rays'] : array();
		$min  = isset( $args['min_rays'] ) ? max( 2, absint( $args['min_rays'] ) ) : 2;
		if ( count( $rays ) < $min ) {
			return new WP_Error( 'robo_math_dimension', __( 'At least two rays are required for triangulation.', 'mcp-ai-wpoos-pro' ) );
		}

		$origins = array();
		$dirs    = array();
		foreach ( $rays as $ray ) {
			if ( ! is_array( $ray ) || ! isset( $ray['origin'] ) || ! isset( $ray['direction'] ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Each ray needs an origin and direction.', 'mcp-ai-wpoos-pro' ) );
			}
			$o = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $ray['origin'] );
			$d = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $ray['direction'] );
			if ( is_wp_error( $o ) || is_wp_error( $d ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Ray origin/direction must be numeric vectors.', 'mcp-ai-wpoos-pro' ) );
			}
			$o  = self::pad3( $o );
			$d  = self::pad3( $d );
			$dn = WP_MCP_AI_Robotics_Math_Standards::norm( $d );
			if ( $dn < 1.0e-12 ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Ray direction has zero length.', 'mcp-ai-wpoos-pro' ) );
			}
			$origins[] = $o;
			$dirs[]    = array( $d[0] / $dn, $d[1] / $dn, $d[2] / $dn );
		}

		if ( 2 === count( $rays ) ) {
			$res = self::two_ray_intersection( $origins[0], $dirs[0], $origins[1], $dirs[1] );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$pos      = $res['position'];
			$residual = $res['residual'];
		} else {
			$res = self::least_squares_intersection( $origins, $dirs );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$pos      = $res['position'];
			$residual = $res['residual'];
		}

		return array(
			'success'     => true,
			'position'    => $pos,
			'residual'    => $residual,
			'method'      => 2 === count( $rays ) ? 'intersection' : 'least_squares',
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'residual'  => $residual,
					'converged' => true,
				)
			),
		);
	}

	/**
	 * Two-ray closest-point intersection.
	 *
	 * @param array $p1 Origin 1.
	 * @param array $d1 Direction 1 (unit).
	 * @param array $p2 Origin 2.
	 * @param array $d2 Direction 2 (unit).
	 * @return array|WP_Error
	 */
	private static function two_ray_intersection( array $p1, array $d1, array $p2, array $d2 ) {
		// Solve [d1·d1, -d1·d2; d2·d1, -d2·d2][t1;t2] = [d1·(p2-p1); d2·(p2-p1)].
		$w    = array( $p2[0] - $p1[0], $p2[1] - $p1[1], $p2[2] - $p1[2] );
		$d1d1 = WP_MCP_AI_Robotics_Math_Standards::dot( $d1, $d1 );
		$d1d2 = WP_MCP_AI_Robotics_Math_Standards::dot( $d1, $d2 );
		$d2d2 = WP_MCP_AI_Robotics_Math_Standards::dot( $d2, $d2 );
		$d1w  = WP_MCP_AI_Robotics_Math_Standards::dot( $d1, $w );
		$d2w  = WP_MCP_AI_Robotics_Math_Standards::dot( $d2, $w );

		$det = $d1d1 * ( -$d2d2 ) - ( -$d1d2 ) * $d1d2;
		if ( abs( $det ) < 1.0e-10 ) {
			return new WP_Error( 'robo_math_singularity', __( 'Rays are parallel or nearly parallel.', 'mcp-ai-wpoos-pro' ) );
		}
		$t1  = ( $d1w * ( -$d2d2 ) - ( -$d1d2 ) * $d2w ) / $det;
		$t2  = ( $d1d1 * $d2w - $d1w * $d1d2 ) / $det;
		$a   = array(
			$p1[0] + $t1 * $d1[0],
			$p1[1] + $t1 * $d1[1],
			$p1[2] + $t1 * $d1[2],
		);
		$b   = array(
			$p2[0] + $t2 * $d2[0],
			$p2[1] + $t2 * $d2[1],
			$p2[2] + $t2 * $d2[2],
		);
		$mid = array(
			( $a[0] + $b[0] ) / 2.0,
			( $a[1] + $b[1] ) / 2.0,
			( $a[2] + $b[2] ) / 2.0,
		);
		$res = WP_MCP_AI_Robotics_Math_Standards::norm( array( $a[0] - $b[0], $a[1] - $b[1], $a[2] - $b[2] ) );

		return array(
			'position' => $mid,
			'residual' => $res,
		);
	}

	/**
	 * Least-squares intersection for ≥3 rays: Σ(I − d·dᵀ)·x = Σ(I − d·dᵀ)·p.
	 *
	 * @param array $origins Origins.
	 * @param array $dirs    Unit directions.
	 * @return array|WP_Error
	 */
	private static function least_squares_intersection( array $origins, array $dirs ) {
		// Accumulate ATA = Σ(I − d·dᵀ) and ATb = Σ(I − d·dᵀ)·p.
		$ata = array( array( 0.0, 0.0, 0.0 ), array( 0.0, 0.0, 0.0 ), array( 0.0, 0.0, 0.0 ) );
		$atb = array( 0.0, 0.0, 0.0 );
		foreach ( $dirs as $k => $d ) {
			for ( $i = 0; $i < 3; $i++ ) {
				for ( $j = 0; $j < 3; $j++ ) {
					$m                = ( $i === $j ? 1.0 : 0.0 ) - $d[ $i ] * $d[ $j ];
					$ata[ $i ][ $j ] += $m;
					$atb[ $i ]       += $m * $origins[ $k ][ $j ];
				}
			}
		}
		$sol = WP_MCP_AI_Robotics_Math_Standards::solve( $ata, $atb );
		if ( is_wp_error( $sol ) ) {
			return $sol;
		}
		// Residual: RMS distance from the point to each ray line.
		$sum = 0.0;
		foreach ( $dirs as $k => $d ) {
			$w    = array( $sol[0] - $origins[ $k ][0], $sol[1] - $origins[ $k ][1], $sol[2] - $origins[ $k ][2] );
			$t    = WP_MCP_AI_Robotics_Math_Standards::dot( $w, $d );
			$cl   = array(
				$origins[ $k ][0] + $t * $d[0],
				$origins[ $k ][1] + $t * $d[1],
				$origins[ $k ][2] + $t * $d[2],
			);
			$sum += self::dist2( $sol, $cl );
		}

		return array(
			'position' => $sol,
			'residual' => sqrt( $sum / max( 1, count( $dirs ) ) ),
		);
	}

	/**
	 * LiDAR polar scan → Cartesian points.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function lidar_to_points( array $args ) {
		$scan       = isset( $args['scan'] ) && is_array( $args['scan'] ) ? $args['scan'] : array();
		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';
		if ( ! in_array( $angle_unit, WP_MCP_AI_Robotics_Math_Standards::ANGLE_UNITS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'angle_unit must be rad or deg.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( count( $scan ) > 100000 ) {
			return new WP_Error( 'robo_math_oversize', __( 'Scan contains too many points.', 'mcp-ai-wpoos-pro' ) );
		}

		$pose = WP_MCP_AI_Robotics_Math_Geometry_Service::identity_transform();
		if ( isset( $args['sensor_pose'] ) && is_array( $args['sensor_pose'] ) ) {
			$built = WP_MCP_AI_Robotics_Math_Geometry_Service::build_transform( $args['sensor_pose'] );
			if ( is_wp_error( $built ) ) {
				return $built;
			}
			$pose = $built;
		}

		$points  = array();
		$dropped = 0;
		foreach ( $scan as $pt ) {
			if ( ! is_array( $pt ) || ! isset( $pt['range'] ) || ! isset( $pt['angle'] ) ) {
				++$dropped;
				continue;
			}
			$r = (float) $pt['range'];
			if ( ! is_finite( $r ) || $r <= 0.0 ) {
				++$dropped;
				continue;
			}
			$a        = WP_MCP_AI_Robotics_Math_Standards::to_radians( (float) $pt['angle'], $angle_unit );
			$px       = $r * cos( $a );
			$py       = $r * sin( $a );
			$wp       = WP_MCP_AI_Robotics_Math_Standards::matvec( $pose['rotation'], array( $px, $py, 0.0 ) );
			$points[] = array(
				$wp[0] + $pose['translation'][0],
				$wp[1] + $pose['translation'][1],
				$wp[2] + $pose['translation'][2],
			);
		}

		return array(
			'success'     => true,
			'points'      => $points,
			'count'       => count( $points ),
			'frame'       => isset( $args['sensor_pose']['frame'] ) ? (string) $args['sensor_pose']['frame'] : 'sensor',
			'dropped'     => $dropped,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array( 'angle_unit' => $angle_unit ) ),
		);
	}

	/**
	 * Inverse-variance weighted sensor fusion.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function sensor_fusion( array $args ) {
		$estimates = isset( $args['estimates'] ) && is_array( $args['estimates'] ) ? $args['estimates'] : array();
		if ( empty( $estimates ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'At least one estimate is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$dim         = null;
		$sum_inv     = 0.0;
		$weighted    = array();
		$weights_row = array();
		foreach ( $estimates as $est ) {
			if ( ! is_array( $est ) || ! isset( $est['value'] ) || ! isset( $est['variance'] ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Each estimate needs value and variance.', 'mcp-ai-wpoos-pro' ) );
			}
			$v = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $est['value'] );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			if ( null === $dim ) {
				$dim      = count( $v );
				$weighted = array_fill( 0, $dim, 0.0 );
			} elseif ( count( $v ) !== $dim ) {
				return new WP_Error( 'robo_math_dimension', __( 'All estimates must have the same dimension.', 'mcp-ai-wpoos-pro' ) );
			}
			$var = (float) $est['variance'];
			if ( ! is_finite( $var ) || $var <= 0.0 ) {
				return new WP_Error( 'robo_math_invalid_covariance', __( 'Variance must be positive.', 'mcp-ai-wpoos-pro' ) );
			}
			$w             = 1.0 / $var;
			$sum_inv      += $w;
			$weights_row[] = $w;
			for ( $i = 0; $i < $dim; $i++ ) {
				$weighted[ $i ] += $v[ $i ] * $w;
			}
		}
		$estimate = array();
		for ( $i = 0; $i < $dim; $i++ ) {
			$estimate[] = $weighted[ $i ] / $sum_inv;
		}
		$weights = array();
		foreach ( $weights_row as $w ) {
			$weights[] = $w / $sum_inv;
		}

		return array(
			'success'     => true,
			'estimate'    => $estimate,
			'variance'    => 1.0 / $sum_inv,
			'weights'     => $weights,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Kalman filter (predict / update).
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function kalman_filter( array $args ) {
		$model = isset( $args['model'] ) ? (string) $args['model'] : '1d_position';
		if ( ! in_array( $model, WP_MCP_AI_Robotics_Math_Standards::KALMAN_MODELS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown Kalman model.', 'mcp-ai-wpoos-pro' ) );
		}
		$step = isset( $args['step'] ) ? (string) $args['step'] : 'both';
		if ( ! in_array( $step, WP_MCP_AI_Robotics_Math_Standards::KALMAN_STEPS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown Kalman step.', 'mcp-ai-wpoos-pro' ) );
		}

		$state   = isset( $args['state'] ) && is_array( $args['state'] ) ? $args['state'] : array();
		$mean_in = isset( $state['mean'] ) ? $state['mean'] : array();
		$mean    = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $mean_in );
		if ( is_wp_error( $mean ) ) {
			return $mean;
		}
		$n = count( $mean );

		$p_in = isset( $state['covariance'] ) ? $state['covariance'] : array();
		$P    = WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $p_in );
		if ( is_wp_error( $P ) ) {
			return $P;
		}
		if ( ! WP_MCP_AI_Robotics_Math_Standards::is_positive_semidefinite( $P ) ) {
			return new WP_Error( 'robo_math_invalid_covariance', __( 'State covariance must be symmetric positive semidefinite.', 'mcp-ai-wpoos-pro' ) );
		}

		$F = self::resolve_matrix( isset( $args['F'] ) ? $args['F'] : null, '1d_position' === $model ? 1 : 2 );
		if ( is_wp_error( $F ) ) {
			return $F;
		}
		if ( ! isset( $args['F'] ) && '2d_constant_velocity' === $model ) {
			$dt = isset( $args['dt'] ) ? (float) $args['dt'] : 1.0;
			$F  = array( array( 1.0, $dt ), array( 0.0, 1.0 ) );
		}
		$H = self::resolve_measurement_matrix( isset( $args['H'] ) ? $args['H'] : null, $n );
		if ( is_wp_error( $H ) ) {
			return $H;
		}
		$Q = self::resolve_matrix( isset( $args['Q'] ) ? $args['Q'] : null, $n );
		if ( is_wp_error( $Q ) ) {
			return $Q;
		}
		if ( 1 === $n && ! isset( $args['Q'] ) ) {
			$Q = array( array( 0.0 ) );
		}
		$R = isset( $args['R'] ) ? $args['R'] : array();
		if ( is_array( $R ) && isset( $R[0] ) && ! is_array( $R[0] ) ) {
			$R = array( $R );
		}
		$R = WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $R );
		if ( is_wp_error( $R ) ) {
			return $R;
		}
		if ( ! WP_MCP_AI_Robotics_Math_Standards::is_positive_semidefinite( $Q ) ) {
			return new WP_Error( 'robo_math_invalid_covariance', __( 'Process noise Q must be positive semidefinite.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( ! WP_MCP_AI_Robotics_Math_Standards::is_positive_semidefinite( $R ) ) {
			return new WP_Error( 'robo_math_invalid_covariance', __( 'Measurement noise R must be positive semidefinite.', 'mcp-ai-wpoos-pro' ) );
		}

		$prior_mean = $mean;
		$prior_P    = $P;
		if ( 'predict' === $step || 'both' === $step ) {
			// x̄ = F·x + B·u.
			$Fx = WP_MCP_AI_Robotics_Math_Standards::matvec( $F, $mean );
			if ( is_wp_error( $Fx ) ) {
				return $Fx;
			}
			$prior_mean = $Fx;
			if ( isset( $args['control_input'] ) && is_array( $args['control_input'] ) && isset( $args['control_input']['B'] ) && isset( $args['control_input']['u'] ) ) {
				$b = WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $args['control_input']['B'] );
				$u = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $args['control_input']['u'] );
				if ( ! is_wp_error( $b ) && ! is_wp_error( $u ) ) {
					$bu = WP_MCP_AI_Robotics_Math_Standards::matvec( $b, $u );
					if ( ! is_wp_error( $bu ) ) {
						for ( $i = 0; $i < $n; $i++ ) {
							$prior_mean[ $i ] += $bu[ $i ];
						}
					}
				}
			}
			// P̄ = F·P·Fᵀ + Q.
			$fp = WP_MCP_AI_Robotics_Math_Standards::matmul( $F, $P );
			if ( is_wp_error( $fp ) ) {
				return $fp;
			}
			$fpf = WP_MCP_AI_Robotics_Math_Standards::matmul( $fp, WP_MCP_AI_Robotics_Math_Standards::transpose( $F ) );
			if ( is_wp_error( $fpf ) ) {
				return $fpf;
			}
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = 0; $j < $n; $j++ ) {
					$fpf[ $i ][ $j ] += $Q[ $i ][ $j ];
				}
			}
			$prior_P = $fpf;
		}

		$posterior_mean = $prior_mean;
		$posterior_P    = $prior_P;
		$gain           = array();
		$innov          = array();

		if ( ( 'update' === $step || 'both' === $step ) && isset( $args['measurement'] ) ) {
			$z = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $args['measurement'] );
			if ( is_wp_error( $z ) ) {
				return $z;
			}
			$h_x = WP_MCP_AI_Robotics_Math_Standards::matvec( $H, $prior_mean );
			if ( is_wp_error( $h_x ) ) {
				return $h_x;
			}
			$innov = array();
			foreach ( $z as $i => $zi ) {
				$innov[] = $zi - $h_x[ $i ];
			}
			$hp = WP_MCP_AI_Robotics_Math_Standards::matmul( $H, $prior_P );
			if ( is_wp_error( $hp ) ) {
				return $hp;
			}
			$hph = WP_MCP_AI_Robotics_Math_Standards::matmul( $hp, WP_MCP_AI_Robotics_Math_Standards::transpose( $H ) );
			if ( is_wp_error( $hph ) ) {
				return $hph;
			}
			$S      = $hph;
			$s_rows = count( $S );
			for ( $i = 0; $i < $s_rows; $i++ ) {
				$s_cols = count( $S[ $i ] );
				for ( $j = 0; $j < $s_cols; $j++ ) {
					$S[ $i ][ $j ] += $R[ $i ][ $j ];
				}
			}
			$S_inv = WP_MCP_AI_Robotics_Math_Standards::inverse( $S );
			if ( is_wp_error( $S_inv ) ) {
				return $S_inv;
			}
			$K = WP_MCP_AI_Robotics_Math_Standards::matmul(
				WP_MCP_AI_Robotics_Math_Standards::transpose( $hp ),
				$S_inv
			);
			if ( is_wp_error( $K ) ) {
				return $K;
			}
			$gain = $K;
			$ky   = WP_MCP_AI_Robotics_Math_Standards::matvec( $K, $innov );
			if ( is_wp_error( $ky ) ) {
				return $ky;
			}
			for ( $i = 0; $i < $n; $i++ ) {
				$posterior_mean[ $i ] += $ky[ $i ];
			}
			// Joseph form: P = (I−KH)P̄(I−KH)ᵀ + K·R·Kᵀ.
			$kh = WP_MCP_AI_Robotics_Math_Standards::matmul( $K, $H );
			if ( is_wp_error( $kh ) ) {
				return $kh;
			}
			$ikh = WP_MCP_AI_Robotics_Math_Standards::identity( $n );
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = 0; $j < $n; $j++ ) {
					$ikh[ $i ][ $j ] -= $kh[ $i ][ $j ];
				}
			}
			$ikh_p  = WP_MCP_AI_Robotics_Math_Standards::matmul( $ikh, $prior_P );
			$ikh_pi = WP_MCP_AI_Robotics_Math_Standards::matmul( $ikh_p, WP_MCP_AI_Robotics_Math_Standards::transpose( $ikh ) );
			if ( is_wp_error( $ikh_pi ) ) {
				return $ikh_pi;
			}
			$k_rk = WP_MCP_AI_Robotics_Math_Standards::matmul( $K, $R );
			$k_rk = WP_MCP_AI_Robotics_Math_Standards::matmul( $k_rk, WP_MCP_AI_Robotics_Math_Standards::transpose( $K ) );
			if ( is_wp_error( $k_rk ) ) {
				return $k_rk;
			}
			for ( $i = 0; $i < $n; $i++ ) {
				for ( $j = 0; $j < $n; $j++ ) {
					$posterior_P[ $i ][ $j ] = $ikh_pi[ $i ][ $j ] + $k_rk[ $i ][ $j ];
				}
			}
		}

		return array(
			'success'     => true,
			'prior'       => array(
				'mean'       => $prior_mean,
				'covariance' => $prior_P,
			),
			'posterior'   => array(
				'mean'       => $posterior_mean,
				'covariance' => $posterior_P,
			),
			'gain'        => $gain,
			'innovation'  => $innov,
			'converged'   => true,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Resolve a matrix argument (identity fallback of the given dimension).
	 *
	 * @param mixed $value Candidate matrix.
	 * @param int   $dim   Dimension.
	 * @return array|WP_Error
	 */
	private static function resolve_matrix( $value, $dim ) {
		if ( null === $value ) {
			return WP_MCP_AI_Robotics_Math_Standards::identity( $dim );
		}
		return WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $value );
	}

	/**
	 * Resolve the measurement matrix H (default [1, 0, …] for the first state).
	 *
	 * @param mixed $value Candidate matrix.
	 * @param int   $n     State dimension.
	 * @return array|WP_Error
	 */
	private static function resolve_measurement_matrix( $value, $n ) {
		if ( null === $value ) {
			$row    = array_fill( 0, $n, 0.0 );
			$row[0] = 1.0;
			return array( $row );
		}
		return WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $value );
	}

	/**
	 * Pad a 2-vector to 3.
	 *
	 * @param array $v Vector.
	 * @return array
	 */
	private static function pad3( array $v ) {
		if ( 2 === count( $v ) ) {
			$v[] = 0.0;
		}
		return $v;
	}

	/**
	 * Squared distance.
	 *
	 * @param array $a Vector.
	 * @param array $b Vector.
	 * @return float
	 */
	private static function dist2( array $a, array $b ) {
		$sum = 0.0;
		$n   = max( count( $a ), count( $b ) );
		for ( $i = 0; $i < $n; $i++ ) {
			$va   = isset( $a[ $i ] ) ? (float) $a[ $i ] : 0.0;
			$vb   = isset( $b[ $i ] ) ? (float) $b[ $i ] : 0.0;
			$d    = $va - $vb;
			$sum += $d * $d;
		}

		return $sum;
	}
}
