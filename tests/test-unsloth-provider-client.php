<?php
/**
 * Tests for WP_MCP_AI_Unsloth_Provider_Client and container wiring.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test double scoped to this suite.

/**
 * Recording stub for the concrete Unsloth client.
 */
class WP_MCP_AI_Test_Recording_Unsloth_Client extends WP_MCP_AI_Unsloth_Client {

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
			'method'   => 'create_chat_completion',
			'messages' => $messages,
			'options'  => $options,
		);

		return array(
			'id'      => 'stub-completion',
			'choices' => array(),
		);
	}

	/**
	 * List models.
	 *
	 * @param bool $force Force refresh.
	 * @return array
	 */
	public function list_models( $force = false ) {
		$this->calls[] = array(
			'method' => 'list_models',
			'force'  => $force,
		);

		return array(
			array(
				'id'     => 'stub-model',
				'loaded' => true,
			),
		);
	}
}

/**
 * Test the Unsloth provider adapter.
 *
 * @group unsloth
 */
class WP_MCP_AI_Unsloth_Provider_Client_Tests extends WP_UnitTestCase {

	/**
	 * Recording client.
	 *
	 * @var WP_MCP_AI_Test_Recording_Unsloth_Client
	 */
	protected $stub;

	/**
	 * Adapter.
	 *
	 * @var WP_MCP_AI_Unsloth_Provider_Client
	 */
	protected $adapter;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'WP_MCP_AI_Unsloth_Provider_Client' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/infrastructure/providers/class-wp-mcp-ai-unsloth-provider-client.php';
		}

		$this->stub    = new WP_MCP_AI_Test_Recording_Unsloth_Client();
		$this->adapter = new WP_MCP_AI_Unsloth_Provider_Client( $this->stub );
	}

	/**
	 * Provider slug is unsloth.
	 */
	public function test_get_provider_slug() {
		$this->assertSame( 'unsloth', $this->adapter->get_provider_slug() );
	}

	/**
	 * Adapter implements the provider client interface.
	 */
	public function test_implements_interface() {
		$this->assertInstanceOf( 'Interface_WP_MCP_AI_Provider_Client', $this->adapter );
	}

	/**
	 * Chat completions delegate to the concrete client.
	 */
	public function test_chat_delegates_to_client() {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Hello',
			),
		);
		$options  = array( 'model' => 'gemma-4-26B-A4B-it-GGUF' );

		$result = $this->adapter->chat( $messages, $options );

		$this->assertIsArray( $result );
		$this->assertCount( 1, $this->stub->calls );
		$this->assertSame( 'create_chat_completion', $this->stub->calls[0]['method'] );
		$this->assertSame( $messages, $this->stub->calls[0]['messages'] );
		$this->assertSame( $options, $this->stub->calls[0]['options'] );
	}

	/**
	 * Stream mode enables streaming and forwards the callback.
	 */
	public function test_stream_sets_options_and_callback() {
		$messages = array(
			array(
				'role'    => 'user',
				'content' => 'Hello',
			),
		);
		$callback = function ( $chunk ) {
			return $chunk;
		};

		$this->adapter->stream( $messages, array( 'model' => 'x' ), $callback );

		$this->assertCount( 1, $this->stub->calls );
		$options = $this->stub->calls[0]['options'];
		$this->assertTrue( $options['stream'] );
		$this->assertSame( $callback, $options['stream_callback'] );
		$this->assertSame( 'x', $options['model'] );
	}

	/**
	 * List models delegates to the concrete client.
	 */
	public function test_list_models_delegates() {
		$models = $this->adapter->list_models();

		$this->assertSame(
			array(
				array(
					'id'     => 'stub-model',
					'loaded' => true,
				),
			),
			$models
		);
		$this->assertSame( 'list_models', $this->stub->calls[0]['method'] );
	}

	/**
	 * Container resolves client.unsloth and provider.unsloth.
	 */
	public function test_container_resolves_unsloth_services() {
		if ( ! function_exists( 'wp_mcp_ai_container' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/container-helpers.php';
		}

		$container = wp_mcp_ai_container();

		$client = $container->get( 'client.unsloth' );
		$this->assertInstanceOf( 'WP_MCP_AI_Unsloth_Client', $client );

		$provider = $container->get( 'provider.unsloth' );
		$this->assertInstanceOf( 'WP_MCP_AI_Unsloth_Provider_Client', $provider );
		$this->assertSame( 'unsloth', $provider->get_provider_slug() );
	}

	/**
	 * CLI provider map includes unsloth.
	 */
	public function test_cli_provider_map_includes_unsloth() {
		$file = WP_MCP_AI_PATH . 'includes/cli/class-wp-mcp-ai-cli-provider-command.php';
		$this->assertFileExists( $file );
		$source = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading a local source file for a regression guard.

		$this->assertStringContainsString( "'unsloth'      => 'WP_MCP_AI_Unsloth_Client'", $source );
		$this->assertStringContainsString( "'unsloth'      => 'Unsloth (Local AI)'", $source );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Unsloth_Client' ) );
		$this->assertTrue( class_exists( 'WP_MCP_AI_Unsloth_Provider_Client' ) );
	}
}
