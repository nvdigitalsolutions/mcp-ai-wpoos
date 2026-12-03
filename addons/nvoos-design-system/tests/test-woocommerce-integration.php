<?php
/**
 * Test: WooCommerce Email Rebrand Integration.
 *
 * Uses lightweight WooCommerce stubs when WooCommerce is absent so the
 * integration's hook wiring can be exercised without a full WooCommerce
 * install. When the real WooCommerce plugin is active (CI — the root test
 * bootstrap loads it when present), the suite drives the integration against
 * the real singleton mailer instead: a second `new WooCommerce()` must never
 * run under PHPUnit, because the real constructor boots the whole plugin and
 * reaches `WP_CLI::add_hook()`, which does not exist in the test environment.
 *
 * @package NV_oOS_Design_System
 */

require_once __DIR__ . '/stubs/woocommerce.php';

/**
 * Tests for the WooCommerce rebrand integration.
 *
 * @covers NV_oOS_Design_System_Integration_WooCommerce
 */
class Test_WooCommerce_Integration extends WP_UnitTestCase {

	/**
	 * Whether the real WooCommerce plugin (not the stubs) drives this suite.
	 *
	 * True in CI, where the root test bootstrap loads WooCommerce when the
	 * plugin directory exists.
	 *
	 * @var bool
	 */
	private $using_real_wc = false;

	/**
	 * Snapshot of the woocommerce_init hook taken before setUp wipes it
	 * (real-WC branch only) — restored in tearDown so later suites still see
	 * the stock WooCommerce handlers.
	 *
	 * @var \WP_Hook|array|null
	 */
	private $wc_init_handlers = null;

