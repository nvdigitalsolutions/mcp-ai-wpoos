<?php
/**
 * Hermes (and generic MCP host) config generation.
 *
 * Produces ready-to-paste fragments for ~/.hermes/config.yaml (mcp_servers
 * block) and ~/.hermes/.env (secrets) from operator credentials. Output is
 * Hermes-flavoured but intentionally standard MCP: any host that accepts
 * remote HTTP MCP servers with bearer headers can consume the same values.
 *
 * @package WP_MCP_AI
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds Hermes config.yaml / .env fragments for operator credentials.
 *
 * Also emits native-HTTP fragments for other MCP clients (Zed, Claude
 * Desktop, Claude Code, Codex) from the same credential and allowlist.
 */
class WP_MCP_AI_Operator_Config_Generator {

	/**
	 * Per-server tool timeout for Claude Code, in milliseconds.
	 *
	 * Ten minutes matches the long-running research and crawl tools; the
	 * client default of 60 seconds fails them mid-call.
	 *
	 * @var int
	 */
	const CLIENT_TIMEOUT_MS = 600000;

	/**
	 * Per-server tool timeout for Codex, in seconds.
	 *
	 * @var int
	 */
	const CLIENT_TIMEOUT_SEC = 600;

	/**
	 * Convert a label into a YAML-safe server name.
	 *
	 * @param string $label Operator or site label.
	 * @return string Lowercase slug.
	 */
	public static function slugify( $label ) {
		$slug = sanitize_title( $label );
		return '' === $slug ? 'site' : $slug;
	}

	/**
	 * Build an environment variable name for a server's token.
	 *
	 * @param string $server_name Server name.
	 * @return string
	 */
	public static function env_var_name( $server_name ) {
		$slug = preg_replace( '/[^a-z0-9_]/', '_', strtolower( (string) $server_name ) );
		$slug = null === $slug ? 'site' : trim( $slug, '_' );
		return 'NVOOS_' . strtoupper( $slug ) . '_TOKEN';
	}

	/**
	 * Escape a scalar for single-quoted YAML.
	 *
	 * @param string $value Raw value.
	 * @return string Quoted YAML scalar.
	 */
	protected static function yaml_quote( $value ) {
		return "'" . str_replace( "'", "''", (string) $value ) . "'";
	}

	/**
	 * Escape a scalar for a TOML basic string.
	 *
	 * Handles the escapes TOML defines for basic strings, then encodes the
	 * remaining C0 controls and DEL as \uXXXX so a hostile site URL or label
	 * can never break the emitted table.
	 *
	 * @param string $value Raw value.
	 * @return string Quoted TOML string, including the surrounding quotes.
	 */
	protected static function toml_quote( $value ) {
		$value = str_replace(
			array( '\\', '"', "\b", "\f", "\n", "\r", "\t" ),
			array( '\\\\', '\\"', '\\b', '\\f', '\\n', '\\r', '\\t' ),
			(string) $value
		);

		$value = preg_replace_callback(
			'/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',
			static function ( $matches ) {
				return sprintf( '\\u%04X', ord( $matches[0] ) );
			},
			$value
		);

		return '"' . $value . '"';
	}

	/**
	 * Shell-quote a value for a copy-paste command line.
	 *
	 * Single quotes keep `${VAR}` references literal, so the client stores the
	 * reference rather than the resolved secret.
	 *
	 * @param string $value Raw value.
	 * @return string Quoted shell word.
	 */
	protected static function shell_quote( $value ) {
		return "'" . str_replace( "'", "'\\''", (string) $value ) . "'";
	}

