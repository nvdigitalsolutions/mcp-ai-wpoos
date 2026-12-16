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
		 * Capture a line of output.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function line( $message ) {
			self::$lines[] = $message;
		}

		/**
		 * Capture a log line.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function log( $message ) {
			self::$lines[] = $message;
		}

		/**
		 * Capture a success message.
		 *
		 * @param string $message Message.
		 * @return void
		 */
		public static function success( $message ) {
			self::$lines[] = 'SUCCESS: ' . $message;
		}

		/**
		 * Convert an error into an exception so tests can assert it.
		 *
		 * @param string $message Message.
		 * @return void
		 * @throws RuntimeException Always.
		 */
		public static function error( $message ) {
			throw new RuntimeException( $message );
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
