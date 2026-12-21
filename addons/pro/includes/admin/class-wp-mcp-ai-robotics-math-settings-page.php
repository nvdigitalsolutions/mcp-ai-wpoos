<?php
/**
 * Robotics Mathematics Toolkit — Admin Settings Page.
 *
 * Registers the "Robotics Mathematics" submenu under the NV oOS Pro admin
 * menu (`nvoos-pro-dashboard`) and renders the toolkit configuration form.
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

require_once dirname( __DIR__ ) . '/tools/robotics-math/class-wp-mcp-ai-robotics-math-settings.php';

/**
 * Admin settings page handler for the Robotics Mathematics Toolkit.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Math_Settings_Page {

	/**
	 * Toolkit settings option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'wp_mcp_ai_robotics_math_settings';

	/**
	 * Settings group name.
	 *
	 * @var string
	 */
	const SETTINGS_GROUP = 'wp_mcp_ai_robotics_math_settings_group';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'wp-mcp-ai-robotics-math';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 29 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
	}

	/**
	 * Add the settings page under the NV oOS Pro admin menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'nvoos-pro-dashboard',
			__( 'Robotics Mathematics Toolkit', 'mcp-ai-wpoos-pro' ),
			__( 'Robotics Mathematics', 'mcp-ai-wpoos-pro' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Current option values merged over defaults.
	 *
	 * @return array<string,mixed>
	 */
	private static function option() {
		$saved = get_option( self::OPTION_NAME, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return wp_parse_args( $saved, WP_MCP_AI_Robotics_Math_Settings::defaults() );
	}

	/**
	 * Register settings, sections and fields.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			self::SETTINGS_GROUP,
			self::OPTION_NAME,
			array(
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_math_conventions',
			__( 'Conventions & Accuracy', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Default units, frame convention and accuracy tolerance echoed on every numerical result. SI units and right-handed frames follow ROS 2 REP 103.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		add_settings_field(
			'default_angle_unit',
			__( 'Default angle unit', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_math_conventions',
			array(
				'key'     => 'default_angle_unit',
				'options' => array(
					'rad' => __( 'radians', 'mcp-ai-wpoos-pro' ),
					'deg' => __( 'degrees', 'mcp-ai-wpoos-pro' ),
				),
			)
		);
		add_settings_field(
			'default_frame_convention',
			__( 'Frame convention', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_math_conventions',
			array(
				'key'   => 'default_frame_convention',
				'label' => __( 'e.g. z_up_right_handed', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'accuracy_tolerance',
			__( 'Accuracy tolerance', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_math_conventions',
			array(
				'key'  => 'accuracy_tolerance',
				'min'  => 0,
				'step' => 0.000001,
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_math_limits',
			__( 'Solver Limits', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Iteration and sample caps that bound every numerical solver. Oversize input returns a structured error.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		$number_fields = array(
			'ik_max_iterations'      => array(
				'label' => __( 'IK max iterations', 'mcp-ai-wpoos-pro' ),
				'min'   => 1,
				'step'  => 1,
			),
			'ik_damping'             => array(
				'label' => __( 'IK damping λ', 'mcp-ai-wpoos-pro' ),
				'min'   => 0,
				'step'  => 0.000001,
			),
			'rrt_max_samples'        => array(
				'label' => __( 'RRT max samples', 'mcp-ai-wpoos-pro' ),
				'min'   => 1,
				'step'  => 1,
			),
			'trajectory_max_samples' => array(
				'label' => __( 'Trajectory max samples', 'mcp-ai-wpoos-pro' ),
				'min'   => 2,
				'step'  => 1,
			),
			'point_cloud_max'        => array(
				'label' => __( 'Point cloud max', 'mcp-ai-wpoos-pro' ),
				'min'   => 1,
				'step'  => 1,
			),
			'plot_max_width'         => array(
				'label' => __( 'Plot max width', 'mcp-ai-wpoos-pro' ),
				'min'   => 64,
				'step'  => 1,
			),
			'plot_max_height'        => array(
				'label' => __( 'Plot max height', 'mcp-ai-wpoos-pro' ),
				'min'   => 64,
				'step'  => 1,
			),
		);
		foreach ( $number_fields as $key => $field ) {
			add_settings_field(
				$key,
				$field['label'],
				array( __CLASS__, 'render_number_field' ),
				self::PAGE_SLUG,
				'wp_mcp_ai_robotics_math_limits',
				array(
					'key'  => $key,
					'min'  => $field['min'],
					'step' => $field['step'],
				)
			);
		}
	}

	/**
	 * Sanitise settings.
	 *
	 * @param array $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize_settings( $input ) {
		$defaults = WP_MCP_AI_Robotics_Math_Settings::defaults();
		$out      = array();

		$out['default_angle_unit']       = isset( $input['default_angle_unit'] ) && in_array( $input['default_angle_unit'], array( 'rad', 'deg' ), true ) ? $input['default_angle_unit'] : $defaults['default_angle_unit'];
		$out['default_frame_convention'] = isset( $input['default_frame_convention'] ) ? sanitize_text_field( (string) $input['default_frame_convention'] ) : $defaults['default_frame_convention'];
		$out['accuracy_tolerance']       = isset( $input['accuracy_tolerance'] ) ? (float) $input['accuracy_tolerance'] : $defaults['accuracy_tolerance'];
		if ( $out['accuracy_tolerance'] <= 0.0 ) {
			$out['accuracy_tolerance'] = $defaults['accuracy_tolerance'];
		}
		$out['ik_max_iterations']      = isset( $input['ik_max_iterations'] ) ? max( 1, absint( $input['ik_max_iterations'] ) ) : $defaults['ik_max_iterations'];
		$out['ik_damping']             = isset( $input['ik_damping'] ) ? max( 1.0e-12, (float) $input['ik_damping'] ) : $defaults['ik_damping'];
		$out['rrt_max_samples']        = isset( $input['rrt_max_samples'] ) ? max( 1, absint( $input['rrt_max_samples'] ) ) : $defaults['rrt_max_samples'];
		$out['trajectory_max_samples'] = isset( $input['trajectory_max_samples'] ) ? max( 2, absint( $input['trajectory_max_samples'] ) ) : $defaults['trajectory_max_samples'];
		$out['point_cloud_max']        = isset( $input['point_cloud_max'] ) ? max( 1, absint( $input['point_cloud_max'] ) ) : $defaults['point_cloud_max'];
		$out['plot_max_width']         = isset( $input['plot_max_width'] ) ? max( 64, absint( $input['plot_max_width'] ) ) : $defaults['plot_max_width'];
		$out['plot_max_height']        = isset( $input['plot_max_height'] ) ? max( 64, absint( $input['plot_max_height'] ) ) : $defaults['plot_max_height'];

		return $out;
	}

	/**
	 * Render a text field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_text_field( $args ) {
		$option = self::option();
		$key    = $args['key'];
		$value  = isset( $option[ $key ] ) ? (string) $option[ $key ] : '';
		printf(
			'<input type="text" id="%1$s" name="%2$s[%1$s]" value="%3$s" class="regular-text" />',
			esc_attr( $key ),
			esc_attr( self::OPTION_NAME ),
			esc_attr( $value )
		);
		if ( ! empty( $args['label'] ) ) {
			echo '<p class="description">' . esc_html( $args['label'] ) . '</p>';
		}
	}

	/**
	 * Render a number field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_number_field( $args ) {
		$option = self::option();
		$key    = $args['key'];
		$value  = isset( $option[ $key ] ) ? $option[ $key ] : '';
		printf(
			'<input type="number" id="%1$s" name="%2$s[%1$s]" value="%3$s" min="%4$s" step="%5$s" />',
			esc_attr( $key ),
			esc_attr( self::OPTION_NAME ),
			esc_attr( (string) $value ),
			esc_attr( (string) ( isset( $args['min'] ) ? $args['min'] : 0 ) ),
			esc_attr( (string) ( isset( $args['step'] ) ? $args['step'] : 1 ) )
		);
		if ( ! empty( $args['label'] ) ) {
			echo '<p class="description">' . esc_html( $args['label'] ) . '</p>';
		}
	}

	/**
	 * Render a select field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_select_field( $args ) {
		$option  = self::option();
		$key     = $args['key'];
		$value   = isset( $option[ $key ] ) ? (string) $option[ $key ] : '';
		$options = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
		printf( '<select id="%1$s" name="%2$s[%1$s]">', esc_attr( $key ), esc_attr( self::OPTION_NAME ) );
		foreach ( $options as $opt_value => $opt_label ) {
			printf(
				'<option value="%1$s"%2$s>%3$s</option>',
				esc_attr( (string) $opt_value ),
				selected( $value, (string) $opt_value, false ),
				esc_html( $opt_label )
			);
		}
		echo '</select>';
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Robotics Mathematics Toolkit', 'mcp-ai-wpoos-pro' ) . '</h1>';
		echo '<form action="options.php" method="post">';
		settings_fields( self::SETTINGS_GROUP );
		do_settings_sections( self::PAGE_SLUG );
		submit_button();
		echo '</form>';
		echo '</div>';
	}
}
