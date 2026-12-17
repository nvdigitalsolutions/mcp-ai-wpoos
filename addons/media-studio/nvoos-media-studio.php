<?php
/**
 * Plugin Name: NV oOS Media Studio
 * Plugin URI:  https://nvdigitalsolutions.com/wpoos
 * Description: Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export to the Media Library.
 * Version:     1.0.2
 * Requires at least: 6.7
 * Requires PHP: 8.1
 * Author: NV Digital Solutions
 * Author URI:  https://nvdigitalsolutions.com
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: nvoos-media-studio
 *
 * @package NV_oOS_Media_Studio
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Plugin version — must match package.json. */
if ( ! defined( 'NVOOS_MEDIA_STUDIO_VERSION' ) ) {
	define( 'NVOOS_MEDIA_STUDIO_VERSION', '1.0.2' );
}

/** Absolute path to this plugin file. */
if ( ! defined( 'NVOOS_MEDIA_STUDIO_FILE' ) ) {
	define( 'NVOOS_MEDIA_STUDIO_FILE', __FILE__ );
}

/** Absolute path to this plugin directory (trailing slash). */
if ( ! defined( 'NVOOS_MEDIA_STUDIO_PATH' ) ) {
	define( 'NVOOS_MEDIA_STUDIO_PATH', plugin_dir_path( __FILE__ ) );
}

/** URL to this plugin directory (trailing slash). */
if ( ! defined( 'NVOOS_MEDIA_STUDIO_URL' ) ) {
	define( 'NVOOS_MEDIA_STUDIO_URL', plugin_dir_url( __FILE__ ) );
}

require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/class-nvoos-media-studio-access.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/class-nvoos-media-studio-plugin.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/rest/class-nvoos-media-studio-rest.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-document.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-mask-validator.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-recipes.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-brand.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-operations.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-jobs.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-export.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/canvas/class-nvoos-media-studio-canvas-rest.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/ai/class-nvoos-media-studio-core-ai-provider.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/ai/class-nvoos-media-studio-ai-service.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/ai/class-nvoos-media-studio-output-pipeline.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/ai/class-nvoos-media-studio-xmp-writer.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/ai/class-nvoos-media-studio-provenance.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/shortcode/class-nvoos-media-studio-shortcode.php';
require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/block/class-nvoos-media-studio-block.php';

NV_oOS_Media_Studio_Plugin::init();
