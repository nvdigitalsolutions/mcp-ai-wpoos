<?php
/**
 * Robotics Training Toolkit — Admin Settings Page.
 *
 * Registers the "Robotics Training" submenu under the NV oOS Pro admin menu
 * (`nvoos-pro-dashboard`), renders the toolkit configuration form (General,
 * Safeguarding, Team Academy, Robot Companion, Knowledge & Evidence) and
 * provides admin-post actions for installing the Robot Companion assistant
 * blueprint and the bundled OKF knowledge bundle.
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

require_once dirname( __DIR__ ) . '/tools/robotics-training/class-wp-mcp-ai-robotics-training-settings.php';
require_once dirname( __DIR__ ) . '/tools/robotics-training/class-wp-mcp-ai-robotics-training-standards.php';

/**
 * Admin settings page handler for the Robotics Training Toolkit.
 *
 * @since 1.0.0
 */
class WP_MCP_AI_Robotics_Training_Settings_Page {

	/**
	 * Toolkit settings option name.
	 *
	 * @var string
	 */
	const OPTION_NAME = 'wp_mcp_ai_robotics_training_settings';

	/**
	 * Settings group name.
	 *
	 * @var string
	 */
	const SETTINGS_GROUP = 'wp_mcp_ai_robotics_training_settings_group';

