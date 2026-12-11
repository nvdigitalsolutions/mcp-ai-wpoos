<?php
// phpcs:ignoreFile
/**
 * CMS front-end redirect tests — target, path/query preservation, bypasses,
 * the loop guard and the fleet constant.
 *
 * @package NvoosForgeBridge
 */

use NvoosForgeBridge\Settings;

/**
 * Front-end redirect suite.
 */
class Test_Forge_Bridge_Frontend_Redirect extends WP_UnitTestCase {

	/**
	 * Captured redirect location.
	 *
	 * @var string|null
	 */
	protected $captured = null;

	/**
	 * Captured redirect status.
	 *
	 * @var int|null
	 */
	protected $captured_status = null;

	/**
	 * Reset options + request, install the redirect capture.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();
		foreach ( Settings::option_keys() as $option ) {
			delete_option( $option );
		}
		wp_set_current_user( 0 );

		$_SERVER['REQUEST_URI']  = '/shop/?a=1';
		$_SERVER['QUERY_STRING'] = 'a=1';

		$this->captured        = null;
		$this->captured_status = null;
		add_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10, 2 );
	}

	/**
	 * Teardown.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_filter( 'wp_redirect', array( $this, 'capture_redirect' ), 10 );
		// Leave a valid request URI: WP's shutdown cron check reads it, and
		// failOnWarning turns an unset key into a suite failure.
		$_SERVER['REQUEST_URI']  = '/';
		$_SERVER['QUERY_STRING'] = '';
		unset( $_SERVER['HTTP_USER_AGENT'] );
		parent::tearDown();
	}

	/**
	 * Capture the location and veto the header so `exit` never runs.
	 *
	 * @param string $location Redirect target.
	 * @param int    $status   Status code.
	 * @return false
	 */
	public function capture_redirect( $location, $status ) {
		$this->captured        = $location;
		$this->captured_status = $status;
		return false;
	}

	/**
	 * Enable the redirect.
	 *
	 * @param string $origin Public origin.
	 * @return void
	 */
	private function enable( string $origin = 'https://public.example' ): void {
		update_option( Settings::OPTION_FRONTEND_REDIRECT_ENABLED, '1' );
		update_option( Settings::OPTION_PUBLIC_ORIGIN, $origin );
	}

	/**
	 * The redirect preserves the path and the query string.
	 *
	 * @return void
	 */
	public function test_redirects_front_end_and_preserves_path_and_query() {
		$this->enable();
		do_action( 'template_redirect' );

		$this->assertSame( 'https://public.example/shop/?a=1', $this->captured );
		$this->assertSame( 301, $this->captured_status );
	}

	/**
	 * Management agents still follow the redirect off the home path.
	 *
	 * @dataProvider management_agents
	 * @param string $agent User agent.
	 * @return void
	 */
	public function test_management_agent_is_redirected_off_non_home_paths( $agent ) {
		$this->enable();
		$_SERVER['HTTP_USER_AGENT'] = $agent;
		do_action( 'template_redirect' );

		$this->assertSame( 'https://public.example/shop/?a=1', $this->captured );
	}

	/**
	 * Management agents.
	 *
	 * @return array<string,array{string}>
	 */
	public function management_agents() {
		return array(
			'blogvault' => array( 'BlogVault/1.0 (+https://blogvault.net)' ),
			'malcare'   => array( 'MalCare/1.0' ),
		);
	}

