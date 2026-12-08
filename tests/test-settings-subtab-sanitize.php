<?php
/**
 * Regression test: a subtabbed settings section must not discard a save.
 *
 * The dashboard form posts to admin-post.php, which carries no query string,
 * so the section cannot resolve its active subtab from GET on save. Before the
 * fix, sanitize_with_subtabs() returned an empty array and every field in the
 * section was silently dropped.
 *
 * @package WP_MCP_AI
 */

class Test_Settings_Subtab_Sanitize extends WP_UnitTestCase {

	public function setUp(): void {
		parent::setUp();
		$_POST = array();
		$_GET  = array();
	}

	public function tearDown(): void {
		$_POST = array();
		$_GET  = array();
		parent::tearDown();
	}

	/**
	 * A field in a non-default subtab survives a save with no subtab posted.
	 */
	public function test_subtab_field_survives_without_posted_subtab() {
		$payload = array( 'web_search_provider' => 'brave' );

		// Mirror a real admin-post.php submission: no query string, no subtab field.
		$_POST = array( 'wp_mcp_ai_settings' => $payload );

		$section = new WP_MCP_AI_Section_Tools();
		$out     = $section->sanitize( $payload );

		$this->assertArrayHasKey( 'web_search_provider', $out );
		$this->assertSame( 'brave', $out['web_search_provider'] );
	}

	/**
	 * Inference must not widen the section: unknown keys stay out.
	 */
	public function test_unknown_field_is_not_saved() {
		$payload = array( 'not_a_registered_setting' => 'x' );

		$_POST = array( 'wp_mcp_ai_settings' => $payload );

		$section = new WP_MCP_AI_Section_Tools();
		$out     = $section->sanitize( $payload );

		$this->assertArrayNotHasKey( 'not_a_registered_setting', $out );
	}
}