	/**
	 * Admin page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'wp-mcp-ai-robotics-training';

	/**
	 * Transient key for one-time notices.
	 *
	 * @var string
	 */
	const NOTICE_TRANSIENT = 'wp_mcp_ai_robotics_training_notice';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ), 28 );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_post_wp_mcp_ai_robotics_install_companion_assistant', array( __CLASS__, 'handle_install_companion_assistant' ) );
		add_action( 'admin_post_wp_mcp_ai_robotics_install_knowledge', array( __CLASS__, 'handle_install_knowledge' ) );
	}

	/**
	 * Add the settings page under the NV oOS Pro admin menu.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_submenu_page(
			'nvoos-pro-dashboard',
			__( 'Robotics Training Toolkit', 'mcp-ai-wpoos-pro' ),
			__( 'Robotics Training', 'mcp-ai-wpoos-pro' ),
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

		return wp_parse_args( $saved, WP_MCP_AI_Robotics_Training_Settings::defaults() );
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
			'wp_mcp_ai_robotics_general',
			__( 'General', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Default programme and timezone used when a tool omits program_id or a session datetime has no offset.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		add_settings_field(
			'default_program_id',
			__( 'Default programme ID', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_general',
			array(
				'key'   => 'default_program_id',
				'min'   => 0,
				'step'  => 1,
				'label' => __( 'Programme ID used when a tool omits program_id (0 = none).', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'default_timezone',
			__( 'Default timezone', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_general',
			array(
				'key'   => 'default_timezone',
				'label' => __( 'IANA timezone, e.g. Asia/Colombo (empty = site timezone).', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'mentor_timezone',
			__( 'Mentor timezone', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_general',
			array(
				'key'   => 'mentor_timezone',
				'label' => __( 'Optional mentor IANA timezone for dual-time display, e.g. Asia/Jerusalem.', 'mcp-ai-wpoos-pro' ),
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_safeguarding',
			__( 'Safeguarding & Evidence', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Consent gate, self-service progress and evidence URL rules. Trainee records never store contact PII.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		add_settings_field(
			'consent_required',
			__( 'Require guardian consent', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_safeguarding',
			array(
				'key'   => 'consent_required',
				'label' => __( 'Block assign/checkoff/attendance/certificate actions for students without recorded consent (mentors always pass).', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'allow_self_service_progress',
			__( 'Allow self-service progress', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_safeguarding',
			array(
				'key'   => 'allow_self_service_progress',
				'label' => __( 'Allow linked users to call robotics_get_my_progress for their own trainee record.', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'evidence_host_allowlist',
			__( 'Evidence host allowlist', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_textarea_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_safeguarding',
			array(
				'key'   => 'evidence_host_allowlist',
				'label' => __( 'Comma or newline separated hosts (exact match). Empty = allow any http(s) host.', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'max_evidence_urls',
			__( 'Max evidence URLs', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_safeguarding',
			array(
				'key'  => 'max_evidence_urls',
				'min'  => 1,
				'max'  => 50,
				'step' => 1,
			)
		);
		add_settings_field(
			'retention_days',
			__( 'Retention days', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_safeguarding',
			array(
				'key'   => 'retention_days',
				'min'   => 0,
				'step'  => 1,
				'label' => __( '0 = keep forever. Otherwise completed sessions older than N days have recording URLs and attendance notes cleared daily.', 'mcp-ai-wpoos-pro' ),
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_academy',
			__( 'Team Academy', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Quiz generation defaults for lesson checkoffs.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		add_settings_field(
			'default_quiz_pass_threshold',
			__( 'Default quiz pass threshold', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_academy',
			array(
				'key'  => 'default_quiz_pass_threshold',
				'min'  => 0,
				'max'  => 100,
				'step' => 1,
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_companion',
			__( 'Robot Companion', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Off-robot pit assistant: import exported run data only. No robot writes, no NetworkTables writes, no in-match use.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
		add_settings_field(
			'enable_robot_companion',
			__( 'Enable Robot Companion', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_checkbox_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'   => 'enable_robot_companion',
				'label' => __( 'Enable the run-import, comparison and pit-report tools plus the pit assistant preset.', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'pit_model_provider',
			__( 'Pit model provider', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_select_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'     => 'pit_model_provider',
				'options' => array(
					'ollama'    => __( 'Ollama (local)', 'mcp-ai-wpoos-pro' ),
					'lm_studio' => __( 'LM Studio (local)', 'mcp-ai-wpoos-pro' ),
					'nvoos'     => __( 'NV oOS (configured provider)', 'mcp-ai-wpoos-pro' ),
				),
			)
		);
		add_settings_field(
			'pit_model',
			__( 'Pit model', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_text_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'   => 'pit_model',
				'label' => __( 'Model name for the pit assistant (empty = provider default).', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'voltage_dip_threshold_v',
			__( 'Voltage dip threshold (V)', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'  => 'voltage_dip_threshold_v',
				'min'  => 0,
				'step' => 0.1,
			)
		);
		add_settings_field(
			'loop_overrun_threshold_ms',
			__( 'Loop overrun threshold (ms)', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'  => 'loop_overrun_threshold_ms',
				'min'  => 0,
				'step' => 0.1,
			)
		);
		add_settings_field(
			'can_util_threshold_pct',
			__( 'CAN utilisation threshold (%)', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'  => 'can_util_threshold_pct',
				'min'  => 0,
				'max'  => 100,
				'step' => 0.1,
			)
		);
		add_settings_field(
			'stator_limits_a',
			__( 'Stator limits (A)', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_textarea_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'   => 'stator_limits_a',
				'label' => __( 'One "label=limit" per line, e.g. "FL drive=60". Labels match the motor_currents channel_map labels (or channel names for heuristic discovery).', 'mcp-ai-wpoos-pro' ),
			)
		);
		add_settings_field(
			'telemetry_max_rows',
			__( 'Telemetry max rows', 'mcp-ai-wpoos-pro' ),
			array( __CLASS__, 'render_number_field' ),
			self::PAGE_SLUG,
			'wp_mcp_ai_robotics_companion',
			array(
				'key'  => 'telemetry_max_rows',
				'min'  => 100,
				'max'  => 200000,
				'step' => 1,
			)
		);

		add_settings_section(
			'wp_mcp_ai_robotics_knowledge',
			__( 'Knowledge & Evidence', 'mcp-ai-wpoos-pro' ),
			static function () {
				echo '<p>' . esc_html__( 'Install the bundled OKF knowledge bundle and the Robot Companion pit assistant blueprint using the buttons below the form. Both actions are local and idempotent.', 'mcp-ai-wpoos-pro' ) . '</p>';
			},
			self::PAGE_SLUG
		);
	}

	/**
	 * Sanitize submitted settings.
	 *
	 * @param array $input Raw input.
	 * @return array<string,mixed>
	 */
	public static function sanitize_settings( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = WP_MCP_AI_Robotics_Training_Settings::defaults();
		$out      = $defaults;

		$out['default_program_id'] = isset( $input['default_program_id'] ) ? absint( $input['default_program_id'] ) : 0;

		$tz                      = isset( $input['default_timezone'] ) ? trim( (string) $input['default_timezone'] ) : '';
		$out['default_timezone'] = ( '' !== $tz && WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $tz ) ) ? $tz : '';

		$mentor_tz              = isset( $input['mentor_timezone'] ) ? trim( (string) $input['mentor_timezone'] ) : '';
		$out['mentor_timezone'] = ( '' !== $mentor_tz && WP_MCP_AI_Robotics_Training_Settings::is_valid_timezone( $mentor_tz ) ) ? $mentor_tz : '';

		$out['consent_required']            = ! empty( $input['consent_required'] );
		$out['allow_self_service_progress'] = ! empty( $input['allow_self_service_progress'] );

		$threshold                          = isset( $input['default_quiz_pass_threshold'] ) && is_numeric( $input['default_quiz_pass_threshold'] )
			? (int) $input['default_quiz_pass_threshold']
			: (int) $defaults['default_quiz_pass_threshold'];
		$out['default_quiz_pass_threshold'] = max( 0, min( 100, $threshold ) );

		// Evidence host allowlist.
		if ( array_key_exists( 'evidence_host_allowlist', $input ) ) {
			$raw_hosts = $input['evidence_host_allowlist'];
			if ( is_string( $raw_hosts ) ) {
				$raw_hosts = preg_split( '/[\s,]+/', $raw_hosts );
			}
			$hosts = array();
			if ( is_array( $raw_hosts ) ) {
				foreach ( $raw_hosts as $host ) {
					$host = strtolower( trim( (string) $host ) );
					$host = preg_replace( '#^https?://#i', '', $host );
					$host = explode( '/', $host );
					$host = $host[0];
					$host = preg_replace( '/^(\*\.)/', '', $host );
					$host = preg_replace( '/:\d+$/', '', $host );
					if ( '' !== $host && preg_match( '/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/', $host ) && false !== strpos( $host, '.' ) ) {
						$hosts[] = $host;
					}
				}
			}
			$out['evidence_host_allowlist'] = array_values( array_unique( $hosts ) );
		}

		$max_urls                 = isset( $input['max_evidence_urls'] ) && is_numeric( $input['max_evidence_urls'] )
			? absint( $input['max_evidence_urls'] )
			: (int) $defaults['max_evidence_urls'];
		$out['max_evidence_urls'] = max( 1, min( 50, $max_urls ) );

		$out['retention_days'] = isset( $input['retention_days'] ) ? absint( $input['retention_days'] ) : 0;

		$out['enable_robot_companion'] = ! empty( $input['enable_robot_companion'] );

		$provider                  = isset( $input['pit_model_provider'] ) ? sanitize_key( (string) $input['pit_model_provider'] ) : '';
		$out['pit_model_provider'] = in_array( $provider, WP_MCP_AI_Robotics_Training_Standards::pit_model_providers(), true )
			? $provider
			: 'ollama';

		$out['pit_model'] = isset( $input['pit_model'] ) ? sanitize_text_field( (string) $input['pit_model'] ) : '';

		$voltage                        = isset( $input['voltage_dip_threshold_v'] ) && is_numeric( $input['voltage_dip_threshold_v'] )
			? (float) $input['voltage_dip_threshold_v']
			: (float) $defaults['voltage_dip_threshold_v'];
		$out['voltage_dip_threshold_v'] = $voltage >= 0 ? $voltage : (float) $defaults['voltage_dip_threshold_v'];

		$loop                             = isset( $input['loop_overrun_threshold_ms'] ) && is_numeric( $input['loop_overrun_threshold_ms'] )
			? (float) $input['loop_overrun_threshold_ms']
			: (float) $defaults['loop_overrun_threshold_ms'];
		$out['loop_overrun_threshold_ms'] = $loop >= 0 ? $loop : (float) $defaults['loop_overrun_threshold_ms'];

		$can                           = isset( $input['can_util_threshold_pct'] ) && is_numeric( $input['can_util_threshold_pct'] )
			? (float) $input['can_util_threshold_pct']
			: (float) $defaults['can_util_threshold_pct'];
		$out['can_util_threshold_pct'] = ( $can >= 0 && $can <= 100 ) ? $can : (float) $defaults['can_util_threshold_pct'];

		// Stator limits map: accept array or "label=limit" lines.
		$stator     = array();
		$raw_stator = isset( $input['stator_limits_a'] ) ? $input['stator_limits_a'] : array();
		if ( is_string( $raw_stator ) ) {
			$lines      = preg_split( '/[\r\n]+/', $raw_stator );
			$raw_stator = array();
			foreach ( $lines as $line ) {
				if ( false === strpos( $line, '=' ) ) {
					continue;
				}
				list( $label, $value )        = explode( '=', $line, 2 );
				$raw_stator[ trim( $label ) ] = trim( $value );
			}
		}
		if ( is_array( $raw_stator ) ) {
			foreach ( $raw_stator as $label => $value ) {
				$label = sanitize_text_field( (string) $label );
				if ( '' === $label || ! is_numeric( $value ) ) {
					continue;
				}
				$limit = (float) $value;
				if ( $limit >= 0 ) {
					$stator[ $label ] = $limit;
				}
			}
		}
		$out['stator_limits_a'] = $stator;

		$rows                      = isset( $input['telemetry_max_rows'] ) && is_numeric( $input['telemetry_max_rows'] )
			? absint( $input['telemetry_max_rows'] )
			: (int) $defaults['telemetry_max_rows'];
		$out['telemetry_max_rows'] = max( 100, min( 200000, $rows ) );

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
		$key    = isset( $args['key'] ) ? (string) $args['key'] : '';
		printf(
			'<input type="text" class="regular-text" name="%1$s[%2$s]" id="%2$s" value="%3$s" />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			esc_attr( isset( $option[ $key ] ) ? (string) $option[ $key ] : '' )
		);
		if ( ! empty( $args['label'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $args['label'] ) );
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
		$key    = isset( $args['key'] ) ? (string) $args['key'] : '';
		$min    = isset( $args['min'] ) ? $args['min'] : '';
		$max    = isset( $args['max'] ) ? $args['max'] : '';
		$step   = isset( $args['step'] ) ? $args['step'] : '1';
		printf(
			'<input type="number" class="small-text" name="%1$s[%2$s]" id="%2$s" value="%3$s" step="%4$s"%5$s%6$s />',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			esc_attr( isset( $option[ $key ] ) ? (string) $option[ $key ] : '' ),
			esc_attr( (string) $step ),
			'' !== $min ? ' min="' . esc_attr( (string) $min ) . '"' : '',
			'' !== $max ? ' max="' . esc_attr( (string) $max ) . '"' : ''
		);
		if ( ! empty( $args['label'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $args['label'] ) );
		}
	}

	/**
	 * Render a checkbox field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_checkbox_field( $args ) {
		$option = self::option();
		$key    = isset( $args['key'] ) ? (string) $args['key'] : '';
		printf(
			'<label><input type="checkbox" name="%1$s[%2$s]" id="%2$s" value="1" %3$s /> %4$s</label>',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			checked( ! empty( $option[ $key ] ), true, false ),
			esc_html( isset( $args['label'] ) ? (string) $args['label'] : '' )
		);
	}

	/**
	 * Render a select field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_select_field( $args ) {
		$option  = self::option();
		$key     = isset( $args['key'] ) ? (string) $args['key'] : '';
		$current = isset( $option[ $key ] ) ? (string) $option[ $key ] : '';
		$choices = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();

		printf(
			'<select name="%1$s[%2$s]" id="%2$s">',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key )
		);
		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( $current, (string) $value, false ),
				esc_html( (string) $label )
			);
		}
		echo '</select>';

		if ( ! empty( $args['label'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $args['label'] ) );
		}
	}

	/**
	 * Render a textarea field.
	 *
	 * @param array $args Field args.
	 * @return void
	 */
	public static function render_textarea_field( $args ) {
		$option = self::option();
		$key    = isset( $args['key'] ) ? (string) $args['key'] : '';
		$value  = isset( $option[ $key ] ) ? $option[ $key ] : '';

		if ( is_array( $value ) ) {
			$lines = array();
			foreach ( $value as $item_key => $item_value ) {
				if ( is_string( $item_key ) ) {
					$lines[] = $item_key . '=' . $item_value;
				} else {
					$lines[] = (string) $item_value;
				}
			}
			$value = implode( "\n", $lines );
		}

		printf(
			'<textarea class="large-text" rows="4" name="%1$s[%2$s]" id="%2$s">%3$s</textarea>',
			esc_attr( self::OPTION_NAME ),
			esc_attr( $key ),
			esc_textarea( (string) $value )
		);
		if ( ! empty( $args['label'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $args['label'] ) );
		}
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to manage Robotics Training settings.', 'mcp-ai-wpoos-pro' ) );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Robotics Training Toolkit', 'mcp-ai-wpoos-pro' ); ?></h1>
			<?php self::render_notice(); ?>
			<?php self::render_program_overview(); ?>
			<form method="post" action="options.php">
				<?php
				settings_fields( self::SETTINGS_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
			<h2><?php esc_html_e( 'Robot Companion Installations', 'mcp-ai-wpoos-pro' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wp_mcp_ai_robotics_install_companion_assistant" />
				<?php wp_nonce_field( 'wp_mcp_ai_robotics_install_companion_assistant', 'wp_mcp_ai_robotics_nonce' ); ?>
				<p><?php esc_html_e( 'Create or update the "Robot Companion — Pit Assistant" blueprint (idempotent, no network call).', 'mcp-ai-wpoos-pro' ); ?></p>
				<?php submit_button( __( 'Install Companion Assistant', 'mcp-ai-wpoos-pro' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wp_mcp_ai_robotics_install_knowledge" />
				<?php wp_nonce_field( 'wp_mcp_ai_robotics_install_knowledge', 'wp_mcp_ai_robotics_knowledge_nonce' ); ?>
				<p><?php esc_html_e( 'Install the bundled "robotics-companion" OKF knowledge bundle (idempotent local files).', 'mcp-ai-wpoos-pro' ); ?></p>
				<?php submit_button( __( 'Install Knowledge Bundle', 'mcp-ai-wpoos-pro' ), 'secondary', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the read-only programme overview panel.
	 *
	 * @return void
	 */
	private static function render_program_overview() {
		$programs = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 50,
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		echo '<h2>' . esc_html__( 'Programme Overview (read-only)', 'mcp-ai-wpoos-pro' ) . '</h2>';
		if ( empty( $programs ) ) {
			echo '<p>' . esc_html__( 'No training programmes yet. Create one with robotics_create_program, then import the seed curriculum with robotics_import_curriculum.', 'mcp-ai-wpoos-pro' ) . '</p>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr>';
		echo '<th>' . esc_html__( 'ID', 'mcp-ai-wpoos-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Name', 'mcp-ai-wpoos-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Season', 'mcp-ai-wpoos-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Status', 'mcp-ai-wpoos-pro' ) . '</th>';
		echo '<th>' . esc_html__( 'Lessons', 'mcp-ai-wpoos-pro' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $programs as $program ) {
			$lessons = WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( (int) $program->ID, array( 'status' => 'any' ) );
			echo '<tr>';
			echo '<td>' . (int) $program->ID . '</td>';
			echo '<td>' . esc_html( (string) $program->post_title ) . '</td>';
			echo '<td>' . esc_html( (string) get_post_meta( $program->ID, '_rt_program_season', true ) ) . '</td>';
			echo '<td>' . esc_html( (string) get_post_meta( $program->ID, '_rt_program_status', true ) ) . '</td>';
			echo '<td>' . count( $lessons ) . '</td>';
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Render a one-time notice.
	 *
	 * @return void
	 */
	private static function render_notice() {
		$notice = get_transient( self::NOTICE_TRANSIENT );
		if ( ! is_array( $notice ) || empty( $notice['message'] ) ) {
			return;
		}
		delete_transient( self::NOTICE_TRANSIENT );
		$type = 'success' === $notice['type'] ? 'success' : 'error';
		printf(
			'<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
			esc_attr( $type ),
			esc_html( (string) $notice['message'] )
		);
	}

	/**
	 * Redirect back to the settings page with a notice.
	 *
	 * @param string $type    success|error.
	 * @param string $message Notice text.
	 * @return void
	 */
	private static function finish( $type, $message ) {
		set_transient(
			self::NOTICE_TRANSIENT,
			array(
				'type'    => $type,
				'message' => $message,
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Handle the "Install Companion Assistant" button.
	 *
	 * Idempotent by the blueprint slug meta; no outbound network call.
	 *
	 * @return void
	 */
	public static function handle_install_companion_assistant() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to install the companion assistant.', 'mcp-ai-wpoos-pro' ) );
		}
		check_admin_referer( 'wp_mcp_ai_robotics_install_companion_assistant', 'wp_mcp_ai_robotics_nonce' );

		$path = dirname( __DIR__ ) . '/tools/robotics-training/data/robot-companion-assistant.json';
		if ( ! is_readable( $path ) ) {
			self::finish( 'error', __( 'The companion assistant blueprint file is missing.', 'mcp-ai-wpoos-pro' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local blueprint file.
		$raw       = file_get_contents( $path );
		$blueprint = json_decode( (string) $raw, true );
		if ( ! is_array( $blueprint ) || empty( $blueprint['slug'] ) || empty( $blueprint['title'] ) ) {
			self::finish( 'error', __( 'The companion assistant blueprint is invalid.', 'mcp-ai-wpoos-pro' ) );
		}

		$slug         = sanitize_key( (string) $blueprint['slug'] );
		$existing_ids = get_posts(
			array(
				'post_type'      => 'mcp_ai_assistant',
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Single slug lookup.
					array(
						'key'   => '_wp_mcp_ai_robotics_companion_slug',
						'value' => $slug,
					),
				),
			)
		);

		$settings = WP_MCP_AI_Robotics_Training_Settings::get_all();
		$provider = isset( $blueprint['provider'] ) ? sanitize_key( (string) $blueprint['provider'] ) : 'ollama';
		if ( ! empty( $settings['pit_model_provider'] ) ) {
			$provider = (string) $settings['pit_model_provider'];
		}
		$model = ! empty( $settings['pit_model'] ) ? (string) $settings['pit_model'] : ( isset( $blueprint['model'] ) ? (string) $blueprint['model'] : '' );

		$tools = isset( $blueprint['tools'] ) && is_array( $blueprint['tools'] ) ? array_map( 'sanitize_key', $blueprint['tools'] ) : array();
		if ( apply_filters( 'wp_mcp_ai_robotics_companion_enable_pit_report_tool', false ) && ! empty( $blueprint['optional_tools'] ) && is_array( $blueprint['optional_tools'] ) ) {
			$tools = array_values( array_unique( array_merge( $tools, array_map( 'sanitize_key', $blueprint['optional_tools'] ) ) ) );
		}

		$post_data = array(
			'post_type'    => 'mcp_ai_assistant',
			'post_title'   => sanitize_text_field( (string) $blueprint['title'] ),
			'post_content' => isset( $blueprint['description'] ) ? sanitize_textarea_field( (string) $blueprint['description'] ) : '',
			'post_status'  => 'publish',
		);

		if ( ! empty( $existing_ids ) ) {
			$post_data['ID'] = (int) $existing_ids[0];
			$saved           = wp_update_post( $post_data, true );
		} else {
			$saved = wp_insert_post( $post_data, true );
		}

		if ( is_wp_error( $saved ) || empty( $saved ) ) {
			self::finish( 'error', __( 'The companion assistant could not be saved.', 'mcp-ai-wpoos-pro' ) );
		}

		$assistant_id = (int) $saved;

		$temperature = isset( $blueprint['temperature'] ) ? (float) $blueprint['temperature'] : 0.2;
		$prompt      = isset( $blueprint['system_prompt'] ) ? sanitize_textarea_field( (string) $blueprint['system_prompt'] ) : '';

		update_post_meta( $assistant_id, '_wp_mcp_ai_provider', $provider );
		update_post_meta( $assistant_id, '_wp_mcp_ai_model', $model );
		update_post_meta( $assistant_id, '_wp_mcp_ai_temperature', $temperature );
		update_post_meta( $assistant_id, '_wp_mcp_ai_system_prompt', $prompt );
		update_post_meta( $assistant_id, '_wp_mcp_ai_tools', $tools );
		update_post_meta( $assistant_id, '_wp_mcp_ai_robotics_companion_slug', $slug );

		if ( ! empty( $blueprint['knowledge_bundle'] ) ) {
			update_post_meta( $assistant_id, '_wp_mcp_ai_robotics_companion_bundle', sanitize_key( (string) $blueprint['knowledge_bundle'] ) );
		}

		if ( ! empty( $existing_ids ) ) {
			self::finish(
				'success',
				/* translators: %d: assistant post ID */
				sprintf( __( 'Companion assistant updated (ID %d).', 'mcp-ai-wpoos-pro' ), $assistant_id )
			);
		}

		self::finish(
			'success',
			/* translators: %d: assistant post ID */
			sprintf( __( 'Companion assistant created (ID %d).', 'mcp-ai-wpoos-pro' ), $assistant_id )
		);
	}

	/**
	 * Handle the "Install Knowledge Bundle" button.
	 *
	 * Writes the bundled `robotics-companion` OKF concepts to the local
	 * knowledge root. Idempotent; no outbound network call.
	 *
	 * @return void
	 */
	public static function handle_install_knowledge() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to install the knowledge bundle.', 'mcp-ai-wpoos-pro' ) );
		}
		check_admin_referer( 'wp_mcp_ai_robotics_install_knowledge', 'wp_mcp_ai_robotics_knowledge_nonce' );

		$path = dirname( __DIR__ ) . '/tools/robotics-training/data/robotics-companion-bundle.json';
		if ( ! is_readable( $path ) ) {
			self::finish( 'error', __( 'The robotics-companion knowledge bundle file is missing.', 'mcp-ai-wpoos-pro' ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local bundle file.
		$raw  = file_get_contents( $path );
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) || empty( $data['concepts'] ) || ! is_array( $data['concepts'] ) ) {
			self::finish( 'error', __( 'The robotics-companion knowledge bundle file is invalid.', 'mcp-ai-wpoos-pro' ) );
		}

		$bundle_name = isset( $data['bundle'] ) ? sanitize_key( (string) $data['bundle'] ) : 'robotics-companion';

		if ( ! class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ) || ! class_exists( 'WP_MCP_AI_OKF_Writer' ) ) {
			self::maybe_load_okf_classes();
		}
		if ( ! class_exists( 'WP_MCP_AI_OKF_Bundle_Manager' ) || ! class_exists( 'WP_MCP_AI_OKF_Writer' ) ) {
			self::finish( 'error', __( 'The OKF writer is not available on this site.', 'mcp-ai-wpoos-pro' ) );
		}

		$manager = new WP_MCP_AI_OKF_Bundle_Manager();
		$root    = $manager->resolve_bundle_root( $bundle_name, true );
		if ( is_wp_error( $root ) ) {
			self::finish( 'error', $root->get_error_message() );
		}

		$writer  = new WP_MCP_AI_OKF_Writer( $root );
		$ensured = $writer->ensure_bundle_root();
		if ( is_wp_error( $ensured ) ) {
			self::finish( 'error', $ensured->get_error_message() );
		}

		$written = 0;
		$failed  = 0;
		foreach ( $data['concepts'] as $concept ) {
			if ( ! is_array( $concept ) || empty( $concept['id'] ) || empty( $concept['type'] ) ) {
				++$failed;
				continue;
			}

			$frontmatter = array(
				'type'   => sanitize_text_field( (string) $concept['type'] ),
				'status' => isset( $concept['status'] ) ? sanitize_key( (string) $concept['status'] ) : 'stable',
			);
			if ( ! empty( $concept['title'] ) ) {
				$frontmatter['title'] = sanitize_text_field( (string) $concept['title'] );
			}
			if ( ! empty( $concept['description'] ) ) {
				$frontmatter['description'] = sanitize_text_field( (string) $concept['description'] );
			}
			if ( ! empty( $concept['tags'] ) && is_array( $concept['tags'] ) ) {
				$frontmatter['tags'] = array_values( array_filter( array_map( 'sanitize_key', $concept['tags'] ) ) );
			}
			if ( ! empty( $concept['sources'] ) && is_array( $concept['sources'] ) ) {
				$sources = array();
				foreach ( $concept['sources'] as $source ) {
					if ( ! is_array( $source ) || empty( $source['resource'] ) ) {
						continue;
					}
					$entry = array( 'resource' => esc_url_raw( (string) $source['resource'] ) );
					if ( ! empty( $source['id'] ) ) {
						$entry['id'] = sanitize_key( (string) $source['id'] );
					}
					if ( ! empty( $source['title'] ) ) {
						$entry['title'] = sanitize_text_field( (string) $source['title'] );
					}
					if ( ! empty( $source['author'] ) ) {
						$entry['author'] = sanitize_text_field( (string) $source['author'] );
					}
					$sources[] = $entry;
				}
				if ( ! empty( $sources ) ) {
					$frontmatter['sources'] = $sources;
				}
			}

			$body   = isset( $concept['body'] ) ? (string) $concept['body'] : '';
			$result = $writer->write_concept( (string) $concept['id'], $frontmatter, $body );
			if ( is_wp_error( $result ) ) {
				++$failed;
				continue;
			}
			++$written;
		}

		$writer->regenerate_index();

		self::finish(
			$failed > 0 ? 'error' : 'success',
			/* translators: 1: bundle name, 2: concepts written, 3: concepts failed */
			sprintf( __( 'Knowledge bundle "%1$s" installed: %2$d concepts written, %3$d failed.', 'mcp-ai-wpoos-pro' ), $bundle_name, $written, $failed )
		);
	}

	/**
	 * Load the OKF core classes on demand when the base bootstrap has not
	 * loaded them yet (e.g. during partial admin bootstrap or tests).
	 *
	 * @return void
	 */
	private static function maybe_load_okf_classes() {
		$base = defined( 'WP_MCP_AI_PATH' ) ? WP_MCP_AI_PATH : dirname( __DIR__, 4 ) . '/';
		foreach ( array( 'parser', 'reader', 'writer', 'bundle-manager' ) as $suffix ) {
			$file = $base . 'includes/okf/class-wp-mcp-ai-okf-' . $suffix . '.php';
			if ( is_readable( $file ) ) {
				require_once $file;
			}
		}
	}
}
