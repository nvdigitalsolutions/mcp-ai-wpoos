<?php
/**
 * Fixture tool — read as static text by the collector, never executed.
 */

class WP_MCP_AI_Tool_Demo_One {

	public function get_slug() {
		return 'demo_one';
	}

	public function get_name() {
		return __( 'Demo One', 'wp-mcp-ai' );
	}
}
