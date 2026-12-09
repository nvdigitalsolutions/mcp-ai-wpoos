<?php
/**
 * JetAppointment stubs for the adapter regression suite.
 *
 * The PHPUnit environment does not install JetEngine; the adapter's
 * availability gate only needs the `jet_engine()` function to exist. Kept in
 * its own file so the test file stays OO-only (WPCS
 * Universal.Files.SeparateFunctionsFromOO).
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 */

if ( ! function_exists( 'jet_engine' ) ) {
	/**
	 * Minimal JetEngine stand-in.
	 *
	 * @return stdClass
	 */
	function jet_engine() {
		return new stdClass();
	}
}
