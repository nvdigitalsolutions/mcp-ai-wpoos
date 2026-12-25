<?php
/**
 * Architectural Design 3D / Blender module loader (Proposal 233, Track A, A1-10).
 *
 * Loads the pure-PHP 3D engine (glTF fallback + quantities), the async job
 * helper, and the 8 `arch_*` tools. The module is additive: the engine works on
 * a stock install with no Blender binary; the Blender worker bridge is optional
 * and configured separately.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Architectural_Design_Toolkit
 * @since 1.6.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wp_mcp_ai_arch_bim_3d_dir = WP_MCP_AI_PRO_PATH . 'includes/tools/architectural-design/bim-3d/';

require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-architectural-3d-engine.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-architectural-3d-jobs.php';

require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-create-scene-from-floor-plan.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-export-gltf.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-render-architectural-still.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-render-panorama.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-render-walkthrough-frames.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-extract-scene-quantities.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-check-render-job.php';
require_once $wp_mcp_ai_arch_bim_3d_dir . 'class-wp-mcp-ai-tool-arch-cancel-render-job.php';

unset( $wp_mcp_ai_arch_bim_3d_dir );
