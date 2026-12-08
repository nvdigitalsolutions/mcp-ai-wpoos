<?php
// phpcs:ignoreFile -- Standalone smoke test with WordPress stubs for offline execution.
/**
 * Manual smoke test for WP_MCP_AI_CLI_Chat_Options.
 *
 * Run: php tests/manual/test-cli-chat-options.php
 */

define( 'ABSPATH', true );

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		$key = strtolower( (string) $key );
		return preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		$str = preg_replace( '/[\r\n\t ]+/', ' ', (string) $str );
		return trim( $str );
	}
}

if ( ! function_exists( 'absint' ) ) {
	function absint( $maybeint ) {
		return abs( (int) $maybeint );
	}
}

require_once dirname( __DIR__, 2 ) . '/includes/cli/class-wp-mcp-ai-cli-chat-options.php';

$pass = 0;
$fail = 0;

function dj_check( $label, $got, $want ) {
	global $pass, $fail;

	if ( $got === $want ) {
		++$pass;
		echo 'PASS ' . $label . PHP_EOL;
		return;
	}

	++$fail;
	echo 'FAIL ' . $label . ' got=' . var_export( $got, true ) . ' want=' . var_export( $want, true ) . PHP_EOL;
}

/* Explicit flags beat assistant config. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve(
	array(
		'provider' => 'gemini',
		'model'    => 'gemini-3.8-flash',
	),
	array(
		'provider' => 'deepseek',
		'model'    => 'deepseek-flash',
	)
);
dj_check( 'flag provider wins', $o['provider'], 'gemini' );
dj_check( 'flag model wins', $o['model'], 'gemini-3.8-flash' );

/* Assistant config applies without flags. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve(
	array(),
	array(
		'provider' => 'gemini',
		'model'    => 'gemini-3.8-flash',
	)
);
dj_check( 'assistant provider used', $o['provider'], 'gemini' );
dj_check( 'assistant model used', $o['model'], 'gemini-3.8-flash' );

/* Empty flags fall through. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve(
	array(
		'provider' => '',
		'model'    => '',
	),
	array(
		'provider' => 'deepseek',
		'model'    => 'deepseek-flash',
	)
);
dj_check( 'empty flag falls back to provider', $o['provider'], 'deepseek' );
dj_check( 'empty flag falls back to model', $o['model'], 'deepseek-flash' );

/* Nothing configured leaves the router defaults. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array() );
dj_check( 'no provider key', array_key_exists( 'provider', $o ), false );
dj_check( 'no model key', array_key_exists( 'model', $o ), false );
dj_check( 'no temperature key', array_key_exists( 'temperature', $o ), false );

/* Temperature precedence. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array( 'temperature' => 0.2 ) );
dj_check( 'assistant temperature used', $o['temperature'], 0.2 );

$o = WP_MCP_AI_CLI_Chat_Options::resolve( array( 'temperature' => '0.9' ), array( 'temperature' => 0.2 ) );
dj_check( 'flag temperature wins', $o['temperature'], 0.9 );

$o = WP_MCP_AI_CLI_Chat_Options::resolve( array(), array( 'temperature' => null ) );
dj_check( 'null temperature skipped', array_key_exists( 'temperature', $o ), false );

/* Sanitisation. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve(
	array(
		'provider' => '  GEMINI  ',
		'model'    => ' Gemini-3.8-Flash ',
	),
	array()
);
dj_check( 'provider sanitised', $o['provider'], 'gemini' );
dj_check( 'model sanitised', $o['model'], 'Gemini-3.8-Flash' );

/* Token cap key. */
$o = WP_MCP_AI_CLI_Chat_Options::resolve( array( 'max-tokens' => '128' ), array() );
dj_check( 'max tokens mapped', $o['max_completion_tokens'], 128 );

echo '---' . PHP_EOL;
echo 'pass=' . $pass . ' fail=' . $fail . PHP_EOL;
exit( 0 === $fail ? 0 : 1 );
