<?php
// phpcs:disable -- Standalone CLI oracle harness with minimal WordPress stubs; not loaded by WordPress or PHPUnit.
/**
 * Standalone oracle harness for the Robotics Training toolkit.
 *
 * Runs the deterministic curriculum, progress, session and run-metric engines
 * against the fixtures WITHOUT WordPress, via minimal stubs.
 *
 * Usage: php tests/pro/tools/robotics-training/smoke-run.php
 *
 * @package WP_MCP_AI_Pro
 */

// --- Minimal WordPress stubs -------------------------------------------------

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 4 ) . '/' );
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
		private $code;

		/**
		 * Error message.
		 *
		 * @var string
		 */
		private $message;

		/**
		 * Error data.
		 *
		 * @var mixed
		 */
		private $data;

		/**
		 * Constructor.
		 *
		 * @param string $code    Error code.
		 * @param string $message Error message.
		 * @param mixed  $data    Optional data.
		 */
		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/**
		 * Error code.
		 *
		 * @return string
		 */
		public function get_error_code() {
			return $this->code;
		}

		/**
		 * Error message.
		 *
		 * @return string
		 */
		public function get_error_message() {
			return $this->message;
		}

		/**
		 * Error data.
		 *
		 * @return mixed
		 */
		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	/**
	 * Whether a value is a WP_Error.
	 *
	 * @param mixed $thing Value.
	 * @return bool
	 */
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Translation passthrough.
	 *
	 * @param string $text   Text.
	 * @param string $domain Unused domain.
	 * @return string
	 */
	function __( $text, $domain = '' ) {
		return $text;
	}
}

