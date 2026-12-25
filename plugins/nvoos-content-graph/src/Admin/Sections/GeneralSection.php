<?php
declare(strict_types=1);

namespace NvoosContentGraph\Admin\Sections;

use NvoosContentGraph\Admin\Section;

/**
 * General settings section.
 *
 * Core on/off toggle for the Knowledge Graph addon.
 *
 * @since 1.0.0
 */
class GeneralSection extends Section {

	/**
	 * @inheritDoc
	 */
	public function get_id(): string {
		return 'general_section';
	}

	/**
	 * @inheritDoc
	 */
	public function get_title(): string {
		return __( 'General', 'nvoos-content-graph' );
	}

	/**
	 * @inheritDoc
	 */
	public function get_tab(): string {
		return 'general';
	}

	/**
	 * @inheritDoc
	 */
	public function get_priority(): int {
		return 10;
	}

	/**
	 * @inheritDoc
	 */
	public function get_fields(): array {
		return array(
			'enabled' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Enable Content Graph', 'nvoos-content-graph' ),
				'description' => __( 'Enable the Knowledge Graph addon.', 'nvoos-content-graph' ),
			),
			'mcp_enabled' => array(
				'type'        => 'checkbox',
				'label'       => __( 'Publish MCP endpoint', 'nvoos-content-graph' ),
				'description' => __( 'Publish the read-only Content Graph MCP endpoint (/mcp) and its discovery documents (/.well-known/mcp).', 'nvoos-content-graph' ),
			),
		);
	}
}
