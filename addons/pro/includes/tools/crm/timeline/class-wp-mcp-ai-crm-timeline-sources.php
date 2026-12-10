<?php
/**
 * WordPress timeline sources for the unified contact timeline.
 *
 * Each source lives in its own file; this loader keeps the historical
 * require path working for the addon bootstrapper and the timeline tests.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-wp-mcp-ai-crm-timeline-activity-source.php';
require_once __DIR__ . '/class-wp-mcp-ai-crm-timeline-message-source.php';
require_once __DIR__ . '/class-wp-mcp-ai-crm-timeline-stage-source.php';
