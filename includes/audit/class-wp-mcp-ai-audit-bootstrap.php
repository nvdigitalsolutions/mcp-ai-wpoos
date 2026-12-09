<?php
/**
 * Audit bootstrap — installs the chain schema and attaches the decision seam.
 *
 * Self-registers on `plugins_loaded` at priority 55, after the measurement
 * bootstrap (50) has installed its own tables. Loaded from
 * `includes/bootstrap/loader.php`.
 *
 * @package WP_MCP_AI
 * @since   1.2.29
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Initialize the audit subsystem.
 *
 * Idempotent: schema installation is version-gated and the listener registration
 * is a no-op when the hook already carries the same callback signature.
 *
 * @return void
 */
function wp_mcp_ai_audit_bootstrap() {
	if ( class_exists( 'WP_MCP_AI_Audit_Chain_Schema' ) ) {
		WP_MCP_AI_Audit_Chain_Schema::maybe_install();
	}

	if ( class_exists( 'WP_MCP_AI_Audit_Recorder' ) ) {
		WP_MCP_AI_Audit_Recorder::init();
	}

	if ( class_exists( 'WP_MCP_AI_Audit_External_Writer' ) ) {
		WP_MCP_AI_Audit_External_Writer::register_cron_callback();
	}

	if ( class_exists( 'WP_MCP_AI_Audit_Retention' ) ) {
		WP_MCP_AI_Audit_Retention::register_cron_callback();
	}
}

add_action( 'plugins_loaded', 'wp_mcp_ai_audit_bootstrap', 55 );
