<?php
/**
 * NV oOS <PLUGIN_NAME> — MCP tool definitions and handlers.
 *
 * Read-only tools by default. Every tool carries MCP `annotations`
 * (`readOnlyHint` / `destructiveHint` / `idempotentHint` / `openWorldHint`)
 * so clients can reason about risk. Handlers enforce the same visibility
 * and capability rules as the plugin's REST API.
 *
 * Each plugin fills in `definitions()` and `call()` with its own surface.
 * The shared template only defines the contracts + helpers.
 *
 * @package NV_oOS_<PLUGIN_CLASS>
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * <PLUGIN_NAME> MCP tool registry.
 *
 * @since 1.0.0
 */
class NV_oOS_<CLASS_SUFFIX>_MCP_Tools {

	/**
	 * Tool definitions returned by `tools/list`.
	 *
	 * Replace the body with the plugin's own tool list. Each entry:
	 *
	 *   array(
	 *     'name'        => 'tool_name',
	 *     'title'       => __( '…', '<text-domain>' ),
	 *     'description' => __( '…', '<text-domain>' ),
	 *     'inputSchema' => array( 'type' => 'object', 'properties' => array(), 'required' => array() ),
	 *     'annotations' => array(
	 *       'readOnlyHint'    => true,
	 *       'destructiveHint' => false,
	 *       'idempotentHint'  => true,
	 *       'openWorldHint'   => false,
	 *     ),
	 *   )
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function definitions() {
		$tools = class_exists( '<PLUGIN_TOOL_SOURCE>' ) ? (array) <PLUGIN_TOOL_SOURCE>::mcp_tools() : array();
		return $tools;
	}

	/**
	 * Dispatch a tool call.
	 *
	 * Replace with a `switch` over the plugin's tools. Unknown tools MUST
	 * return a `WP_Error( 'unknown_tool', … )` so the controller maps it to
	 * JSON-RPC `-32602` on HTTP 200.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|WP_Error Tool result array or WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();

		if ( class_exists( '<PLUGIN_TOOL_SOURCE>' ) ) {
			return <PLUGIN_TOOL_SOURCE>::mcp_call( $name, $arguments );
		}

		return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', '<text-domain>' ), (string) $name ) );
	}

	/**
	 * Build a tool result with text + structured content.
	 *
	 * @since 1.0.0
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