if ( ! function_exists( 'absint' ) ) {
	/**
	 * Absolute integer.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	function absint( $value ) {
		return abs( (int) $value );
	}
}

if ( ! function_exists( 'wp_parse_args' ) ) {
	/**
	 * Merge arguments over defaults.
	 *
	 * @param array $args     Arguments.
	 * @param array $defaults Defaults.
	 * @return array
	 */
	function wp_parse_args( $args, $defaults = array() ) {
		return array_merge( $defaults, (array) $args );
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	/**
	 * Sanitize a key.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_key( $value ) {
		return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) );
	}
}

if ( ! function_exists( 'sanitize_title' ) ) {
	/**
	 * Sanitize a slug.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_title( $value ) {
		$value = strtolower( trim( (string) $value ) );
		$value = preg_replace( '/[^a-z0-9]+/', '-', $value );
		return trim( (string) $value, '-' );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	/**
	 * Sanitize a single-line text field.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_text_field( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	/**
	 * Sanitize a textarea field.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function sanitize_textarea_field( $value ) {
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Escape a URL for storage.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	function esc_url_raw( $value ) {
		return trim( (string) $value );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	/**
	 * JSON encoding wrapper.
	 *
	 * @param mixed $data Data.
	 * @return string|false
	 */
	function wp_json_encode( $data ) {
		return json_encode( $data );
	}
}

$GLOBALS['_nv_smoke_options'] = array();

if ( ! function_exists( 'get_option' ) ) {
	/**
	 * Option read from the in-memory stub store.
	 *
	 * @param string $key     Option name.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	function get_option( $key, $default = false ) {
		return array_key_exists( $key, $GLOBALS['_nv_smoke_options'] ) ? $GLOBALS['_nv_smoke_options'][ $key ] : $default;
	}
}

if ( ! function_exists( 'wp_timezone_string' ) ) {
	/**
	 * Site timezone stub.
	 *
	 * @return string
	 */
	function wp_timezone_string() {
		return 'UTC';
	}
}

// --- Helpers -----------------------------------------------------------------

$GLOBALS['_nv_smoke_failures'] = 0;
$GLOBALS['_nv_smoke_checks']   = 0;

/**
 * Assert equality and print PASS/FAIL.
 *
 * @param string $label    Check label.
 * @param mixed  $actual   Actual value.
 * @param mixed  $expected Expected value.
 * @return void
 */
function nv_smoke_same( $label, $actual, $expected ) {
	++$GLOBALS['_nv_smoke_checks'];
	if ( $actual === $expected ) {
		echo "PASS  {$label}\n";
		return;
	}
	++$GLOBALS['_nv_smoke_failures'];
	echo "FAIL  {$label}\n";
	echo '      expected: ' . var_export( $expected, true ) . "\n";
	echo '      actual:   ' . var_export( $actual, true ) . "\n";
}

/**
 * Assert truthiness and print PASS/FAIL.
 *
 * @param string $label  Check label.
 * @param bool   $actual Condition.
 * @return void
 */
function nv_smoke_ok( $label, $actual ) {
	nv_smoke_same( $label, (bool) $actual, true );
}

// --- Load the pure toolkit classes ------------------------------------------

$root     = dirname( __DIR__, 4 );
$toolkit  = $root . '/addons/pro/includes/tools/robotics-training';
$fixtures = $toolkit . '/tests/fixtures';

$required = array(
	'class-wp-mcp-ai-robotics-training-settings.php',
	'class-wp-mcp-ai-robotics-training-standards.php',
	'class-wp-mcp-ai-robotics-training-curriculum-service.php',
	'class-wp-mcp-ai-robotics-training-progress-service.php',
	'class-wp-mcp-ai-robotics-training-session-service.php',
	'class-wp-mcp-ai-robotics-training-run-parser.php',
	'class-wp-mcp-ai-robotics-training-run-parser-csv.php',
	'class-wp-mcp-ai-robotics-training-run-parser-json.php',
	'class-wp-mcp-ai-robotics-training-run-metrics.php',
	'class-wp-mcp-ai-robotics-training-presets.php',
);
foreach ( $required as $file ) {
	require_once $toolkit . '/' . $file;
}

$expected = require $fixtures . '/expected-values.php';

// --- 1. Curriculum -----------------------------------------------------------

$seed = WP_MCP_AI_Robotics_Training_Curriculum_Service::seed_catalog();
nv_smoke_ok( 'seed catalog loads', is_array( $seed ) );
nv_smoke_same( 'seed tracks count', isset( $seed['tracks'] ) ? count( $seed['tracks'] ) : -1, $expected['curriculum']['seed_tracks'] );
nv_smoke_same(
	'seed lessons count',
	isset( $seed['tracks'][0]['lessons'] ) ? count( $seed['tracks'][0]['lessons'] ) : -1,
	$expected['curriculum']['seed_lessons']
);
nv_smoke_ok( 'seed catalog validates', true === WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $seed ) );

$mini     = json_decode( (string) file_get_contents( $fixtures . '/curriculum.json' ), true );
$prepared = WP_MCP_AI_Robotics_Training_Curriculum_Service::prepare_catalog( $mini );
nv_smoke_ok( 'mini catalog prepares', ! is_wp_error( $prepared ) );
nv_smoke_same(
	'mini lessons count',
	! is_wp_error( $prepared ) ? count( $prepared['tracks'][0]['lessons'] ) : -1,
	$expected['curriculum']['mini_lessons']
);
nv_smoke_same(
	'mini lesson B prerequisite resolved to slug',
	! is_wp_error( $prepared ) ? $prepared['tracks'][0]['lessons'][1]['prerequisites'][0] : '',
	'lesson-a'
);

$cycle        = json_decode( (string) file_get_contents( $fixtures . '/curriculum-cycle.json' ), true );
$cycle_result = WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $cycle );
nv_smoke_ok( 'cycle catalog rejected', is_wp_error( $cycle_result ) );
nv_smoke_same( 'cycle error code', is_wp_error( $cycle_result ) ? $cycle_result->get_error_code() : '', 'robotics_curriculum_cycle' );

