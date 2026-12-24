<?php
// phpcs:disable -- Standalone CLI oracle harness with minimal WordPress stubs; not loaded by WordPress or PHPUnit.
/**
 * Robotics Mathematics toolkit — standalone oracle smoke harness.
 *
 * Stubs the minimal WordPress surface, loads the toolkit services and checks
 * every worked-example fixture in data/worked-examples.json against its
 * analytically-correct expected value. Prints PASS/FAIL per fixture.
 *
 * Run:  php tests/pro/tools/robotics-math/smoke-run.php
 *
 * This file lives under tests/ (PHPUnit discovery suffix .php); it is excluded
 * in phpunit.xml.dist.
 *
 * @package WP_MCP_AI_Pro
 * @since   1.0.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Translation stub.
	 *
	 * @param string $text Text.
	 * @param string $d    Domain.
	 * @return string
	 */
	function __( $text, $d = null ) {
		return $text;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * absint stub.
	 *
	 * @param mixed $v Value.
	 * @return int
	 */
	function absint( $v ) {
		return abs( (int) $v );
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	/**
	 * wp_parse_args stub.
	 *
	 * @param array $a Args.
	 * @param array $d Defaults.
	 * @return array
	 */
	function wp_parse_args( $a, $d ) {
		return array_merge( $d, is_array( $a ) ? $a : array() );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * is_wp_error stub.
	 *
	 * @param mixed $x Value.
	 * @return bool
	 */
	function is_wp_error( $x ) {
		return $x instanceof WP_Error;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	/**
	 * Minimal WP_Error stub.
	 */
	class WP_Error {
		/**
		 * Error code.
		 *
		 * @var string
		 */
		public $c;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		public $m;

		/**
		 * Constructor.
		 *
		 * @param string $code    Code.
		 * @param string $message Message.
		 * @param mixed  $data    Data.
		 */
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->c = $code;
			$this->m = $message;
		}

		/**
		 * Code getter.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->c;
		}
	}
}

$base = dirname( __DIR__, 4 ) . '/addons/pro/includes/tools/robotics-math';
require_once $base . '/class-wp-mcp-ai-robotics-math-standards.php';
require_once $base . '/class-wp-mcp-ai-robotics-math-geometry-service.php';
require_once $base . '/class-wp-mcp-ai-robotics-math-kinematics-service.php';
require_once $base . '/class-wp-mcp-ai-robotics-math-sensing-service.php';
require_once $base . '/class-wp-mcp-ai-robotics-math-planning-service.php';
require_once $base . '/class-wp-mcp-ai-robotics-math-control-service.php';

$fixture_path = __DIR__ . '/../../../fixtures/robotics-math/worked-examples.json';
$json         = file_get_contents( $fixture_path );
$data         = json_decode( $json, true );
if ( ! is_array( $data ) || empty( $data['examples'] ) ) {
	fwrite( STDERR, "FAIL: could not load fixture $fixture_path\n" );
	exit( 1 );
}

$pass = 0;
$fail = 0;

/**
 * Call the right service for a tool slug.
 *
 * @param string $tool   Tool slug.
 * @param array  $inputs Inputs.
 * @return array|WP_Error
 */
function robo_math_dispatch( $tool, array $inputs ) {
	$map = array(
		'robo_math_rotation'              => array( 'WP_MCP_AI_Robotics_Math_Geometry_Service', 'rotation' ),
		'robo_math_transform'             => array( 'WP_MCP_AI_Robotics_Math_Geometry_Service', 'transform' ),
		'robo_math_forward_kinematics'    => array( 'WP_MCP_AI_Robotics_Math_Kinematics_Service', 'forward_kinematics' ),
		'robo_math_inverse_kinematics'    => array( 'WP_MCP_AI_Robotics_Math_Kinematics_Service', 'inverse_kinematics' ),
		'robo_math_jacobian'              => array( 'WP_MCP_AI_Robotics_Math_Kinematics_Service', 'jacobian' ),
		'robo_math_workspace'             => array( 'WP_MCP_AI_Robotics_Math_Kinematics_Service', 'workspace' ),
		'robo_math_triangulate'           => array( 'WP_MCP_AI_Robotics_Math_Sensing_Service', 'triangulate' ),
		'robo_math_lidar_to_points'       => array( 'WP_MCP_AI_Robotics_Math_Sensing_Service', 'lidar_to_points' ),
		'robo_math_sensor_fusion'         => array( 'WP_MCP_AI_Robotics_Math_Sensing_Service', 'sensor_fusion' ),
		'robo_math_kalman_filter'         => array( 'WP_MCP_AI_Robotics_Math_Sensing_Service', 'kalman_filter' ),
		'robo_math_plan_path'             => array( 'WP_MCP_AI_Robotics_Math_Planning_Service', 'plan_path' ),
		'robo_math_avoid_obstacles'       => array( 'WP_MCP_AI_Robotics_Math_Planning_Service', 'avoid_obstacles' ),
		'robo_math_trajectory'            => array( 'WP_MCP_AI_Robotics_Math_Planning_Service', 'trajectory' ),
		'robo_math_pid_step'              => array( 'WP_MCP_AI_Robotics_Math_Control_Service', 'pid_step' ),
		'robo_math_simulate_step_response' => array( 'WP_MCP_AI_Robotics_Math_Control_Service', 'simulate_step_response' ),
		'robo_math_evaluate_policy'       => array( 'WP_MCP_AI_Robotics_Math_Control_Service', 'evaluate_policy' ),
		'robo_math_reward_aggregate'      => array( 'WP_MCP_AI_Robotics_Math_Control_Service', 'reward_aggregate' ),
	);
	if ( ! isset( $map[ $tool ] ) ) {
		return new WP_Error( 'no_dispatch', "No dispatcher for $tool" );
	}
	return call_user_func( $map[ $tool ], $inputs );
}

/**
 * Approximate comparison for nested arrays of numbers.
 *
 * @param mixed $expected Expected.
 * @param mixed $actual   Actual.
 * @param float $tol      Tolerance.
 * @return bool
 */
function robo_math_nearest( $expected, $actual, $tol ) {
	if ( is_array( $expected ) ) {
		if ( ! is_array( $actual ) || count( $expected ) !== count( $actual ) ) {
			return false;
		}
		foreach ( $expected as $k => $v ) {
			if ( ! array_key_exists( $k, $actual ) || ! robo_math_nearest( $v, $actual[ $k ], $tol ) ) {
				return false;
			}
		}
		return true;
	}
	if ( is_numeric( $expected ) && is_numeric( $actual ) ) {
		return abs( (float) $expected - (float) $actual ) <= $tol;
	}
	return $expected === $actual;
}

foreach ( $data['examples'] as $example ) {
	$id       = $example['id'];
	$tool     = $example['tool'];
	$inputs   = $example['inputs'];
	$expected = $example['expected'];
	$tol      = isset( $expected['tolerance'] ) ? (float) $expected['tolerance'] : 1.0e-6;

	$result = robo_math_dispatch( $tool, $inputs );

	if ( isset( $expected['error'] ) ) {
		if ( is_wp_error( $result ) && $result->get_error_code() === $expected['error'] ) {
			echo "PASS $id (error {$expected['error']})\n";
			++$pass;
		} else {
			echo "FAIL $id: expected error {$expected['error']}, got " . ( is_wp_error( $result ) ? $result->get_error_code() : 'result' ) . "\n";
			++$fail;
		}
		continue;
	}

	if ( is_wp_error( $result ) ) {
		echo "FAIL $id: unexpected WP_Error " . $result->get_error_code() . "\n";
		++$fail;
		continue;
	}

	$ok = true;
	if ( isset( $expected['matrix'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['matrix'], $result['matrix'], $tol );
	}
	if ( isset( $expected['position'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['position'], $result['pose']['position'] ?? $result['position'], $tol );
	}
	if ( isset( $expected['translation'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['translation'], $result['transform']['translation'], $tol );
	}
	if ( isset( $expected['converged'] ) ) {
		$ok = $ok && ( (bool) $result['converged'] === (bool) $expected['converged'] );
	}
	if ( isset( $expected['residual_max'] ) ) {
		$ok = $ok && ( $result['residual'] <= $expected['residual_max'] );
	}
	if ( isset( $expected['points'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['points'], $result['points'], $tol );
	}
	if ( isset( $expected['estimate'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['estimate'], $result['estimate'], $tol );
	}
	if ( isset( $expected['variance'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['variance'], $result['variance'], $tol );
	}
	if ( isset( $expected['weights'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['weights'], $result['weights'], $tol );
	}
	if ( isset( $expected['posterior_mean'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['posterior_mean'], $result['posterior']['mean'], $tol );
	}
	if ( isset( $expected['gain'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['gain'], $result['gain'], $tol );
	}
	if ( isset( $expected['innovation'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['innovation'], $result['innovation'], $tol );
	}
	if ( isset( $expected['prior_mean'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['prior_mean'], $result['prior']['mean'], $tol );
	}
	if ( isset( $expected['cost'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['cost'], $result['path']['cost'], $tol );
	}
	if ( isset( $expected['collision_free'] ) ) {
		$ok = $ok && ( (bool) $result['path']['collision_free'] === (bool) $expected['collision_free'] );
	}
	if ( isset( $expected['boundary_check'] ) ) {
		$ok = $ok && ( (bool) $result['boundary_check'] === (bool) $expected['boundary_check'] );
	}
	if ( isset( $expected['start_pos'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['start_pos'], $result['samples'][0]['pos'], $tol );
	}
	if ( isset( $expected['end_pos'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['end_pos'], $result['samples'][ count( $result['samples'] ) - 1 ]['pos'], $tol );
	}
	if ( isset( $expected['duration'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['duration'], $result['duration'], $tol );
	}
	if ( isset( $expected['safe_velocity'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['safe_velocity'], $result['safe_velocity'], $tol );
	}
	if ( isset( $expected['repulsive'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['repulsive'], $result['repulsive'], $tol );
	}
	if ( isset( $expected['output'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['output'], $result['output'], $tol );
	}
	if ( isset( $expected['terms_p'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['terms_p'], $result['terms']['p'], $tol );
	}
	if ( isset( $expected['terms_i'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['terms_i'], $result['terms']['i'], $tol );
	}
	if ( isset( $expected['return'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['return'], $result['return'], $tol );
	}
	if ( isset( $expected['discounted_return'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['discounted_return'], $result['discounted_return'], $tol );
	}
	if ( isset( $expected['value'] ) ) {
		$ok = $ok && robo_math_nearest( $expected['value'], $result['value'], $tol );
	}

	if ( $ok ) {
		echo "PASS $id\n";
		++$pass;
	} else {
		echo "FAIL $id\n";
		++$fail;
	}
}

echo "\n$pass passed, $fail failed\n";
exit( $fail > 0 ? 1 : 0 );
