<?php
/**
 * Tests for Unsloth routing in the language model router.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test double scoped to this suite.

/**
 * Recording Unsloth client for router tests.
 */
class WP_MCP_AI_Test_Router_Unsloth_Client extends WP_MCP_AI_Unsloth_Client {

	/**
	 * Recorded calls.
	 *
	 * @var array
	 */
	public $calls = array();

	/**
	 * Chat completion.
	 *
	 * @param array $messages Messages.
	 * @param array $options  Options.
	 * @return array
	 */
	public function create_chat_completion( array $messages, array $options = array() ) {
		$this->calls[] = array(
			'messages' => $messages,
			'options'  => $options,
		);

		return array(
			'id'       => 'router-unsloth-stub',
			'provider' => 'unsloth',
			'choices'  => array(),
		);
	}
}

/**
 * Router tests for Unsloth.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Router_Tests extends WP_UnitTestCase {

	/**
	 * Stub Unsloth client.
	 *
	 * @var WP_MCP_AI_Test_Router_Unsloth_Client
	 */
	protected $stub;

	/**
	 * Router.
	 *
	 * @var WP_MCP_AI_Language_Model_Router
	 */
	protected $router;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();

		$this->stub   = new WP_MCP_AI_Test_Router_Unsloth_Client();
		$this->router = new WP_MCP_AI_Language_Model_Router(
			new WP_MCP_AI_OpenAI_Client(),
			new WP_MCP_AI_Gemini_Client(),
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			null,
			$this->stub
		);
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'wp_mcp_ai_route_to_provider' );
		delete_option( WP_MCP_AI_Admin_Settings::OPTION_NAME );
		WP_MCP_AI_Admin_Settings::reset_settings_cache();
		parent::tearDown();
	}

	/**
	 * Explicit provider unsloth routes to the injected client.
	 */
	public function test_explicit_provider_routes_to_unsloth() {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Hello',
			),
		);

		$result = $this->router->create_chat_completion(
			$messages,
			array(
				'provider' => 'unsloth',
				'model'    => 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL',
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'router-unsloth-stub', $result['id'] );
		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( $messages, $this->stub->calls[0]['messages'] );
		$this->assertSame( 'unsloth/Qwen4-35B-A3B-GGUF:UD-Q4_K_XL', $this->stub->calls[0]['options']['model'] );
	}

	/**
	 * Priority fallback reaches unsloth when earlier providers fail.
	 */
	public function test_priority_fallback_reaches_unsloth() {
		update_option(
			WP_MCP_AI_Admin_Settings::OPTION_NAME,
			array(
				'provider_priority_list' => array( 'failing_provider', 'unsloth' ),
			)
		);
		WP_MCP_AI_Admin_Settings::reset_settings_cache();

		add_filter(
			'wp_mcp_ai_route_to_provider',
			function ( $result, $provider ) {
				if ( 'failing_provider' === $provider ) {
					return new WP_Error( 'stub_failure', 'Stub provider failure' );
				}
				return $result;
			},
			10,
			2
		);

		$result = $this->router->create_chat_completion(
			array(
				array(
					'role'    => 'user',
					'content' => 'Hello',
				),
			)
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'router-unsloth-stub', $result['id'] );
		$this->assertCount( 1, $this->stub->calls );
	}

	/**
	 * Default priority list includes unsloth before cloudflare/embedded.
	 */
	public function test_default_priority_list_includes_unsloth() {
		$source = file_get_contents( WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-language-model-router.php' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local source file for a regression guard.

		$this->assertStringContainsString(
			"'lm_studio', 'unsloth', 'cloudflare', 'embedded'",
			$source,
			'Default priority lists should include unsloth after lm_studio.'
		);
	}

	/**
	 * Draft and verification maps include unsloth => default.
	 */
	public function test_draft_and_verification_models_include_unsloth() {
		$draft = $this->router->get_draft_model_for_provider( 'unsloth' );
		$this->assertSame( 'default', $draft['model'] );
		$this->assertSame( 'unsloth', $draft['provider'] );

		$verification = $this->router->get_verification_model_for_provider( 'unsloth' );
		$this->assertSame( 'default', $verification['model'] );
		$this->assertSame( 'unsloth', $verification['provider'] );

		$selection = $this->router->route_with_tier(
			'chat',
			0.9,
			'draft',
			array( 'provider' => 'unsloth' )
		);
		$this->assertSame( 'default', $selection['model'] );
		$this->assertSame( 'unsloth', $selection['provider'] );
		$this->assertSame( 'draft', $selection['tier'] );

		$selection = $this->router->route_with_tier(
			'chat',
			0.9,
			'verification',
			array( 'provider' => 'unsloth' )
		);
		$this->assertSame( 'default', $selection['model'] );
		$this->assertSame( 'unsloth', $selection['provider'] );
		$this->assertSame( 'verification', $selection['tier'] );
	}
}
