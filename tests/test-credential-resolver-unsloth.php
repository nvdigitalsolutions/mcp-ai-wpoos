<?php
/**
 * Tests for WP_MCP_AI_Credential_Resolver with the Unsloth provider.
 *
 * Unsloth requires an API key on every request, so the resolver must never
 * treat it as a no-key provider; keys resolve from settings and the
 * `UNSLOTH_API_KEY` environment variable.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for Unsloth credential resolution.
 *
 * @group unsloth
 */
class WP_MCP_AI_Credential_Resolver_Unsloth_Tests extends WP_UnitTestCase {

	/**
	 * Previous value of the UNSLOTH_API_KEY environment variable.
	 *
	 * @var string|false
	 */
	protected $previous_env = false;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->previous_env = getenv( 'UNSLOTH_API_KEY' );
		putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Test toggles UNSLOTH_API_KEY for credential-resolution cases.

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		if ( false === $this->previous_env || null === $this->previous_env ) {
			putenv( 'UNSLOTH_API_KEY' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		} else {
			putenv( 'UNSLOTH_API_KEY=' . $this->previous_env ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Restores the environment variable.
		}

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		parent::tearDown();
	}

	/**
	 * Unsloth is not a no-key provider: no key means no credentials.
	 */
	public function test_has_credentials_is_false_without_key() {
		$this->assertFalse( WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' ) );
		$this->assertNull( WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		$this->assertSame( 'none', WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' ) );
	}

	/**
	 * A key in NV oOS settings resolves and is reported as nvoos_settings.
	 */
	public function test_has_credentials_true_with_settings_key() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array( 'unsloth_api_key' => 'sk-unsloth-settings-key' )
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->assertTrue( WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' ) );
		$this->assertSame( 'sk-unsloth-settings-key', WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		$this->assertSame( 'nvoos_settings', WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' ) );
	}

	/**
	 * The UNSLOTH_API_KEY environment variable resolves when no setting exists.
	 */
	public function test_env_var_resolution() {
		putenv( 'UNSLOTH_API_KEY=sk-unsloth-env-key' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Exercises env-var credential resolution.
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->assertTrue( WP_MCP_AI_Credential_Resolver::has_credentials( 'unsloth' ) );
		$this->assertSame( 'sk-unsloth-env-key', WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		$this->assertSame( 'env_var', WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' ) );
	}

	/**
	 * A settings key takes priority over the environment variable.
	 */
	public function test_settings_key_takes_priority_over_env() {
		putenv( 'UNSLOTH_API_KEY=sk-unsloth-env-key' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv -- Exercises settings-over-env priority.
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array( 'unsloth_api_key' => 'sk-unsloth-settings-key' )
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		WP_MCP_AI_Credential_Resolver::clear_cache();

		$this->assertSame( 'sk-unsloth-settings-key', WP_MCP_AI_Credential_Resolver::get_api_key( 'unsloth' ) );
		$this->assertSame( 'nvoos_settings', WP_MCP_AI_Credential_Resolver::get_key_source( 'unsloth' ) );
	}
}
