<?php
/**
 * NV oOS Forge Bridge — MCP tool definitions and handlers.
 *
 * Read-only status projections of the Forge Bridge configuration (booleans
 * and counts only — never tokens, secrets, or full URLs). Every tool carries
 * MCP `annotations` so clients can reason about risk.
 *
 * @package NvoosForgeBridge
 * @since   0.9.0
 */

namespace NvoosForgeBridge\MCP;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS Forge Bridge MCP tool registry.
 *
 * @since 0.9.0
 */
class MCP_Tools {

	/**
	 * Tool definitions returned by `tools/list` (cached per request).
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $definitions = null;

	/**
	 * Tool definitions returned by `tools/list`.
	 *
	 * @since 0.9.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function definitions() {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$read_only = array(
			'readOnlyHint'    => true,
			'destructiveHint' => false,
			'idempotentHint'  => true,
			'openWorldHint'   => false,
		);

		self::$definitions = array(
			array(
				'name'        => 'health_status',
				'title'       => __( 'Forge Bridge status', 'nvoos-forge-bridge' ),
				'description' => __( 'Report the Forge Bridge configuration status: rebuild, forms, redirects and media flags plus counts. Never returns tokens or secrets.', 'nvoos-forge-bridge' ),
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				),
				'annotations' => $read_only,
			),
		);

		return self::$definitions;
	}

	/**
	 * Dispatch a tool call.
	 *
	 * @since 0.9.0
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|\WP_Error Tool result array or \WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();

		switch ( $name ) {
			case 'health_status':
				return self::tool_health_status();
			default:
				return new \WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'nvoos-forge-bridge' ), (string) $name ) );
		}
	}

	/**
	 * Tool: health_status.
	 *
	 * @since 0.9.0
	 *
	 * @return array
	 */
	private static function tool_health_status() {
		$s = '\\NvoosForgeBridge\\Settings';

		$result = array(
			'rebuildEnabled'    => class_exists( $s ) ? (bool) $s::rebuild_enabled() : false,
			'rebuildConfigured' => class_exists( $s ) ? (bool) $s::rebuild_configured() : false,
			'formsEnabled'      => class_exists( $s ) ? (bool) $s::forms_enabled() : false,
			'formsConfigured'   => class_exists( $s ) ? (bool) $s::forms_configured() : false,
			'formsOriginsCount' => class_exists( $s ) ? count( (array) $s::forms_origins() ) : 0,
			'redirectsEnabled'  => class_exists( $s ) ? (bool) $s::redirects_enabled() : false,
			'mediaEnabled'      => class_exists( $s ) ? (bool) $s::media_enabled() : false,
			'pluginVersion'     => defined( 'NVOOS_FORGE_BRIDGE_VERSION' ) ? NVOOS_FORGE_BRIDGE_VERSION : '0.0.0',
		);

		return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Build a tool result with text + structured content.
	 *
	 * @since 0.9.0
	 *
	 * @param array  $structured Structured content.
	 * @param string $text       Text block content.
	 * @return array
	 */
	protected static function text_result( $structured, $text ) {
		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => (string) $text,
				),
			),
			'structuredContent' => $structured,
		);
	}
}
