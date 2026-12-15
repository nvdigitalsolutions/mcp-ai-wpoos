<?php
/**
 * NV oOS Media Studio — Core Plugin Class
 *
 * @package NV_oOS_Media_Studio
 * @since   0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Core singleton for the NV oOS Media Studio addon.
 *
 * @since 0.1.0
 */
class NV_oOS_Media_Studio_Plugin {

	/**
	 * WordPress option key for addon settings.
	 *
	 * @var string
	 */
	const OPTION_KEY = 'nvoos_media_studio_settings';

	/**
	 * Option key storing the auto-provisioned embed page ID.
	 *
	 * @var string
	 */
	const EMBED_PAGE_OPTION = 'nvoos_media_studio_embed_page';

	/**
	 * Register all WordPress hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( 'NV_oOS_Media_Studio_Shortcode', 'register' ), 12 );
		add_action( 'init', array( 'NV_oOS_Media_Studio_Block', 'register' ), 12 );
		add_action( 'init', array( 'NV_oOS_Media_Studio_Canvas_Document', 'register_post_type' ), 11 );
		add_action( 'rest_api_init', array( 'NV_oOS_Media_Studio_REST', 'register_routes' ) );
		add_action( 'rest_api_init', array( 'NV_oOS_Media_Studio_Canvas_REST', 'register_routes' ) );
		add_action( 'wp_mcp_ai_register_tools', array( __CLASS__, 'register_tools' ) );
		add_action( 'admin_notices', array( __CLASS__, 'maybe_render_missing_bundle_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_provision_embed_page' ) );

		if ( did_action( 'wp_mcp_ai_register_tools' ) && class_exists( 'WP_MCP_AI_Tool_Registry' ) && method_exists( 'WP_MCP_AI_Tool_Registry', 'get_instance' ) ) {
			self::register_tools( WP_MCP_AI_Tool_Registry::get_instance() );
		}

		NV_oOS_Media_Studio_Canvas_Jobs::init();
	}

	/**
	 * Register the Canvas Studio agent tools.
	 *
	 * Guarded so the addon stays loadable without the base plugin: the tools
	 * implement interfaces that only exist when NV oOS is active.
	 *
	 * @param object $registry Tool registry instance.
	 * @return void
	 */
	public static function register_tools( $registry ) {
		if ( ! is_object( $registry ) || ! method_exists( $registry, 'register_tool' ) || ! interface_exists( 'WP_MCP_AI_Tool_Interface' ) ) {
			return;
		}

		if ( class_exists( 'NV_oOS_Media_Studio_Canvas_Document' ) && ! NV_oOS_Media_Studio_Canvas_Document::is_enabled() ) {
			return;
		}

		$tools = array(
			'NV_oOS_Media_Studio_Tool_Canvas_Get_State'    => 'includes/tools/class-nvoos-media-studio-tool-canvas-get-state.php',
			'NV_oOS_Media_Studio_Tool_Canvas_Apply_Recipe' => 'includes/tools/class-nvoos-media-studio-tool-canvas-apply-recipe.php',
			'NV_oOS_Media_Studio_Tool_Canvas_Create_Mask'  => 'includes/tools/class-nvoos-media-studio-tool-canvas-create-mask.php',
			'NV_oOS_Media_Studio_Tool_Canvas_Decompose'    => 'includes/tools/class-nvoos-media-studio-tool-canvas-decompose.php',
			'NV_oOS_Media_Studio_Tool_Canvas_Export'       => 'includes/tools/class-nvoos-media-studio-tool-canvas-export.php',
		);

		foreach ( $tools as $class => $relative ) {
			$file = NVOOS_MEDIA_STUDIO_PATH . $relative;

			if ( file_exists( $file ) ) {
				require_once $file;
			}

			if ( class_exists( $class ) ) {
				$registry->register_tool( new $class() );
			}
		}
	}

