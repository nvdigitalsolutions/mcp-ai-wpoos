<?php
/**
 * Robotics Mathematics Pro Toolkit — Geometry & Rotations Service.
 *
 * Rotation conversions (matrix / quaternion / Euler / axis-angle), composition,
 * inversion, and 4×4 homogeneous transforms.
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
 * Rotation and transform mathematics.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Geometry_Service {

	/**
	 * Rotation operation entry point.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function rotation( array $args ) {
		$operation = isset( $args['operation'] ) ? (string) $args['operation'] : 'convert';
		if ( ! in_array( $operation, WP_MCP_AI_Robotics_Math_Standards::ROTATION_OPERATIONS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown rotation operation.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'invert' === $operation ) {
			$format = isset( $args['format'] ) ? (string) $args['format'] : 'quaternion';
			$values = isset( $args['values'] ) ? $args['values'] : array();
			$q      = self::to_quaternion( $format, $values, $args );
			if ( is_wp_error( $q ) ) {
				return $q;
			}
			$inv = array( -$q[0], -$q[1], -$q[2], $q[3] );

			return self::pack_rotation( $inv, $args, 'invert' );
		}

		if ( 'compose' === $operation ) {
			$list = isset( $args['transformations'] ) && is_array( $args['transformations'] ) ? $args['transformations'] : array();
			if ( empty( $list ) && isset( $args['values'] ) && is_array( $args['values'] ) && isset( $args['values'][0] ) && is_array( $args['values'][0] ) ) {
				$list = $args['values'];
			}
			if ( empty( $list ) ) {
				return new WP_Error( 'robo_math_dimension', __( 'A non-empty transformations list is required.', 'mcp-ai-wpoos-pro' ) );
			}
			$acc = array( 0.0, 0.0, 0.0, 1.0 );
			foreach ( $list as $item ) {
				if ( is_array( $item ) && isset( $item['format'] ) ) {
					$q = self::to_quaternion( (string) $item['format'], isset( $item['values'] ) ? $item['values'] : array(), $args );
				} else {
					$q = self::to_quaternion( isset( $args['format'] ) ? (string) $args['format'] : 'quaternion', $item, $args );
				}
				if ( is_wp_error( $q ) ) {
					return $q;
				}
				$acc = self::quaternion_multiply( $acc, $q );
			}

			return self::pack_rotation( $acc, $args, 'compose' );
		}

		// Convert.
		$format = isset( $args['format'] ) ? (string) $args['format'] : 'quaternion';
		$values = isset( $args['values'] ) ? $args['values'] : array();
		$q      = self::to_quaternion( $format, $values, $args );
		if ( is_wp_error( $q ) ) {
			return $q;
		}

		return self::pack_rotation( $q, $args, 'convert' );
	}

	/**
	 * Transform operation entry point.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function transform( array $args ) {
		$operation = isset( $args['operation'] ) ? (string) $args['operation'] : 'compose';
		if ( ! in_array( $operation, WP_MCP_AI_Robotics_Math_Standards::TRANSFORM_OPERATIONS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown transform operation.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'from_pose' === $operation ) {
			$t = self::build_transform( $args );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			if ( isset( $args['point'] ) ) {
				return self::apply_point( $t, $args['point'], $args );
			}

			return self::format_transform( $t, $args );
		}

		if ( 'invert' === $operation ) {
			$t = self::resolve_single_transform( $args );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$inv = self::invert_transform( $t );

			return self::format_transform( $inv, $args );
		}

		if ( 'apply_point' === $operation ) {
			$t = self::resolve_single_transform( $args );
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$point = isset( $args['point'] ) ? $args['point'] : array();

			return self::apply_point( $t, $point, $args );
		}

		// Compose.
		$list = isset( $args['transforms'] ) && is_array( $args['transforms'] ) ? $args['transforms'] : array();
		if ( empty( $list ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'A non-empty transforms list is required.', 'mcp-ai-wpoos-pro' ) );
		}
		$acc = self::identity_transform();
		foreach ( $list as $item ) {
			if ( is_array( $item ) && isset( $item['matrix'] ) ) {
				$t = self::transform_from_matrix( $item['matrix'] );
			} else {
				$t = self::build_transform( is_array( $item ) ? $item : array() );
			}
			if ( is_wp_error( $t ) ) {
				return $t;
			}
			$acc = self::compose_transform( $acc, $t );
		}

		return self::format_transform( $acc, $args );
	}

	/**
	 * Resolve a single transform supplied via `transform` / `matrix` / pose args.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	private static function resolve_single_transform( array $args ) {
		if ( isset( $args['matrix'] ) ) {
			return self::transform_from_matrix( $args['matrix'] );
		}
		if ( isset( $args['transform'] ) && is_array( $args['transform'] ) ) {
			$t = $args['transform'];
			if ( isset( $t['matrix'] ) ) {
				return self::transform_from_matrix( $t['matrix'] );
			}
			return self::build_transform( $t );
		}

		return self::build_transform( $args );
	}

	/**
	 * Convert a rotation of the given format into a quaternion (xyzw).
	 *
	 * @param string $format Format.
	 * @param mixed  $values Values.
	 * @param array  $args   Context (for angle_unit / order).
	 * @return array|WP_Error
	 */
	public static function to_quaternion( $format, $values, array $args = array() ) {
		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';
		if ( ! in_array( $angle_unit, WP_MCP_AI_Robotics_Math_Standards::ANGLE_UNITS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'angle_unit must be rad or deg.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'quaternion' === $format ) {
			$q = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $values, 4 );
			if ( is_wp_error( $q ) ) {
				return $q;
			}
			return WP_MCP_AI_Robotics_Math_Standards::quaternion_normalize( $q );
		}

		if ( 'matrix' === $format ) {
			$m = WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $values );
			if ( is_wp_error( $m ) ) {
				return $m;
			}
			if ( ! WP_MCP_AI_Robotics_Math_Standards::rotation_is_orthonormal( $m ) ) {
				return new WP_Error( 'robo_math_invalid_rotation', __( 'Rotation matrix is not orthonormal with determinant +1.', 'mcp-ai-wpoos-pro' ) );
			}
			return self::matrix_to_quaternion( $m );
		}

		if ( 'axis_angle' === $format ) {
			$v = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $values );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			if ( 4 !== count( $v ) ) {
				return new WP_Error( 'robo_math_dimension', __( 'axis_angle requires [x, y, z, angle].', 'mcp-ai-wpoos-pro' ) );
			}
			$axis  = array( $v[0], $v[1], $v[2] );
			$angle = WP_MCP_AI_Robotics_Math_Standards::to_radians( $v[3], $angle_unit );
			$norm  = WP_MCP_AI_Robotics_Math_Standards::norm( $axis );
			if ( $norm < 1.0e-12 ) {
				return new WP_Error( 'robo_math_invalid_rotation', __( 'Rotation axis has zero length.', 'mcp-ai-wpoos-pro' ) );
			}
			$axis = array( $axis[0] / $norm, $axis[1] / $norm, $axis[2] / $norm );
			$half = $angle / 2.0;
			$s    = sin( $half );

			return array( $axis[0] * $s, $axis[1] * $s, $axis[2] * $s, cos( $half ) );
		}

		if ( 'euler' === $format ) {
			$v = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $values, 3 );
			if ( is_wp_error( $v ) ) {
				return $v;
			}
			$order = isset( $args['order'] ) ? strtolower( (string) $args['order'] ) : 'xyz';
			if ( ! in_array( $order, WP_MCP_AI_Robotics_Math_Standards::EULER_ORDERS, true ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Unknown Euler order.', 'mcp-ai-wpoos-pro' ) );
			}
			$r = array(
				WP_MCP_AI_Robotics_Math_Standards::to_radians( $v[0], $angle_unit ),
				WP_MCP_AI_Robotics_Math_Standards::to_radians( $v[1], $angle_unit ),
				WP_MCP_AI_Robotics_Math_Standards::to_radians( $v[2], $angle_unit ),
			);
			$m = self::euler_to_matrix( $r, $order );
			return self::matrix_to_quaternion( $m );
		}

		return new WP_Error( 'robo_math_invalid_units', __( 'Unknown rotation format.', 'mcp-ai-wpoos-pro' ) );
	}

	/**
	 * Pack a quaternion back into the requested output format and diagnostics.
	 *
	 * @param array  $q    Quaternion (xyzw).
	 * @param array  $args Arguments.
	 * @param string $op   Operation name.
	 * @return array
	 */
	private static function pack_rotation( array $q, array $args, $op ) {
		$q          = WP_MCP_AI_Robotics_Math_Standards::quaternion_normalize( $q );
		$to_format  = isset( $args['to_format'] ) ? (string) $args['to_format'] : ( isset( $args['format'] ) ? (string) $args['format'] : 'quaternion' );
		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';
		$order      = isset( $args['order'] ) ? strtolower( (string) $args['order'] ) : 'xyz';

		$matrix = self::quaternion_to_matrix( $q );
		$out    = array(
			'success'     => true,
			'operation'   => $op,
			'quaternion'  => $q,
			'matrix'      => $matrix,
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array( 'angle_unit' => $angle_unit ) ),
		);

		if ( 'euler' === $to_format ) {
			$euler              = self::matrix_to_euler( $matrix, $order );
			$out['euler']       = $euler['angles'];
			$out['gimbal_lock'] = $euler['gimbal_lock'];
			$out['rotation']    = $euler['angles'];
		} elseif ( 'axis_angle' === $to_format ) {
			$out['axis_angle'] = self::quaternion_to_axis_angle( $q, $angle_unit );
			$out['rotation']   = $out['axis_angle'];
		} elseif ( 'matrix' === $to_format ) {
			$out['rotation'] = $matrix;
		} else {
			$out['rotation'] = $q;
		}

		return $out;
	}

	/**
	 * Quaternion (xyzw) → 3×3 rotation matrix.
	 *
	 * @param array $q Quaternion.
	 * @return array
	 */
	public static function quaternion_to_matrix( array $q ) {
		$q  = WP_MCP_AI_Robotics_Math_Standards::quaternion_normalize( $q );
		$x  = $q[0];
		$y  = $q[1];
		$z  = $q[2];
		$w  = $q[3];
		$xx = $x * $x;
		$yy = $y * $y;
		$zz = $z * $z;
		$xy = $x * $y;
		$xz = $x * $z;
		$yz = $y * $z;
		$wx = $w * $x;
		$wy = $w * $y;
		$wz = $w * $z;

		return array(
			array( 1.0 - 2.0 * ( $yy + $zz ), 2.0 * ( $xy - $wz ), 2.0 * ( $xz + $wy ) ),
			array( 2.0 * ( $xy + $wz ), 1.0 - 2.0 * ( $xx + $zz ), 2.0 * ( $yz - $wx ) ),
			array( 2.0 * ( $xz - $wy ), 2.0 * ( $yz + $wx ), 1.0 - 2.0 * ( $xx + $yy ) ),
		);
	}

	/**
	 * 3×3 rotation matrix → quaternion (xyzw) using Shepperd's method.
	 *
	 * @param array $m Matrix.
	 * @return array
	 */
	public static function matrix_to_quaternion( array $m ) {
		$trace = $m[0][0] + $m[1][1] + $m[2][2];
		if ( $trace > 0.0 ) {
			$s = sqrt( $trace + 1.0 ) * 2.0;
			return array(
				( $m[2][1] - $m[1][2] ) / $s,
				( $m[0][2] - $m[2][0] ) / $s,
				( $m[1][0] - $m[0][1] ) / $s,
				0.25 * $s,
			);
		}
		if ( $m[0][0] > $m[1][1] && $m[0][0] > $m[2][2] ) {
			$s = sqrt( 1.0 + $m[0][0] - $m[1][1] - $m[2][2] ) * 2.0;
			return array(
				0.25 * $s,
				( $m[0][1] + $m[1][0] ) / $s,
				( $m[0][2] + $m[2][0] ) / $s,
				( $m[2][1] - $m[1][2] ) / $s,
			);
		}
		if ( $m[1][1] > $m[2][2] ) {
			$s = sqrt( 1.0 - $m[0][0] + $m[1][1] - $m[2][2] ) * 2.0;
			return array(
				( $m[0][1] + $m[1][0] ) / $s,
				0.25 * $s,
				( $m[1][2] + $m[2][1] ) / $s,
				( $m[0][2] - $m[2][0] ) / $s,
			);
		}
		$s = sqrt( 1.0 - $m[0][0] - $m[1][1] + $m[2][2] ) * 2.0;

		return array(
			( $m[0][2] + $m[2][0] ) / $s,
			( $m[1][2] + $m[2][1] ) / $s,
			0.25 * $s,
			( $m[1][0] - $m[0][1] ) / $s,
		);
	}

	/**
	 * Multiply two quaternions.
	 *
	 * @param array $a Quaternion.
	 * @param array $b Quaternion.
	 * @return array
	 */
	public static function quaternion_multiply( array $a, array $b ) {
		$ax = $a[0];
		$ay = $a[1];
		$az = $a[2];
		$aw = $a[3];
		$bx = $b[0];
		$by = $b[1];
		$bz = $b[2];
		$bw = $b[3];

		return array(
			$aw * $bx + $ax * $bw + $ay * $bz - $az * $by,
			$aw * $by - $ax * $bz + $ay * $bw + $az * $bx,
			$aw * $bz + $ax * $by - $ay * $bx + $az * $bw,
			$aw * $bw - $ax * $bx - $ay * $by - $az * $bz,
		);
	}

	/**
	 * Euler angles → rotation matrix.
	 *
	 * Angles are in radians. For order 'xyz' the convention is extrinsic x-y-z,
	 * i.e. R = Rz(γ)·Ry(β)·Rx(α) (applying X first, then Y, then Z about the
	 * fixed axes), which matches {@see matrix_to_euler()}.
	 *
	 * @param array  $angles Radians [a, b, c].
	 * @param string $order  Axis order.
	 * @return array
	 */
	public static function euler_to_matrix( array $angles, $order = 'xyz' ) {
		$map = array(
			'x' => self::rotation_x( $angles[0] ),
			'y' => self::rotation_y( $angles[1] ),
			'z' => self::rotation_z( $angles[2] ),
		);
		$seq = array_reverse( str_split( $order ) );
		$acc = WP_MCP_AI_Robotics_Math_Standards::identity( 3 );
		foreach ( $seq as $axis ) {
			$acc = WP_MCP_AI_Robotics_Math_Standards::matmul( $acc, $map[ $axis ] );
		}

		return $acc;
	}

	/**
	 * Rotation matrix → Euler angles with gimbal-lock detection.
	 *
	 * Uses the extrinsic x-y-z convention R = Rz(γ)·Ry(β)·Rx(α):
	 *   R[2][0] = -sin(β)   ⇒ β = asin(-R[2][0])
	 *   R[2][1] = cos(β)·sin(α), R[2][2] = cos(β)·cos(α) ⇒ α = atan2(R[2][1], R[2][2])
	 *   R[1][0] = cos(β)·sin(γ), R[0][0] = cos(β)·cos(γ) ⇒ γ = atan2(R[1][0], R[0][0])
	 *
	 * Other orders fall back to XYZ and set `order_fallback`.
	 *
	 * @param array  $m     Rotation matrix.
	 * @param string $order Axis order.
	 * @return array{angles: array, gimbal_lock: bool, order_fallback?: bool}
	 */
	public static function matrix_to_euler( array $m, $order = 'xyz' ) {
		$fallback = 'xyz' !== $order;
		$sy       = max( -1.0, min( 1.0, -$m[2][0] ) );
		$beta     = asin( $sy );
		if ( abs( $sy ) > 1.0 - 1.0e-9 ) {
			// Gimbal lock.
			$alpha = 0.0;
			$gamma = atan2( $m[0][1], $m[1][1] );
			$out   = array(
				'angles'      => array( $alpha, $beta, $gamma ),
				'gimbal_lock' => true,
			);
		} else {
			$alpha = atan2( $m[2][1], $m[2][2] );
			$gamma = atan2( $m[1][0], $m[0][0] );
			$out   = array(
				'angles'      => array( $alpha, $beta, $gamma ),
				'gimbal_lock' => false,
			);
		}
		if ( $fallback ) {
			$out['order_fallback'] = true;
		}

		return $out;
	}

	/**
	 * Quaternion → axis-angle [x, y, z, angle] (angle in the given unit).
	 *
	 * @param array  $q          Quaternion.
	 * @param string $angle_unit 'rad' or 'deg'.
	 * @return array
	 */
	public static function quaternion_to_axis_angle( array $q, $angle_unit = 'rad' ) {
		$q     = WP_MCP_AI_Robotics_Math_Standards::quaternion_normalize( $q );
		$w     = max( -1.0, min( 1.0, $q[3] ) );
		$angle = 2.0 * acos( $w );
		$s     = sqrt( max( 0.0, 1.0 - $w * $w ) );
		if ( $s < 1.0e-9 ) {
			return array( 0.0, 0.0, 1.0, 0.0 );
		}

		return array(
			$q[0] / $s,
			$q[1] / $s,
			$q[2] / $s,
			WP_MCP_AI_Robotics_Math_Standards::from_radians( $angle, $angle_unit ),
		);
	}

	/**
	 * Elementary rotation about X.
	 *
	 * @param float $a Radians.
	 * @return array
	 */
	public static function rotation_x( $a ) {
		$c = cos( $a );
		$s = sin( $a );

		return array(
			array( 1.0, 0.0, 0.0 ),
			array( 0.0, $c, -$s ),
			array( 0.0, $s, $c ),
		);
	}

	/**
	 * Elementary rotation about Y.
	 *
	 * @param float $a Radians.
	 * @return array
	 */
	public static function rotation_y( $a ) {
		$c = cos( $a );
		$s = sin( $a );

		return array(
			array( $c, 0.0, $s ),
			array( 0.0, 1.0, 0.0 ),
			array( -$s, 0.0, $c ),
		);
	}

	/**
	 * Elementary rotation about Z.
	 *
	 * @param float $a Radians.
	 * @return array
	 */
	public static function rotation_z( $a ) {
		$c = cos( $a );
		$s = sin( $a );

		return array(
			array( $c, -$s, 0.0 ),
			array( $s, $c, 0.0 ),
			array( 0.0, 0.0, 1.0 ),
		);
	}

	/**
	 * Identity transform.
	 *
	 * @return array{rotation: array, translation: array}
	 */
	public static function identity_transform() {
		return array(
			'rotation'    => WP_MCP_AI_Robotics_Math_Standards::identity( 3 ),
			'translation' => array( 0.0, 0.0, 0.0 ),
		);
	}

	/**
	 * Build a transform from a pose-like argument array.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function build_transform( array $args ) {
		if ( isset( $args['rotation'] ) ) {
			$rot = $args['rotation'];
			if ( is_array( $rot ) && isset( $rot['format'] ) ) {
				$q = self::to_quaternion( (string) $rot['format'], isset( $rot['values'] ) ? $rot['values'] : array(), $args );
			} else {
				$q = self::to_quaternion( 'quaternion', $rot, $args );
			}
		} else {
			$q = array( 0.0, 0.0, 0.0, 1.0 );
		}
		if ( is_wp_error( $q ) ) {
			return $q;
		}
		$translation = array( 0.0, 0.0, 0.0 );
		if ( isset( $args['translation'] ) ) {
			$translation = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $args['translation'], 3 );
			if ( is_wp_error( $translation ) ) {
				return $translation;
			}
		}

		return array(
			'rotation'    => self::quaternion_to_matrix( $q ),
			'translation' => $translation,
		);
	}

	/**
	 * Build a transform from a 4×4 matrix.
	 *
	 * @param mixed $matrix Matrix.
	 * @return array|WP_Error
	 */
	public static function transform_from_matrix( $matrix ) {
		$m = WP_MCP_AI_Robotics_Math_Standards::validate_matrix( $matrix );
		if ( is_wp_error( $m ) ) {
			return $m;
		}
		list( $r, $c ) = WP_MCP_AI_Robotics_Math_Standards::dims( $m );
		if ( 4 !== $r || 4 !== $c ) {
			return new WP_Error( 'robo_math_dimension', __( 'Transform matrix must be 4×4.', 'mcp-ai-wpoos-pro' ) );
		}
		$rot = array(
			array( $m[0][0], $m[0][1], $m[0][2] ),
			array( $m[1][0], $m[1][1], $m[1][2] ),
			array( $m[2][0], $m[2][1], $m[2][2] ),
		);
		if ( ! WP_MCP_AI_Robotics_Math_Standards::rotation_is_orthonormal( $rot ) ) {
			return new WP_Error( 'robo_math_invalid_rotation', __( 'Transform rotation block is not orthonormal.', 'mcp-ai-wpoos-pro' ) );
		}

		return array(
			'rotation'    => $rot,
			'translation' => array( $m[0][3], $m[1][3], $m[2][3] ),
		);
	}

	/**
	 * Compose two transforms.
	 *
	 * @param array $a Transform A.
	 * @param array $b Transform B.
	 * @return array
	 */
	public static function compose_transform( array $a, array $b ) {
		$rot  = WP_MCP_AI_Robotics_Math_Standards::matmul( $a['rotation'], $b['rotation'] );
		$rb   = WP_MCP_AI_Robotics_Math_Standards::matvec( $a['rotation'], $b['translation'] );
		$tran = array(
			$rb[0] + $a['translation'][0],
			$rb[1] + $a['translation'][1],
			$rb[2] + $a['translation'][2],
		);

		return array(
			'rotation'    => $rot,
			'translation' => $tran,
		);
	}

	/**
	 * Invert a transform.
	 *
	 * @param array $t Transform.
	 * @return array
	 */
	public static function invert_transform( array $t ) {
		$rt   = WP_MCP_AI_Robotics_Math_Standards::transpose( $t['rotation'] );
		$tinv = WP_MCP_AI_Robotics_Math_Standards::matvec( $rt, $t['translation'] );

		return array(
			'rotation'    => $rt,
			'translation' => array( -$tinv[0], -$tinv[1], -$tinv[2] ),
		);
	}

	/**
	 * Apply a transform to a point.
	 *
	 * @param array $t     Transform.
	 * @param mixed $point Point.
	 * @param array $args  Context.
	 * @return array|WP_Error
	 */
	public static function apply_point( array $t, $point, array $args = array() ) {
		$p = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $point, 3 );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$rp  = WP_MCP_AI_Robotics_Math_Standards::matvec( $t['rotation'], $p );
		$out = array(
			'success'     => true,
			'operation'   => 'apply_point',
			'point'       => array(
				$rp[0] + $t['translation'][0],
				$rp[1] + $t['translation'][1],
				$rp[2] + $t['translation'][2],
			),
			'transform'   => self::format_transform_array( $t ),
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array( 'angle_unit' => isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad' ) ),
		);

		return $out;
	}

	/**
	 * Format a transform result.
	 *
	 * @param array $t    Transform.
	 * @param array $args Context.
	 * @return array
	 */
	private static function format_transform( array $t, array $args ) {
		return array(
			'success'     => true,
			'transform'   => self::format_transform_array( $t ),
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array( 'angle_unit' => isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad' ) ),
		);
	}

	/**
	 * Convert a transform array to its wire format.
	 *
	 * @param array $t Transform.
	 * @return array
	 */
	public static function format_transform_array( array $t ) {
		$mat = array(
			array( $t['rotation'][0][0], $t['rotation'][0][1], $t['rotation'][0][2], $t['translation'][0] ),
			array( $t['rotation'][1][0], $t['rotation'][1][1], $t['rotation'][1][2], $t['translation'][1] ),
			array( $t['rotation'][2][0], $t['rotation'][2][1], $t['rotation'][2][2], $t['translation'][2] ),
			array( 0.0, 0.0, 0.0, 1.0 ),
		);

		return array(
			'rotation'    => $t['rotation'],
			'translation' => $t['translation'],
			'matrix'      => $mat,
		);
	}
}
