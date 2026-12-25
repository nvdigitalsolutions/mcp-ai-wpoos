<?php
/**
 * NV oOS Design System — MCP tool definitions and handlers.
 *
 * Read-only token + contrast + email-template tools, reusing the plugin's
 * own classes standalone (no dependency on the NV oOS core plugin). Every
 * tool carries MCP `annotations` so clients can reason about risk.
 *
 * @package NV_oOS_Design_System
 * @since   1.0.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * NV oOS Design System MCP tool registry.
 *
 * @since 1.0.3
 */
class NV_oOS_Design_System_MCP_Tools {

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

		self::$definitions = array(
			array(
				'name'        => 'list_tokens',
				'title'       => __( 'List design tokens', 'nvoos-design-system' ),
				'description' => __( 'List the Design System tokens, optionally filtered by group (e.g. colors, typography, spacing).', 'nvoos-design-system' ),
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'group' => array(
							'type'        => 'string',
							'description' => __( 'Optional token group filter.', 'nvoos-design-system' ),
						),
					),
					'additionalProperties' => false,
				),
				'annotations' => $read_only,
			),
			array(
				'name'        => 'get_token',
				'title'       => __( 'Get a design token', 'nvoos-design-system' ),
				'description' => __( 'Return a single design token by its id.', 'nvoos-design-system' ),
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => array(
						'id' => array(
							'type'        => 'string',
							'description' => __( 'Token id.', 'nvoos-design-system' ),
						),
					),
					'required'             => array( 'id' ),
					'additionalProperties' => false,
				),
				'annotations' => $read_only,
			),
			array(
				'name'        => 'audit_contrast',
				'title'       => __( 'Audit colour contrast', 'nvoos-design-system' ),
				'description' => __( 'Run the WCAG 2.2 contrast audit over the token colour pairs and return the failing pairs.', 'nvoos-design-system' ),
				'inputSchema' => array(
					'type'                 => 'object',
					'properties'           => new \stdClass(),
					'additionalProperties' => false,
				),
				'annotations' => $read_only,
			),
			array(
				'name'        => 'list_email_templates',
				'title'       => __( 'List email templates', 'nvoos-design-system' ),
				'description' => __( 'List the built-in Design System email templates (slug and name).', 'nvoos-design-system' ),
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
	 * @since 1.0.3
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|WP_Error Tool result array or WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();

		switch ( $name ) {
			case 'list_tokens':
				return self::tool_list_tokens( $arguments );
			case 'get_token':
				return self::tool_get_token( $arguments );
			case 'audit_contrast':
				return self::tool_audit_contrast();
			case 'list_email_templates':
				return self::tool_list_email_templates();
			default:
				return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'nvoos-design-system' ), (string) $name ) );
		}
	}

	/**
	 * Tool: list_tokens.
	 *
	 * @since 1.0.3
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_list_tokens( $arguments ) {
		$registry = new NV_oOS_Design_System_Token_Registry();
		$group    = isset( $arguments['group'] ) && is_string( $arguments['group'] ) ? sanitize_key( $arguments['group'] ) : '';

		$values = $registry->get_values_map();
		$tokens = array();
		foreach ( $values as $id => $value ) {
			$token = $registry->get( $id );
			if ( '' !== $group && ( ! $token || $token->group !== $group ) ) {
				continue;
			}
			$tokens[] = array(
				'id'    => (string) $id,
				'value' => (string) $value,
				'group' => $token ? (string) $token->group : '',
				'label' => $token ? (string) $token->label : '',
			);
		}

		$result = array(
			'tokens' => $tokens,
			'total'  => count( $tokens ),
		);
		return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Tool: get_token.
	 *
	 * @since 1.0.3
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_get_token( $arguments ) {
		$id = isset( $arguments['id'] ) && is_string( $arguments['id'] ) ? sanitize_key( $arguments['id'] ) : '';
		if ( '' === $id ) {
			return new WP_Error( 'invalid_params', __( 'id is required.', 'nvoos-design-system' ) );
		}

		$registry = new NV_oOS_Design_System_Token_Registry();
		$token    = $registry->get( $id );
		if ( ! $token ) {
			return new WP_Error( 'not_found', __( 'Token not found.', 'nvoos-design-system' ) );
		}

		$result = array(
			'id'    => (string) $token->id,
			'value' => (string) $token->value,
			'group' => (string) $token->group,
			'label' => (string) $token->label,
		);
		return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Tool: audit_contrast.
	 *
	 * @since 1.0.3
	 *
	 * @return array|WP_Error
	 */
	private static function tool_audit_contrast() {
		if ( ! class_exists( 'NV_oOS_Design_System_Contrast_Auditor' ) ) {
			return new WP_Error( 'unavailable', __( 'The contrast auditor is unavailable.', 'nvoos-design-system' ) );
		}
		$registry = new NV_oOS_Design_System_Token_Registry();
		$pairs    = NV_oOS_Design_System_Contrast_Auditor::derive_pairs( $registry->get_values_map() );
		$audit    = NV_oOS_Design_System_Contrast_Auditor::audit_pairs( $pairs );

		$result = array(
			'pairs'   => count( $pairs ),
			'failing' => is_array( $audit ) ? array_values(
				array_filter(
					$audit,
					static function ( $row ) {
						return isset( $row['pass'] ) && ! $row['pass'];
					}
				)
			) : array(),
		);
		return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Tool: list_email_templates.
	 *
	 * @since 1.0.3
	 *
	 * @return array|WP_Error
	 */
	private static function tool_list_email_templates() {
		$builtins = class_exists( 'NV_oOS_Design_System_Email_Template_Registry' )
			? NV_oOS_Design_System_Email_Template_Registry::get_builtins()
			: array();

		$templates = array();
		foreach ( (array) $builtins as $slug => $meta ) {
			$templates[] = array(
				'slug'  => (string) $slug,
				'label' => is_array( $meta ) && isset( $meta['label'] ) ? (string) $meta['label'] : (string) $slug,
			);
		}

		$result = array(
			'templates' => $templates,
			'total'     => count( $templates ),
		);
		return self::text_result( $result, (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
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