	/**
	 * Optionally create a draft page embedding [nvoos_media_studio_app].
	 *
	 * The Pro SPA Surfaces controller resolves a shortcode surface to the first
	 * published page rendering its shortcode. Rather than create front-end
	 * content silently, provisioning is opt-in and creates a draft the site
	 * owner can review and publish.
	 *
	 * @return void
	 */
	public static function maybe_provision_embed_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		/**
		 * Whether Media Studio may create an embed page automatically.
		 *
		 * Off by default: the shortcode and block can be placed anywhere, and
		 * creating front-end content is the site owner's decision.
		 *
		 * @param bool $enabled Default false.
		 */
		if ( ! apply_filters( 'nvoos_media_studio_provision_embed_page', false ) ) {
			return;
		}

		$cache_key = 'wp_mcp_ai_pro_spa_page_nvoos_media_studio_app';
		delete_transient( $cache_key );

		$stored = get_option( self::EMBED_PAGE_OPTION, 0 );
		$stored = is_numeric( $stored ) ? (int) $stored : 0;

		if ( $stored > 0 ) {
			$page = get_post( $stored );
			if ( $page && in_array( $page->post_status, array( 'publish', 'draft' ), true ) && false !== strpos( (string) $page->post_content, '[nvoos_media_studio_app' ) ) {
				return;
			}
			delete_option( self::EMBED_PAGE_OPTION );
		}

		// Reuse any existing published page that already renders the shortcode
		// (mirrors the Pro controller's find_page_with_shortcode resolution),
		// so we never create a duplicate when one already exists.
		$existing = self::find_page_with_shortcode( 'nvoos_media_studio_app' );
		if ( $existing > 0 ) {
			update_option( self::EMBED_PAGE_OPTION, $existing, false );
			return;
		}

		$page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => __( 'NV oOS Media Studio', 'nvoos-media-studio' ),
				'post_content' => '[nvoos_media_studio_app mode="image-editor"]',
			),
			true
		);

		if ( is_wp_error( $page_id ) || (int) $page_id <= 0 ) {
			return;
		}

		update_option( self::EMBED_PAGE_OPTION, (int) $page_id, false );
	}

	/**
	 * Find the first published page/post containing the given shortcode.
	 *
	 * Mirrors WP_MCP_AI_Pro_SPA_Surfaces_Controller::find_page_with_shortcode()
	 * (newest-first content scan with a needle of `[shortcode`), so provisioning
	 * and the Pro discovery layer agree on which page "owns" a surface.
	 *
	 * @param string $shortcode Shortcode tag (without brackets).
	 * @return int Post ID, or 0 when none found.
	 */
	private static function find_page_with_shortcode( $shortcode ) {
		$needle = '[' . $shortcode;
		$ids    = get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'fields'         => 'ids',
			)
		);

		foreach ( $ids as $post_id ) {
			$content = get_post_field( 'post_content', $post_id );
			if ( is_string( $content ) && false !== strpos( $content, $needle ) ) {
				return (int) $post_id;
			}
		}

		return 0;
	}

	/**
	 * Render an admin notice when the pre-built SPA bundle is missing.
	 *
	 * Mirrors the SaaS Controller pattern: when assets/dist/<slug>.js is not
	 * present, operators see a clear error instead of a silent broken widget.
	 *
	 * @return void
	 */
	public static function maybe_render_missing_bundle_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// Contextual only: never render a site-wide admin notice (guideline 11).
		if ( ! $screen || false === strpos( (string) $screen->id, 'media-studio' ) ) {
			return;
		}

		$bundle = NVOOS_MEDIA_STUDIO_PATH . 'assets/dist/media-studio.js';
		if ( file_exists( $bundle ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p><strong>%s</strong> %s <code>cd addons/media-studio && npm ci && npm run build</code></p></div>',
			esc_html__( 'NV oOS Media Studio:', 'nvoos-media-studio' ),
			esc_html__( 'pre-built SPA bundle is missing. Build it with:', 'nvoos-media-studio' )
		);
	}
}
