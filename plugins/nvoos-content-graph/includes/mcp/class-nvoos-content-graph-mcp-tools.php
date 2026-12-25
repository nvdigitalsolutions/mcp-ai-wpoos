<?php
/**
 * NV oOS Content Graph — MCP tool definitions and handlers.
 *
 * Read-only graph tools, reusing the plugin's existing {@see NvoosContentGraph\Tools\*}
 * classes. Every tool carries MCP `annotations` so clients can reason about
 * risk. Handlers enforce the same capability + visibility rules as the REST
 * API (the tool's own `execute()` does the work).
 *
 * @package NV_oOS_Content_Graph
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS Content Graph MCP tool registry.
 *
 * @since 1.0.0
 */
class NV_oOS_Content_Graph_MCP_Tools {

	/**
	 * Tool defs returned by `tools/list` (cached per request).
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $definitions = null;

	/**
	 * The CG tool class map: MCP tool name => CG Tools class.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string>
	 */
	private static function tool_map() {
		return array(
			'graph_stats'          => '\\NvoosContentGraph\\Tools\\GraphStats',
			'query_graph'          => '\\NvoosContentGraph\\Tools\\QueryGraph',
			'get_node'             => '\\NvoosContentGraph\\Tools\\GetNode',
			'get_neighbors'        => '\\NvoosContentGraph\\Tools\\GetNeighbors',
			'get_community'        => '\\NvoosContentGraph\\Tools\\GetCommunity',
			'god_nodes'            => '\\NvoosContentGraph\\Tools\\GodNodes',
			'shortest_path'        => '\\NvoosContentGraph\\Tools\\ShortestPath',
			'content_gaps'         => '\\NvoosContentGraph\\Tools\\ContentGaps',
			'retrieve_context'     => '\\NvoosContentGraph\\Tools\\RetrieveContext',
			'list_remote_sources'  => '\\NvoosContentGraph\\Tools\\ListRemoteSources',
		);
	}

	/**
	 * Tool definitions returned by `tools/list`.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function definitions() {
		if ( null !== self::$definitions ) {
			return self::$definitions;
		}

		$defs = array();
		foreach ( self::tool_map() as $name => $class ) {
			if ( ! class_exists( $class ) ) {
				continue;
			}
			try {
				$tool = new $class();
			} catch ( \Throwable $e ) {
				continue;
			}
			if ( ! method_exists( $tool, 'getSlug' ) || ! method_exists( $tool, 'execute' ) ) {
				continue;
			}

			$schema = method_exists( $tool, 'getParametersSchema' ) ? $tool->getParametersSchema() : array( 'type' => 'object', 'properties' => array() );
			$defs[] = array(
				'name'        => $name,
				'title'       => method_exists( $tool, 'getName' ) ? (string) $tool->getName() : $name,
				'description' => method_exists( $tool, 'getDescription' ) ? (string) $tool->getDescription() : '',
				'inputSchema' => self::to_input_schema( $schema ),
				'annotations' => array(
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			);
		}

		self::$definitions = $defs;
		return $defs;
	}

	/**
	 * Normalise a CG parameter schema for MCP `inputSchema`.
	 *
	 * @since 1.0.0
	 *
	 * @param array $schema Raw schema.
	 * @return array
	 */
	private static function to_input_schema( $schema ) {
		$schema = is_array( $schema ) ? $schema : array();
		if ( ! isset( $schema['properties'] ) || ! is_array( $schema['properties'] ) ) {
			$schema['properties'] = array();
		}
		$schema['type'] = isset( $schema['type'] ) ? $schema['type'] : 'object';
		return $schema;
	}

	/**
	 * Dispatch a tool call.
	 *
	 * @since 1.0.0
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|WP_Error Tool result array or WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();
		$map       = self::tool_map();

		if ( ! isset( $map[ $name ] ) || ! class_exists( $map[ $name ] ) ) {
			return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'nvoos-content-graph' ), (string) $name ) );
		}

		$class = $map[ $name ];
		$tool  = new $class();

		if ( ! method_exists( $tool, 'execute' ) ) {
			return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Tool unavailable: %s', 'nvoos-content-graph' ), (string) $name ) );
		}

		// The CG tools' execute() returns an array with a `success` flag.
		$result = $tool->execute( $arguments, array( 'source' => 'mcp' ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( is_array( $result ) && isset( $result['success'] ) && false === $result['success'] ) {
			$message = isset( $result['error'] ) && is_string( $result['error'] ) ? $result['error'] : __( 'The tool could not complete the request.', 'nvoos-content-graph' );
			return new WP_Error( 'tool_error', $message );
		}

		$structured = is_array( $result ) ? $result : (array) $result;
		return self::text_result( $structured, (string) wp_json_encode( $structured, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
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
