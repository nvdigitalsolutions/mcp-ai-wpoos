<?php
/**
 * NV oOS Media Studio — MCP tool definitions and handlers.
 *
 * Read-only projections of the plugin's own capabilities (health, AI
 * capabilities, presets, models). Every tool carries MCP `annotations`.
 *
 * @package NV_oOS_Media_Studio
 * @since   1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS Media Studio MCP tool registry.
 *
 * @since 1.0.3
 */
class NV_oOS_Media_Studio_MCP_Tools {

	/**
	 * Tool definitions returned by `tools/list` (cached per request).
	 *
	 * @var array<int,array<string,mixed>>|null
	 */
	private static $definitions = null;

	/**
	 * Tool definitions returned by `tools/list`.
	 *
	 * @since 1.0.3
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

		$empty = array(
			'type'                 => 'object',
			'properties'           => new \stdClass(),
			'additionalProperties' => false,
		);

		self::$definitions = array(
			array(
				'name'        => 'health',
				'title'       => __( 'Media Studio status', 'nvoos-media-studio' ),
				'description' => __( 'Report the Media Studio plugin status and version.', 'nvoos-media-studio' ),
				'inputSchema' => $empty,
				'annotations' => $read_only,
			),
			array(
				'name'        => 'ai_capabilities',
				'title'       => __( 'AI capabilities', 'nvoos-media-studio' ),
				'description' => __( 'List the AI capabilities the configured provider exposes for Media Studio.', 'nvoos-media-studio' ),
				'inputSchema' => $empty,
				'annotations' => $read_only,
			),
			array(
				'name'        => 'ai_presets',
				'title'       => __( 'AI presets', 'nvoos-media-studio' ),
				'description' => __( 'List the built-in Media Studio AI presets.', 'nvoos-media-studio' ),
				'inputSchema' => $empty,
				'annotations' => $read_only,
			),
			array(
				'name'        => 'ai_models',
				'title'       => __( 'Identity models', 'nvoos-media-studio' ),
				'description' => __( 'List the identity models available to Media Studio (empty in base; Pro fills via the filter).', 'nvoos-media-studio' ),
				'inputSchema' => $empty,
				'annotations' => $read_only,
			),
		);

		return self::$definitions;
	}

	/**
	 * Dispatch a tool call.
	 *
	 * @since 1.0.3
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|WP_Error Tool result array or WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();

		switch ( $name ) {
			case 'health':
				$result = array(
					'status'  => 'ok',
					'version' => defined( 'NVOOS_MEDIA_STUDIO_VERSION' ) ? NVOOS_MEDIA_STUDIO_VERSION : 'unknown',
				);
				return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

			case 'ai_capabilities':
				if ( ! class_exists( 'NV_oOS_Media_Studio_AI_Service' ) ) {
					return new WP_Error( 'unavailable', __( 'AI service is not available.', 'nvoos-media-studio' ) );
				}
				$data = NV_oOS_Media_Studio_AI_Service::get_capabilities();
				return self::text_result( $data, (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

			case 'ai_presets':
				if ( ! class_exists( 'NV_oOS_Media_Studio_AI_Service' ) ) {
					return new WP_Error( 'unavailable', __( 'AI service is not available.', 'nvoos-media-studio' ) );
				}
				$data = NV_oOS_Media_Studio_AI_Service::get_presets();
				return self::text_result( $data, (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

			case 'ai_models':
				$data = apply_filters( 'nvoos_media_studio_models', array() );
				return self::text_result( $data, (string) wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );

			default:
				return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'nvoos-media-studio' ), (string) $name ) );
		}
	}

	/**
	 * Build a tool result with text + structured content.
	 *
	 * @since 1.0.3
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
