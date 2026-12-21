<?php
/**
 * Oracle tests for the Robotics Mathematics toolkit services.
 *
 * Pins the deterministic outputs of the five service families (geometry,
 * kinematics, sensing, planning, control) against analytically-correct
 * values and checks the documented error paths.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Math_Services
 */
class Test_Robotics_Math_Services extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-standards.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-geometry-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-kinematics-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-sensing-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-planning-service.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-math/class-wp-mcp-ai-robotics-math-control-service.php';
	}

	/**
	 * Rotation round-trip: Rz(90°) quaternion → matrix.
	 */
	public function test_rotation_quaternion_to_matrix() {
		$r = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation(
			array(
				'operation' => 'convert',
				'format'    => 'quaternion',
				'values'    => array( 0.0, 0.0, sin( M_PI / 4 ), cos( M_PI / 4 ) ),
				'to_format' => 'matrix',
			)
		);
		$this->assertEqualsWithDelta( 0.0, $r['matrix'][0][0], 1e-9 );
		$this->assertEqualsWithDelta( -1.0, $r['matrix'][0][1], 1e-9 );
		$this->assertEqualsWithDelta( 1.0, $r['matrix'][1][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.0, $r['matrix'][1][1], 1e-9 );
	}

	/**
	 * Euler round-trip is lossless.
	 */
	public function test_rotation_euler_roundtrip() {
		$r = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation(
			array(
				'operation' => 'convert',
				'format'    => 'euler',
				'values'    => array( 0.3, 0.2, 0.1 ),
				'to_format' => 'euler',
			)
		);
		$this->assertEqualsWithDelta( 0.3, $r['euler'][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.2, $r['euler'][1], 1e-9 );
		$this->assertEqualsWithDelta( 0.1, $r['euler'][2], 1e-9 );
	}

	/**
	 * Invalid rotation matrix is rejected.
	 */
	public function test_rotation_invalid_matrix_rejected() {
		$r = WP_MCP_AI_Robotics_Math_Geometry_Service::rotation(
			array(
				'operation' => 'convert',
				'format'    => 'matrix',
				'values'    => array( array( 1, 0, 0 ), array( 0, 1, 0 ), array( 0, 0, 2 ) ),
				'to_format' => 'quaternion',
			)
		);
		$this->assertWPError( $r );
		$this->assertEquals( 'robo_math_invalid_rotation', $r->get_error_code() );
	}

	/**
	 * Forward kinematics for a 2-link arm.
	 */
	public function test_forward_kinematics_two_link() {
		$model = array(
			'type'  => 'chain',
			'links' => array( array( 'length' => 1.0 ), array( 'length' => 1.0 ) ),
		);
		$fk    = WP_MCP_AI_Robotics_Math_Kinematics_Service::forward_kinematics(
			array(
				'model'  => $model,
				'joints' => array( 'values' => array( 0.0, 0.0 ) ),
			)
		);
		$this->assertEqualsWithDelta( 2.0, $fk['pose']['position'][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.0, $fk['pose']['position'][1], 1e-9 );
	}

	/**
	 * Inverse kinematics closed form reaches the target.
	 */
	public function test_inverse_kinematics_two_link_reaches_target() {
		$model = array(
			'type'  => 'chain',
			'links' => array( array( 'length' => 1.0 ), array( 'length' => 1.0 ) ),
		);
		$ik    = WP_MCP_AI_Robotics_Math_Kinematics_Service::inverse_kinematics(
			array(
				'model'  => $model,
				'target' => array( 1.2, 0.8 ),
				'elbow'  => 'up',
			)
		);
		$this->assertTrue( $ik['converged'] );
		$this->assertLessThan( 1e-4, $ik['residual'] );
	}

	/**
	 * Unreachable target returns the documented error.
	 */
	public function test_inverse_kinematics_unreachable() {
		$model = array(
			'type'  => 'chain',
			'links' => array( array( 'length' => 1.0 ), array( 'length' => 1.0 ) ),
		);
		$ik    = WP_MCP_AI_Robotics_Math_Kinematics_Service::inverse_kinematics(
			array(
				'model'  => $model,
				'target' => array( 5.0, 0.0 ),
			)
		);
		$this->assertWPError( $ik );
		$this->assertEquals( 'robo_math_unreachable', $ik->get_error_code() );
	}

	/**
	 * Triangulation finds the intersection of two rays.
	 */
	public function test_triangulate_two_rays() {
		$t = WP_MCP_AI_Robotics_Math_Sensing_Service::triangulate(
			array(
				'rays' => array(
					array(
						'origin'    => array( 0, 0, 0 ),
						'direction' => array( 1, 1, 0 ),
					),
					array(
						'origin'    => array( 2, 0, 0 ),
						'direction' => array( -1, 1, 0 ),
					),
				),
			)
		);
		$this->assertEqualsWithDelta( 1.0, $t['position'][0], 1e-9 );
		$this->assertEqualsWithDelta( 1.0, $t['position'][1], 1e-9 );
		$this->assertLessThan( 1e-9, $t['residual'] );
	}

	/**
	 * LiDAR polar to Cartesian.
	 */
	public function test_lidar_to_points() {
		$l = WP_MCP_AI_Robotics_Math_Sensing_Service::lidar_to_points(
			array(
				'scan'       => array(
					array(
						'range' => 1.0,
						'angle' => 0.0,
					),
					array(
						'range' => 1.0,
						'angle' => 90.0,
					),
				),
				'angle_unit' => 'deg',
			)
		);
		$this->assertEqualsWithDelta( 1.0, $l['points'][0][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.0, $l['points'][0][1], 1e-9 );
		$this->assertEqualsWithDelta( 0.0, $l['points'][1][0], 1e-9 );
		$this->assertEqualsWithDelta( 1.0, $l['points'][1][1], 1e-9 );
	}

	/**
	 * Sensor fusion inverse-variance weighting (symmetric).
	 */
	public function test_sensor_fusion_symmetric() {
		$f = WP_MCP_AI_Robotics_Math_Sensing_Service::sensor_fusion(
			array(
				'estimates' => array(
					array(
						'value'    => array( 10.0 ),
						'variance' => 1.0,
					),
					array(
						'value'    => array( 12.0 ),
						'variance' => 1.0,
					),
				),
			)
		);
		$this->assertEqualsWithDelta( 11.0, $f['estimate'][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.5, $f['variance'], 1e-9 );
	}

	/**
	 * Sensor fusion asymmetric weighting.
	 */
	public function test_sensor_fusion_asymmetric() {
		$f = WP_MCP_AI_Robotics_Math_Sensing_Service::sensor_fusion(
			array(
				'estimates' => array(
					array(
						'value'    => array( 10.0 ),
						'variance' => 1.0,
					),
					array(
						'value'    => array( 12.0 ),
						'variance' => 9.0,
					),
				),
			)
		);
		$this->assertEqualsWithDelta( 10.2, $f['estimate'][0], 1e-9 );
		$this->assertEqualsWithDelta( 0.9, $f['weights'][0], 1e-9 );
	}

	/**
	 * Non-positive variance is rejected.
	 */
	public function test_sensor_fusion_invalid_variance() {
		$f = WP_MCP_AI_Robotics_Math_Sensing_Service::sensor_fusion(
			array(
				'estimates' => array(
					array(
						'value'    => array( 10.0 ),
						'variance' => 0.0,
					),
				),
			)
		);
		$this->assertWPError( $f );
		$this->assertEquals( 'robo_math_invalid_covariance', $f->get_error_code() );
	}

	/**
	 * Kalman filter 1D update.
	 */
	public function test_kalman_filter_1d() {
		$k = WP_MCP_AI_Robotics_Math_Sensing_Service::kalman_filter(
			array(
				'model'       => '1d_position',
				'state'       => array(
					'mean'       => array( 0.0 ),
					'covariance' => array( array( 1.0 ) ),
				),
				'Q'           => array( array( 0.1 ) ),
				'R'           => array( array( 1.0 ) ),
				'measurement' => array( 2.0 ),
			)
		);
		$this->assertEqualsWithDelta( 1.0476190476, $k['posterior']['mean'][0], 1e-6 );
		$this->assertEqualsWithDelta( 0.5238095238, $k['gain'][0][0], 1e-6 );
	}

	/**
	 * Non-PSD covariance is rejected.
	 */
	public function test_kalman_invalid_covariance() {
		$k = WP_MCP_AI_Robotics_Math_Sensing_Service::kalman_filter(
			array(
				'model' => '1d_position',
				'state' => array(
					'mean'       => array( 0.0 ),
					'covariance' => array( array( -1.0 ) ),
				),
			)
		);
		$this->assertWPError( $k );
		$this->assertEquals( 'robo_math_invalid_covariance', $k->get_error_code() );
	}

	/**
	 * A* finds the optimal grid path.
	 */
	public function test_plan_path_astar() {
		$grid = array(
			'occupancy'  => array(
				array( 0, 0, 0, 0, 0 ),
				array( 0, 0, 1, 0, 0 ),
				array( 0, 0, 1, 0, 0 ),
				array( 0, 0, 0, 0, 0 ),
				array( 0, 0, 0, 0, 0 ),
			),
			'resolution' => 1.0,
			'origin'     => array( 0.0, 0.0 ),
		);
		$p    = WP_MCP_AI_Robotics_Math_Planning_Service::plan_path(
			array(
				'planner' => 'astar',
				'grid'    => $grid,
				'start'   => array( 0, 0 ),
				'goal'    => array( 4, 4 ),
			)
		);
		$this->assertEqualsWithDelta( 6.82842712, $p['path']['cost'], 1e-6 );
		$this->assertTrue( $p['path']['collision_free'] );
	}

	/**
	 * Blocked goal returns no_path.
	 */
	public function test_plan_path_no_path() {
		$grid = array(
			'occupancy'  => array(
				array( 0, 0, 1, 0 ),
				array( 0, 0, 1, 0 ),
				array( 1, 1, 1, 0 ),
				array( 0, 0, 0, 0 ),
			),
			'resolution' => 1.0,
			'origin'     => array( 0.0, 0.0 ),
		);
		$p    = WP_MCP_AI_Robotics_Math_Planning_Service::plan_path(
			array(
				'planner' => 'astar',
				'grid'    => $grid,
				'start'   => array( 0, 0 ),
				'goal'    => array( 3, 3 ),
			)
		);
		$this->assertWPError( $p );
		$this->assertEquals( 'robo_math_no_path', $p->get_error_code() );
	}

	/**
	 * Quintic trajectory boundary conditions.
	 */
	public function test_trajectory_quintic() {
		$t = WP_MCP_AI_Robotics_Math_Planning_Service::trajectory(
			array(
				'type'     => 'quintic',
				'start'    => array( 0.0 ),
				'end'      => array( 1.0 ),
				'duration' => 1.0,
				'samples'  => 5,
			)
		);
		$this->assertTrue( $t['boundary_check'] );
		$this->assertEqualsWithDelta( 0.0, $t['samples'][0]['pos'][0], 1e-9 );
		$this->assertEqualsWithDelta( 1.0, $t['samples'][4]['pos'][0], 1e-9 );
	}

	/**
	 * Obstacle avoidance produces a repulsive vector.
	 */
	public function test_avoid_obstacles() {
		$a = WP_MCP_AI_Robotics_Math_Planning_Service::avoid_obstacles(
			array(
				'position'         => array( 0.0, 0.0 ),
				'goal'             => array( 10.0, 0.0 ),
				'obstacles'        => array(
					array(
						'position' => array( 1.0, 0.0 ),
						'radius'   => 0.5,
					),
				),
				'max_speed'        => 1.0,
				'influence_radius' => 2.0,
			)
		);
		$this->assertEqualsWithDelta( -0.5, $a['repulsive'][0], 1e-9 );
		$this->assertEqualsWithDelta( 1.0, $a['safe_velocity'][0], 1e-9 );
	}

	/**
	 * PID step output.
	 */
	public function test_pid_step() {
		$s = WP_MCP_AI_Robotics_Math_Control_Service::pid_step(
			array(
				'config'      => array(
					'kp' => 1.0,
					'ki' => 0.5,
					'kd' => 0.1,
				),
				'setpoint'    => 2.0,
				'measurement' => 0.0,
				'dt'          => 0.1,
			)
		);
		$this->assertEqualsWithDelta( 2.1, $s['output'], 1e-9 );
		$this->assertEqualsWithDelta( 2.0, $s['terms']['p'], 1e-9 );
	}

	/**
	 * Reward aggregation.
	 */
	public function test_reward_aggregate() {
		$g = WP_MCP_AI_Robotics_Math_Control_Service::reward_aggregate(
			array(
				'rewards'  => array( 1.0, 1.0, 1.0 ),
				'discount' => 0.9,
			)
		);
		$this->assertEqualsWithDelta( 3.0, $g['return'], 1e-9 );
		$this->assertEqualsWithDelta( 2.71, $g['discounted_return'], 1e-9 );
	}

	/**
	 * Policy evaluation from a Q-table.
	 */
	public function test_evaluate_policy() {
		$e = WP_MCP_AI_Robotics_Math_Control_Service::evaluate_policy( array( 'q_table' => array( array( 1.0, 2.0 ), array( 3.0, 4.0 ) ) ) );
		$this->assertEqualsWithDelta( 2.0, $e['value'][0], 1e-9 );
		$this->assertEqualsWithDelta( 4.0, $e['value'][1], 1e-9 );
	}
}
