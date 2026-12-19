<?php
/**
 * NV oOS Docs Hub — Pretty routes and dispatcher.
 *
 * Registers the agent-ready rewrite rules (`/llms.txt`, `/llms-full.txt`,
 * `/skill.md`, `/mcp`, `/.well-known/mcp*`, `/{base}/{slug}.md`) and
 * dispatches them on `template_redirect`. The rewrite version option ensures
 * `flush_rewrite_rules(false)` runs only after a rule/version change — never
 * on normal front-end requests.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs Hub route registration and dispatch.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_Routes {

	/**
	 * Option tracking the flushed rewrite-rule version.
	 *
	 * @var string
	 */
	const REWRITE_VERSION_OPTION = 'nvoos_docs_hub_rewrite_version';

	/**
	 * Register WordPress hooks.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_rules' ), 20 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_dispatch' ), 0 );
	}

	/**
	 * Add public query vars.
	 *
	 * @since 0.7.0
	 *
	 * @param string[] $vars Query vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = 'nvoos_docs_route';
		$vars[] = 'nvoos_docs_slug';
		$vars[] = 'nvoos_docs_asset';
		$vars[] = 'nvoos_docs_wellknown';
		return $vars;
	}

	/**
	 * Whether the configured route base collides with a WordPress page.
	 *
	 * @since 0.7.0
	 *
	 * @return bool
	 */
	public static function has_base_collision() {
		$base     = NV_oOS_Docs_Hub_Llms::route_base();
		$reserved = array( 'wp-json', 'wp-admin', 'wp-content', 'wp-includes', 'feed', 'mcp' );

		/**
		 * Filter reserved route-base slugs.
		 *
		 * @since 0.7.0
		 *
		 * @param string[] $reserved Reserved slugs.
		 */
		$reserved = (array) apply_filters( 'nvoos_docs_hub_reserved_route_bases', $reserved );
		if ( in_array( $base, $reserved, true ) ) {
			return true;
		}

		$page = get_page_by_path( $base );
		return $page instanceof WP_Post;
	}

	/**
	 * Register the rewrite rules and soft-flush when needed.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function register_rules() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?nvoos_docs_route=llms', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?nvoos_docs_route=llms-full', 'top' );
		add_rewrite_rule( '^skill\.md$', 'index.php?nvoos_docs_route=skill', 'top' );
		add_rewrite_rule( '^mcp/?$', 'index.php?nvoos_docs_route=mcp', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/?$', 'index.php?nvoos_docs_route=discovery&nvoos_docs_slug=mcp', 'top' );
		add_rewrite_rule( '^\.well-known/mcp\.json$', 'index.php?nvoos_docs_route=discovery&nvoos_docs_slug=mcp.json', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/server-card\.json$', 'index.php?nvoos_docs_route=discovery&nvoos_docs_slug=server-card.json', 'top' );
		add_rewrite_rule( '^\.well-known/mcp/server-cards\.json$', 'index.php?nvoos_docs_route=discovery&nvoos_docs_slug=server-cards.json', 'top' );

		$base = NV_oOS_Docs_Hub_Llms::route_base();
		if ( '' !== $base && ! self::has_base_collision() ) {
			$quoted = preg_quote( $base, '#' );
			add_rewrite_rule( "^{$quoted}/llms\\.txt$", 'index.php?nvoos_docs_route=llms', 'top' );
			add_rewrite_rule( "^{$quoted}/llms-full\\.txt$", 'index.php?nvoos_docs_route=llms-full', 'top' );
			// Content-relative images uploaded next to Markdown (0.12.0).
			add_rewrite_rule( "^{$quoted}/_assets/([A-Za-z0-9_\\-\\/\\.]{1,240})$", 'index.php?nvoos_docs_route=asset&nvoos_docs_asset=$matches[1]', 'top' );
			add_rewrite_rule( "^{$quoted}/([a-z0-9_\\-\\/]{1,200})\\.md$", 'index.php?nvoos_docs_route=markdown&nvoos_docs_slug=$matches[1]', 'top' );
			if ( self::route_mode_on() ) {
				// Route-mode HTML pages. WordPress appends "top" rules in
				// registration order (matched earliest first), so the specific
				// search rule is added before the generic page rule.
				add_rewrite_rule( "^{$quoted}/search/?$", 'index.php?nvoos_docs_route=search', 'top' );
				add_rewrite_rule( "^{$quoted}/([a-z0-9_\\-\\/]{1,200})/?$", 'index.php?nvoos_docs_route=page&nvoos_docs_slug=$matches[1]', 'top' );
			}
		}

		self::maybe_flush();
	}

	/**
	 * Whether route mode (pretty HTML page URLs) is active.
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	private static function route_mode_on() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Router' ) ) {
			return NV_oOS_Docs_Hub_Router::is_route_mode_enabled();
		}
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			return false;
		}
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		return ! empty( $settings['route_mode_enabled'] );
	}

	/**
	 * Flush rewrite rules only when the registered rule set has changed.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function maybe_flush() {
		$version = ( defined( 'NVOOS_DOCS_HUB_VERSION' ) ? NVOOS_DOCS_HUB_VERSION : '0' )
			. '|' . NV_oOS_Docs_Hub_Llms::route_base()
			. '|' . ( self::has_base_collision() ? 'collision' : 'ok' )
			. '|' . ( self::route_mode_on() ? 'route' : 'hash' )
			. '|assets';
		if ( get_option( self::REWRITE_VERSION_OPTION ) === $version ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::REWRITE_VERSION_OPTION, $version, false );

		/**
		 * Fires after Docs Hub flushes its rewrite rules.
		 *
		 * @since 0.7.0
		 *
		 * @param string $version Rule-set version flushed.
		 */
		do_action( 'nvoos_docs_hub_rewrite_flushed', $version );
	}

	/**
	 * Reset the flush flag (e.g. on activation).
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function reset_rewrite_flag() {
		delete_option( self::REWRITE_VERSION_OPTION );
	}

	/**
	 * Resolve a route to a response array (pure — no headers/exit).
	 *
	 * @since 0.7.0
	 *
	 * @param string $route   Route name: llms, llms-full, skill, markdown, discovery, mcp.
	 * @param string $slug    Route slug (page slug or discovery document name).
	 * @param array  $context Optional keys: if_none_match, include_frontmatter, body.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function resolve( $route, $slug = '', $context = array() ) {
		$if_none = isset( $context['if_none_match'] ) ? (string) $context['if_none_match'] : '';
		$include = ! empty( $context['include_frontmatter'] );

		switch ( (string) $route ) {
			case 'llms':
				return NV_oOS_Docs_Hub_Llms::build_response( 'llms', $if_none );
			case 'llms-full':
				return NV_oOS_Docs_Hub_Llms::build_response( 'full', $if_none );
			case 'skill':
				return NV_oOS_Docs_Hub_Skill::build_response( $if_none );
			case 'markdown':
				if ( class_exists( 'NV_oOS_Docs_Hub_Redirects' ) ) {
					$target = NV_oOS_Docs_Hub_Redirects::resolve( (string) $slug );
					if ( null !== $target && $target !== (string) $slug ) {
						return NV_oOS_Docs_Hub_Redirects::redirect_response( NV_oOS_Docs_Hub_Llms::page_md_url( $target ), 301 );
					}
				}
				return NV_oOS_Docs_Hub_Markdown::build_response( (string) $slug, $if_none, $include );
			case 'discovery':
				return NV_oOS_Docs_Hub_Discovery::build_response( '' !== (string) $slug ? (string) $slug : 'mcp', $if_none );
			case 'mcp':
				return NV_oOS_Docs_Hub_MCP::handle_request( isset( $context['body'] ) ? (string) $context['body'] : '' );
			case 'asset':
				if ( class_exists( 'NV_oOS_Docs_Hub_Media' ) ) {
					return NV_oOS_Docs_Hub_Media::serve_request( (string) $slug, $if_none );
				}
				return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
			case 'page':
				return class_exists( 'NV_oOS_Docs_Hub_Router' )
					? NV_oOS_Docs_Hub_Router::build_page_response( (string) $slug, $context )
					: NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
			case 'search':
				return class_exists( 'NV_oOS_Docs_Hub_Router' )
					? NV_oOS_Docs_Hub_Router::build_search_response( $context )
					: NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
			default:
				return NV_oOS_Docs_Hub_Llms::plain_response( 404, __( 'Not found.', 'nvoos-docs-hub' ) );
		}
	}

	/**
	 * Dispatch matched rewrite/query-var requests.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	public static function maybe_dispatch() {
		$route     = (string) get_query_var( 'nvoos_docs_route' );
		$wellknown = (string) get_query_var( 'nvoos_docs_wellknown' );
		$slug      = (string) get_query_var( 'nvoos_docs_slug' );
		$asset     = (string) get_query_var( 'nvoos_docs_asset' );

		if ( '' === $route && '' !== $wellknown ) {
			$route = 'discovery';
			$slug  = in_array( $wellknown, NV_oOS_Docs_Hub_Discovery::DOCUMENTS, true ) ? $wellknown : 'mcp';
		}
		if ( '' === $route ) {
			return;
		}

		$context = array(
			'if_none_match'       => isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_IF_NONE_MATCH'] ) ) : '',
			'accept'              => isset( $_SERVER['HTTP_ACCEPT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_ACCEPT'] ) ) : '',
			'query_string'        => isset( $_SERVER['QUERY_STRING'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['QUERY_STRING'] ) ) : '',
			'include_frontmatter' => ! empty( $_GET['frontmatter'] ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only formatting flag.
			'body'                => 'mcp' === $route ? (string) file_get_contents( 'php://input' ) : '', // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		);

		if ( 'mcp' !== $route && 'asset' !== $route ) {
			$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'routes' );
			if ( empty( $limited['allowed'] ) ) {
				$response                           = NV_oOS_Docs_Hub_Llms::plain_response( 429, __( 'Too many requests. Please try again later.', 'nvoos-docs-hub' ) );
				$response['headers']['Retry-After'] = (string) max( 1, (int) $limited['retry_after'] );
				self::send( $response );
				exit;
			}
		}

		$response = self::resolve( $route, 'asset' === $route ? $asset : $slug, $context );
		self::send( $response );
		exit;
	}

	/**
	 * Send a response array to the client.
	 *
	 * @since 0.7.0
	 *
	 * @param array $response Response array (status, headers, body).
	 * @return void
	 */
	public static function send( $response ) {
		status_header( (int) ( $response['status'] ?? 200 ) );
		foreach ( ( isset( $response['headers'] ) && is_array( $response['headers'] ) ? $response['headers'] : array() ) as $name => $value ) {
			header( $name . ': ' . $value, true );
		}
		if ( '' !== (string) ( $response['body'] ?? '' ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Responses are JSON/Markdown built server-side, not user-controlled HTML.
			echo $response['body'];
		}
	}
}
