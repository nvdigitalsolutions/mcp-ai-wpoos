<?php
/**
 * Printful webhook receiver bootstrap.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_MCP_AI_Printful_Webhook' ) ) {
	require_once __DIR__ . '/class-wp-mcp-ai-printful-webhook.php';
}

WP_MCP_AI_Printful_Webhook::init();
