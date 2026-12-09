<?php
/**
 * Public SVG sanitisation helper.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 * @since     2026.12
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/traits/trait-wp-mcp-ai-validated-upload.php';

if ( ! class_exists( 'WP_MCP_AI_SVG_Sanitizer' ) ) {
	/**
	 * Exposes the validated-upload SVG sanitiser as a static helper.
	 */
	class WP_MCP_AI_SVG_Sanitizer {

		use WP_MCP_AI_Trait_Validated_Upload;

		/**
		 * Sanitise SVG bytes.
		 *
		 * @param string $svg Raw SVG.
		 * @return string|WP_Error Sanitised SVG or error.
		 */
		public static function sanitize( $svg ) {
			$sanitizer = new self();

			return $sanitizer->sanitize_svg_content( $svg );
		}
	}
}
