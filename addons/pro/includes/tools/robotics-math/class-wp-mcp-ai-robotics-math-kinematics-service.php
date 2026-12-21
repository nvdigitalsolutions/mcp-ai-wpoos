<?php
/**
 * Robotics Mathematics Pro Toolkit — Kinematics Service.
 *
 * Forward kinematics (DH / modified DH / transform chain), inverse kinematics
 * (closed-form 2-link + bounded damped-least-squares general), the geometric
 * Jacobian and workspace sampling.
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

/**
 * Robot kinematics mathematics.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Kinematics_Service {

	/**
	 * Forward kinematics.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function forward_kinematics( array $args ) {
		$model = isset( $args['model'] ) && is_array( $args['model'] ) ? $args['model'] : array();
		$type  = isset( $model['type'] ) ? (string) $model['type'] : 'dh';
		if ( ! in_array( $type, WP_MCP_AI_Robotics_Math_Standards::MODEL_TYPES, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown model type.', 'mcp-ai-wpoos-pro' ) );
		}

		$joints_args = isset( $args['joints'] ) && is_array( $args['joints'] ) ? $args['joints'] : array();
		$angle_unit  = isset( $joints_args['angle_unit'] ) ? (string) $joints_args['angle_unit'] : 'rad';
		$joints      = self::joint_values( $joints_args, $angle_unit );
		if ( is_wp_error( $joints ) ) {
			return $joints;
		}

		if ( ! empty( $args['joint_limits'] ) && is_array( $args['joint_limits'] ) ) {
			$limit_check = self::check_limits( $joints, $args['joint_limits'], $angle_unit );
			if ( is_wp_error( $limit_check ) ) {
				return $limit_check;
			}
		}

		$t = self::model_transform( $model, $joints, $angle_unit, true );
		if ( is_wp_error( $t ) ) {
			return $t;
		}

		return array(
			'success'     => true,
			'pose'        => array(
				'position'    => $t['translation'],
				'orientation' => WP_MCP_AI_Robotics_Math_Geometry_Service::matrix_to_quaternion( $t['rotation'] ),
			),
			'transform'   => WP_MCP_AI_Robotics_Math_Geometry_Service::format_transform_array( $t ),
			'joints_used' => $joints,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'angle_unit' => $angle_unit,
					'residual'   => 0.0,
				)
			),
		);
	}

	/**
	 * Inverse kinematics.
	 *
	 * Supports closed-form 2-link planar arms and a bounded numerical solver
	 * (damped least squares) for general models.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function inverse_kinematics( array $args ) {
		$model  = isset( $args['model'] ) && is_array( $args['model'] ) ? $args['model'] : array();
		$target = isset( $args['target'] ) ? $args['target'] : array();
		$tol    = isset( $args['tolerance'] ) ? (float) $args['tolerance'] : 1.0e-6;
		$max_it = isset( $args['max_iterations'] ) ? max( 1, absint( $args['max_iterations'] ) ) : 200;
		$damp   = isset( $args['damping'] ) ? (float) $args['damping'] : 1.0e-3;

		$target_pos = self::target_position( $target );
		if ( is_wp_error( $target_pos ) ) {
			return $target_pos;
		}

		$closed = self::closed_form_ik( $model, $target_pos, $args );
		if ( is_wp_error( $closed ) ) {
			return $closed;
		}
		if ( null !== $closed ) {
			return $closed;
		}

		return self::numerical_ik( $model, $target_pos, $args, $tol, $max_it, $damp );
	}

	/**
	 * Geometric Jacobian.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function jacobian( array $args ) {
		$model       = isset( $args['model'] ) && is_array( $args['model'] ) ? $args['model'] : array();
		$joints_args = isset( $args['joints'] ) && is_array( $args['joints'] ) ? $args['joints'] : array();
		$angle_unit  = isset( $joints_args['angle_unit'] ) ? (string) $joints_args['angle_unit'] : 'rad';
		$joints      = self::joint_values( $joints_args, $angle_unit );
		if ( is_wp_error( $joints ) ) {
			return $joints;
		}
		$j = self::compute_jacobian( $model, $joints );
		if ( is_wp_error( $j ) ) {
			return $j;
		}
		$strict = ! empty( $args['strict'] );
		if ( $strict && $j['singular'] ) {
			return new WP_Error( 'robo_math_singularity', __( 'Jacobian is singular at this configuration.', 'mcp-ai-wpoos-pro' ) );
		}

		return array(
			'success'     => true,
			'jacobian'    => $j['full'],
			'linear'      => $j['linear'],
			'angular'     => $j['angular'],
			'rank'        => $j['rank'],
			'singular'    => $j['singular'],
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array( 'angle_unit' => $angle_unit ) ),
		);
	}

	/**
	 * Workspace reachability sampling.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function workspace( array $args ) {
		$model   = isset( $args['model'] ) && is_array( $args['model'] ) ? $args['model'] : array();
		$samples = isset( $args['samples'] ) ? max( 1, absint( $args['samples'] ) ) : 50;
		if ( $samples > 2000 ) {
			return new WP_Error( 'robo_math_oversize', __( 'samples exceeds the maximum of 2000.', 'mcp-ai-wpoos-pro' ) );
		}
		$limits = isset( $args['joint_limits'] ) && is_array( $args['joint_limits'] ) ? $args['joint_limits'] : array();

		$n = self::model_dof( $model );
		if ( $n < 1 ) {
			return new WP_Error( 'robo_math_dimension', __( 'Model has no joints.', 'mcp-ai-wpoos-pro' ) );
		}

		// Build a deterministic sample grid per joint.
		$grid_values = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$lo   = isset( $limits[ $i ][0] ) ? (float) $limits[ $i ][0] : -M_PI;
			$hi   = isset( $limits[ $i ][1] ) ? (float) $limits[ $i ][1] : M_PI;
			$vals = array();
			for ( $k = 0; $k < $samples; $k++ ) {
				$vals[] = $lo + ( $hi - $lo ) * ( $k / max( 1, $samples - 1 ) );
			}
			$grid_values[ $i ] = $vals;
		}

		$min    = array( INF, INF, INF );
		$max    = array( -INF, -INF, -INF );
		$points = array();
		$total  = (int) pow( $samples, $n );
		$cap    = 100000;
		$count  = 0;
		foreach ( self::sample_product( $grid_values, 0, array(), $cap ) as $joints ) {
			$t = self::model_transform( $model, $joints, 'rad', false );
			if ( is_wp_error( $t ) ) {
				continue;
			}
			$p = $t['translation'];
			for ( $i = 0; $i < 3; $i++ ) {
				if ( $p[ $i ] < $min[ $i ] ) {
					$min[ $i ] = $p[ $i ];
				}
				if ( $p[ $i ] > $max[ $i ] ) {
					$max[ $i ] = $p[ $i ];
				}
			}
			if ( $count < 200 ) {
				$points[] = $p;
			}
			++$count;
		}

		$reachable = null;
		if ( isset( $args['target'] ) ) {
			$target = self::target_position( $args['target'] );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			$reachable = false;
			foreach ( $points as $p ) {
				if ( self::distance( $p, $target ) <= ( isset( $args['tolerance'] ) ? (float) $args['tolerance'] : 0.05 ) ) {
					$reachable = true;
					break;
				}
			}
		}

		return array(
			'success'     => true,
			'reachable'   => $reachable,
			'workspace'   => array(
				'min'     => $min,
				'max'     => $max,
				'points'  => array_slice( $points, 0, 20 ),
				'sampled' => $count,
			),
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'residual' => 0.0,
				)
			),
		);
	}

	/**
	 * Compute the forward transform for a model at the given joint values.
	 *
	 * @param array  $model      Model.
	 * @param array  $joints     Joint values (radians).
	 * @param string $angle_unit Unit the joints were supplied in (for diagnostics).
	 * @param bool   $apply_base Whether to apply base/tool transforms.
	 * @return array|WP_Error
	 */
	public static function model_transform( array $model, array $joints, $angle_unit = 'rad', $apply_base = true ) {
		$type = isset( $model['type'] ) ? (string) $model['type'] : 'dh';

		if ( 'chain' === $type ) {
			$t = WP_MCP_AI_Robotics_Math_Geometry_Service::identity_transform();
			if ( $apply_base && isset( $model['base'] ) ) {
				$base = self::pose_transform( $model['base'] );
				if ( is_wp_error( $base ) ) {
					return $base;
				}
				$t = WP_MCP_AI_Robotics_Math_Geometry_Service::compose_transform( $t, $base );
			}
			$links = isset( $model['links'] ) && is_array( $model['links'] ) ? $model['links'] : array();
			foreach ( $links as $i => $link ) {
				$theta  = isset( $joints[ $i ] ) ? (float) $joints[ $i ] : 0.0;
				$link_t = self::link_transform( $link, $theta );
				if ( is_wp_error( $link_t ) ) {
					return $link_t;
				}
				$t = WP_MCP_AI_Robotics_Math_Geometry_Service::compose_transform( $t, $link_t );
			}
			return $apply_base ? self::apply_tool( $t, $model ) : $t;
		}

		// DH / MDH.
		$params = isset( $model['params'] ) && is_array( $model['params'] ) ? $model['params'] : array();
		$t      = WP_MCP_AI_Robotics_Math_Geometry_Service::identity_transform();
		if ( $apply_base && isset( $model['base'] ) ) {
			$base = self::pose_transform( $model['base'] );
			if ( is_wp_error( $base ) ) {
				return $base;
			}
			$t = WP_MCP_AI_Robotics_Math_Geometry_Service::compose_transform( $t, $base );
		}
		foreach ( $params as $i => $p ) {
			$theta        = isset( $p['theta'] ) ? (float) $p['theta'] : 0.0;
			$theta        = (float) ( isset( $joints[ $i ] ) ? $joints[ $i ] : 0.0 ) + $theta;
			$d            = isset( $p['d'] ) ? (float) $p['d'] : 0.0;
			$a            = isset( $p['a'] ) ? (float) $p['a'] : 0.0;
			$alpha        = isset( $p['alpha'] ) ? (float) $p['alpha'] : 0.0;
			$is_prismatic = isset( $p['joint'] ) && 'prismatic' === $p['joint'];
			if ( $is_prismatic ) {
				$d += $joints[ $i ] ?? 0.0;
			}
			$link_t = 'mdh' === $type
				? self::mdh_transform( $theta, $d, $a, $alpha )
				: self::dh_transform( $theta, $d, $a, $alpha );
			$t      = WP_MCP_AI_Robotics_Math_Geometry_Service::compose_transform( $t, $link_t );
		}

		return $apply_base ? self::apply_tool( $t, $model ) : $t;
	}

	/**
	 * Apply the model's tool transform when present.
	 *
	 * @param array $t     Accumulated transform.
	 * @param array $model Model.
	 * @return array|WP_Error
	 */
	private static function apply_tool( array $t, array $model ) {
		if ( isset( $model['tool'] ) ) {
			$tool = self::pose_transform( $model['tool'] );
			if ( is_wp_error( $tool ) ) {
				return $tool;
			}
			$t = WP_MCP_AI_Robotics_Math_Geometry_Service::compose_transform( $t, $tool );
		}

		return $t;
	}

	/**
	 * Build a transform from a pose array (rotation quaternion + translation).
	 *
	 * @param array $pose Pose.
	 * @return array|WP_Error
	 */
	private static function pose_transform( $pose ) {
		if ( ! is_array( $pose ) ) {
			return WP_MCP_AI_Robotics_Math_Geometry_Service::identity_transform();
		}
		$args = array();
		if ( isset( $pose['orientation'] ) ) {
			$args['rotation'] = $pose['orientation'];
		} elseif ( isset( $pose['rotation'] ) ) {
			$args['rotation'] = $pose['rotation'];
		}
		if ( isset( $pose['position'] ) ) {
			$args['translation'] = $pose['position'];
		} elseif ( isset( $pose['translation'] ) ) {
			$args['translation'] = $pose['translation'];
		}

		return WP_MCP_AI_Robotics_Math_Geometry_Service::build_transform( $args );
	}

	/**
	 * Build a chain-link transform.
	 *
	 * @param array $link  Link definition.
	 * @param float $theta Joint angle in radians.
	 * @return array|WP_Error
	 */
	private static function link_transform( array $link, $theta ) {
		if ( isset( $link['rotation'] ) || isset( $link['translation'] ) ) {
			$args = array(
				'rotation'    => isset( $link['rotation'] ) ? $link['rotation'] : array( 0.0, 0.0, 0.0, 1.0 ),
				'translation' => isset( $link['translation'] ) ? $link['translation'] : array( 0.0, 0.0, 0.0 ),
			);
			return WP_MCP_AI_Robotics_Math_Geometry_Service::build_transform( $args );
		}
		$length = isset( $link['length'] ) ? (float) $link['length'] : 1.0;
		$offset = isset( $link['theta_offset'] ) ? (float) $link['theta_offset'] : 0.0;
		$type   = isset( $link['joint'] ) ? (string) $link['joint'] : 'revolute';
		if ( 'prismatic' === $type ) {
			return array(
				'rotation'    => WP_MCP_AI_Robotics_Math_Standards::identity( 3 ),
				'translation' => array( 0.0, 0.0, $theta + $length ),
			);
		}
		// Revolute: rotate by theta+offset about Z, then translate along X by length.
		$rot = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation_z( $theta + $offset );
		return array(
			'rotation'    => $rot,
			'translation' => array( $length * cos( $theta + $offset ), $length * sin( $theta + $offset ), 0.0 ),
		);
	}

	/**
	 * Standard (distal) DH link transform.
	 *
	 * @param float $theta Joint angle.
	 * @param float $d     Link offset.
	 * @param float $a     Link length.
	 * @param float $alpha Link twist.
	 * @return array
	 */
	public static function dh_transform( $theta, $d, $a, $alpha ) {
		$ct   = cos( $theta );
		$st   = sin( $theta );
		$ca   = cos( $alpha );
		$sa   = sin( $alpha );
		$rot  = array(
			array( $ct, -$st * $ca, $st * $sa ),
			array( $st, $ct * $ca, -$ct * $sa ),
			array( 0.0, $sa, $ca ),
		);
		$tran = array( $a * $ct, $a * $st, $d );

		return array(
			'rotation'    => $rot,
			'translation' => $tran,
		);
	}

	/**
	 * Modified (proximal / Craig) DH link transform.
	 *
	 * @param float $theta Joint angle.
	 * @param float $d     Link offset.
	 * @param float $a     Link length.
	 * @param float $alpha Link twist.
	 * @return array
	 */
	public static function mdh_transform( $theta, $d, $a, $alpha ) {
		$ct = cos( $theta );
		$st = sin( $theta );
		$ca = cos( $alpha );
		$sa = sin( $alpha );
		// Modified DH: T = Rx(alpha)·Tx(a)·Rz(theta)·Tz(d).
		$rx  = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation_x( $alpha );
		$rz  = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation_z( $theta );
		$rot = WP_MCP_AI_Robotics_Math_Standards::matmul( $rx, $rz );
		// Translation: Rx(alpha) · [a, 0, 0] + Rx(alpha) · Rz(theta) · [0, 0, d].
		$tx   = array( $a, 0.0, 0.0 );
		$rzd  = WP_MCP_AI_Robotics_Math_Standards::matvec( $rz, array( 0.0, 0.0, $d ) );
		$rd   = WP_MCP_AI_Robotics_Math_Standards::matvec( $rx, $rzd );
		$tran = array(
			$tx[0] + $rd[0],
			$tx[1] + $rd[1],
			$tx[2] + $rd[2],
		);

		return array(
			'rotation'    => $rot,
			'translation' => $tran,
		);
	}

	/**
	 * Extract joint values from the joints argument block.
	 *
	 * @param array  $joints_args Joints block.
	 * @param string $angle_unit  Unit.
	 * @return array|WP_Error
	 */
	private static function joint_values( array $joints_args, $angle_unit ) {
		$values = isset( $joints_args['values'] ) ? $joints_args['values'] : array();
		$vals   = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $values );
		if ( is_wp_error( $vals ) ) {
			return $vals;
		}
		$out = array();
		foreach ( $vals as $v ) {
			$out[] = WP_MCP_AI_Robotics_Math_Standards::to_radians( $v, $angle_unit );
		}

		return $out;
	}

	/**
	 * Check joint limits.
	 *
	 * @param array  $joints      Radians.
	 * @param array  $limits      Limits.
	 * @param string $angle_unit  Unit limits are expressed in.
	 * @return true|WP_Error
	 */
	private static function check_limits( array $joints, array $limits, $angle_unit ) {
		foreach ( $joints as $i => $theta ) {
			if ( ! isset( $limits[ $i ] ) || ! is_array( $limits[ $i ] ) ) {
				continue;
			}
			$lo = WP_MCP_AI_Robotics_Math_Standards::to_radians( (float) $limits[ $i ][0], $angle_unit );
			$hi = WP_MCP_AI_Robotics_Math_Standards::to_radians( (float) $limits[ $i ][1], $angle_unit );
			if ( $theta < $lo - 1.0e-9 || $theta > $hi + 1.0e-9 ) {
				/* translators: %d: joint index */
				return new WP_Error( 'robo_math_joint_limit', sprintf( __( 'Joint %d is outside its limits.', 'mcp-ai-wpoos-pro' ), $i ) );
			}
		}

		return true;
	}

	/**
	 * Extract the target position vector.
	 *
	 * @param mixed $target Target pose or [x, y, z].
	 * @return array|WP_Error
	 */
	private static function target_position( $target ) {
		if ( is_array( $target ) && isset( $target['position'] ) ) {
			$pos = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $target['position'] );
			if ( is_wp_error( $pos ) ) {
				return $pos;
			}
			if ( 2 === count( $pos ) ) {
				$pos[] = 0.0;
			}
			return $pos;
		}

		$pos = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $target );
		if ( is_wp_error( $pos ) ) {
			return $pos;
		}
		if ( 2 === count( $pos ) ) {
			$pos[] = 0.0;
		}
		if ( 3 !== count( $pos ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Target position must be 2D or 3D.', 'mcp-ai-wpoos-pro' ) );
		}

		return $pos;
	}

	/**
	 * Closed-form 2-link planar IK.
	 *
	 * @param array $model      Model.
	 * @param array $target_pos Target position.
	 * @param array $args       Context.
	 * @return array|WP_Error|null Null when not applicable.
	 */
	private static function closed_form_ik( array $model, array $target_pos, array $args ) {
		$type = isset( $model['type'] ) ? (string) $model['type'] : '';
		if ( 'chain' !== $type && 'dh' !== $type ) {
			return null;
		}

		$lengths = self::planar_link_lengths( $model );
		if ( null === $lengths || 2 !== count( $lengths ) ) {
			return null;
		}
		list( $l1, $l2 ) = $lengths;
		$x               = $target_pos[0];
		$y               = $target_pos[1];
		$r2              = $x * $x + $y * $y;
		$cos2            = ( $r2 - $l1 * $l1 - $l2 * $l2 ) / ( 2.0 * $l1 * $l2 );
		if ( $cos2 < -1.0 - 1.0e-9 || $cos2 > 1.0 + 1.0e-9 ) {
			return new WP_Error( 'robo_math_unreachable', __( 'Target is outside the reachable workspace.', 'mcp-ai-wpoos-pro' ) );
		}
		$cos2       = max( -1.0, min( 1.0, $cos2 ) );
		$theta2_pos = acos( $cos2 );
		$elbow      = isset( $args['elbow'] ) ? (string) $args['elbow'] : 'up';
		$theta2     = ( 'down' === $elbow ) ? -$theta2_pos : $theta2_pos;
		$theta1     = atan2( $y, $x ) - atan2( $l2 * sin( $theta2 ), $l1 + $l2 * cos( $theta2 ) );

		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';
		$joints     = array( $theta1, $theta2 );

		// Verify by forward kinematics.
		$fk = self::model_transform( $model, $joints, 'rad', true );
		if ( is_wp_error( $fk ) ) {
			return $fk;
		}
		$residual = self::distance( $fk['translation'], $target_pos );

		$solutions   = array(
			array( $theta1, $theta2 ),
		);
		$theta2_alt  = ( 'down' === $elbow ) ? $theta2_pos : -$theta2_pos;
		$theta1_alt  = atan2( $y, $x ) - atan2( $l2 * sin( $theta2_alt ), $l1 + $l2 * cos( $theta2_alt ) );
		$solutions[] = array( $theta1_alt, $theta2_alt );

		return array(
			'success'     => true,
			'joints'      => self::output_angles( $joints, $angle_unit ),
			'pose'        => array(
				'position'    => $fk['translation'],
				'orientation' => WP_MCP_AI_Robotics_Math_Geometry_Service::matrix_to_quaternion( $fk['rotation'] ),
			),
			'solutions'   => array_map(
				function ( $sol ) use ( $angle_unit ) {
					return self::output_angles( $sol, $angle_unit );
				},
				$solutions
			),
			'residual'    => $residual,
			'converged'   => $residual <= 1.0e-5,
			'iterations'  => 0,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'angle_unit' => $angle_unit,
					'residual'   => $residual,
					'converged'  => $residual <= 1.0e-5,
					'iterations' => 0,
				)
			),
		);
	}

	/**
	 * Extract two planar link lengths from a model when it is a 2-link arm.
	 *
	 * @param array $model Model.
	 * @return array|null
	 */
	private static function planar_link_lengths( array $model ) {
		$type = isset( $model['type'] ) ? (string) $model['type'] : '';
		if ( 'chain' === $type ) {
			$links = isset( $model['links'] ) && is_array( $model['links'] ) ? $model['links'] : array();
			if ( 2 !== count( $links ) ) {
				return null;
			}
			$l = array();
			foreach ( $links as $link ) {
				if ( ! isset( $link['length'] ) ) {
					return null;
				}
				$l[] = (float) $link['length'];
			}
			return $l;
		}
		// DH/MDH: 2 revolute links with alpha = 0.
		$params = isset( $model['params'] ) && is_array( $model['params'] ) ? $model['params'] : array();
		if ( 2 !== count( $params ) ) {
			return null;
		}
		$l = array();
		foreach ( $params as $p ) {
			if ( isset( $p['alpha'] ) && abs( (float) $p['alpha'] ) > 1.0e-9 ) {
				return null;
			}
			$l[] = isset( $p['a'] ) ? (float) $p['a'] : 0.0;
		}
		return $l;
	}

	/**
	 * Numerical IK (damped least squares).
	 *
	 * @param array $model      Model.
	 * @param array $target_pos Target position.
	 * @param array $args       Context.
	 * @param float $tol        Tolerance.
	 * @param int   $max_it     Max iterations.
	 * @param float $damp       Damping.
	 * @return array|WP_Error
	 */
	private static function numerical_ik( array $model, array $target_pos, array $args, $tol, $max_it, $damp ) {
		$n    = self::model_dof( $model );
		$seed = isset( $args['seed'] ) && is_array( $args['seed'] ) ? $args['seed'] : null;
		if ( is_array( $seed ) && isset( $seed['values'] ) ) {
			$seed = $seed['values'];
		}
		if ( is_array( $seed ) ) {
			$seed = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $seed );
			if ( is_wp_error( $seed ) ) {
				return $seed;
			}
			$theta = array();
			foreach ( $seed as $v ) {
				$theta[] = WP_MCP_AI_Robotics_Math_Standards::to_radians( (float) $v, 'rad' );
			}
		} else {
			$theta = array_fill( 0, $n, 0.0 );
		}
		$theta = array_pad( $theta, $n, 0.0 );

		$iter      = 0;
		$residual  = INF;
		$converged = false;
		for ( $iter = 0; $iter < $max_it; $iter++ ) {
			$fk = self::model_transform( $model, $theta, 'rad', true );
			if ( is_wp_error( $fk ) ) {
				return $fk;
			}
			$p        = $fk['translation'];
			$e        = array(
				$target_pos[0] - $p[0],
				$target_pos[1] - $p[1],
				$target_pos[2] - $p[2],
			);
			$residual = WP_MCP_AI_Robotics_Math_Standards::norm( $e );
			if ( $residual <= $tol ) {
				$converged = true;
				break;
			}
			$j = self::compute_jacobian( $model, $theta );
			if ( is_wp_error( $j ) ) {
				break;
			}
			$jv = self::position_jacobian( $j );
			// Damped least squares: Δθ = Jᵀ (J Jᵀ + λ² I)⁻¹ e.
			$jtr = WP_MCP_AI_Robotics_Math_Standards::matmul( $jv, WP_MCP_AI_Robotics_Math_Standards::transpose( $jv ) );
			if ( is_wp_error( $jtr ) ) {
				break;
			}
			$lambda2 = $damp * $damp;
			for ( $i = 0; $i < 3; $i++ ) {
				$jtr[ $i ][ $i ] += $lambda2;
			}
			$inv = WP_MCP_AI_Robotics_Math_Standards::inverse( $jtr );
			if ( is_wp_error( $inv ) ) {
				break;
			}
			$step = WP_MCP_AI_Robotics_Math_Standards::matvec( $inv, $e );
			if ( is_wp_error( $step ) ) {
				break;
			}
			$delta = WP_MCP_AI_Robotics_Math_Standards::matvec( WP_MCP_AI_Robotics_Math_Standards::transpose( $jv ), $step );
			if ( is_wp_error( $delta ) ) {
				break;
			}
			for ( $i = 0; $i < $n; $i++ ) {
				$theta[ $i ] += $delta[ $i ];
			}
			if ( ! empty( $args['joint_limits'] ) && is_array( $args['joint_limits'] ) ) {
				$theta = self::clamp_limits( $theta, $args['joint_limits'] );
			}
		}

		$fk = self::model_transform( $model, $theta, 'rad', true );
		if ( is_wp_error( $fk ) ) {
			return $fk;
		}
		$residual   = self::distance( $fk['translation'], $target_pos );
		$converged  = $residual <= max( $tol, 1.0e-4 );
		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';

		$out = array(
			'success'     => true,
			'joints'      => self::output_angles( $theta, $angle_unit ),
			'pose'        => array(
				'position'    => $fk['translation'],
				'orientation' => WP_MCP_AI_Robotics_Math_Geometry_Service::matrix_to_quaternion( $fk['rotation'] ),
			),
			'residual'    => $residual,
			'converged'   => $converged,
			'iterations'  => $iter,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'angle_unit' => $angle_unit,
					'residual'   => $residual,
					'converged'  => $converged,
					'iterations' => $iter,
				)
			),
		);
		if ( ! $converged ) {
			$out['notice'] = 'robo_math_not_converged';
		}

		return $out;
	}

	/**
	 * Clamp joint values to limits.
	 *
	 * @param array $theta  Joint values (radians).
	 * @param array $limits Limits.
	 * @return array
	 */
	private static function clamp_limits( array $theta, array $limits ) {
		foreach ( $theta as $i => $v ) {
			if ( isset( $limits[ $i ] ) && is_array( $limits[ $i ] ) ) {
				$lo = (float) $limits[ $i ][0];
				$hi = (float) $limits[ $i ][1];
				if ( abs( $lo ) <= M_PI && abs( $hi ) <= M_PI ) {
					$theta[ $i ] = max( $lo, min( $hi, $v ) );
				}
			}
		}

		return $theta;
	}

	/**
	 * Convert radians to the output angle unit.
	 *
	 * @param array  $theta      Radians.
	 * @param string $angle_unit Target unit.
	 * @return array
	 */
	private static function output_angles( array $theta, $angle_unit ) {
		$out = array();
		foreach ( $theta as $v ) {
			$out[] = WP_MCP_AI_Robotics_Math_Standards::from_radians( (float) $v, $angle_unit );
		}

		return $out;
	}

	/**
	 * Compute the geometric Jacobian (6×n) via numerical differentiation.
	 *
	 * @param array $model Model.
	 * @param array $theta Joint values (radians).
	 * @return array|WP_Error
	 */
	private static function compute_jacobian( array $model, array $theta ) {
		$n    = self::model_dof( $model );
		$eps  = 1.0e-6;
		$base = self::model_transform( $model, $theta, 'rad', true );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$p0 = $base['translation'];
		$r0 = $base['rotation'];

		$linear  = array();
		$angular = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$t_plus        = $theta;
			$t_plus[ $i ] += $eps;
			$fk            = self::model_transform( $model, $t_plus, 'rad', true );
			if ( is_wp_error( $fk ) ) {
				continue;
			}
			$p1       = $fk['translation'];
			$dp       = array(
				( $p1[0] - $p0[0] ) / $eps,
				( $p1[1] - $p0[1] ) / $eps,
				( $p1[2] - $p0[2] ) / $eps,
			);
			$linear[] = $dp;

			// Angular velocity from the rotation difference: R_plus · R0ᵀ.
			$dr = WP_MCP_AI_Robotics_Math_Standards::matmul( $fk['rotation'], WP_MCP_AI_Robotics_Math_Standards::transpose( $r0 ) );
			if ( is_wp_error( $dr ) ) {
				$angular[] = array( 0.0, 0.0, 0.0 );
				continue;
			}
			$q         = WP_MCP_AI_Robotics_Math_Geometry_Service::matrix_to_quaternion( $dr );
			$w         = array(
				( 2.0 * $q[0] ) / $eps,
				( 2.0 * $q[1] ) / $eps,
				( 2.0 * $q[2] ) / $eps,
			);
			$angular[] = $w;
		}

		$full   = array();
		$lin_2d = array();
		$ang_2d = array();
		for ( $axis = 0; $axis < 3; $axis++ ) {
			$row = array();
			foreach ( $linear as $col ) {
				$row[] = $col[ $axis ];
			}
			$full[]   = $row;
			$lin_2d[] = $row;
		}
		for ( $axis = 0; $axis < 3; $axis++ ) {
			$row = array();
			foreach ( $angular as $col ) {
				$row[] = $col[ $axis ];
			}
			$full[]   = $row;
			$ang_2d[] = $row;
		}

		$rank     = self::matrix_rank( $full );
		$singular = $rank < $n;

		return array(
			'full'     => $full,
			'linear'   => $lin_2d,
			'angular'  => $ang_2d,
			'rank'     => $rank,
			'singular' => $singular,
		);
	}

	/**
	 * Extract the position (3×n) Jacobian from a full Jacobian result.
	 *
	 * @param array $j Jacobian result.
	 * @return array
	 */
	private static function position_jacobian( array $j ) {
		return $j['linear'];
	}

	/**
	 * Estimate matrix rank (Gaussian elimination, tolerance 1e-9).
	 *
	 * @param array $m Matrix.
	 * @return int
	 */
	private static function matrix_rank( array $m ) {
		list( $rows, $cols ) = WP_MCP_AI_Robotics_Math_Standards::dims( $m );
		$copy                = $m;
		$rank                = 0;
		$col                 = 0;
		while ( $col < $cols && $rank < $rows ) {
			$pivot = -1;
			$best  = 1.0e-9;
			for ( $r = $rank; $r < $rows; $r++ ) {
				if ( abs( $copy[ $r ][ $col ] ) > $best ) {
					$best  = abs( $copy[ $r ][ $col ] );
					$pivot = $r;
				}
			}
			if ( -1 === $pivot ) {
				++$col;
				continue;
			}
			if ( $pivot !== $rank ) {
				$tmp            = $copy[ $rank ];
				$copy[ $rank ]  = $copy[ $pivot ];
				$copy[ $pivot ] = $tmp;
			}
			for ( $r = $rank + 1; $r < $rows; $r++ ) {
				$factor = $copy[ $r ][ $col ] / $copy[ $rank ][ $col ];
				for ( $c = $col; $c < $cols; $c++ ) {
					$copy[ $r ][ $c ] -= $factor * $copy[ $rank ][ $c ];
				}
			}
			++$rank;
			++$col;
		}

		return $rank;
	}

	/**
	 * Model degrees of freedom.
	 *
	 * @param array $model Model.
	 * @return int
	 */
	private static function model_dof( array $model ) {
		$type = isset( $model['type'] ) ? (string) $model['type'] : 'dh';
		if ( 'chain' === $type ) {
			return isset( $model['links'] ) && is_array( $model['links'] ) ? count( $model['links'] ) : 0;
		}

		return isset( $model['params'] ) && is_array( $model['params'] ) ? count( $model['params'] ) : 0;
	}

	/**
	 * Euclidean distance between two vectors.
	 *
	 * @param array $a Vector.
	 * @param array $b Vector.
	 * @return float
	 */
	private static function distance( array $a, array $b ) {
		$sum = 0.0;
		$n   = max( count( $a ), count( $b ) );
		for ( $i = 0; $i < $n; $i++ ) {
			$va   = isset( $a[ $i ] ) ? (float) $a[ $i ] : 0.0;
			$vb   = isset( $b[ $i ] ) ? (float) $b[ $i ] : 0.0;
			$sum += ( $va - $vb ) * ( $va - $vb );
		}

		return sqrt( $sum );
	}

	/**
	 * Deterministic Cartesian-product generator over per-joint sample lists.
	 *
	 * @param array $grid    Per-joint value lists.
	 * @param int   $depth   Current depth.
	 * @param array $current Current partial joint vector.
	 * @param int   $cap     Maximum number of samples emitted.
	 * @return generator
	 */
	private static function sample_product( array $grid, $depth, array $current, $cap ) {
		if ( $depth >= count( $grid ) ) {
			yield $current;
			return;
		}
		foreach ( $grid[ $depth ] as $value ) {
			$next           = $current;
			$next[ $depth ] = $value;
			yield from self::sample_product( $grid, $depth + 1, $next, $cap );
		}
	}
}