	/**
	 * Generate the Hermes config fragment for a single operator credential.
	 *
	 * @param string $label      Operator label (used as the mcp_servers key).
	 * @param string $site_url   Canonical site URL (e.g. https://example.com).
	 * @param string $token      Full operator token (op_xxxx.SECRET).
	 * @param array  $allowlist  Raw allowlist entries.
	 * @param bool   $untrusted  Whether to set trust: untrusted (approve writes).
	 * @return array With "yaml", "env", and "include" keys.
	 */
	public static function generate_for_site( $label, $site_url, $token, $allowlist, $untrusted = true ) {
		$server_name = self::slugify( $label );
		$env_var     = self::env_var_name( $server_name );
		$endpoint    = trailingslashit( $site_url ) . 'wp-json/mcp-ai/v1/mcp';

		$include = WP_MCP_AI_Operator_Tool_Scope::expand_allowlist( $allowlist );
		sort( $include );

		$include_lines = array();
		foreach ( $include as $entry ) {
			$include_lines[] = '        - ' . self::yaml_quote( $entry );
		}

		$yaml  = 'mcp_servers:' . "\n";
		$yaml .= '  ' . $server_name . ':' . "\n";
		$yaml .= '    url: ' . self::yaml_quote( $endpoint ) . "\n";
		$yaml .= '    headers:' . "\n";
		$yaml .= '      Authorization: "Bearer ${env:' . $env_var . '}"' . "\n";
		if ( $untrusted ) {
			$yaml .= '    trust: untrusted  # approve every write-capable tool call' . "\n";
		}
		if ( empty( $include_lines ) ) {
			$yaml .= '    tools:' . "\n";
			$yaml .= '      include: []  # no tools allowed; extend the allowlist in WP admin' . "\n";
		} else {
			$yaml .= '    tools:' . "\n";
			$yaml .= '      include:' . "\n";
			$yaml .= implode( "\n", $include_lines ) . "\n";
		}

		$env = $env_var . '=' . $token;

		return array(
			'yaml'    => $yaml,
			'env'     => $env,
			'include' => $include,
		);
	}

	/**
	 * Build the shared npx command args + env for the published bridge
	 * package (@nvdigitalsolutions/nvoos-mcp-bridge).
	 *
	 * @param string $site_url Canonical site URL (e.g. https://example.com).
	 * @param string $token    Full operator token (op_xxxx.SECRET).
	 * @param bool   $ssh      Emit the SSH variant (nvoos-mcp-ssh).
	 * @return array With "args" and "env" keys.
	 */
	protected static function bridge_command( $site_url, $token, $ssh = false ) {
		$args = array( '-y', '@nvdigitalsolutions/nvoos-mcp-bridge@latest' );
		if ( $ssh ) {
			$args[] = 'ssh';
		}

		$env = array();
		if ( $ssh ) {
			// The site admin cannot know the operator's SSH endpoint — emit
			// placeholders the operator fills in, mirroring how the Hermes
			// config leaves host-specific values to the operator.
			$env['MCP_AI_SSH_USER'] = 'your-ssh-user';
			$env['MCP_AI_SSH_HOST'] = 'your-ssh-host';
			$env['MCP_AI_SSH_PORT'] = '22';
		} else {
			$env['MCP_AI_BASE_URL'] = trailingslashit( $site_url ) . 'wp-json/mcp-ai/v1/mcp';
		}
		$env['MCP_AI_TOKEN'] = $token;

		return array(
			'args' => $args,
			'env'  => $env,
		);
	}

