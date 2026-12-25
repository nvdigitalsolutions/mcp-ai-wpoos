<?php
/**
 * Plugin bootstrap — hooks, REST registration, admin surface.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

/**
 * Composition root. Idempotent and late-load immune (the fleet's bundle
 * loader can include this plugin after init/rest_api_init have fired).
 */
final class Plugin {

	/**
	 * Whether init() has run in this request.
	 *
	 * @var bool
	 */
	private static $booted = false;

	/**
	 * Register hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		// Content-change → rebuild webhook (no-ops until configured).
		Rebuild_Webhook::init();

		// Every write surface shares one object-property check (plan §4.4).
		Claims\Write_Guard::init();

		// Claim expiry sweep (D4): warn at thirty days, release at the year mark.
		Claims\Expiry::init();

		// Media-inventory cache invalidation (attachment + product-category edits).
		Rest\Media::init();
		Rest\Colours::init();

		// Public read contract: the listing meta a forged directory builds from.
		REST_Meta::init();

		// CMS front end → public origin (wp-admin / REST / cron / previews stay).
		Frontend_Redirect::init();

		// NV oOS Complete purchase flow (vendor checkout API; no Stripe keys
		// ship in this plugin). Global classes — loaded explicitly since the
		// plugin autoloader only routes the NvoosForgeBridge\ namespace.
		foreach ( array( 'checkout', 'checkout-client', 'checkout-license', 'checkout-installer', 'checkout-rest' ) as $nvoos_fb_checkout_file ) {
			$nvoos_fb_checkout_path = NVOOS_FORGE_BRIDGE_PATH . 'includes/checkout/class-nvoos-forge-bridge-' . $nvoos_fb_checkout_file . '.php';
			if ( file_exists( $nvoos_fb_checkout_path ) ) {
				require_once $nvoos_fb_checkout_path;
			}
		}

		// Standalone MCP server classes (global, explicitly loaded).
		foreach ( array( 'mcp', 'mcp-tools', 'mcp-discovery', 'mcp-routes' ) as $nvoos_fb_mcp_file ) {
			$nvoos_fb_mcp_path = NVOOS_FORGE_BRIDGE_PATH . 'includes/mcp/class-nvoos-forge-bridge-' . $nvoos_fb_mcp_file . '.php';
			if ( file_exists( $nvoos_fb_mcp_path ) ) {
				require_once $nvoos_fb_mcp_path;
			}
		}
		if ( class_exists( 'NV_oOS_Forge_Bridge_MCP_Routes' ) ) {
			\NV_oOS_Forge_Bridge_MCP_Routes::register();
		}

		// REST surface.
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		if ( did_action( 'rest_api_init' ) ) {
			self::register_rest();
		}

		// Admin settings.
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_admin_page' ) );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
			add_action( 'admin_post_nvoos_forge_bridge_save', array( 'NvoosForgeBridge\Settings', 'handle_save' ) );
			if ( did_action( 'admin_menu' ) ) {
				self::register_admin_page();
			}
		}
	}

	/**
	 * Register the REST controllers.
	 *
	 * @return void
	 */
	public static function register_rest(): void {
		$rebuild = new Rest\Rebuild();
		$rebuild->register_routes();
		$health = new Rest\Health();
		$health->register_routes();
		$forms = new Rest\Forms();
		$forms->register_routes();
		$redirects = new Rest\Redirects();
		$redirects->register_routes();
		$gate = new Rest\Gate();
		$gate->register_routes();
		$media = new Rest\Media();
		$media->register_routes();
		$colours = new Rest\Colours();
		$colours->register_routes();

		// Claim + owner surface (proposal 197). Portal tokens only: the build
		// credential cannot mint a session and is rejected by construction.
		$auth = new Rest\Auth();
		$auth->register_routes();
		$claims = new Rest\Claims();
		$claims->register_routes();
		$listings = new Rest\Listings();
		$listings->register_routes();

		// NV oOS Complete purchase flow.
		if ( class_exists( 'NV_oOS_Forge_Bridge_Checkout_REST' ) ) {
			\NV_oOS_Forge_Bridge_Checkout_REST::register_routes();
		}
	}

