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

		// NV oOS Complete purchase flow + settings screen.
		add_action(
			'rest_api_init',
			static function () {
				if ( class_exists( 'NV_oOS_Media_Studio_Checkout_REST' ) ) {
					NV_oOS_Media_Studio_Checkout_REST::register_routes();
				}
			}
		);
		// Standalone MCP endpoint (/mcp + /.well-known/mcp).
		if ( class_exists( 'NV_oOS_Media_Studio_MCP_Routes' ) ) {
			NV_oOS_Media_Studio_MCP_Routes::register();
		}
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_settings_page' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		}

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

	/**
	 * Register the Media Studio settings screen (under Settings).
	 *
	 * @return void
	 */
	public static function register_settings_page() {
		add_options_page(
			__( 'NV oOS Media Studio', 'nvoos-media-studio' ),
			__( 'NV oOS Media Studio', 'nvoos-media-studio' ),
			'manage_options',
			'nvoos-media-studio',
			array( __CLASS__, 'render_settings_page' )
		);
	}

	/**
	 * Render the Media Studio settings screen (the NV oOS Complete upsell).
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap nvoos-media-studio-wrap">
			<h1><?php esc_html_e( 'NV oOS Media Studio', 'nvoos-media-studio' ); ?></h1>
			<p class="description">
				<?php esc_html_e( 'Layer-based image editor with brand-lock tokens, WCAG contrast checks, and provenance-stamped export to the Media Library. Use the [nvoos_media_studio] shortcode or the block to embed the editor.', 'nvoos-media-studio' ); ?>
			</p>
			<?php self::render_checkout_upsell(); ?>
		</div>
		<?php
	}

	/**
	 * Render the NV oOS Complete upsell card.
	 *
	 * @return void
	 */
	private static function render_checkout_upsell() {
		if ( ! class_exists( 'NV_oOS_Media_Studio_Checkout_Installer' ) ) {
			return;
		}
		if ( NV_oOS_Media_Studio_Checkout_Installer::is_bundle_active() ) {
			return;
		}
		?>
		<div class="nvoos-media-studio-upsell-card" style="background:#f0f6fc;border:1px solid #c5d9ed;border-left:4px solid #0073aa;padding:12px 16px;margin-top:16px;max-width:700px;">
			<p style="margin:0 0 8px;"><strong><?php esc_html_e( 'Unlock AI-powered features', 'nvoos-media-studio' ); ?></strong></p>
			<p style="margin:0 0 8px;">
				<?php esc_html_e( 'Install the NV oOS Complete bundle to enable semantic extraction, AI chat, embeddings, and agent memory alongside your media workflows.', 'nvoos-media-studio' ); ?>
			</p>
			<p style="margin:0;">
				<button type="button" class="button button-primary nvoos-media-studio-buy-complete"><?php esc_html_e( 'Get NV oOS Complete', 'nvoos-media-studio' ); ?></button>
				<a href="https://github.com/nvdigitalsolutions/mcp-ai-wpoos" class="button button-link" target="_blank" rel="noopener"><?php esc_html_e( 'Learn more', 'nvoos-media-studio' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * Enqueue the checkout modal assets on the Media Studio settings screen.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( false === strpos( (string) $hook_suffix, 'nvoos-media-studio' ) ) {
			return;
		}
		if ( ! class_exists( 'NV_oOS_Media_Studio_Checkout' ) ) {
			return;
		}

		wp_enqueue_script( 'nvoos-media-studio-checkout', NVOOS_MEDIA_STUDIO_URL . 'assets/admin/nvoos-media-studio-checkout.js', array(), NVOOS_MEDIA_STUDIO_VERSION, true );
		wp_enqueue_style( 'nvoos-media-studio-checkout', NVOOS_MEDIA_STUDIO_URL . 'assets/admin/nvoos-media-studio-checkout.css', array(), NVOOS_MEDIA_STUDIO_VERSION );

		wp_localize_script(
			'nvoos-media-studio-checkout',
			'NVOOS_MEDIA_STUDIO_CHECKOUT',
			array(
				'rest_url'          => esc_url_raw( rest_url( 'nvoos-media-studio/v1' ) ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'price_label'       => NV_oOS_Media_Studio_Checkout::price_label(),
				'fallback_url'      => esc_url_raw( NV_oOS_Media_Studio_Checkout::fallback_product_url() ),
				'terms_url'         => esc_url_raw( NV_oOS_Media_Studio_Checkout::terms_url() ),
				'refund_policy_url' => esc_url_raw( NV_oOS_Media_Studio_Checkout::refund_policy_url() ),
				'roadmap_url'       => esc_url_raw( NV_oOS_Media_Studio_Checkout::roadmap_url() ),
				'changelog_url'     => esc_url_raw( NV_oOS_Media_Studio_Checkout::changelog_url() ),
				'base_version_url'  => esc_url_raw( NV_oOS_Media_Studio_Checkout::base_version_url() ),
				'buyer_email'       => sanitize_email( (string) wp_get_current_user()->user_email ),
				'eu_countries'      => NV_oOS_Media_Studio_Checkout::eu_country_codes(),
				'i18n'              => array(
					'title'              => __( 'Get NV oOS Complete', 'nvoos-media-studio' ),
					'pay'                => __( 'Pay', 'nvoos-media-studio' ),
					'cancel'             => __( 'Cancel', 'nvoos-media-studio' ),
					'close'              => __( 'Close', 'nvoos-media-studio' ),
					'secure_note'        => __( 'Payments are processed securely by Stripe. Your card never touches this server.', 'nvoos-media-studio' ),
					'generic_error'      => __( 'Something went wrong. Please try again.', 'nvoos-media-studio' ),
					'installing'         => __( 'Recording your license and installing NV oOS Complete…', 'nvoos-media-studio' ),
					'success_title'      => __( 'You’re all set!', 'nvoos-media-studio' ),
					'refresh'            => __( 'Reload page', 'nvoos-media-studio' ),
					'license_label'      => __( 'License key', 'nvoos-media-studio' ),
					'test_mode'          => __( 'Test mode — no real payment will be taken.', 'nvoos-media-studio' ),
					'terms_consent'      => __( 'I have read and agree to the Terms of Service and the Refund Policy, including the 30-day money-back guarantee.', 'nvoos-media-studio' ),
					'terms_required'     => __( 'Please agree to the Terms of Service and Refund Policy to continue.', 'nvoos-media-studio' ),
					'email_label'        => __( 'Email for receipt and refunds', 'nvoos-media-studio' ),
					'email_invalid'      => __( 'Please enter a valid email address for your receipt.', 'nvoos-media-studio' ),
					'payment_loading'    => __( 'Loading secure payment form…', 'nvoos-media-studio' ),
					'payment_processing' => __( 'Payment is still processing. Click Verify once it completes.', 'nvoos-media-studio' ),
					'verify'             => __( 'Verify', 'nvoos-media-studio' ),
					'download_zip'       => __( 'Download ZIP manually', 'nvoos-media-studio' ),
				),
			)
		);
	}
}
