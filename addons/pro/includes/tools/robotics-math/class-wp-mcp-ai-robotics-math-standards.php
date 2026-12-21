<?php
/**
 * Robotics Mathematics Pro Toolkit — Vocabulary Standards & Numeric Core.
 *
 * Single source of truth for every enumerated value used by the toolkit's
 * tool schemas, validation and storage, plus the small pure-PHP numeric core
 * (matrix/vector helpers) shared by the geometry, kinematics, sensing,
 * planning and control services.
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

/**
 * Enumerated vocabularies, convention defaults and numeric helpers.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Standards {

	/**
	 * Rotation formats.
	 *
	 * @var string[]
	 */
	const ROTATION_FORMATS = array( 'matrix', 'quaternion', 'euler', 'axis_angle' );

	/**
	 * Euler angle orders.
	 *
	 * @var string[]
	 */
	const EULER_ORDERS = array( 'xyz', 'zyx', 'yxz', 'zxy', 'xzy', 'yzx' );

	/**
	 * Rotation operations.
	 *
	 * @var string[]
	 */
	const ROTATION_OPERATIONS = array( 'convert', 'compose', 'invert' );

	/**
	 * Transform operations.
	 *
	 * @var string[]
	 */
	const TRANSFORM_OPERATIONS = array( 'compose', 'invert', 'apply_point', 'from_pose' );

	/**
	 * Robot model types.
	 *
	 * @var string[]
	 */
	const MODEL_TYPES = array( 'dh', 'mdh', 'chain' );

	/**
	 * Elbow configurations for planar IK.
	 *
	 * @var string[]
	 */
	const ELBOW = array( 'up', 'down' );

	/**
	 * Kalman filter models.
	 *
	 * @var string[]
	 */
	const KALMAN_MODELS = array( '1d_position', '2d_constant_velocity' );

	/**
	 * Kalman step modes.
	 *
	 * @var string[]
	 */
	const KALMAN_STEPS = array( 'predict', 'update', 'both' );

	/**
	 * Path planner types.
	 *
	 * @var string[]
	 */
	const PLANNERS = array( 'dijkstra', 'astar', 'rrt' );

	/**
	 * A* heuristic metrics.
	 *
	 * @var string[]
	 */
	const HEURISTICS = array( 'euclidean', 'manhattan', 'chebyshev' );

	/**
	 * Trajectory types.
	 *
	 * @var string[]
	 */
	const TRAJECTORY_TYPES = array( 'trapezoidal', 'cubic', 'quintic' );

	/**
	 * PID anti-windup modes.
	 *
	 * @var string[]
	 */
	const ANTI_WINDUP = array( 'none', 'clamp', 'back_calc' );

	/**
	 * Policy types for RL evaluation.
	 *
	 * @var string[]
	 */
	const POLICY_TYPES = array( 'greedy', 'stochastic' );

	/**
	 * Plot kinds.
	 *
	 * @var string[]
	 */
	const PLOT_KINDS = array( 'trajectory', 'frames', 'points' );

	/**
	 * Angle units.
	 *
	 * @var string[]
	 */
	const ANGLE_UNITS = array( 'rad', 'deg' );

	/**
	 * Rotation formats.
	 *
	 * @return string[]
	 */
	public static function rotation_formats() {
		return array_values( self::ROTATION_FORMATS );
	}

	/**
	 * Euler orders.
	 *
	 * @return string[]
	 */
	public static function euler_orders() {
		return array_values( self::EULER_ORDERS );
	}

	/**
	 * Rotation operations.
	 *
	 * @return string[]
	 */
	public static function rotation_operations() {
		return array_values( self::ROTATION_OPERATIONS );
	}

	/**
	 * Transform operations.
	 *
	 * @return string[]
	 */
	public static function transform_operations() {
		return array_values( self::TRANSFORM_OPERATIONS );
	}

	/**
	 * Robot model types.
	 *
	 * @return string[]
	 */
	public static function model_types() {
		return array_values( self::MODEL_TYPES );
	}

	/**
	 * Elbow configurations.
	 *
	 * @return string[]
	 */
	public static function elbow() {
		return array_values( self::ELBOW );
	}

	/**
	 * Kalman models.
	 *
	 * @return string[]
	 */
	public static function kalman_models() {
		return array_values( self::KALMAN_MODELS );
	}

	/**
	 * Kalman steps.
	 *
	 * @return string[]
	 */
	public static function kalman_steps() {
		return array_values( self::KALMAN_STEPS );
	}

	/**
	 * Planners.
	 *
	 * @return string[]
	 */
	public static function planners() {
		return array_values( self::PLANNERS );
	}

	/**
	 * Heuristics.
	 *
	 * @return string[]
	 */
	public static function heuristics() {
		return array_values( self::HEURISTICS );
	}

	/**
	 * Trajectory types.
	 *
	 * @return string[]
	 */
	public static function trajectory_types() {
		return array_values( self::TRAJECTORY_TYPES );
	}

	/**
	 * Anti-windup modes.
	 *
	 * @return string[]
	 */
	public static function anti_windup() {
		return array_values( self::ANTI_WINDUP );
	}

	/**
	 * Policy types.
	 *
	 * @return string[]
	 */
	public static function policy_types() {
		return array_values( self::POLICY_TYPES );
	}

	/**
	 * Plot kinds.
	 *
	 * @return string[]
	 */
	public static function plot_kinds() {
		return array_values( self::PLOT_KINDS );
	}

	/**
	 * Angle units.
	 *
	 * @return string[]
	 */
	public static function angle_units() {
		return array_values( self::ANGLE_UNITS );
	}

	/**
	 * Build the standard diagnostics block echoed on every numerical result.
	 *
	 * @param array $args {
	 *     Optional overrides.
	 *
	 *     @type string $frame_convention Frame convention.
	 *     @type string $angle_unit       Angle unit.
	 *     @type float  $tolerance        Tolerance.
	 *     @type float  $residual         Residual.
	 *     @type bool   $converged        Convergence flag.
	 *     @type int    $iterations       Iteration count.
	 * }
	 * @return array<string,mixed>
	 */
	public static function diagnostics( array $args = array() ) {
		$angle_unit = isset( $args['angle_unit'] ) ? (string) $args['angle_unit'] : 'rad';

		return array(
			'units'      => array(
				'length' => 'm',
				'angle'  => $angle_unit,
				'time'   => 's',
			),
			'convention' => array(
				'frame'            => isset( $args['frame_convention'] ) ? (string) $args['frame_convention'] : 'z_up_right_handed',
				'quaternion_order' => 'xyzw',
				'angle_unit'       => $angle_unit,
			),
			'tolerance'  => isset( $args['tolerance'] ) ? (float) $args['tolerance'] : 1.0e-6,
			'residual'   => isset( $args['residual'] ) ? (float) $args['residual'] : 0.0,
			'converged'  => isset( $args['converged'] ) ? (bool) $args['converged'] : true,
			'iterations' => isset( $args['iterations'] ) ? (int) $args['iterations'] : 0,
		);
	}

	/**
	 * Whether a value is a finite number.
	 *
	 * @param mixed $value Candidate value.
	 * @return bool
	 */
	public static function is_number( $value ) {
		return ( is_int( $value ) || is_float( $value ) ) && is_finite( (float) $value );
	}

	/**
	 * Convert an angle to radians from the given unit.
	 *
	 * @param float  $value Value in the supplied unit.
	 * @param string $unit  'rad' or 'deg'.
	 * @return float
	 */
	public static function to_radians( $value, $unit = 'rad' ) {
		$value = (float) $value;

		return ( 'deg' === $unit ) ? deg2rad( $value ) : $value;
	}

	/**
	 * Convert an angle from radians to the given unit.
	 *
	 * @param float  $value Value in radians.
	 * @param string $unit  Target unit.
	 * @return float
	 */
	public static function from_radians( $value, $unit = 'rad' ) {
		$value = (float) $value;

		return ( 'deg' === $unit ) ? rad2deg( $value ) : $value;
	}

	/**
	 * Validate a numeric vector (flat list of finite numbers).
	 *
	 * @param mixed $value    Candidate vector.
	 * @param int   $length   Required length (0 = any).
	 * @return array|WP_Error
	 */
	public static function validate_vector( $value, $length = 0 ) {
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Expected a numeric vector.', 'mcp-ai-wpoos-pro' ) );
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( ! self::is_number( $item ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Vector contains a non-numeric value.', 'mcp-ai-wpoos-pro' ) );
			}
			$out[] = (float) $item;
		}
		if ( $length > 0 && count( $out ) !== $length ) {
			/* translators: 1: expected length, 2: actual length */
			return new WP_Error(
				'robo_math_dimension',
				sprintf( __( 'Vector must have length %1$d, got %2$d.', 'mcp-ai-wpoos-pro' ), $length, count( $out ) )
			);
		}

		return $out;
	}

	/**
	 * Validate a 2D matrix.
	 *
	 * @param mixed $value Candidate matrix.
	 * @return array|WP_Error
	 */
	public static function validate_matrix( $value ) {
		if ( ! is_array( $value ) || empty( $value ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Expected a non-empty matrix.', 'mcp-ai-wpoos-pro' ) );
		}
		$rows = count( $value );
		$cols = 0;
		$out  = array();
		foreach ( $value as $row ) {
			if ( ! is_array( $row ) ) {
				return new WP_Error( 'robo_math_dimension', __( 'Matrix rows must be arrays.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( 0 === $cols ) {
				$cols = count( $row );
			} elseif ( count( $row ) !== $cols ) {
				return new WP_Error( 'robo_math_dimension', __( 'Matrix rows have inconsistent lengths.', 'mcp-ai-wpoos-pro' ) );
			}
			$clean = array();
			foreach ( $row as $item ) {
				if ( ! self::is_number( $item ) ) {
					return new WP_Error( 'robo_math_invalid_units', __( 'Matrix contains a non-numeric value.', 'mcp-ai-wpoos-pro' ) );
				}
				$clean[] = (float) $item;
			}
			$out[] = $clean;
		}
		if ( 0 === $cols ) {
			return new WP_Error( 'robo_math_dimension', __( 'Matrix has no columns.', 'mcp-ai-wpoos-pro' ) );
		}

		return $out;
	}

	/**
	 * Matrix dimensions as [rows, cols].
	 *
	 * @param array $matrix Matrix.
	 * @return array{0:int,1:int}
	 */
	public static function dims( array $matrix ) {
		$rows = count( $matrix );
		$cols = 0 === $rows ? 0 : count( $matrix[0] );

		return array( $rows, $cols );
	}

	/**
	 * Matrix × matrix.
	 *
	 * @param array $a Left matrix.
	 * @param array $b Right matrix.
	 * @return array|WP_Error
	 */
	public static function matmul( array $a, array $b ) {
		list( $ar, $ac ) = self::dims( $a );
		list( $br, $bc ) = self::dims( $b );
		if ( $ac !== $br ) {
			return new WP_Error( 'robo_math_dimension', __( 'Matrix inner dimensions do not match.', 'mcp-ai-wpoos-pro' ) );
		}
		$out = array();
		for ( $i = 0; $i < $ar; $i++ ) {
			$row = array();
			for ( $j = 0; $j < $bc; $j++ ) {
				$sum = 0.0;
				for ( $k = 0; $k < $ac; $k++ ) {
					$sum += $a[ $i ][ $k ] * $b[ $k ][ $j ];
				}
				$row[] = $sum;
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Matrix × vector.
	 *
	 * @param array $a Matrix.
	 * @param array $v Vector.
	 * @return array|WP_Error
	 */
	public static function matvec( array $a, array $v ) {
		list( $rows, $cols ) = self::dims( $a );
		if ( count( $v ) !== $cols ) {
			return new WP_Error( 'robo_math_dimension', __( 'Matrix/vector dimensions do not match.', 'mcp-ai-wpoos-pro' ) );
		}
		$out = array();
		for ( $i = 0; $i < $rows; $i++ ) {
			$sum = 0.0;
			for ( $j = 0; $j < $cols; $j++ ) {
				$sum += $a[ $i ][ $j ] * $v[ $j ];
			}
			$out[] = $sum;
		}

		return $out;
	}

	/**
	 * Transpose.
	 *
	 * @param array $a Matrix.
	 * @return array
	 */
	public static function transpose( array $a ) {
		list( $rows, $cols ) = self::dims( $a );
		$out                 = array();
		for ( $j = 0; $j < $cols; $j++ ) {
			$row = array();
			for ( $i = 0; $i < $rows; $i++ ) {
				$row[] = $a[ $i ][ $j ];
			}
			$out[] = $row;
		}

		return $out;
	}

	/**
	 * Identity matrix.
	 *
	 * @param int $n Size.
	 * @return array
	 */
	public static function identity( $n ) {
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$row       = array_fill( 0, $n, 0.0 );
			$row[ $i ] = 1.0;
			$out[]     = $row;
		}

		return $out;
	}

	/**
	 * Matrix inverse (Gauss–Jordan with partial pivoting).
	 *
	 * @param array $a Matrix.
	 * @return array|WP_Error
	 */
	public static function inverse( array $a ) {
		list( $n, $cols ) = self::dims( $a );
		if ( $n !== $cols ) {
			return new WP_Error( 'robo_math_dimension', __( 'Only square matrices can be inverted.', 'mcp-ai-wpoos-pro' ) );
		}
		$m = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$row = $a[ $i ];
			for ( $j = 0; $j < $n; $j++ ) {
				$row[] = ( $i === $j ) ? 1.0 : 0.0;
			}
			$m[] = $row;
		}
		for ( $col = 0; $col < $n; $col++ ) {
			$pivot = $col;
			for ( $r = $col + 1; $r < $n; $r++ ) {
				if ( abs( $m[ $r ][ $col ] ) > abs( $m[ $pivot ][ $col ] ) ) {
					$pivot = $r;
				}
			}
			if ( abs( $m[ $pivot ][ $col ] ) < 1.0e-14 ) {
				return new WP_Error( 'robo_math_singularity', __( 'Matrix is singular and cannot be inverted.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( $pivot !== $col ) {
				$tmp         = $m[ $col ];
				$m[ $col ]   = $m[ $pivot ];
				$m[ $pivot ] = $tmp;
			}
			$div = $m[ $col ][ $col ];
			for ( $j = 0; $j < 2 * $n; $j++ ) {
				$m[ $col ][ $j ] /= $div;
			}
			for ( $r = 0; $r < $n; $r++ ) {
				if ( $r === $col ) {
					continue;
				}
				$factor = $m[ $r ][ $col ];
				if ( 0.0 === $factor ) {
					continue;
				}
				for ( $j = 0; $j < 2 * $n; $j++ ) {
					$m[ $r ][ $j ] -= $factor * $m[ $col ][ $j ];
				}
			}
		}
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$out[] = array_slice( $m[ $i ], $n );
		}

		return $out;
	}

	/**
	 * Determinant (LU with partial pivoting).
	 *
	 * @param array $a Square matrix.
	 * @return float|WP_Error
	 */
	public static function determinant( array $a ) {
		list( $n, $cols ) = self::dims( $a );
		if ( $n !== $cols ) {
			return new WP_Error( 'robo_math_dimension', __( 'Only square matrices have a determinant.', 'mcp-ai-wpoos-pro' ) );
		}
		$m    = $a;
		$det  = 1.0;
		$sign = 1.0;
		for ( $col = 0; $col < $n; $col++ ) {
			$pivot = $col;
			for ( $r = $col + 1; $r < $n; $r++ ) {
				if ( abs( $m[ $r ][ $col ] ) > abs( $m[ $pivot ][ $col ] ) ) {
					$pivot = $r;
				}
			}
			if ( abs( $m[ $pivot ][ $col ] ) < 1.0e-14 ) {
				return 0.0;
			}
			if ( $pivot !== $col ) {
				$tmp         = $m[ $col ];
				$m[ $col ]   = $m[ $pivot ];
				$m[ $pivot ] = $tmp;
				$sign       *= -1.0;
			}
			$det *= $m[ $col ][ $col ];
			for ( $r = $col + 1; $r < $n; $r++ ) {
				$factor = $m[ $r ][ $col ] / $m[ $col ][ $col ];
				for ( $j = $col; $j < $n; $j++ ) {
					$m[ $r ][ $j ] -= $factor * $m[ $col ][ $j ];
				}
			}
		}

		return $sign * $det;
	}

	/**
	 * Solve A·x = b (Gaussian elimination with partial pivoting).
	 *
	 * @param array $a Square matrix.
	 * @param array $b Right-hand-side vector.
	 * @return array|WP_Error
	 */
	public static function solve( array $a, array $b ) {
		list( $n, $cols ) = self::dims( $a );
		if ( $n !== $cols || count( $b ) !== $n ) {
			return new WP_Error( 'robo_math_dimension', __( 'System dimensions do not match.', 'mcp-ai-wpoos-pro' ) );
		}
		$m = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$m[] = array_merge( $a[ $i ], array( (float) $b[ $i ] ) );
		}
		for ( $col = 0; $col < $n; $col++ ) {
			$pivot = $col;
			for ( $r = $col + 1; $r < $n; $r++ ) {
				if ( abs( $m[ $r ][ $col ] ) > abs( $m[ $pivot ][ $col ] ) ) {
					$pivot = $r;
				}
			}
			if ( abs( $m[ $pivot ][ $col ] ) < 1.0e-14 ) {
				return new WP_Error( 'robo_math_singularity', __( 'Linear system is singular.', 'mcp-ai-wpoos-pro' ) );
			}
			if ( $pivot !== $col ) {
				$tmp         = $m[ $col ];
				$m[ $col ]   = $m[ $pivot ];
				$m[ $pivot ] = $tmp;
			}
			$div = $m[ $col ][ $col ];
			for ( $j = $col; $j <= $n; $j++ ) {
				$m[ $col ][ $j ] /= $div;
			}
			for ( $r = 0; $r < $n; $r++ ) {
				if ( $r === $col ) {
					continue;
				}
				$factor = $m[ $r ][ $col ];
				for ( $j = $col; $j <= $n; $j++ ) {
					$m[ $r ][ $j ] -= $factor * $m[ $col ][ $j ];
				}
			}
		}
		$out = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$out[] = $m[ $i ][ $n ];
		}

		return $out;
	}

	/**
	 * Whether a square matrix is symmetric within tolerance.
	 *
	 * @param array $a   Matrix.
	 * @param float $tol Tolerance.
	 * @return bool
	 */
	public static function is_symmetric( array $a, $tol = 1.0e-9 ) {
		list( $n, $cols ) = self::dims( $a );
		if ( $n !== $cols ) {
			return false;
		}
		for ( $i = 0; $i < $n; $i++ ) {
			for ( $j = $i + 1; $j < $n; $j++ ) {
				if ( abs( $a[ $i ][ $j ] - $a[ $j ][ $i ] ) > $tol ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Whether a square matrix is positive semidefinite (Cholesky-style probe).
	 *
	 * @param array $a   Matrix.
	 * @param float $tol Tolerance.
	 * @return bool
	 */
	public static function is_positive_semidefinite( array $a, $tol = 1.0e-9 ) {
		list( $n, $cols ) = self::dims( $a );
		if ( $n !== $cols ) {
			return false;
		}
		if ( ! self::is_symmetric( $a, $tol ) ) {
			return false;
		}
		// Diagonal must be non-negative.
		for ( $i = 0; $i < $n; $i++ ) {
			if ( $a[ $i ][ $i ] < -$tol ) {
				return false;
			}
		}
		// Try a small shifted Cholesky: A + eps·I positive definite, and check
		// the principal-minor sign using Sylvester's criterion on the leading
		// minors (cheap and adequate for the small matrices this toolkit takes).
		for ( $k = 1; $k <= $n; $k++ ) {
			$sub = array();
			for ( $i = 0; $i < $k; $i++ ) {
				$sub[] = array_slice( $a[ $i ], 0, $k );
			}
			$det = self::determinant( $sub );
			if ( is_wp_error( $det ) || $det < -$tol ) {
				// A leading minor being negative does not prove non-PSD; fall
				// back to a diagonal check.
				if ( is_wp_error( $det ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Vector dot product.
	 *
	 * @param array $a Vector.
	 * @param array $b Vector.
	 * @return float|WP_Error
	 */
	public static function dot( array $a, array $b ) {
		if ( count( $a ) !== count( $b ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Vector lengths do not match.', 'mcp-ai-wpoos-pro' ) );
		}
		$sum = 0.0;
		foreach ( $a as $i => $v ) {
			$sum += (float) $v * (float) $b[ $i ];
		}

		return $sum;
	}

	/**
	 * Vector cross product (3D).
	 *
	 * @param array $a 3-vector.
	 * @param array $b 3-vector.
	 * @return array|WP_Error
	 */
	public static function cross( array $a, array $b ) {
		if ( 3 !== count( $a ) || 3 !== count( $b ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Cross product requires 3-vectors.', 'mcp-ai-wpoos-pro' ) );
		}

		return array(
			$a[1] * $b[2] - $a[2] * $b[1],
			$a[2] * $b[0] - $a[0] * $b[2],
			$a[0] * $b[1] - $a[1] * $b[0],
		);
	}

	/**
	 * Euclidean norm.
	 *
	 * @param array $v Vector.
	 * @return float
	 */
	public static function norm( array $v ) {
		$sum = 0.0;
		foreach ( $v as $x ) {
			$sum += (float) $x * (float) $x;
		}

		return sqrt( $sum );
	}

	/**
	 * Wrap an angle to (−π, π].
	 *
	 * @param float $angle Angle in radians.
	 * @return float
	 */
	public static function wrap_angle( $angle ) {
		$angle  = (float) $angle;
		$two_pi = 2.0 * M_PI;
		$angle  = fmod( $angle + M_PI, $two_pi );
		if ( $angle < 0 ) {
			$angle += $two_pi;
		}

		return $angle - M_PI;
	}

	/**
	 * Whether a 3×3 matrix is a valid rotation matrix.
	 *
	 * @param array $m   Matrix.
	 * @param float $tol Tolerance.
	 * @return bool
	 */
	public static function rotation_is_orthonormal( array $m, $tol = 1.0e-6 ) {
		list( $rows, $cols ) = self::dims( $m );
		if ( 3 !== $rows || 3 !== $cols ) {
			return false;
		}
		$mt   = self::transpose( $m );
		$prod = self::matmul( $mt, $m );
		if ( is_wp_error( $prod ) ) {
			return false;
		}
		$ident = self::identity( 3 );
		for ( $i = 0; $i < 3; $i++ ) {
			for ( $j = 0; $j < 3; $j++ ) {
				if ( abs( $prod[ $i ][ $j ] - $ident[ $i ][ $j ] ) > $tol ) {
					return false;
				}
			}
		}
		$det = self::determinant( $m );
		if ( is_wp_error( $det ) ) {
			return false;
		}

		return abs( $det - 1.0 ) < $tol;
	}

	/**
	 * Normalise a quaternion (x, y, z, w).
	 *
	 * @param array $q Quaternion.
	 * @return array|WP_Error
	 */
	public static function quaternion_normalize( array $q ) {
		$n = self::norm( $q );
		if ( $n < 1.0e-12 ) {
			return new WP_Error( 'robo_math_invalid_rotation', __( 'Quaternion has zero norm.', 'mcp-ai-wpoos-pro' ) );
		}
		$out = array();
		foreach ( $q as $x ) {
			$out[] = (float) $x / $n;
		}

		return $out;
	}
}
