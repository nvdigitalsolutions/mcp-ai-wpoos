<?php
/**
 * Front-end redirect: the CMS is a content store, not a second public site.
 *
 * When a forged frontend owns the public origin (the two-tier topology —
 * Proposal 135), the CMS lives on its own host (`cms.example.com`). Visitors
 * who reach that host should land on the public site, not on a half-themed
 * WordPress install with a different header, cart and URL structure. Editors
 * still need `/wp-admin`, the REST API, cron, AJAX and previews.
 *
 * The redirect runs on `template_redirect`, which WordPress fires for
 * front-end template requests only — `wp-admin`, `wp-login.php`, `wp-json`,
 * `wp-cron.php` and `admin-ajax.php` never reach it. The path guard is a
 * belt-and-braces check for a site installed in a subdirectory, and previews
 * and signed-in editors pass through so content review still works.
 *
 * Site-management services (backup, security, uptime) are exempt: their
 * reachability check requests the home URL, and redirecting it makes the CMS
 * look down even though it is serving normally.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge;

/**
 * Public-origin redirect for the CMS host.
 */
final class Frontend_Redirect {

	/**
	 * Whether init() has run in this request.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * Register hooks. Safe to call more than once.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( self::$hooked ) {
			return;
		}
		self::$hooked = true;

		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		// `wp_safe_redirect()` refuses a host it does not know; the public
		// origin is deliberately a different host.
		add_filter( 'allowed_redirect_hosts', array( __CLASS__, 'allow_public_host' ) );
	}

	/**
	 * Allow the configured public origin through `wp_safe_redirect()`.
	 *
	 * @param string[] $hosts Allowed hostnames.
	 * @return string[]
	 */
	public static function allow_public_host( $hosts ) {
		$host = wp_parse_url( Settings::public_origin(), PHP_URL_HOST );
		if ( is_string( $host ) && '' !== $host ) {
			$hosts[] = $host;
		}
		return $hosts;
	}

	/**
	 * Redirect a front-end request to the public origin.
	 *
	 * @return void
	 */
	public static function maybe_redirect(): void {
		if ( ! Settings::frontend_redirect_enabled() ) {
			return;
		}

		$origin = Settings::public_origin();
		if ( '' === $origin || self::is_same_host( $origin ) ) {
			return;
		}

		if ( self::is_management_request() && '' === self::relative_path() ) {
			// A home probe is a reachability check, not a page view. Rendering
			// the CMS theme can take long enough to time out the check; answer
			// it directly. Other paths keep the normal redirect so a cached CMS
			// render can never be served to visitors.
			self::serve_management_health();
			return;
		}

		if ( ! self::should_redirect() ) {
			return;
		}

		$target = self::target_url( $origin );
		if ( '' === $target ) {
			return;
		}

		/**
		 * Filter the redirect target. Return an empty string to let the CMS
		 * render instead (an escape hatch for a per-request exception).
		 *
		 * @param string $target Absolute URL on the public origin.
		 * @param string $origin Configured public origin.
		 */
		$target = (string) apply_filters( 'nvoos_forge_bridge_frontend_redirect_target', $target, $origin );
		if ( '' === $target ) {
			return;
		}

		// A test (or another plugin) can veto the redirect by returning false
		// from the `wp_redirect` filter; only exit when the header was sent.
		if ( wp_safe_redirect( $target, 301, 'nvoos-forge-bridge' ) ) {
			exit;
		}
	}

