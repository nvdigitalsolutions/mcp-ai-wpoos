<?php
/**
 * Tests for the onboarding setup blueprints.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Blueprint registry tests.
 */
class WP_MCP_AI_Onboarding_Blueprints_Test extends WP_UnitTestCase {

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-blueprints.php';
		require_once dirname( __DIR__ ) . '/includes/admin/class-wp-mcp-ai-onboarding-wizard.php';

		delete_option( WP_MCP_AI_Onboarding_Blueprints::SELECTED_OPTION );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( WP_MCP_AI_Onboarding_Blueprints::SELECTED_OPTION );
		parent::tearDown();
	}

	/**
	 * Exactly five blueprints are registered.
	 */
	public function test_blueprints_are_five() {
		$blueprints = WP_MCP_AI_Onboarding_Blueprints::get_blueprints();

		$this->assertCount( 5, $blueprints );
		$this->assertArrayHasKey( 'content_seo', $blueprints );
		$this->assertArrayHasKey( 'storefront_growth', $blueprints );
		$this->assertArrayHasKey( 'knowledge_research', $blueprints );
		$this->assertArrayHasKey( 'site_guardian', $blueprints );
		$this->assertArrayHasKey( 'media_studio', $blueprints );
	}

	/**
	 * Every blueprint has the keys the wizard and verifier rely on.
	 */
	public function test_blueprints_have_required_keys() {
		$required = array(
			'id',
			'label',
			'icon',
			'outcome',
			'description',
			'presets',
			'optional_presets',
			'required_capabilities',
			'optional_capabilities',
			'integrations',
			'memory',
			'security_profile',
			'cost_profile',
			'first_win',
			'usage',
		);

		foreach ( WP_MCP_AI_Onboarding_Blueprints::get_blueprints() as $id => $blueprint ) {
			foreach ( $required as $key ) {
				$this->assertArrayHasKey( $key, $blueprint, sprintf( 'Blueprint "%s" is missing "%s".', $id, $key ) );
			}
			$this->assertSame( $id, $blueprint['id'] );
		}
	}

	/**
	 * Blueprints reference existing preset slugs, except a conditional graph preset.
	 */
	public function test_blueprints_reference_existing_presets() {
		$wizard  = new WP_MCP_AI_Onboarding_Wizard();
		$presets = $wizard->get_presets();

		foreach ( WP_MCP_AI_Onboarding_Blueprints::get_blueprints() as $id => $blueprint ) {
			foreach ( array_merge( $blueprint['presets'], $blueprint['optional_presets'] ) as $preset ) {
				if ( 'knowledge_graph' === $preset && ! isset( $presets[ $preset ] ) ) {
					continue;
				}

				$this->assertArrayHasKey(
					$preset,
					$presets,
					sprintf( 'Blueprint "%s" references missing preset "%s".', $id, $preset )
				);
			}
		}
	}

	/**
	 * The selection option round-trips and rejects unknown ids.
	 */
	public function test_selection_round_trip() {
		$this->assertTrue( WP_MCP_AI_Onboarding_Blueprints::set_selected( 'site_guardian' ) );
		$this->assertSame( 'site_guardian', WP_MCP_AI_Onboarding_Blueprints::get_selected() );

		$this->assertFalse( WP_MCP_AI_Onboarding_Blueprints::set_selected( 'not_a_blueprint' ) );
		$this->assertSame( 'site_guardian', WP_MCP_AI_Onboarding_Blueprints::get_selected() );
	}

	/**
	 * Required tools are merged from the preset gallery.
	 */
	public function test_required_tools_merge_presets() {
		$presets = array(
			'content_creator' => array( 'tools' => array( 'create_post', 'search_content' ) ),
			'seo_research'    => array( 'tools' => array( 'search_content', 'web_search' ) ),
		);

		$tools = WP_MCP_AI_Onboarding_Blueprints::get_required_tools( 'content_seo', $presets );

		$this->assertContains( 'create_post', $tools );
		$this->assertContains( 'search_content', $tools );
		$this->assertContains( 'web_search', $tools );
		$this->assertSame( array_values( array_unique( $tools ) ), $tools );
	}
}