	/**
	 * Register the settings page under Settings → Forge Bridge.
	 *
	 * @return void
	 */
	public static function register_admin_page(): void {
		add_options_page(
			__( 'Forge Bridge', 'nvoos-forge-bridge' ),
			__( 'Forge Bridge', 'nvoos-forge-bridge' ),
			'manage_options',
			'nvoos-forge-bridge',
			array( 'NvoosForgeBridge\\Settings', 'render_page' )
		);
	}

	/**
	 * Enqueue the NV oOS Complete purchase modal on the Forge Bridge settings
	 * screen. Stripe.js is injected on demand by the checkout script when the
	 * modal opens, never with the settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public static function enqueue_admin_assets( $hook_suffix ): void {
		if ( false === strpos( (string) $hook_suffix, 'nvoos-forge-bridge' ) ) {
			return;
		}
		if ( ! class_exists( 'NV_oOS_Forge_Bridge_Checkout' ) ) {
			return;
		}

		wp_enqueue_script( 'nvoos-forge-bridge-checkout', NVOOS_FORGE_BRIDGE_URL . 'assets/admin/nvoos-forge-bridge-checkout.js', array(), NVOOS_FORGE_BRIDGE_VERSION, true );
		wp_enqueue_style( 'nvoos-forge-bridge-checkout', NVOOS_FORGE_BRIDGE_URL . 'assets/admin/nvoos-forge-bridge-checkout.css', array(), NVOOS_FORGE_BRIDGE_VERSION );

		wp_localize_script(
			'nvoos-forge-bridge-checkout',
			'NVOOS_FORGE_BRIDGE_CHECKOUT',
			array(
				'rest_url'          => esc_url_raw( rest_url( 'nvoos-forge-bridge/v1' ) ),
				'nonce'             => wp_create_nonce( 'wp_rest' ),
				'price_label'       => \NV_oOS_Forge_Bridge_Checkout::price_label(),
				'fallback_url'      => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::fallback_product_url() ),
				'terms_url'         => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::terms_url() ),
				'refund_policy_url' => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::refund_policy_url() ),
				'roadmap_url'       => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::roadmap_url() ),
				'changelog_url'     => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::changelog_url() ),
				'base_version_url'  => esc_url_raw( \NV_oOS_Forge_Bridge_Checkout::base_version_url() ),
				'buyer_email'       => sanitize_email( (string) wp_get_current_user()->user_email ),
				'eu_countries'      => \NV_oOS_Forge_Bridge_Checkout::eu_country_codes(),
				'i18n'              => array(
					'title'              => __( 'Get NV oOS Complete', 'nvoos-forge-bridge' ),
					'pay'                => __( 'Pay', 'nvoos-forge-bridge' ),
					'cancel'             => __( 'Cancel', 'nvoos-forge-bridge' ),
					'close'              => __( 'Close', 'nvoos-forge-bridge' ),
					'secure_note'        => __( 'Payments are processed securely by Stripe. Your card never touches this server.', 'nvoos-forge-bridge' ),
					'generic_error'      => __( 'Something went wrong. Please try again.', 'nvoos-forge-bridge' ),
					'installing'         => __( 'Recording your license and installing NV oOS Complete…', 'nvoos-forge-bridge' ),
					'success_title'      => __( 'You’re all set!', 'nvoos-forge-bridge' ),
					'refresh'            => __( 'Reload page', 'nvoos-forge-bridge' ),
					'license_label'      => __( 'License key', 'nvoos-forge-bridge' ),
					'test_mode'          => __( 'Test mode — no real payment will be taken.', 'nvoos-forge-bridge' ),
					'terms_consent'      => __( 'I have read and agree to the Terms of Service and the Refund Policy, including the 30-day money-back guarantee.', 'nvoos-forge-bridge' ),
					'terms_required'     => __( 'Please agree to the Terms of Service and Refund Policy to continue.', 'nvoos-forge-bridge' ),
					'email_label'        => __( 'Email for receipt and refunds', 'nvoos-forge-bridge' ),
					'email_invalid'      => __( 'Please enter a valid email address for your receipt.', 'nvoos-forge-bridge' ),
					'payment_loading'    => __( 'Loading secure payment form…', 'nvoos-forge-bridge' ),
					'payment_processing' => __( 'Payment is still processing. Click Verify once it completes.', 'nvoos-forge-bridge' ),
					'verify'             => __( 'Verify', 'nvoos-forge-bridge' ),
					'download_zip'       => __( 'Download ZIP manually', 'nvoos-forge-bridge' ),
				),
			)
		);
	}
}
