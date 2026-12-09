<?php
/**
 * Tests for WP_MCP_AI_CLI_Chat_Options.
 *
 * Regression guard for `wp mcp-ai chat --assistant=<id>` ignoring the
 * assistant's configured provider and model, which made the router fall
 * through to its provider priority list.
 *
 * @package WP_MCP_AI
 */

class Test_CLI_Chat_Options extends WP_UnitTestCase {

	/**
	 * Load the class under test. The command class cannot be loaded here
	 * because it returns early when WP_CLI is undefined.
	 */
	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		require_once WP_MCP_AI_PATH . 'includes/cli/class-wp-mcp-ai-cli-chat-options.php';
	}

	/**
	 * An explicit flag beats the assistant configuration.
	 */
	public function test_explicit_flags_take_precedence() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve(
			array(
				'provider' => 'gemini',
				'model'    => 'gemini-3.8-flash',
			),
			array(
				'provider' => 'deepseek',
				'model'    => 'deepseek-flash',
			)
		);

		$this->assertSame( 'gemini', $options['provider'] );
		$this->assertSame( 'gemini-3.8-flash', $options['model'] );
	}

	/**
	 * The assistant configuration applies when no flag is passed.
	 */
	public function test_assistant_config_used_without_flags() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve(
			array(),
			array(
				'provider' => 'gemini',
				'model'    => 'gemini-3.8-flash',
			)
		);

		$this->assertSame( 'gemini', $options['provider'] );
		$this->assertSame( 'gemini-3.8-flash', $options['model'] );
	}

	/**
	 * An empty flag value falls through to the assistant.
	 */
	public function test_empty_flag_values_fall_back() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve(
			array(
				'provider' => '',
				'model'    => '',
			),
			array(
				'provider' => 'deepseek',
				'model'    => 'deepseek-flash',
			)
		);

		$this->assertSame( 'deepseek', $options['provider'] );
		$this->assertSame( 'deepseek-flash', $options['model'] );
	}

	/**
	 * With nothing configured, the router's own defaults must apply.
	 */
	public function test_defaults_left_to_router_when_unconfigured() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array() );

		$this->assertArrayNotHasKey( 'provider', $options );
		$this->assertArrayNotHasKey( 'model', $options );
		$this->assertArrayNotHasKey( 'temperature', $options );
	}

	/**
	 * The assistant temperature is used when no flag is passed.
	 */
	public function test_assistant_temperature_used() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array( 'temperature' => 0.2 ) );

		$this->assertSame( 0.2, $options['temperature'] );
	}

	/**
	 * An explicit temperature beats the assistant.
	 */
	public function test_explicit_temperature_wins() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve(
			array( 'temperature' => '0.9' ),
			array( 'temperature' => 0.2 )
		);

		$this->assertSame( 0.9, $options['temperature'] );
	}

	/**
	 * A null assistant temperature is skipped, not cast to zero.
	 */
	public function test_null_temperature_not_applied() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array( 'temperature' => null ) );

		$this->assertArrayNotHasKey( 'temperature', $options );
	}

	/**
	 * Provider and model are sanitised.
	 */
	public function test_values_are_sanitised() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve(
			array(
				'provider' => '  GEMINI  ',
				'model'    => ' Gemini-3.8-Flash ',
			),
			array()
		);

		$this->assertSame( 'gemini', $options['provider'] );
		$this->assertSame( 'Gemini-3.8-Flash', $options['model'] );
	}

	/**
	 * --max-tokens maps onto the OpenAI-style completion key.
	 */
	public function test_max_tokens_maps_to_completion_tokens() {
		$options = WP_MCP_AI_CLI_Chat_Options::resolve( array( 'max-tokens' => '128' ), array() );

		$this->assertSame( 128, $options['max_completion_tokens'] );
	}

	/**
	 * The command file must load the resolver itself, because the shared CLI
	 * loader is owned by several concurrent changes and the command returns
	 * early when WP_CLI is undefined.
	 */
	public function test_chat_command_requires_options_class() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reading local plugin file for assertion.
		$command = file_get_contents( WP_MCP_AI_PATH . 'includes/cli/class-wp-mcp-ai-cli-chat-command.php' );

		$this->assertStringContainsString( 'class-wp-mcp-ai-cli-chat-options.php', $command );
	}
}
