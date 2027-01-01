<?php
/**
 * Fixture tool in a nested directory — proves the toolkit walk recurses.
 */

class WP_MCP_AI_Tool_Demo_Three {

	public function get_slug() {
		return 'demo_three';
	}

	public function get_name() {
		return __( 'Demo Three', 'wp-mcp-ai' );
	}
}