	/**
	 * Set up stubs and enable rebranding.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->using_real_wc = class_exists( 'WooCommerce' ) && ! defined( 'NDS_TEST_WC_STUBS' );

		if ( $this->using_real_wc ) {
			// WooCommerce is active. Never construct a second WooCommerce
			// instance — the real constructor boots the whole plugin and
			// reaches WP_CLI hooks that don't exist under PHPUnit. Drive the
			// integration against the real singleton mailer instead.
			$this->wc_init_handlers     = isset( $GLOBALS['wp_filter']['woocommerce_init'] ) ? $GLOBALS['wp_filter']['woocommerce_init'] : null;
			$GLOBALS['nds_test_wc']     = function_exists( 'WC' ) ? WC() : null;
			$GLOBALS['nds_test_mailer'] = ( function_exists( 'WC' ) && WC() ) ? WC()->mailer() : null;

			// Skip-gate (the WP 7.1 matrix, 2026-11-03): that environment
			// defines a stub WooCommerce CLASS plus a WC() facade returning
			// null — class_exists alone is a false positive and bind_hooks()
			// would call mailer() on null. The real-Woo CI matrix and the
			// local stub branch cover the behavior; this matrix skips.
			if ( null === $GLOBALS['nds_test_wc'] || ! is_callable( array( $GLOBALS['nds_test_wc'], 'mailer' ) ) ) {
				$this->markTestSkipped( 'WooCommerce is stubbed without a functional WC() facade — the real-Woo matrix covers this path.' );
			}
		} else {
			$GLOBALS['nds_test_mailer'] = new WC_Emails();
			$GLOBALS['nds_test_wc']     = new WooCommerce();
		}

		update_option( 'nvoos_nds_wc_rebrand', 1 );

		remove_all_actions( 'woocommerce_init' );
		remove_all_actions( 'woocommerce_email_header' );
		remove_all_actions( 'woocommerce_email_footer' );
		remove_all_filters( 'woocommerce_email_styles' );
		remove_all_filters( 'woocommerce_email_get_option' );
		remove_all_filters( 'nvoos_nds_email_wc_rebrand' );

		// Reset the integration's static guards so init() re-wires per test.
		$registered = new ReflectionProperty( 'NV_oOS_Design_System_Integration_WooCommerce', 'registered' );
		$registered->setAccessible( true );
		$registered->setValue( null, false );

		$mailer_prop = new ReflectionProperty( 'NV_oOS_Design_System_Integration_WooCommerce', 'mailer' );
		$mailer_prop->setAccessible( true );
		$mailer_prop->setValue( null, null );
	}

	/**
	 * Clean up global stubs and restore stock WooCommerce hooks.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		// Drop the NDS rebrand handlers bound by bind_hooks().
		remove_action( 'woocommerce_email_header', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'render_header' ), 10 );
		remove_action( 'woocommerce_email_footer', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'render_footer' ), 10 );
		remove_filter( 'woocommerce_email_styles', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'inject_styles' ), 10 );
		remove_filter( 'woocommerce_email_get_option', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'sync_option' ), 10 );

		$mailer_prop = new ReflectionProperty( 'NV_oOS_Design_System_Integration_WooCommerce', 'mailer' );
		$mailer_prop->setAccessible( true );
		$mailer_prop->setValue( null, null );

		if ( $this->using_real_wc ) {
			// Restore the real mailer's default header/footer handlers and the
			// woocommerce_init hook so later suites see stock WooCommerce.
			$mailer = $GLOBALS['nds_test_mailer'];
			if ( $mailer instanceof WC_Emails ) {
				if ( ! has_action( 'woocommerce_email_header', array( $mailer, 'email_header' ) ) ) {
					add_action( 'woocommerce_email_header', array( $mailer, 'email_header' ), 10, 2 );
				}
				if ( ! has_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ) ) ) {
					add_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ), 10, 1 );
				}
			}
			if ( null !== $this->wc_init_handlers ) {
				$GLOBALS['wp_filter']['woocommerce_init'] = $this->wc_init_handlers;
			} elseif ( isset( $GLOBALS['wp_filter']['woocommerce_init'] ) ) {
				unset( $GLOBALS['wp_filter']['woocommerce_init'] );
			}
		}

		parent::tearDown();
		unset( $GLOBALS['nds_test_mailer'], $GLOBALS['nds_test_wc'] );
		delete_option( 'nvoos_nds_wc_rebrand' );
	}

	/**
	 * Binding replaces WC's default header/footer handlers with NDS fragments.
	 *
	 * @return void
	 */
	public function test_bind_hooks_replaces_default_handlers() {
		NV_oOS_Design_System_Integration_WooCommerce::init();
		do_action( 'woocommerce_init' );

		$mailer = WC()->mailer();

		$this->assertFalse(
			has_action( 'woocommerce_email_header', array( $mailer, 'email_header' ) ),
			'WC default header handler must be removed.'
		);
		$this->assertFalse(
			has_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ) ),
			'WC default footer handler must be removed.'
		);
		$this->assertNotFalse(
			has_action( 'woocommerce_email_header', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'render_header' ) )
		);
		$this->assertNotFalse(
			has_filter( 'woocommerce_email_styles', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'inject_styles' ) )
		);
		$this->assertNotFalse(
			has_filter( 'woocommerce_email_get_option', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'sync_option' ) )
		);
	}

	/**
	 * The styles filter appends token-resolved palette CSS.
	 *
	 * @return void
	 */
	public function test_inject_styles_appends_palette() {
		$css = NV_oOS_Design_System_Integration_WooCommerce::inject_styles( '/* base */', false );

		$this->assertStringContainsString( '/* base */', $css, 'Existing WC styles must be preserved.' );
		$this->assertStringContainsString( '#template_header', $css );
		$this->assertStringContainsString( '#0f1e18', $css, 'The default email header background token should be inlined.' );
		$this->assertStringNotContainsString( 'var(--nds-email-', $css, 'No unresolved CSS variables in email CSS.' );
	}

	/**
	 * Disabled rebranding leaves WooCommerce's own handlers untouched.
	 *
	 * @return void
	 */
	public function test_bind_hooks_keeps_wc_handlers_when_disabled() {
		$mailer = WC()->mailer();

		add_action( 'woocommerce_email_header', array( $mailer, 'email_header' ), 10, 2 );
		add_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ), 10, 1 );

		update_option( 'nvoos_nds_wc_rebrand', 0 );

		NV_oOS_Design_System_Integration_WooCommerce::init();
		do_action( 'woocommerce_init' );

		$this->assertNotFalse(
			has_action( 'woocommerce_email_header', array( $mailer, 'email_header' ) ),
			'WC default header handler must survive while rebranding is off.'
		);
		$this->assertNotFalse(
			has_action( 'woocommerce_email_footer', array( $mailer, 'email_footer' ) ),
			'WC default footer handler must survive while rebranding is off.'
		);
		$this->assertFalse(
			has_action( 'woocommerce_email_header', array( 'NV_oOS_Design_System_Integration_WooCommerce', 'render_header' ) ),
			'NDS must not bind a header callback while rebranding is off.'
		);
	}

	/**
	 * A per-email veto delegates to WooCommerce instead of printing nothing.
	 *
	 * @return void
	 */
	public function test_vetoed_rebrand_delegates_to_wc_default_handlers() {
		$spy = new NDS_Test_WC_Emails_Spy();

		$mailer_prop = new ReflectionProperty( 'NV_oOS_Design_System_Integration_WooCommerce', 'mailer' );
		$mailer_prop->setAccessible( true );
		$mailer_prop->setValue( null, $spy );

		add_filter( 'nvoos_nds_email_wc_rebrand', '__return_false' );

		$email = new WC_Email();

		ob_start();
		NV_oOS_Design_System_Integration_WooCommerce::render_header( 'Your order', $email );
		$header = ob_get_clean();

		ob_start();
		NV_oOS_Design_System_Integration_WooCommerce::render_footer( $email );
		$footer = ob_get_clean();

		$this->assertSame( 'DELEGATED-HEADER', $header, 'A vetoed header must fall back to WooCommerce.' );
		$this->assertSame( 'DELEGATED-FOOTER', $footer, 'A vetoed footer must fall back to WooCommerce.' );
		$this->assertSame( array( array( 'Your order', $email ) ), $spy->header_calls );
		$this->assertSame( array( $email ), $spy->footer_calls );
	}

	/**
	 * When rebranding is disabled, styles pass through untouched.
	 *
	 * @return void
	 */
	public function test_inject_styles_disabled_passthrough() {
		update_option( 'nvoos_nds_wc_rebrand', 0 );

		$this->assertSame( '/* base */', NV_oOS_Design_System_Integration_WooCommerce::inject_styles( '/* base */', false ) );
	}

	/**
	 * The per-email filter can disable rebranding for a specific email.
	 *
	 * @return void
	 */
	public function test_per_email_filter_disables() {
		add_filter( 'nvoos_nds_email_wc_rebrand', '__return_false' );

		$this->assertSame( '/* base */', NV_oOS_Design_System_Integration_WooCommerce::inject_styles( '/* base */', new WC_Email() ) );
	}

	/**
	 * The header fragment renders the site name and heading, not WC defaults.
	 *
	 * @return void
	 */
	public function test_render_header_outputs_branded_fragment() {
		ob_start();
		NV_oOS_Design_System_Integration_WooCommerce::render_header( 'Your order', new WC_Email() );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'DEFAULT-HEADER', $output );
		$this->assertStringContainsString( get_bloginfo( 'name' ), $output );
		$this->assertStringContainsString( 'Your order', $output );
		$this->assertStringContainsString( 'role="presentation"', $output, 'Fragments must keep layout tables non-announced.' );
	}

	/**
	 * The footer fragment renders the domain and year.
	 *
	 * @return void
	 */
	public function test_render_footer_outputs_branded_fragment() {
		ob_start();
		NV_oOS_Design_System_Integration_WooCommerce::render_footer( new WC_Email() );
		$output = ob_get_clean();

		$this->assertStringNotContainsString( 'DEFAULT-FOOTER', $output );
		$this->assertStringContainsString( (string) wp_parse_url( home_url(), PHP_URL_HOST ), $output );
		$this->assertStringContainsString( gmdate( 'Y' ), $output );
	}

	/**
	 * Colour options are synced from the email token group.
	 *
	 * @return void
	 */
	public function test_sync_option_maps_tokens() {
		$value = NV_oOS_Design_System_Integration_WooCommerce::sync_option( '#123456', new WC_Email(), 'base_color' );
		$this->assertSame( '#0f1e18', $value, 'base_color should map to the email header background token.' );

		$value = NV_oOS_Design_System_Integration_WooCommerce::sync_option( '#123456', new WC_Email(), 'body_text_color' );
		$this->assertSame( '#1a2420', $value, 'body_text_color should map to the email body text token.' );
	}

	/**
	 * Unmapped keys pass through untouched.
	 *
	 * @return void
	 */
	public function test_sync_option_passthrough_for_unmapped_keys() {
		$this->assertSame(
			'original',
			NV_oOS_Design_System_Integration_WooCommerce::sync_option( 'original', new WC_Email(), 'footer_text' )
		);
	}
}