$unknown = $mini;
$unknown['tracks'][0]['lessons'][0]['prerequisites'] = array( 'does-not-exist' );
$unknown_result                                      = WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $unknown );
nv_smoke_same( 'unknown prerequisite error code', is_wp_error( $unknown_result ) ? $unknown_result->get_error_code() : '', 'robotics_unknown_prerequisite' );

// --- 2. Progress oracle -----------------------------------------------------

$fixture  = require $fixtures . '/progress-fixture.php';
$progress = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data(
	$fixture['lessons'],
	$fixture['checkoffs'],
	$fixture['sessions'],
	10
);
$exp10    = $expected['progress']['trainee_10'];
nv_smoke_same( 'progress t10 completion_pct', $progress['completion_pct'], $exp10['completion_pct'] );
nv_smoke_same( 'progress t10 assigned_completion_pct', $progress['assigned_completion_pct'], $exp10['assigned_completion_pct'] );
nv_smoke_same( 'progress t10 attendance_pct', $progress['attendance_pct'], $exp10['attendance_pct'] );
nv_smoke_same( 'progress t10 next_lesson id', isset( $progress['next_lesson']['id'] ) ? (int) $progress['next_lesson']['id'] : 0, $exp10['next_lesson_id'] );
nv_smoke_same( 'progress t10 competencies', $progress['competencies_earned'], $exp10['competencies'] );
nv_smoke_same( 'progress t10 evidence_count', $progress['evidence_count'], $exp10['evidence_count'] );
nv_smoke_same( 'progress t10 open_returns', count( $progress['open_returns'] ), $exp10['open_returns_count'] );
nv_smoke_same( 'progress t10 denominator published', $progress['denominators']['published_lessons'], $exp10['published_lessons'] );
nv_smoke_same( 'progress t10 denominator assigned', $progress['denominators']['assigned_lessons'], $exp10['assigned_lessons'] );
nv_smoke_same( 'progress t10 denominator passed', $progress['denominators']['passed_lessons'], $exp10['passed_lessons'] );
nv_smoke_same( 'progress t10 completed sessions', $progress['denominators']['completed_sessions_with_attendance'], $exp10['completed_sessions'] );
nv_smoke_same( 'progress t10 attendance rows', $progress['denominators']['attendance_rows'], $exp10['attendance_rows'] );

$returned = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data( $fixture['lessons'], $fixture['checkoffs'], $fixture['sessions'], 20 );
nv_smoke_same( 'progress t20 completion_pct', $returned['completion_pct'], $expected['progress']['trainee_20']['completion_pct'] );
nv_smoke_same( 'progress t20 open_returns', count( $returned['open_returns'] ), $expected['progress']['trainee_20']['open_returns_count'] );
$suggested = ! empty( $returned['open_returns'] ) ? 'resubmit_checkoff' : ( null !== $returned['next_lesson'] ? 'start_lesson' : 'all_done' );
nv_smoke_same( 'progress t20 suggested action', $suggested, $expected['progress']['trainee_20']['suggested_action'] );

$done = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data( $fixture['lessons'], $fixture['checkoffs'], $fixture['sessions'], 30 );
nv_smoke_same( 'progress t30 completion_pct', $done['completion_pct'], $expected['progress']['trainee_30']['completion_pct'] );
nv_smoke_same( 'progress t30 next_lesson', $done['next_lesson'], $expected['progress']['trainee_30']['next_lesson'] );
nv_smoke_same( 'progress t30 competencies', $done['competencies_earned'], $expected['progress']['trainee_30']['competencies'] );

$empty = WP_MCP_AI_Robotics_Training_Progress_Service::summarize_data( array(), array(), array(), 1 );
nv_smoke_same( 'progress empty completion_pct', $empty['completion_pct'], $expected['progress']['empty']['completion_pct'] );
nv_smoke_same( 'progress empty attendance_pct', $empty['attendance_pct'], $expected['progress']['empty']['attendance_pct'] );
nv_smoke_same( 'progress empty next_lesson', $empty['next_lesson'], $expected['progress']['empty']['next_lesson'] );