	/**
	 * Whether this request should be redirected.
	 *
	 * @return bool
	 */
	private static function should_redirect(): bool {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return false;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return false;
		}
		if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
			return false;
		}
		if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
			return false;
		}
		global $wp_query;
		if ( $wp_query instanceof \WP_Query && $wp_query->is_preview() ) {
			return false;
		}
		if (
			Settings::frontend_redirect_allow_editors()
			&& is_user_logged_in()
			&& current_user_can( 'edit_posts' )
		) {
			return false;
		}

		$path = self::relative_path();
		if ( preg_match( '#^(?:wp-admin|wp-login\.php|wp-json|wp-cron\.php|admin-ajax\.php|wp-signup\.php|wp-activate\.php|xmlrpc\.php)(?:/|$)#i', $path ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Answer a management agent's home probe with a minimal 200.
	 *
	 * The CMS front-end is not optimized for public rendering; a full theme
	 * render can take 10–25 s, which a reachability check may treat as down.
	 * This response is deliberately tiny and contains no site data beyond the
	 * status.
	 *
	 * @return void
	 */
	private static function serve_management_health(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress core cache constant, scoped to this response.
			define( 'DONOTCACHEPAGE', true );
		}

		// Output may already have started (a chatty plugin, or the test harness).
		// Sending headers then raises "headers already sent"; the status and body
		// from wp_die() still answer the probe.
		if ( ! headers_sent() ) {
			nocache_headers();
			header( 'X-NV-Management-Health: 1' );
		}

		wp_die(
			'OK',
			'OK',
			array( 'response' => 200 )
		);
	}

	/**
	 * Whether this request comes from a site-management service.
	 *
	 * Backup, security and uptime services probe the home URL to decide
	 * whether the site is reachable. A 301 to the public origin makes that
	 * probe fail (or sends the service to a host with no management plugin).
	 * The redirect is a visitor convenience, not a security control, so these
	 * agents are allowed to see the CMS itself.
	 *
	 * @return bool
	 */
	private static function is_management_request(): bool {
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] )
			? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) )
			: '';
		if ( '' === $agent ) {
			return false;
		}

		/**
		 * Filter the user-agent substrings exempt from the CMS front-end redirect.
		 *
		 * @param string[] $agents Case-insensitive substrings.
		 */
		$agents = (array) apply_filters(
			'nvoos_forge_bridge_frontend_redirect_exempt_agents',
			array( 'BlogVault', 'MalCare' )
		);
		foreach ( $agents as $needle ) {
			if ( is_string( $needle ) && '' !== $needle && false !== stripos( $agent, $needle ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The request path relative to the WordPress home path.
	 *
	 * A CMS installed at `/blog` must not produce `/blog/blog/...` on the
	 * public origin.
	 *
	 * @return string
	 */
	private static function relative_path(): string {
		$uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$request  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$trailing = ( '' === $request || '/' === substr( $request, -1 ) );
		$path     = trim( $request, '/' );
		$home     = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );

		if ( '' !== $home && ( $path === $home || 0 === strpos( $path, $home . '/' ) ) ) {
			$path = ltrim( substr( $path, strlen( $home ) ), '/' );
		}

		// Keep the public URL's trailing slash: '/shop/' and '/shop' are two
		// different URLs to a crawler, and the source's canonical form wins.
		return ( $trailing && '' !== $path ) ? $path . '/' : $path;
	}

	/**
	 * Build the absolute public URL for this request.
	 *
	 * @param string $origin Public origin.
	 * @return string
	 */
	private static function target_url( string $origin ): string {
		$origin = untrailingslashit( $origin );
		$path   = self::relative_path();
		$query  = isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( $_SERVER['QUERY_STRING'] ) ) : '';

		$target = $origin . '/' . $path;
		if ( '' !== $query ) {
			$target .= '?' . $query;
		}

		/**
		 * Filter the sanitized target before the redirect. Mirrors
		 * `nvoos_forge_bridge_frontend_redirect_target`; kept separate so a
		 * caller can adjust the URL without re-deriving it.
		 *
		 * @param string $target Absolute URL.
		 */
		return (string) apply_filters( 'nvoos_forge_bridge_frontend_redirect_url', esc_url_raw( $target ) );
	}

	/**
	 * Whether the public origin is this same host (redirect-loop guard).
	 *
	 * @param string $origin Public origin.
	 * @return bool
	 */
	private static function is_same_host( string $origin ): bool {
		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
		$home_host   = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( ! is_string( $origin_host ) || ! is_string( $home_host ) ) {
			return false;
		}
		return strtolower( $origin_host ) === strtolower( $home_host );
	}
}
