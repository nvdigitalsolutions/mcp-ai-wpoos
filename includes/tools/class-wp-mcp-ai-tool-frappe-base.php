<?php
/**
 * Shared WordPress shell for the Frappe tools (Proposal 189).
 *
 * The business logic lives in `lib/core` so the Laravel runtime serves the same
 * tools. This shell only adapts the core tool to the WordPress tool contract:
 * it builds the core client with the WordPress settings and HTTP adapters,
 * supplies a login context, forwards the core capability flags (a write must
 * stay a write), and falls back to a clear WP_Error when the extraction core is
 * absent from a partial build.
 *
 * @package WP_MCP_AI
 * @since   1.2.0
 * @license GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'WP_MCP_AI_Tool_Interface' ) ) {
	return;
}

/**
 * Base class for the Frappe tools.
 */
abstract class WP_MCP_AI_Tool_Frappe_Base implements WP_MCP_AI_Tool_Interface, WP_MCP_AI_Tool_Capability_Flags_Interface {

	/**
	 * The core tool object, once built.
	 *
	 * @var object|null
	 */
	private $core_tool = null;

	/**
	 * Whether the core tool has been resolved (including a negative result).
	 *
	 * @var bool
	 */
	private bool $resolved = false;

	/**
	 * The fully qualified core tool class.
	 *
	 * @return string
	 */
	abstract protected function core_tool_class(): string;

	/**
	 * The slug to report when the core package is unavailable.
	 *
	 * @return string
	 */
	abstract protected function fallback_slug(): string;

	/**
	 * Build the core tool with the WordPress adapters, or null when `lib/` is
	 * absent or the core class does not exist.
	 *
	 * @return object|null
	 */
	private function core_tool() {
		if ( $this->resolved ) {
			return $this->core_tool;
		}

		$this->resolved = true;

		$class = (string) $this->core_tool_class();

		if ( '' === $class || ! class_exists( $class ) ) {
			return null;
		}

		$errors = new \Nvoos\WordPress\Adapter\ErrorFactory();
		$client = new \Nvoos\Core\Infrastructure\Frappe\FrappeClient(
			new \Nvoos\WordPress\Adapter\SettingsStore(),
			new \Nvoos\WordPress\Adapter\HttpClient()
		);

		$this->core_tool = new $class( $errors, $client );

		return $this->core_tool;
	}

	/**
	 * The tool slug.
	 *
	 * @return string
	 */
	public function get_slug() {
		$tool = $this->core_tool();

		return null !== $tool ? (string) $tool->getSlug() : $this->fallback_slug();
	}

	/**
	 * The tool name.
	 *
	 * @return string
	 */
	public function get_name() {
		$tool = $this->core_tool();

		return null !== $tool ? (string) $tool->getName() : $this->fallback_slug();
	}

	/**
	 * The LLM-facing description.
	 *
	 * @return string
	 */
	public function get_description() {
		$tool = $this->core_tool();

		return null !== $tool
			? (string) $tool->getDescription()
			: __( 'The Frappe integration is unavailable in this build.', 'mcp-ai-wpoos' );
	}

	/**
	 * The JSON schema.
	 *
	 * @return array
	 */
	public function get_parameters_schema() {
		$tool = $this->core_tool();

		if ( null !== $tool ) {
			return (array) $tool->getParametersSchema();
		}

		return array(
			'type'       => 'object',
			'properties' => new \stdClass(),
		);
	}

	/**
	 * Business data is not editorial content: admins only by default.
	 *
	 * @return string
	 */
	public function get_required_capability() {
		return 'manage_options';
	}

	/**
	 * The core tool's flags, so a write stays a write.
	 *
	 * The destructive-operations gate reads these flags; answering `read-only`
	 * for a create tool would let it through unconfirmed. When the core package
	 * is absent the shell cannot execute, so the safe fallback is read-only.
	 *
	 * @return string[]
	 */
	public function get_capability_flags() {
		$tool = $this->core_tool();

		if ( null !== $tool && method_exists( $tool, 'getCapabilityFlags' ) ) {
			return (array) $tool->getCapabilityFlags();
		}

		return array( 'external-api', 'network-dependent', 'read-only', 'requires-credentials' );
	}

	/**
	 * Execute the core tool.
	 *
	 * @param array $arguments Tool arguments.
	 * @param array $context   Execution context.
	 * @return mixed
	 */
	public function execute( $arguments = array(), $context = array() ) {
		$tool = $this->core_tool();

		if ( null === $tool ) {
			return new WP_Error(
				'frappe_unavailable',
				__( 'The Frappe integration is not available in this build.', 'mcp-ai-wpoos' )
			);
		}

		$arguments = is_array( $arguments ) ? $arguments : array();
		$context   = is_array( $context ) ? $context : array();

		if ( empty( $context['user_id'] ) ) {
			$context['user_id'] = get_current_user_id();
		}

		if ( empty( $context['user_id'] ) ) {
			return new WP_Error(
				'frappe_forbidden',
				__( 'You must be logged in to use Frappe.', 'mcp-ai-wpoos' )
			);
		}

		return $tool->execute( $arguments, $context );
	}
}