// --- 3. Sessions & timezones ------------------------------------------------

$dec = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16T14:00:00+02:00' );
nv_smoke_ok( 'dec datetime parses', $dec instanceof DateTimeImmutable );
$dec_utc = $dec instanceof DateTimeImmutable ? $dec->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' ) : '';
nv_smoke_same(
	'dec Jerusalem -> Colombo',
	WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $dec_utc, 'Asia/Colombo' ),
	$expected['timezones']['dec_colombo']
);

$jul     = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-07-16T14:00:00+03:00' );
$jul_utc = $jul instanceof DateTimeImmutable ? $jul->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'c' ) : '';
nv_smoke_same(
	'jul Jerusalem -> Colombo',
	WP_MCP_AI_Robotics_Training_Session_Service::utc_to_local( $jul_utc, 'Asia/Colombo' ),
	$expected['timezones']['jul_colombo']
);

$naive = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16 14:00:00' );
nv_smoke_same( 'naive datetime without tz rejected', is_wp_error( $naive ) ? $naive->get_error_code() : '', 'robotics_invalid_timezone' );

$naive_tz = WP_MCP_AI_Robotics_Training_Session_Service::parse_datetime( '2026-12-16 14:00:00', 'Asia/Colombo' );
nv_smoke_ok( 'naive datetime with tz accepted', $naive_tz instanceof DateTimeImmutable );
if ( $naive_tz instanceof DateTimeImmutable ) {
	nv_smoke_same( 'naive datetime interpreted in tz', $naive_tz->format( 'c' ), '2026-12-16T14:00:00+05:30' );
}

$bad_range = WP_MCP_AI_Robotics_Training_Session_Service::validate_range(
	new DateTimeImmutable( '2026-12-16T15:00:00+00:00' ),
	new DateTimeImmutable( '2026-12-16T14:00:00+00:00' )
);
nv_smoke_same( 'reversed range rejected', is_wp_error( $bad_range ) ? $bad_range->get_error_code() : '', 'robotics_invalid_time_range' );

$long_range = WP_MCP_AI_Robotics_Training_Session_Service::validate_range(
	new DateTimeImmutable( '2026-12-16T08:00:00+00:00' ),
	new DateTimeImmutable( '2026-12-16T16:30:00+00:00' )
);
nv_smoke_same( 'range over 8h rejected', is_wp_error( $long_range ) ? $long_range->get_error_code() : '', 'robotics_invalid_time_range' );

$ics = WP_MCP_AI_Robotics_Training_Session_Service::build_ics(
	array(
		'id'          => 7,
		'title'       => 'Lesson, 1; test',
		'start_utc'   => '2026-12-16T12:00:00+00:00',
		'end_utc'     => '2026-12-16T13:00:00+00:00',
		'meeting_url' => 'https://example.test/meet',
		'location'    => 'Room 1',
	),
	'20261216T090000Z'
);
nv_smoke_ok( 'ICS begins with VCALENDAR', 0 === strpos( $ics, "BEGIN:VCALENDAR\r\n" ) );
nv_smoke_ok( 'ICS uid', false !== strpos( $ics, 'UID:rt-session-7@robotics-training' ) );
nv_smoke_ok( 'ICS dtstart', false !== strpos( $ics, 'DTSTART:' . $expected['timezones']['ics_dtstart'] ) );
nv_smoke_ok( 'ICS dtend', false !== strpos( $ics, 'DTEND:' . $expected['timezones']['ics_dtend'] ) );
nv_smoke_ok( 'ICS summary escaped', false !== strpos( $ics, $expected['timezones']['ics_summary'] ) );
nv_smoke_ok( 'ICS ends with CRLF', "\r\n" === substr( $ics, -2 ) );

