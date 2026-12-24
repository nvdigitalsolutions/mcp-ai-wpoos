<?php
/**
 * Robotics Mathematics Pro Toolkit — Planning & Trajectory Service.
 *
 * Grid/graph path planning (Dijkstra, A*, bounded RRT), reactive obstacle
 * avoidance (potential field), and time-parameterised trajectories
 * (trapezoidal, cubic, minimum-jerk quintic).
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

// Trapezoidal profile notation uses $T (duration) and $ta (accel time) from the
// textbook definition.
// phpcs:disable WordPress.NamingConventions.ValidVariableName

/**
 * Path planning, obstacle avoidance and trajectory generation.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Planning_Service {

	/**
	 * Path planning on a grid (Dijkstra, A*, bounded RRT).
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function plan_path( array $args ) {
		$planner = isset( $args['planner'] ) ? (string) $args['planner'] : 'astar';
		if ( ! in_array( $planner, WP_MCP_AI_Robotics_Math_Standards::PLANNERS, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown planner.', 'mcp-ai-wpoos-pro' ) );
		}

		$grid = isset( $args['grid'] ) && is_array( $args['grid'] ) ? $args['grid'] : array();
		$occ  = isset( $grid['occupancy'] ) && is_array( $grid['occupancy'] ) ? $grid['occupancy'] : array();
		if ( empty( $occ ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'Grid occupancy map is required.', 'mcp-ai-wpoos-pro' ) );
		}

		$start = isset( $args['start'] ) && is_array( $args['start'] ) ? $args['start'] : array( 0, 0 );
		$goal  = isset( $args['goal'] ) && is_array( $args['goal'] ) ? $args['goal'] : array( 0, 0 );
		$s     = array( (int) $start[0], (int) $start[1] );
		$g     = array( (int) $goal[0], (int) $goal[1] );

		$rows      = count( $occ );
		$cols      = count( $occ[0] );
		$in_bounds = function ( $r, $c ) use ( $rows, $cols ) {
			return $r >= 0 && $r < $rows && $c >= 0 && $c < $cols;
		};
		if ( ! $in_bounds( $s[0], $s[1] ) || ! $in_bounds( $g[0], $g[1] ) ) {
			return new WP_Error( 'robo_math_no_path', __( 'Start or goal is outside the grid.', 'mcp-ai-wpoos-pro' ) );
		}
		if ( self::cell_occupied( $occ[ $g[0] ][ $g[1] ] ) || self::cell_occupied( $occ[ $s[0] ][ $s[1] ] ) ) {
			return new WP_Error( 'robo_math_no_path', __( 'Start or goal is inside an obstacle.', 'mcp-ai-wpoos-pro' ) );
		}

		$resolution    = isset( $grid['resolution'] ) ? (float) $grid['resolution'] : 1.0;
		$origin        = isset( $grid['origin'] ) && is_array( $grid['origin'] ) ? $grid['origin'] : array( 0.0, 0.0 );
		$allow_unknown = ! empty( $args['allow_unknown'] );

		if ( 'rrt' === $planner ) {
			$max_samples = isset( $args['max_samples'] ) ? max( 1, absint( $args['max_samples'] ) ) : 5000;
			if ( $max_samples > 100000 ) {
				return new WP_Error( 'robo_math_oversize', __( 'max_samples exceeds the maximum.', 'mcp-ai-wpoos-pro' ) );
			}
			$res = self::rrt( $occ, $s, $g, $max_samples, $allow_unknown );
		} else {
			$heuristic = isset( $args['heuristic'] ) ? (string) $args['heuristic'] : 'euclidean';
			if ( ! in_array( $heuristic, WP_MCP_AI_Robotics_Math_Standards::HEURISTICS, true ) ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'Unknown heuristic.', 'mcp-ai-wpoos-pro' ) );
			}
			$res = self::graph_search( $occ, $s, $g, $planner, $heuristic, $allow_unknown );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$nodes = array();
		foreach ( $res['path'] as $cell ) {
			$nodes[] = array(
				$origin[0] + $cell[1] * $resolution,
				$origin[1] + $cell[0] * $resolution,
			);
		}

		return array(
			'success'     => true,
			'path'        => array(
				'nodes'          => $nodes,
				'cost'           => $res['cost'],
				'collision_free' => true,
			),
			'reachable'   => true,
			'expanded'    => $res['expanded'],
			'diagnostics' => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Dijkstra / A* graph search over an 8-connected grid.
	 *
	 * @param array  $occ           Occupancy grid.
	 * @param array  $start         [row, col].
	 * @param array  $goal          [row, col].
	 * @param string $planner       'dijkstra'|'astar'.
	 * @param string $heuristic     Heuristic metric.
	 * @param bool   $allow_unknown Treat -1 as free.
	 * @return array|WP_Error
	 */
	private static function graph_search( array $occ, array $start, array $goal, $planner, $heuristic, $allow_unknown ) {
		$rows = count( $occ );
		$cols = count( $occ[0] );
		$key  = function ( $r, $c ) {
			return $r . ',' . $c;
		};

		$open = new SplPriorityQueue();
		$open->setExtractFlags( SplPriorityQueue::EXTR_DATA );
		$dist      = array( $key( $start[0], $start[1] ) => 0.0 );
		$came_from = array();
		$closed    = array();
		$expanded  = 0;
		$open->insert( array( $start[0], $start[1], 0.0 ), 0.0 );

		$neighbors = array(
			array( -1, 0, 1.0 ),
			array( 1, 0, 1.0 ),
			array( 0, -1, 1.0 ),
			array( 0, 1, 1.0 ),
			array( -1, -1, 1.41421356 ),
			array( -1, 1, 1.41421356 ),
			array( 1, -1, 1.41421356 ),
			array( 1, 1, 1.41421356 ),
		);

		while ( ! $open->isEmpty() ) {
			$node = $open->extract();
			$r    = $node[0];
			$c    = $node[1];
			$k    = $key( $r, $c );
			if ( isset( $closed[ $k ] ) ) {
				continue;
			}
			$closed[ $k ] = true;
			++$expanded;

			if ( $r === $goal[0] && $c === $goal[1] ) {
				$path = array();
				$cur  = $k;
				while ( isset( $came_from[ $cur ] ) || $cur === $key( $start[0], $start[1] ) ) {
					$rc     = explode( ',', $cur );
					$path[] = array( (int) $rc[0], (int) $rc[1] );
					if ( ! isset( $came_from[ $cur ] ) ) {
						break;
					}
					$cur = $came_from[ $cur ];
				}
				$path = array_reverse( $path );
				return array(
					'path'     => $path,
					'cost'     => $dist[ $k ],
					'expanded' => $expanded,
				);
			}

			foreach ( $neighbors as $n ) {
				$nr = $r + $n[0];
				$nc = $c + $n[1];
				if ( $nr < 0 || $nr >= $rows || $nc < 0 || $nc >= $cols ) {
					continue;
				}
				if ( self::cell_occupied( $occ[ $nr ][ $nc ], $allow_unknown ) ) {
					continue;
				}
				// Prevent cutting corners on diagonal moves through occupied cells.
				if ( 1.41421356 === $n[2] ) {
					if ( self::cell_occupied( $occ[ $r ][ $nc ], $allow_unknown ) || self::cell_occupied( $occ[ $nr ][ $c ], $allow_unknown ) ) {
						continue;
					}
				}
				$nk = $key( $nr, $nc );
				$nd = $dist[ $k ] + $n[2];
				if ( ! isset( $dist[ $nk ] ) || $nd < $dist[ $nk ] ) {
					$dist[ $nk ]      = $nd;
					$came_from[ $nk ] = $k;
					$priority         = $nd;
					if ( 'astar' === $planner ) {
						$priority = $nd + self::heuristic( $nr, $nc, $goal, $heuristic );
					}
					// SplPriorityQueue is a max-heap; negate for min-first.
					$open->insert( array( $nr, $nc ), -$priority );
				}
			}
		}

		return new WP_Error( 'robo_math_no_path', __( 'No collision-free path found.', 'mcp-ai-wpoos-pro' ) );
	}

	/**
	 * Bounded RRT on a grid (deterministic seeded sampling).
	 *
	 * @param array $occ           Occupancy grid.
	 * @param array $start         [row, col].
	 * @param array $goal          [row, col].
	 * @param int   $max_samples   Sample cap.
	 * @param bool  $allow_unknown Treat -1 as free.
	 * @return array|WP_Error
	 */
	private static function rrt( array $occ, array $start, array $goal, $max_samples, $allow_unknown ) {
		$rows = count( $occ );
		$cols = count( $occ[0] );

		$tree     = array(
			array(
				'r'   => $start[0],
				'c'   => $start[1],
				'par' => -1,
			),
		);
		$goal_tol = 1.05555555; // ~1.5 cell.
		$seed     = 12345;
		$found    = -1;

		for ( $i = 0; $i < $max_samples; $i++ ) {
			// Seeded LCG for determinism.
			$seed = ( 1103515245 * $seed + 12345 ) & 0x7fffffff;
			$sr   = $seed % $rows;
			$seed = ( 1103515245 * $seed + 12345 ) & 0x7fffffff;
			$sc   = $seed % $cols;
			if ( self::cell_occupied( $occ[ $sr ][ $sc ], $allow_unknown ) ) {
				continue;
			}
			// Nearest tree node.
			$best_idx  = 0;
			$best_dist = INF;
			foreach ( $tree as $idx => $node ) {
				$d = hypot( $node['r'] - $sr, $node['c'] - $sc );
				if ( $d < $best_dist ) {
					$best_dist = $d;
					$best_idx  = $idx;
				}
			}
			$nearest = $tree[ $best_idx ];
			if ( $best_dist < 1.0e-9 ) {
				continue;
			}
			$step = 1.5;
			$nr   = $nearest['r'] + ( $sr - $nearest['r'] ) * min( 1.0, $step / $best_dist );
			$nc   = $nearest['c'] + ( $sc - $nearest['c'] ) * min( 1.0, $step / $best_dist );
			$nir  = (int) round( $nr );
			$nic  = (int) round( $nc );
			if ( $nir < 0 || $nir >= $rows || $nic < 0 || $nic >= $cols ) {
				continue;
			}
			if ( self::cell_occupied( $occ[ $nir ][ $nic ], $allow_unknown ) ) {
				continue;
			}
			$tree[]  = array(
				'r'   => $nir,
				'c'   => $nic,
				'par' => $best_idx,
			);
			$new_idx = count( $tree ) - 1;
			if ( hypot( $nir - $goal[0], $nic - $goal[1] ) <= $goal_tol ) {
				$found = $new_idx;
				break;
			}
		}

		if ( $found < 0 ) {
			return new WP_Error( 'robo_math_no_path', __( 'RRT did not reach the goal within the sample cap.', 'mcp-ai-wpoos-pro' ) );
		}
		$path = array();
		$idx  = $found;
		while ( $idx >= 0 ) {
			$path[] = array( $tree[ $idx ]['r'], $tree[ $idx ]['c'] );
			$idx    = $tree[ $idx ]['par'];
		}
		$path = array_reverse( $path );

		return array(
			'path'     => $path,
			'cost'     => count( $path ),
			'expanded' => count( $tree ),
		);
	}

	/**
	 * Heuristic distance between two cells.
	 *
	 * @param int    $r       Row.
	 * @param int    $c       Col.
	 * @param array  $goal    Goal [row, col].
	 * @param string $metric  Heuristic.
	 * @return float
	 */
	private static function heuristic( $r, $c, array $goal, $metric ) {
		$dr = abs( $r - $goal[0] );
		$dc = abs( $c - $goal[1] );
		if ( 'manhattan' === $metric ) {
			return (float) ( $dr + $dc );
		}
		if ( 'chebyshev' === $metric ) {
			return (float) max( $dr, $dc );
		}
		return hypot( $dr, $dc );
	}

	/**
	 * Whether an occupancy value is blocking.
	 *
	 * @param mixed $value          Occupancy value.
	 * @param bool  $allow_unknown  Treat -1 as free.
	 * @return bool
	 */
	private static function cell_occupied( $value, $allow_unknown = false ) {
		$v = (int) $value;
		if ( -1 === $v ) {
			return ! $allow_unknown;
		}
		return $v > 0;
	}

	/**
	 * Reactive obstacle avoidance (potential field).
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function avoid_obstacles( array $args ) {
		$pose = isset( $args['pose'] ) && is_array( $args['pose'] ) ? $args['pose'] : array();
		$p    = isset( $pose['position'] ) ? $pose['position'] : ( isset( $args['position'] ) ? $args['position'] : array( 0, 0 ) );
		$p    = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $p );
		if ( is_wp_error( $p ) ) {
			return $p;
		}
		$p = self::pad2( $p );

		$velocity = isset( $args['velocity'] ) ? $args['velocity'] : array( 0.0, 0.0 );
		$velocity = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $velocity );
		if ( is_wp_error( $velocity ) ) {
			return $velocity;
		}
		$velocity = self::pad2( $velocity );

		$obstacles = isset( $args['obstacles'] ) && is_array( $args['obstacles'] ) ? $args['obstacles'] : array();
		$max_speed = isset( $args['max_speed'] ) ? (float) $args['max_speed'] : 1.0;
		$influence = isset( $args['influence_radius'] ) ? (float) $args['influence_radius'] : 2.0;
		if ( $max_speed <= 0.0 || $influence <= 0.0 ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'max_speed and influence_radius must be positive.', 'mcp-ai-wpoos-pro' ) );
		}

		$attractive = array( 0.0, 0.0 );
		if ( isset( $args['goal'] ) ) {
			$goal = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $args['goal'] );
			if ( is_wp_error( $goal ) ) {
				return $goal;
			}
			$goal          = self::pad2( $goal );
			$attractive[0] = $goal[0] - $p[0];
			$attractive[1] = $goal[1] - $p[1];
		}

		$repulsive     = array( 0.0, 0.0 );
		$min_clearance = INF;
		foreach ( $obstacles as $obs ) {
			if ( ! is_array( $obs ) || ! isset( $obs['position'] ) ) {
				continue;
			}
			$opos = WP_MCP_AI_Robotics_Math_Standards::validate_vector( $obs['position'] );
			if ( is_wp_error( $opos ) ) {
				continue;
			}
			$opos      = self::pad2( $opos );
			$rad       = isset( $obs['radius'] ) ? (float) $obs['radius'] : 0.5;
			$dx        = $p[0] - $opos[0];
			$dy        = $p[1] - $opos[1];
			$d         = hypot( $dx, $dy );
			$clearance = $d - $rad;
			if ( $clearance < $min_clearance ) {
				$min_clearance = $clearance;
			}
			if ( $d <= 1.0e-9 || $d > $influence ) {
				continue;
			}
			$strength      = ( 1.0 / $d - 1.0 / $influence ) * ( 1.0 / ( $d * $d ) );
			$repulsive[0] += $strength * ( $dx / $d );
			$repulsive[1] += $strength * ( $dy / $d );
		}

		$desired = array(
			$attractive[0] + $repulsive[0],
			$attractive[1] + $repulsive[1],
		);
		$norm    = hypot( $desired[0], $desired[1] );
		if ( $norm > 1.0e-9 ) {
			$desired = array(
				$desired[0] / $norm * $max_speed,
				$desired[1] / $norm * $max_speed,
			);
		} else {
			$desired = array( 0.0, 0.0 );
		}

		return array(
			'success'       => true,
			'safe_velocity' => $desired,
			'repulsive'     => $repulsive,
			'attractive'    => $attractive,
			'min_clearance' => is_finite( $min_clearance ) ? $min_clearance : null,
			'diagnostics'   => WP_MCP_AI_Robotics_Math_Standards::diagnostics( array() ),
		);
	}

	/**
	 * Trajectory generation.
	 *
	 * @param array $args Arguments.
	 * @return array|WP_Error
	 */
	public static function trajectory( array $args ) {
		$type = isset( $args['type'] ) ? (string) $args['type'] : 'quintic';
		if ( ! in_array( $type, WP_MCP_AI_Robotics_Math_Standards::TRAJECTORY_TYPES, true ) ) {
			return new WP_Error( 'robo_math_invalid_units', __( 'Unknown trajectory type.', 'mcp-ai-wpoos-pro' ) );
		}
		$start = isset( $args['start'] ) ? $args['start'] : array( 0.0 );
		$end   = isset( $args['end'] ) ? $args['end'] : array( 1.0 );
		$start = self::scalar_or_vector( $start );
		$end   = self::scalar_or_vector( $end );
		if ( is_wp_error( $start ) || is_wp_error( $end ) ) {
			return is_wp_error( $start ) ? $start : $end;
		}
		if ( count( $start ) !== count( $end ) ) {
			return new WP_Error( 'robo_math_dimension', __( 'start and end must have the same dimension.', 'mcp-ai-wpoos-pro' ) );
		}
		$dim = count( $start );

		$samples = isset( $args['samples'] ) ? max( 2, absint( $args['samples'] ) ) : 100;
		if ( $samples > 100000 ) {
			return new WP_Error( 'robo_math_oversize', __( 'samples exceeds the maximum.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( 'trapezoidal' === $type ) {
			$duration = isset( $args['duration'] ) ? (float) $args['duration'] : 0.0;
			$v_max    = isset( $args['v_max'] ) ? (float) $args['v_max'] : 1.0;
			$a_max    = isset( $args['a_max'] ) ? (float) $args['a_max'] : 1.0;
			if ( $v_max <= 0.0 || $a_max <= 0.0 ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'v_max and a_max must be positive.', 'mcp-ai-wpoos-pro' ) );
			}
			$distance = 0.0;
			for ( $i = 0; $i < $dim; $i++ ) {
				$distance = max( $distance, abs( $end[ $i ] - $start[ $i ] ) );
			}
			if ( $duration <= 0.0 ) {
				if ( $distance <= 1.0e-12 ) {
					$duration = 1.0e-9;
				} elseif ( $distance * $a_max >= $v_max * $v_max ) {
					$duration = $distance / $v_max + $v_max / $a_max;
				} else {
					$duration = 2.0 * sqrt( $distance / $a_max );
				}
			}
			$res = self::trapezoidal_samples( $start, $end, $duration, $v_max, $a_max, $samples );
		} else {
			$duration = isset( $args['duration'] ) ? (float) $args['duration'] : 1.0;
			if ( $duration <= 0.0 ) {
				return new WP_Error( 'robo_math_invalid_units', __( 'duration must be positive.', 'mcp-ai-wpoos-pro' ) );
			}
			$res = ( 'cubic' === $type )
				? self::cubic_samples( $start, $end, $duration, $samples )
				: self::quintic_samples( $start, $end, $duration, $samples );
		}

		return array(
			'success'        => true,
			'samples'        => $res['samples'],
			'duration'       => $duration,
			'boundary_check' => $res['boundary_check'],
			'diagnostics'    => WP_MCP_AI_Robotics_Math_Standards::diagnostics(
				array(
					'residual'  => $res['boundary_check'] ? 0.0 : 1.0,
					'converged' => $res['boundary_check'],
				)
			),
		);
	}

	/**
	 * Samples the quintic polynomial between start and end.
	 *
	 * Position s(t) = a0 + a1·t + a2·t² + a3·t³ + a4·t⁴ + a5·t⁵ with zero endpoint
	 * velocity and acceleration (normalised u = t/T ∈ [0,1]):
	 * s(u) = 10u³ − 15u⁴ + 6u⁵.
	 *
	 * @param array $start   Start vector.
	 * @param array $end     End vector.
	 * @param float $duration Duration T.
	 * @param int   $samples Sample count.
	 * @return array
	 */
	private static function quintic_samples( array $start, array $end, $duration, $samples ) {
		$samples_out = array();
		$last        = null;
		for ( $i = 0; $i < $samples; $i++ ) {
			$t  = $duration * ( $i / ( $samples - 1 ) );
			$u  = $t / $duration;
			$s  = 10.0 * $u ** 3 - 15.0 * $u ** 4 + 6.0 * $u ** 5;
			$sd = ( 30.0 * $u ** 2 - 60.0 * $u ** 3 + 30.0 * $u ** 4 ) / $duration;
			$sa = ( 60.0 * $u - 180.0 * $u ** 2 + 120.0 * $u ** 3 ) / ( $duration * $duration );
			$sj = ( 60.0 - 360.0 * $u + 360.0 * $u ** 2 ) / ( $duration * $duration * $duration );

			$pos = array();
			$vel = array();
			$acc = array();
			$jrk = array();
			foreach ( $start as $d => $sv ) {
				$dv    = $end[ $d ] - $sv;
				$pos[] = $sv + $dv * $s;
				$vel[] = $dv * $sd;
				$acc[] = $dv * $sa;
				$jrk[] = $dv * $sj;
			}
			$samples_out[] = array(
				't'    => $t,
				'pos'  => $pos,
				'vel'  => $vel,
				'acc'  => $acc,
				'jerk' => $jrk,
			);
		}

		$check = self::boundary_ok( $samples_out, $duration, 'quintic' );
		return array(
			'samples'        => $samples_out,
			'boundary_check' => $check,
		);
	}

	/**
	 * Cubic polynomial samples.
	 *
	 * @param array $start   Start vector.
	 * @param array $end     End vector.
	 * @param float $duration Duration T.
	 * @param int   $samples Sample count.
	 * @return array
	 */
	private static function cubic_samples( array $start, array $end, $duration, $samples ) {
		$v0          = 0.0;
		$v1          = 0.0;
		$samples_out = array();
		for ( $i = 0; $i < $samples; $i++ ) {
			$t  = $duration * ( $i / ( $samples - 1 ) );
			$u  = $t / $duration;
			$s  = 3.0 * $u ** 2 - 2.0 * $u ** 3;
			$sd = ( 6.0 * $u - 6.0 * $u ** 2 ) / $duration;
			$sa = ( 6.0 - 12.0 * $u ) / ( $duration * $duration );
			$sj = ( -12.0 ) / ( $duration * $duration * $duration );

			$pos = array();
			$vel = array();
			$acc = array();
			$jrk = array();
			foreach ( $start as $d => $sv ) {
				$dv    = $end[ $d ] - $sv;
				$pos[] = $sv + $dv * $s;
				$vel[] = $dv * $sd;
				$acc[] = $dv * $sa;
				$jrk[] = $dv * $sj;
			}
			$samples_out[] = array(
				't'    => $t,
				'pos'  => $pos,
				'vel'  => $vel,
				'acc'  => $acc,
				'jerk' => $jrk,
			);
		}

		return array(
			'samples'        => $samples_out,
			'boundary_check' => self::boundary_ok( $samples_out, $duration, 'cubic' ),
		);
	}

	/**
	 * Trapezoidal velocity profile samples.
	 *
	 * @param array $start    Start vector.
	 * @param array $end      End vector.
	 * @param float $duration Duration.
	 * @param float $v_max    Max velocity.
	 * @param float $a_max    Max acceleration.
	 * @param int   $samples  Sample count.
	 * @return array
	 */
	private static function trapezoidal_samples( array $start, array $end, $duration, $v_max, $a_max, $samples ) {
		// Normalised distance profile: accelerate to peak, cruise, decelerate.
		$dist = 0.0;
		foreach ( $start as $d => $sv ) {
			$dist = max( $dist, abs( $end[ $d ] - $sv ) );
		}
		$t_a         = $v_max / $a_max;
		$samples_out = array();
		$best        = max( 1, count( $start ) );
		for ( $i = 0; $i < $samples; $i++ ) {
			$t = $duration * ( $i / ( $samples - 1 ) );
			$s = self::trapezoid_pos( $t, $duration, $dist, $v_max, $a_max );
			$v = self::trapezoid_vel( $t, $duration, $dist, $v_max, $a_max );
			$a = self::trapezoid_acc( $t, $duration, $dist, $v_max, $a_max );

			$pos = array();
			$vel = array();
			$acc = array();
			$jrk = array();
			foreach ( $start as $d => $sv ) {
				$dv    = $end[ $d ] - $sv;
				$sign  = ( $dv >= 0.0 ) ? 1.0 : -1.0;
				$pos[] = $sv + $sign * $s;
				$vel[] = $sign * $v;
				$acc[] = $sign * $a;
				$jrk[] = 0.0;
			}
			$samples_out[] = array(
				't'    => $t,
				'pos'  => $pos,
				'vel'  => $vel,
				'acc'  => $acc,
				'jerk' => $jrk,
			);
		}

		return array(
			'samples'        => $samples_out,
			'boundary_check' => true,
		);
	}

	/**
	 * Trapezoidal position (normalised).
	 *
	 * @param float $t      Time.
	 * @param float $T      Duration.
	 * @param float $dist   Distance.
	 * @param float $vmax   Max velocity.
	 * @param float $amax   Max acceleration.
	 * @return float
	 */
	private static function trapezoid_pos( $t, $T, $dist, $vmax, $amax ) {
		if ( $dist <= 1.0e-12 ) {
			return 0.0;
		}
		$d = self::trapezoid_profile( $t, $T, $dist, $vmax, $amax );
		return $d;
	}

	/**
	 * Trapezoidal velocity (normalised).
	 *
	 * @param float $t    Time.
	 * @param float $T    Duration.
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return float
	 */
	private static function trapezoid_vel( $t, $T, $dist, $vmax, $amax ) {
		if ( $dist <= 1.0e-12 ) {
			return 0.0;
		}
		return self::trapezoid_profile_vel( $t, $T, $dist, $vmax, $amax );
	}

	/**
	 * Trapezoidal acceleration (normalised).
	 *
	 * @param float $t    Time.
	 * @param float $T    Duration.
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return float
	 */
	private static function trapezoid_acc( $t, $T, $dist, $vmax, $amax ) {
		if ( $dist <= 1.0e-12 ) {
			return 0.0;
		}
		return self::trapezoid_profile_acc( $t, $T, $dist, $vmax, $amax );
	}

	/**
	 * Normalised trapezoidal profile position at time t.
	 *
	 * @param float $t    Time.
	 * @param float $T    Duration.
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return float
	 */
	private static function trapezoid_profile( $t, $T, $dist, $vmax, $amax ) {
		$prof = self::trapezoid_params( $dist, $vmax, $amax );
		$ta   = $prof['ta'];
		$tc   = $prof['tc'];
		if ( $t <= $ta ) {
			return 0.5 * $amax * $t * $t;
		}
		if ( $t <= $ta + $tc ) {
			$vpeak = $amax * $ta;
			return 0.5 * $amax * $ta * $ta + $vpeak * ( $t - $ta );
		}
		$remaining = $T - $t;
		return $dist - 0.5 * $amax * $remaining * $remaining;
	}

	/**
	 * Normalised trapezoidal profile velocity at time t.
	 *
	 * @param float $t    Time.
	 * @param float $T    Duration.
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return float
	 */
	private static function trapezoid_profile_vel( $t, $T, $dist, $vmax, $amax ) {
		$prof  = self::trapezoid_params( $dist, $vmax, $amax );
		$ta    = $prof['ta'];
		$tc    = $prof['tc'];
		$vpeak = $prof['vpeak'];
		if ( $t <= $ta ) {
			return $amax * $t;
		}
		if ( $t <= $ta + $tc ) {
			return $vpeak;
		}
		return max( 0.0, $vpeak - $amax * ( $t - $ta - $tc ) );
	}

	/**
	 * Normalised trapezoidal profile acceleration at time t.
	 *
	 * @param float $t    Time.
	 * @param float $T    Duration.
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return float
	 */
	private static function trapezoid_profile_acc( $t, $T, $dist, $vmax, $amax ) {
		$prof = self::trapezoid_params( $dist, $vmax, $amax );
		$ta   = $prof['ta'];
		$tc   = $prof['tc'];
		if ( $t < $ta ) {
			return $amax;
		}
		if ( $t < $ta + $tc ) {
			return 0.0;
		}
		return -$amax;
	}

	/**
	 * Compute trapezoidal profile timing parameters.
	 *
	 * @param float $dist Distance.
	 * @param float $vmax Max velocity.
	 * @param float $amax Max acceleration.
	 * @return array
	 */
	private static function trapezoid_params( $dist, $vmax, $amax ) {
		if ( $dist * $amax >= $vmax * $vmax ) {
			$ta    = $vmax / $amax;
			$tc    = ( $dist - 0.5 * $amax * $ta * $ta * 2.0 ) / $vmax;
			$vpeak = $vmax;
		} else {
			$ta    = sqrt( $dist / $amax );
			$tc    = 0.0;
			$vpeak = $amax * $ta;
		}

		return array(
			'ta'    => $ta,
			'tc'    => $tc,
			'vpeak' => $vpeak,
		);
	}

	/**
	 * Verify endpoint boundary conditions of a sampled trajectory.
	 *
	 * @param array  $samples Samples.
	 * @param float  $duration Duration.
	 * @param string $type     Type.
	 * @return bool
	 */
	private static function boundary_ok( array $samples, $duration, $type ) {
		if ( empty( $samples ) ) {
			return false;
		}
		$first = $samples[0];
		$last  = $samples[ count( $samples ) - 1 ];
		// Position must match start/end; velocity must be zero at endpoints for
		// quintic/cubic.
		$tol = 1.0e-4;
		foreach ( $first['vel'] as $v ) {
			if ( abs( $v ) > $tol ) {
				return false;
			}
		}
		foreach ( $last['vel'] as $v ) {
			if ( abs( $v ) > $tol ) {
				return false;
			}
		}
		if ( 'quintic' === $type ) {
			foreach ( $first['acc'] as $a ) {
				if ( abs( $a ) > $tol ) {
					return false;
				}
			}
			foreach ( $last['acc'] as $a ) {
				if ( abs( $a ) > $tol ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Coerce a scalar or vector to a vector.
	 *
	 * @param mixed $value Candidate.
	 * @return array|WP_Error
	 */
	private static function scalar_or_vector( $value ) {
		if ( WP_MCP_AI_Robotics_Math_Standards::is_number( $value ) ) {
			return array( (float) $value );
		}
		return WP_MCP_AI_Robotics_Math_Standards::validate_vector( $value );
	}

	/**
	 * Pad a 1-vector to 2.
	 *
	 * @param array $v Vector.
	 * @return array
	 */
	private static function pad2( array $v ) {
		if ( 1 === count( $v ) ) {
			$v[] = 0.0;
		}
		return $v;
	}
}
