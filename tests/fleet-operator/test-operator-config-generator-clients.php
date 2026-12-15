<?php
/**
 * Claude Code and Codex config generator tests for the Fleet Operator addon.
 *
 * Covers the native-HTTP fragments emitted for coding-agent CLIs: `.mcp.json`
 * shape and `${VAR}` expansion for Claude Code, `config.toml` shape and
 * secret-free token reference for Codex, allowlist handling (literal slugs vs
 * globs vs empty), TOML escaping, and the format dispatcher.
 *
 * @package WP_MCP_AI
 */

// Load the addon classes directly — the addon is not active during tests.
require_once dirname( __DIR__, 2 ) . '/addons/fleet-operator/includes/class-wp-mcp-ai-operator-tool-scope.php';
require_once dirname( __DIR__, 2 ) . '/addons/fleet-operator/includes/class-wp-mcp-ai-operator-config-generator.php';

/**
 * Test suite for the Claude Code / Codex config generators.
 */
class Test_WP_MCP_AI_Operator_Config_Generator_Clients extends WP_UnitTestCase {

	const TOKEN = 'op_abc123.SECRET';

	/**
	 * Default site URL for assertions.
	 */
	const SITE = 'https://example.com';

	/**
	 * Decode a Claude Code fragment for assertions.
	 *
	 * @param string $label    Operator label.
	 * @param string $site_url Site URL.
	 * @param bool   $use_env  Reference the token through an environment variable.
	 * @return array Decoded `.mcp.json` fragment.
	 */
	protected function claude_code( $label = 'Code Operator', $site_url = self::SITE, $use_env = true ) {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_claude_code_json(
			$label,
			$site_url,
			self::TOKEN,
			array(),
			$use_env
		);

		return json_decode( $result['json'], true );
	}

	/**
	 * Claude Code fragment carries the native HTTP shape and an env reference.
	 */
	public function test_claude_code_fragment_shape() {
		$fragment = $this->claude_code();

		$this->assertIsArray( $fragment, 'must be valid JSON' );
		$this->assertArrayHasKey( 'mcpServers', $fragment );
		$this->assertArrayHasKey( 'code-operator', $fragment['mcpServers'] );

		$server = $fragment['mcpServers']['code-operator'];
		$this->assertSame( 'http', $server['type'], 'a url entry without type is read as stdio' );
		$this->assertSame( 'https://example.com/wp-json/mcp-ai/v1/mcp', $server['url'] );
		$this->assertSame( 'Bearer ${NVOOS_CODE_OPERATOR_TOKEN}', $server['headers']['Authorization'] );
		$this->assertSame( 600000, $server['timeout'] );
	}

	/**
	 * The inline-token mode still produces a valid fragment.
	 */
	public function test_claude_code_can_inline_the_token() {
		$result   = WP_MCP_AI_Operator_Config_Generator::generate_claude_code_json(
			'Code Operator',
			self::SITE,
			self::TOKEN,
			array(),
			false
		);
		$fragment = json_decode( $result['json'], true );

		$this->assertSame(
			'Bearer ' . self::TOKEN,
			$fragment['mcpServers']['code-operator']['headers']['Authorization']
		);
		$this->assertSame( '', $result['env'] );
	}

	/**
	 * The CLI command keeps `${VAR}` literal so the secret is not stored.
	 */
	public function test_claude_code_command_keeps_the_variable_literal() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_claude_code_json(
			'Code Operator',
			self::SITE,
			self::TOKEN
		);