	/**
	 * Generate a Zed context_servers JSON fragment for one operator
	 * credential, driving the site through the published npx bridge package.
	 *
	 * The allowlist is enforced server-side (tools/list scoping) — it does
	 * not need to appear in the client config, but is accepted so the call
	 * sites stay symmetric with generate_for_site().
	 *
	 * @param string $label      Operator label (used as the server key).
	 * @param string $site_url   Canonical site URL (e.g. https://example.com).
	 * @param string $token      Full operator token (op_xxxx.SECRET).
	 * @param array  $allowlist  Raw allowlist entries.
	 * @param bool   $ssh        Emit the SSH variant for SSH-only sites.
	 * @return string Pretty-printed JSON fragment for context_servers.
	 */
	public static function generate_zed_json( $label, $site_url, $token, $allowlist = array(), $ssh = false ) {
		$server_name = self::slugify( $label );
		$command     = self::bridge_command( $site_url, $token, $ssh );

		$fragment = array(
			$server_name => array(
				'source'  => 'custom',
				'command' => array(
					'path' => 'npx',
					'args' => $command['args'],
					'env'  => $command['env'],
				),
			),
		);

		return wp_json_encode( $fragment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Generate a Claude Desktop (or Cursor / VS Code) mcpServers JSON fragment
	 * for one operator credential through the same published npx package.
	 *
	 * @param string $label      Operator label (used as the server key).
	 * @param string $site_url   Canonical site URL (e.g. https://example.com).
	 * @param string $token      Full operator token (op_xxxx.SECRET).
	 * @param array  $allowlist  Raw allowlist entries (server-side scoping).
	 * @param bool   $ssh        Emit the SSH variant for SSH-only sites.
	 * @return string Pretty-printed JSON fragment for mcpServers.
	 */
	public static function generate_claude_json( $label, $site_url, $token, $allowlist = array(), $ssh = false ) {
		$server_name = self::slugify( $label );
		$command     = self::bridge_command( $site_url, $token, $ssh );

		$fragment = array(
			'mcpServers' => array(
				$server_name => array(
					'command' => 'npx',
					'args'    => $command['args'],
					'env'     => $command['env'],
				),
			),
		);

		return wp_json_encode( $fragment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Generate a Claude Code `.mcp.json` fragment for one operator credential.
	 *
	 * Uses the native Streamable HTTP transport (no npx bridge). The `type`
	 * field is mandatory: Claude Code reads an entry with a `url` and no `type`
	 * as a stdio server and skips it. The header references an environment
	 * variable because Claude Code expands `${VAR}` in `.mcp.json` headers, so
	 * a committed project file never carries the secret.
	 *
	 * @param string $label    Operator label (used as the server key).
	 * @param string $site_url Canonical site URL (e.g. https://example.com).
	 * @param string $token    Full operator token (op_xxxx.SECRET).
	 * @param array  $allowlist Raw allowlist entries (accepted for symmetry; not emitted).
	 * @param bool   $use_env  Reference the token through `${VAR}` (default) instead of inlining it.
	 * @return array With "json", "env", and "command" keys.
	 */
	public static function generate_claude_code_json( $label, $site_url, $token, $allowlist = array(), $use_env = true ) {
		unset( $allowlist ); // Claude Code has no per-server tool list in .mcp.json; scoping is server-side.

		$server_name = self::slugify( $label );
		$env_var     = self::env_var_name( $server_name );
		$endpoint    = trailingslashit( $site_url ) . 'wp-json/mcp-ai/v1/mcp';
		$header      = 'Bearer ' . ( $use_env ? '${' . $env_var . '}' : $token );

		$fragment = array(
			'mcpServers' => array(
				$server_name => array(
					'type'    => 'http',
					'url'     => $endpoint,
					'headers' => array(
						'Authorization' => $header,
					),
					'timeout' => self::CLIENT_TIMEOUT_MS,
				),
			),
		);

		$command = sprintf(
			'claude mcp add --transport http %1$s %2$s --header %3$s',
			self::shell_quote( $server_name ),
			self::shell_quote( $endpoint ),
			self::shell_quote( 'Authorization: ' . $header )
		);

		return array(
			'json'    => wp_json_encode( $fragment, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ),
			'env'     => $use_env ? $env_var . '=' . $token : '',
			'command' => $command,
		);
	}

	/**
	 * Generate a Codex `config.toml` fragment for one operator credential.
	 *
	 * Uses `bearer_token_env_var` so the token stays out of the file. A literal
	 * client-side `enabled_tools` list is emitted only when every allowlist
	 * entry is an exact slug: Codex does not document glob support, and a glob
	 * in `enabled_tools` would silently hide tools the server allows.
	 *
	 * @param string $label     Operator label (used as the server key).
	 * @param string $site_url  Canonical site URL (e.g. https://example.com).
	 * @param string $token     Full operator token (op_xxxx.SECRET).
	 * @param array  $allowlist Raw allowlist entries.
	 * @return array With "toml", "env", and "include" keys.
	 */
	public static function generate_codex_toml( $label, $site_url, $token, $allowlist = array() ) {
		$server_name = self::slugify( $label );
		$env_var     = self::env_var_name( $server_name );
		$endpoint    = trailingslashit( $site_url ) . 'wp-json/mcp-ai/v1/mcp';
		$include     = WP_MCP_AI_Operator_Tool_Scope::expand_allowlist( $allowlist );
		sort( $include );

		$has_glob = false;
		foreach ( $include as $entry ) {
			if ( false !== strpos( $entry, '*' ) || false !== strpos( $entry, '?' ) ) {
				$has_glob = true;
				break;
			}
		}

		$lines   = array();
		$lines[] = '[mcp_servers.' . self::toml_quote( $server_name ) . ']';
		$lines[] = 'url = ' . self::toml_quote( $endpoint );
		$lines[] = 'bearer_token_env_var = ' . self::toml_quote( $env_var );

		if ( empty( $include ) ) {
			$lines[] = '# No tools allowed; extend the allowlist in WP admin.';
		} elseif ( $has_glob ) {
			$lines[] = '# Client-side tool list omitted: the allowlist contains globs. The server filters tools/list.';
		} else {
			$quoted = array();
			foreach ( $include as $entry ) {
				$quoted[] = self::toml_quote( $entry );
			}
			$lines[] = 'enabled_tools = [' . implode( ', ', $quoted ) . ']';
		}

		$lines[] = 'default_tools_approval_mode = "prompt"';
		$lines[] = 'startup_timeout_sec = 20';
		$lines[] = 'tool_timeout_sec = ' . absint( self::CLIENT_TIMEOUT_SEC );

		return array(
			'toml'    => implode( "\n", $lines ) . "\n",
			'env'     => $env_var . '=' . $token,
			'include' => $include,
		);
	}

	/**
	 * Generate config fragments for a fleet of sites.
	 *
	 * @param array $sites List of arrays with label, site_url, token, allowlist keys.
	 * @return array With "yaml" and "env" keys.
	 */
	public static function generate_fleet( $sites ) {
		$yaml_blocks = array();
		$env_lines   = array();

		foreach ( (array) $sites as $site ) {
			$label     = isset( $site['label'] ) ? $site['label'] : __( 'Site', 'mcp-ai-wpoos' );
			$site_url  = isset( $site['site_url'] ) ? $site['site_url'] : '';
			$token     = isset( $site['token'] ) ? $site['token'] : '';
			$allowlist = isset( $site['allowlist'] ) ? $site['allowlist'] : array();

			if ( '' === $site_url || '' === $token ) {
				continue;
			}

			$generated     = self::generate_for_site( $label, $site_url, $token, $allowlist );
			$yaml_blocks[] = trim( $generated['yaml'] );
			$env_lines[]   = $generated['env'];
		}

		return array(
			'yaml' => implode( "\n\n", $yaml_blocks ),
			'env'  => implode( "\n", $env_lines ),
		);
	}

	/**
	 * Generate a client fragment for a named format.
	 *
	 * Returns a common envelope so the CLI and the admin page can render any
	 * format without branching on the generator they called.
	 *
	 * @param string $format    hermes | zed | claude-desktop | claude | claude-code | codex.
	 * @param string $label     Operator label.
	 * @param string $site_url  Canonical site URL.
	 * @param string $token     Full operator token.
	 * @param array  $allowlist Raw allowlist entries.
	 * @param bool   $ssh       Emit the SSH bridge variant (zed and claude-desktop only).
	 * @return array|WP_Error Envelope with format, language, target, env_target, content, env, and command keys.
	 */
	public static function generate_for_format( $format, $label, $site_url, $token, $allowlist = array(), $ssh = false ) {
		$format = strtolower( trim( (string) $format ) );

		switch ( $format ) {
			case 'hermes':
				$generated = self::generate_for_site( $label, $site_url, $token, $allowlist );
				return array(
					'format'     => 'hermes',
					'language'   => 'yaml',
					'target'     => '~/.hermes/config.yaml',
					'env_target' => '~/.hermes/.env',
					'content'    => $generated['yaml'],
					'env'        => $generated['env'],
					'command'    => '',
				);

			case 'zed':
				return array(
					'format'     => 'zed',
					'language'   => 'json',
					'target'     => 'Zed settings.json (context_servers)',
					'env_target' => '',
					'content'    => self::generate_zed_json( $label, $site_url, $token, $allowlist, $ssh ),
					'env'        => '',
					'command'    => '',
				);

			case 'claude':
			case 'claude-desktop':
				return array(
					'format'     => 'claude-desktop',
					'language'   => 'json',
					'target'     => 'claude_desktop_config.json (mcpServers)',
					'env_target' => '',
					'content'    => self::generate_claude_json( $label, $site_url, $token, $allowlist, $ssh ),
					'env'        => '',
					'command'    => '',
				);

			case 'claude-code':
				$generated = self::generate_claude_code_json( $label, $site_url, $token, $allowlist );
				return array(
					'format'     => 'claude-code',
					'language'   => 'json',
					'target'     => '.mcp.json (mcpServers)',
					'env_target' => 'environment (export before launching the client)',
					'content'    => $generated['json'],
					'env'        => $generated['env'],
					'command'    => $generated['command'],
				);

			case 'codex':
				$generated = self::generate_codex_toml( $label, $site_url, $token, $allowlist );
				return array(
					'format'     => 'codex',
					'language'   => 'toml',
					'target'     => '~/.codex/config.toml',
					'env_target' => 'environment (export before launching the client)',
					'content'    => $generated['toml'],
					'env'        => $generated['env'],
					'command'    => '',
				);
		}

		return new WP_Error(
			'wp_mcp_ai_operator_unknown_format',
			sprintf(
				/* translators: 1: requested format, 2: supported formats */
				__( 'Unknown config format "%1$s". Supported formats: %2$s.', 'mcp-ai-wpoos' ),
				$format,
				'hermes, zed, claude-desktop, claude-code, codex'
			)
		);
	}
}
