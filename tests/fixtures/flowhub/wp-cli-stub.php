<?php
/**
 * Minimal WP_CLI double for FlowHub CLI tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   2.5.0
 */

if ( ! defined( 'WP_CLI' ) ) {
	define( 'WP_CLI', true );
}

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Minimal WP_CLI double.
	 */
	class WP_CLI {

		/**
		 * Captured output lines.
		 *
		 * @var array
		 */
		public static $lines = array();

		/**
		 * Last error message.
		 *
		 * @var string
		 */
		public static $last_error = '';

		/**
		 * Last success message.
		 *
		 * @var string
		 */
		public static $last_success = '';

		/**
		 * Last log message.
		 *
		 * @var string
		 */
		public static $last_log = '';

		/**
		 * Last line message.
		 *
		 * @var string
		 */
		public static $last_line = '';

		/**
		 * Capture a line of output.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function line( $message ) {
			self::$last_line = $message;
			self::$lines[]   = $message;
		}

		/**
		 * Capture a log line.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function log( $message ) {
			self::$last_log = $message;
			self::$lines[]  = $message;
		}

		/**
		 * Capture a success message.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function success( $message ) {
			self::$last_success = $message;
			self::$lines[]      = 'SUCCESS: ' . $message;
		}

		/**
		 * Convert an error into an exception so tests can assert it.
		 *
		 * @param string $message Message.
		 * @param bool   $exit    Whether to throw (mirrors WP_CLI::error).
		 * @return void
		 * @throws RuntimeException When $exit is true.
		 */
		public static function error( $message, $exit = true ) {
			self::$last_error = $message;
			if ( $exit ) {
				throw new RuntimeException( $message );
			}
		}

		/**
		 * No-op confirmation prompt.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function confirm( $message ) {
			unset( $message );
		}

		/**
		 * No-op hook registration.
		 *
		 * @param string   $when     Hook timing.
		 * @param callable $callback Callback.
		 * @return void
		 */
		public static function add_hook( $when, $callback ) {
			unset( $when, $callback );
		}

		/**
		 * Ignore command registration.
		 *
		 * @param string $name     Command name.
		 * @param mixed  $callback Callback.
		 * @return void
		 */
		public static function add_command( $name, $callback ) {
			unset( $name, $callback );
		}
	}
}