		$this->assertStringContainsString( "claude mcp add --transport http 'code-operator'", $result['command'] );
		$this->assertStringContainsString( "'Authorization: Bearer \${NVOOS_CODE_OPERATOR_TOKEN}'", $result['command'] );
	}

	/**
	 * Codex fragment has the required table fields and no secret.
	 */
	public function test_codex_fragment_shape_and_no_secret() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_codex_toml(
			'Code Operator',
			self::SITE,
			self::TOKEN,
			array()
		);

		$this->assertStringContainsString( '[mcp_servers."code-operator"]', $result['toml'] );
		$this->assertStringContainsString( 'url = "https://example.com/wp-json/mcp-ai/v1/mcp"', $result['toml'] );
		$this->assertStringContainsString( 'bearer_token_env_var = "NVOOS_CODE_OPERATOR_TOKEN"', $result['toml'] );
		$this->assertStringContainsString( 'default_tools_approval_mode = "prompt"', $result['toml'] );
		$this->assertStringContainsString( 'startup_timeout_sec = 20', $result['toml'] );
		$this->assertStringContainsString( 'tool_timeout_sec = 600', $result['toml'] );
		$this->assertStringNotContainsString( self::TOKEN, $result['toml'], 'the token must stay out of config.toml' );
		$this->assertSame( 'NVOOS_CODE_OPERATOR_TOKEN=' . self::TOKEN, $result['env'] );
	}

	/**
	 * Literal allowlist entries become a sorted `enabled_tools` array.
	 */
	public function test_codex_emits_literal_enabled_tools_sorted() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_codex_toml(
			'Code Operator',
			self::SITE,
			self::TOKEN,
			array( 'get_post', 'get_media' )
		);

		$this->assertStringContainsString( 'enabled_tools = ["get_media", "get_post"]', $result['toml'] );
	}

	/**
	 * A glob allowlist is omitted client-side, because Codex does not document glob support.
	 */
	public function test_codex_omits_glob_allowlist() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_codex_toml(
			'Code Operator',
			self::SITE,
			self::TOKEN,
			array( 'woo_*' )
		);

		$this->assertStringNotContainsString( 'enabled_tools', $result['toml'] );
		$this->assertStringContainsString( 'the allowlist contains globs', $result['toml'] );
	}

	/**
	 * An empty allowlist is documented rather than silently empty.
	 */
	public function test_codex_omits_empty_allowlist() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_codex_toml(
			'Code Operator',
			self::SITE,
			self::TOKEN,
			array()
		);

		$this->assertStringNotContainsString( 'enabled_tools', $result['toml'] );
		$this->assertStringContainsString( 'No tools allowed', $result['toml'] );
	}

	/**
	 * Quotes and backslashes in the site URL survive as TOML escapes.
	 */
	public function test_codex_escapes_quotes_and_backslashes() {
		$result = WP_MCP_AI_Operator_Config_Generator::generate_codex_toml(
			'Quoted Site',
			'https://example.com/a"b\\c',
			self::TOKEN
		);

		$this->assertStringContainsString( 'a\\"b\\\\c/wp-json/mcp-ai/v1/mcp', $result['toml'] );
	}

	/**
	 * The dispatcher returns a content envelope for every supported format.
	 */
	public function test_dispatch_maps_every_format() {
		$formats = array(
			'hermes'         => 'yaml',
			'zed'            => 'json',
			'claude-desktop' => 'json',
			'claude-code'    => 'json',
			'codex'          => 'toml',
		);

		foreach ( $formats as $format => $language ) {
			$result = WP_MCP_AI_Operator_Config_Generator::generate_for_format(
				$format,
				'Code Operator',
				self::SITE,
				self::TOKEN,
				array( 'get_post' )
			);

			$this->assertIsArray( $result, $format . ' must dispatch' );
			$this->assertSame( $language, $result['language'], $format . ' language' );
			$this->assertNotSame( '', $result['content'], $format . ' content' );
			$this->assertNotSame( '', $result['target'], $format . ' target' );
		}
	}

	/**
	 * The `claude` alias resolves to Claude Desktop; an unknown format is an error.
	 */
	public function test_dispatch_alias_and_unknown_format() {
		$alias = WP_MCP_AI_Operator_Config_Generator::generate_for_format(
			'claude',
			'Code Operator',
			self::SITE,
			self::TOKEN
		);
		$this->assertSame( 'claude-desktop', $alias['format'] );

		$unknown = WP_MCP_AI_Operator_Config_Generator::generate_for_format(
			'not-a-client',
			'Code Operator',
			self::SITE,
			self::TOKEN
		);
		$this->assertWPError( $unknown );
		$this->assertSame( 'wp_mcp_ai_operator_unknown_format', $unknown->get_error_code() );
	}

	/**
	 * Every format derives the same token variable name from the label.
	 */
	public function test_env_var_name_is_shared_across_formats() {
		foreach ( array( 'hermes', 'claude-code', 'codex' ) as $format ) {
			$result = WP_MCP_AI_Operator_Config_Generator::generate_for_format(
				$format,
				'Code Operator',
				self::SITE,
				self::TOKEN
			);

			$this->assertStringStartsWith( 'NVOOS_CODE_OPERATOR_TOKEN=', $result['env'], $format . ' env var' );
		}
	}
}