// --- 4. Run parsers + metrics ------------------------------------------------

$csv_parser  = new WP_MCP_AI_Robotics_Training_Run_Parser_CSV();
$json_parser = new WP_MCP_AI_Robotics_Training_Run_Parser_JSON( 'advantagescope_json' );

$base_csv   = file_get_contents( $fixtures . '/run/base.csv' );
$parsed_csv = $csv_parser->parse( $base_csv );
nv_smoke_ok( 'base CSV parses', is_array( $parsed_csv ) && isset( $parsed_csv['channels'] ) );
nv_smoke_same( 'base CSV channel count', is_array( $parsed_csv ) ? count( $parsed_csv['channels'] ) : -1, 5 );
nv_smoke_same( 'base CSV warnings empty', is_array( $parsed_csv ) ? $parsed_csv['warnings'] : array( 'x' ), array() );

$channel_map = array(
	'voltage'         => 'voltage',
	'loop_time'       => 'loop_time_ms',
	'can_utilization' => 'can_utilization_pct',
	'motor_currents'  => array(
		'drive_left'  => 'motor_current_drive_left',
		'drive_right' => 'motor_current_drive_right',
	),
);
$thresholds  = array(
	'stator_limits_a' => array( 'drive_left' => 25.0 ),
);

$base_metrics = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $parsed_csv, $channel_map, $thresholds );
$exp_run      = $expected['run']['base'];
$m            = $base_metrics['metrics'];

nv_smoke_same( 'metric duration_s', $m['duration_s']['value'], $exp_run['duration_s'] );
nv_smoke_same( 'metric sample_count', $m['sample_count']['value'], $exp_run['sample_count'] );
nv_smoke_same( 'metric voltage_min_v', $m['voltage_min_v']['value'], $exp_run['voltage_min_v'] );
nv_smoke_same( 'metric voltage_mean_v', $m['voltage_mean_v']['value'], $exp_run['voltage_mean_v'] );
nv_smoke_same( 'metric voltage_dip_count', $m['voltage_dip_count']['value'], $exp_run['voltage_dip_count'] );
nv_smoke_same( 'metric voltage_time_below_threshold_s', $m['voltage_time_below_threshold_s']['value'], $exp_run['voltage_time_below'] );
nv_smoke_same( 'metric loop_time_p95_ms', $m['loop_time_p95_ms']['value'], $exp_run['loop_time_p95_ms'] );
nv_smoke_same( 'metric loop_time_p99_ms', $m['loop_time_p99_ms']['value'], $exp_run['loop_time_p99_ms'] );
nv_smoke_same( 'metric loop_time_max_ms', $m['loop_time_max_ms']['value'], $exp_run['loop_time_max_ms'] );
nv_smoke_same( 'metric loop_overrun_count', $m['loop_overrun_count']['value'], $exp_run['loop_overrun_count'] );
nv_smoke_same( 'metric can_utilization_max_pct', $m['can_utilization_max_pct']['value'], $exp_run['can_utilization_max'] );
nv_smoke_same( 'metric can_utilization_mean_pct', $m['can_utilization_mean_pct']['value'], $exp_run['can_utilization_mean'] );
nv_smoke_same( 'metric motor left max', $m['motor_current_max_a.drive_left']['value'], $exp_run['motor_left_max_a'] );
nv_smoke_same( 'metric motor right max', $m['motor_current_max_a.drive_right']['value'], $exp_run['motor_right_max_a'] );
nv_smoke_same( 'metric motor left over limit', $m['motor_current_over_limit.drive_left']['value'], true );

$codes = array_column( $base_metrics['anomalies'], 'code' );
nv_smoke_same(
	'base anomalies order',
	$codes,
	array_merge( $exp_run['anomalies'], array( 'motor_current_over_limit' ) )
);
nv_smoke_same( 'coverage motor count', $base_metrics['coverage']['motor_currents'], $exp_run['coverage_motor_count'] );
nv_smoke_same( 'coverage missing roles', $base_metrics['coverage']['missing_roles'], array() );
nv_smoke_same( 'coverage timestamps', $base_metrics['coverage']['timestamps'], true );