	/**
	 * A management home probe is answered directly with a 200.
	 *
	 * @dataProvider management_agents
	 * @param string $agent User agent.
	 * @return void
	 */
	public function test_management_home_probe_is_answered_directly( $agent ) {
		$this->enable();
		$_SERVER['REQUEST_URI']  = '/';
		$_SERVER['QUERY_STRING'] = '';
		$_SERVER['HTTP_USER_AGENT'] = $agent;

		try {
			do_action( 'template_redirect' );
			$this->fail( 'Expected wp_die for a management home probe.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'OK', $e->getMessage() );
		}

		$this->assertNull( $this->captured );
	}

	/**
	 * The exemption list is filterable for other uptime/security services.
	 *
	 * @return void
	 */
	public function test_management_agent_filter_is_honoured() {
		$this->enable();
		$add = static function ( $agents ) {
			$agents[] = 'UptimeRobot';
			return $agents;
		};
		add_filter( 'nvoos_forge_bridge_frontend_redirect_exempt_agents', $add );
		$_SERVER['REQUEST_URI']  = '/';
		$_SERVER['QUERY_STRING'] = '';
		$_SERVER['HTTP_USER_AGENT'] = 'UptimeRobot/2.0';
		try {
			do_action( 'template_redirect' );
			$this->fail( 'Expected wp_die for the filtered management agent.' );
		} catch ( WPDieException $e ) {
			$this->assertSame( 'OK', $e->getMessage() );
		} finally {
			remove_filter( 'nvoos_forge_bridge_frontend_redirect_exempt_agents', $add );
		}

		$this->assertNull( $this->captured );
	}

	/**
	 * A normal browser still redirects (the exemption is not a blanket bypass).
	 *
	 * @return void
	 */
	public function test_regular_browser_agent_still_redirects() {
		$this->enable();
		$_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36';
		do_action( 'template_redirect' );

		$this->assertSame( 'https://public.example/shop/?a=1', $this->captured );
	}

	/**
	 * Off by default: installing the bridge must not move a site.
	 *
	 * @return void
	 */
	public function test_disabled_by_default() {
		update_option( Settings::OPTION_PUBLIC_ORIGIN, 'https://public.example' );
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * Enabled with no origin is a no-op.
	 *
	 * @return void
	 */
	public function test_missing_origin_does_not_redirect() {
		update_option( Settings::OPTION_FRONTEND_REDIRECT_ENABLED, '1' );
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * An origin pointing at the CMS host must never loop.
	 *
	 * @return void
	 */
	public function test_same_host_does_not_loop() {
		$this->enable( home_url( '/' ) );
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * The admin path is never redirected.
	 *
	 * @return void
	 */
	public function test_admin_path_is_not_redirected() {
		$this->enable();
		$_SERVER['REQUEST_URI'] = '/wp-admin/';
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * The REST API is never redirected.
	 *
	 * @return void
	 */
	public function test_rest_path_is_not_redirected() {
		$this->enable();
		$_SERVER['REQUEST_URI'] = '/wp-json/wp/v2/posts';
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * A signed-in editor can still browse the CMS front end.
	 *
	 * @return void
	 */
	public function test_editor_can_browse_the_cms() {
		$this->enable();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		do_action( 'template_redirect' );
		$this->assertNull( $this->captured );
	}

	/**
	 * Strict mode redirects editors too.
	 *
	 * @return void
	 */
	public function test_strict_mode_redirects_editors_too() {
		$this->enable();
		update_option( Settings::OPTION_FRONTEND_REDIRECT_ALLOW_EDITORS, '0' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		do_action( 'template_redirect' );

		$this->assertSame( 'https://public.example/shop/?a=1', $this->captured );
	}

	/**
	 * The target filter is an escape hatch.
	 *
	 * @return void
	 */
	public function test_target_filter_can_veto() {
		$this->enable();
		add_filter( 'nvoos_forge_bridge_frontend_redirect_target', '__return_empty_string' );
		do_action( 'template_redirect' );
		remove_filter( 'nvoos_forge_bridge_frontend_redirect_target', '__return_empty_string' );

		$this->assertNull( $this->captured );
	}

	/**
	 * `wp_safe_redirect` knows the public host.
	 *
	 * @return void
	 */
	public function test_public_host_is_allowed_for_safe_redirect() {
		$this->enable();
		$hosts = apply_filters( 'allowed_redirect_hosts', array() );
		$this->assertContains( 'public.example', $hosts );
	}

	/**
	 * A subdirectory install does not repeat its home path.
	 *
	 * @return void
	 */
	public function test_subdirectory_install_strips_the_home_path() {
		update_option( 'home', 'http://example.org/blog' );
		update_option( 'siteurl', 'http://example.org/blog' );
		$this->enable();
		$_SERVER['REQUEST_URI'] = '/blog/shop/?a=1';

		do_action( 'template_redirect' );

		update_option( 'home', 'http://example.org' );
		update_option( 'siteurl', 'http://example.org' );

		$this->assertSame( 'https://public.example/shop/?a=1', $this->captured );
	}
}