// No stator limit configured -> no motor_current_over_limit anomaly.
$base_no_limits = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $parsed_csv, $channel_map );
$codes_no_limit = array_column( $base_no_limits['anomalies'], 'code' );
nv_smoke_same( 'base anomalies without stator limits', $codes_no_limit, $exp_run['anomalies'] );

// JSON parity: same channels produce identical metrics + anomalies.
$parsed_json = $json_parser->parse( file_get_contents( $fixtures . '/run/base.json' ) );
nv_smoke_ok( 'base JSON parses', is_array( $parsed_json ) && isset( $parsed_json['channels'] ) );
nv_smoke_same( 'base JSON format label', is_array( $parsed_json ) ? $parsed_json['format'] : '', 'advantagescope_json' );

$json_metrics = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $parsed_json, $channel_map, $thresholds );
nv_smoke_same(
	'JSON metrics identical to CSV metrics',
	WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $json_metrics['metrics'] ),
	WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $base_metrics['metrics'] )
);
nv_smoke_same(
	'JSON anomalies identical to CSV anomalies',
	WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $json_metrics['anomalies'] ),
	WP_MCP_AI_Robotics_Training_Run_Metrics::canonical_json( $base_metrics['anomalies'] )
);

// Missing loop-time channel.
$missing_csv = $csv_parser->parse( file_get_contents( $fixtures . '/run/missing-loop.csv' ) );
$missing     = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $missing_csv );
nv_smoke_same( 'missing-loop coverage loop_time', $missing['coverage']['loop_time'], false );
nv_smoke_same( 'missing-loop coverage loop_time flag', $missing['coverage']['loop_time'], false );
nv_smoke_same( 'missing-loop missing roles', $missing['coverage']['missing_roles'], array( 'loop_time' ) );
nv_smoke_same( 'missing-loop p95 null', $missing['metrics']['loop_time_p95_ms'], null );
$missing_codes = array_column( $missing['anomalies'], 'code' );
nv_smoke_ok( 'missing-loop missing_channels anomaly', in_array( 'missing_channels', $missing_codes, true ) );

// Compare base vs compare (auto roles so channel sets differ).
$base_auto      = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $parsed_csv );
$compare_parsed = $csv_parser->parse( file_get_contents( $fixtures . '/run/compare.csv' ) );
$compare_auto   = WP_MCP_AI_Robotics_Training_Run_Metrics::compute( $compare_parsed );
$compared       = WP_MCP_AI_Robotics_Training_Run_Metrics::compare( $base_auto['metrics'], $compare_auto['metrics'] );

$voltage_delta = null;
foreach ( $compared['deltas'] as $delta ) {
	if ( 'voltage_min_v' === $delta['metric'] ) {
		$voltage_delta = $delta;
		break;
	}
}
nv_smoke_ok( 'compare has voltage_min_v delta', null !== $voltage_delta );
if ( null !== $voltage_delta ) {
	nv_smoke_same( 'compare voltage delta', $voltage_delta['delta'], $expected['run']['compare']['voltage_delta'] );
}
nv_smoke_ok( 'compare missing_in_base lists shooter current', in_array( $expected['run']['compare']['missing_in_base'], $compared['missing_in_base'], true ) );
nv_smoke_ok( 'compare shared metrics lists voltage', in_array( 'voltage_min_v', $compared['shared_metrics'], true ) );

// Nearest-rank percentile sanity.
$one_to_hundred = range( 1, 100 );
nv_smoke_same( 'nearest_rank p95', WP_MCP_AI_Robotics_Training_Run_Metrics::nearest_rank( $one_to_hundred, 95 ), $expected['run']['percentile']['p95'] );
nv_smoke_same( 'nearest_rank p99', WP_MCP_AI_Robotics_Training_Run_Metrics::nearest_rank( $one_to_hundred, 99 ), $expected['run']['percentile']['p99'] );

// Parser guards.
$empty_csv = $csv_parser->parse( '' );
nv_smoke_same( 'empty CSV rejected', is_wp_error( $empty_csv ) ? $empty_csv->get_error_code() : '', 'robotics_invalid_run_data' );
$too_large = $csv_parser->parse( str_repeat( 'a', 1048577 ) );
nv_smoke_same( 'oversize CSV rejected', is_wp_error( $too_large ) ? $too_large->get_error_code() : '', 'robotics_run_too_large' );
$bad_json = $json_parser->parse( '{"nope": 1}' );
nv_smoke_same( 'unsupported JSON shape rejected', is_wp_error( $bad_json ) ? $bad_json->get_error_code() : '', 'robotics_unsupported_format' );
$non_numeric_csv = $csv_parser->parse( "timestamp,voltage\n0,12.6\n0.02,abc\n" );
nv_smoke_ok( 'non-numeric samples warn', is_array( $non_numeric_csv ) && ! empty( $non_numeric_csv['warnings'] ) );

// --- 5. Presets --------------------------------------------------------------

$GLOBALS['_nv_smoke_options']['wp_mcp_ai_robotics_training_settings'] = array( 'enable_robot_companion' => true );
$schedules = WP_MCP_AI_Robotics_Training_Presets::schedules();
$workflows = WP_MCP_AI_Robotics_Training_Presets::workflows();
nv_smoke_same( 'schedules count with companion on', count( $schedules ), 4 );
nv_smoke_same( 'workflows count with companion on', count( $workflows ), 4 );
nv_smoke_ok( 'pit run review schedule present', isset( $schedules['robotics_weekly_pit_run_review'] ) );
nv_smoke_ok( 'robot_run_triage workflow present', isset( $workflows['robot_run_triage'] ) );

foreach ( $workflows as $id => $workflow ) {
	$has_keys = isset( $workflow['name'], $workflow['description'], $workflow['category'], $workflow['icon'], $workflow['tags'], $workflow['nodes'], $workflow['edges'] );
	nv_smoke_ok( "workflow {$id} required keys", $has_keys );
	if ( $has_keys ) {
		$node_ids = array_column( $workflow['nodes'], 'id' );
		$edges_ok = true;
		foreach ( $workflow['edges'] as $edge ) {
			if ( ! in_array( $edge['source'], $node_ids, true ) || ! in_array( $edge['target'], $node_ids, true ) ) {
				$edges_ok = false;
				break;
			}
		}
		nv_smoke_ok( "workflow {$id} edges reference nodes", $edges_ok );
	}
}

$GLOBALS['_nv_smoke_options']['wp_mcp_ai_robotics_training_settings'] = array( 'enable_robot_companion' => false );
$schedules_off = WP_MCP_AI_Robotics_Training_Presets::schedules();
$workflows_off = WP_MCP_AI_Robotics_Training_Presets::workflows();
nv_smoke_same( 'schedules count with companion off', count( $schedules_off ), 3 );
nv_smoke_same( 'workflows count with companion off', count( $workflows_off ), 3 );
nv_smoke_ok( 'pit run review schedule hidden when off', ! isset( $schedules_off['robotics_weekly_pit_run_review'] ) );
nv_smoke_ok( 'robot_run_triage workflow hidden when off', ! isset( $workflows_off['robot_run_triage'] ) );

// --- Summary -----------------------------------------------------------------

echo "\n";
echo sprintf( '%d checks, %d failure(s).', $GLOBALS['_nv_smoke_checks'], $GLOBALS['_nv_smoke_failures'] ) . "\n";
exit( $GLOBALS['_nv_smoke_failures'] > 0 ? 1 : 0 );
