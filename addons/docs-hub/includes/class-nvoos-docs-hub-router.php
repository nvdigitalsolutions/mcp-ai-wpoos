<?php
/**
 * NV oOS Docs Hub — Route-mode front controller.
 *
 * Serves real, indexable documentation URLs (`/{base}/{slug}` and
 * `/{base}/search`) as self-contained HTML documents: SEO head metadata,
 * schema.org JSON-LD, server-rendered article content, the SPA mount point
 * (hydrates to the full app in browser mode), Link headers, ETag/304 support
 * and `Accept: text/markdown` negotiation.
 *
 * Route mode is opt-in via the `route_mode_enabled` setting (on by default
 * for fresh installs, off for upgrades). When disabled the shortcode hash /
 * embed / island modes are completely unchanged.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * HTML route controller.
 *
 * @since 0.10.0
 */
class NV_oOS_Docs_Hub_Router {

	/**
	 * Whether route mode is active (setting on, addon enabled, base not
	 * colliding with an existing page or reserved prefix).
	 *
	 * @since 0.10.0
	 *
	 * @return bool
	 */
	public static function is_route_mode_enabled() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			return false;
		}
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		if ( empty( $settings['route_mode_enabled'] ) ) {
			return false;
		}
		if ( isset( $settings['enabled'] ) && empty( $settings['enabled'] ) ) {
			return false;
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Routes' ) && NV_oOS_Docs_Hub_Routes::has_base_collision() ) {
			return false;
		}
		return true;
	}

	/**
	 * Canonical route URL for a page slug.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug Page slug.
	 * @return string Absolute URL without trailing slash.
	 */
	public static function page_url( $slug ) {
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		$slug = ltrim( (string) $slug, '/' );
		return home_url( '/' . $base . '/' . $slug );
	}

	/**
	 * Canonical route URL for the search page.
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public static function search_url() {
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		return home_url( '/' . $base . '/search' );
	}

	/**
	 * Build the response array for a documentation page route.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $context Optional: if_none_match, accept, query_string.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_page_response( $slug, $context = array() ) {
		$slug = self::normalize_slug( $slug );
		if ( '' === $slug || ! self::is_route_mode_enabled() ) {
			return self::not_found_response( $slug );
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) || empty( $manifest['slug_map'] ) || ! is_array( $manifest['slug_map'] ) ) {
			return self::not_found_response( $slug );
		}
		$slug_map = $manifest['slug_map'];

		// Redirects (aliases + rename history) resolve before the 404 path.
		if ( ! isset( $slug_map[ $slug ] ) ) {
			if ( class_exists( 'NV_oOS_Docs_Hub_Redirects' ) ) {
				$target = NV_oOS_Docs_Hub_Redirects::resolve_from_manifest( $slug, $manifest );
				if ( null !== $target ) {
					$target_payload = $cache->get_page( $target );
					if ( is_array( $target_payload ) && self::can_read( $target, $target_payload, $slug_map ) ) {
						return NV_oOS_Docs_Hub_Redirects::redirect_response(
							self::page_url( $target ),
							301,
							isset( $context['query_string'] ) ? (string) $context['query_string'] : ''
						);
					}
				}
			}
			return self::not_found_response( $slug );
		}

		$payload = $cache->get_page( $slug );
		if ( ! is_array( $payload ) || ! self::can_read( $slug, $payload, $slug_map ) ) {
			return self::not_found_response( $slug );
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$payload = NV_oOS_Docs_Hub_Visibility::filter_page_payload( $payload );
		}

		$if_none = isset( $context['if_none_match'] ) ? (string) $context['if_none_match'] : '';
		$accept  = isset( $context['accept'] ) ? (string) $context['accept'] : '';

		// Content negotiation: an explicit text/markdown preference wins.
		if ( self::prefers_markdown( $accept ) && class_exists( 'NV_oOS_Docs_Hub_Markdown' ) ) {
			$markdown = NV_oOS_Docs_Hub_Markdown::build_response( $slug, $if_none, false );
			if ( isset( $markdown['headers'] ) && is_array( $markdown['headers'] ) ) {
				$markdown['headers']['Vary'] = 'Accept';
			}
			return $markdown;
		}

		$cache_version = isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '0';
		$signature     = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$etag          = self::etag( $cache_version, 'page-' . str_replace( '/', '-', $slug ) );
		$url           = self::page_url( $slug );

		$headers = array(
			'Content-Type'           => 'text/html; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'Vary'                   => 'Accept',
			'ETag'                   => $etag,
			'Link'                   => '<' . NV_oOS_Docs_Hub_Llms::page_md_url( $slug ) . '>; rel="alternate"; type="text/markdown", <'
				. NV_oOS_Docs_Hub_Llms::llms_url() . '>; rel="describedby"',
		);
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$headers = array_merge( $headers, NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $cache_version . '-page-' . $slug ) );
		}
		$headers['ETag'] = $etag;
		$headers['Vary'] = 'Accept';

		if ( '' !== $if_none && NV_oOS_Docs_Hub_Llms::etag_matches( $if_none, $etag ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => self::build_document( $slug, $payload, $manifest, $url ),
		);
	}

	/**
	 * Build the response array for the search page route.
	 *
	 * @since 0.10.0
	 *
	 * @param array $context Optional: if_none_match.
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function build_search_response( $context = array() ) {
		if ( ! self::is_route_mode_enabled() ) {
			return self::not_found_response( '' );
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			return self::not_found_response( '' );
		}

		$cache_version = isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '0';
		$signature     = class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ? NV_oOS_Docs_Hub_Visibility::signature() : 'public';
		$etag          = self::etag( $cache_version, 'search' );
		$if_none       = isset( $context['if_none_match'] ) ? (string) $context['if_none_match'] : '';

		$headers = array(
			'Content-Type'           => 'text/html; charset=utf-8',
			'X-Content-Type-Options' => 'nosniff',
			'Vary'                   => 'Accept',
			'ETag'                   => $etag,
			'Link'                   => '<' . NV_oOS_Docs_Hub_Llms::llms_url() . '>; rel="describedby"',
		);
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$headers = array_merge( $headers, NV_oOS_Docs_Hub_Visibility::cache_headers( $signature, $cache_version . '-search' ) );
		}
		$headers['ETag'] = $etag;
		$headers['Vary'] = 'Accept';

		if ( '' !== $if_none && NV_oOS_Docs_Hub_Llms::etag_matches( $if_none, $etag ) ) {
			return array(
				'status'  => 304,
				'headers' => $headers,
				'body'    => '',
			);
		}

		$config = self::config( array( 'initial_route' => '/search' ) );
		$head   = class_exists( 'NV_oOS_Docs_Hub_Seo' ) ? NV_oOS_Docs_Hub_Seo::build_search_head() : '';

		$noscript = '<noscript><form class="dh-prerender-search" method="get" action="' . esc_url( self::search_url() ) . '">'
			. '<label for="nvoos-dh-search-q">' . esc_html__( 'Search documentation', 'nvoos-docs-hub' ) . '</label> '
			. '<input type="search" id="nvoos-dh-search-q" name="q" value="" /> '
			. '<button type="submit">' . esc_html__( 'Search', 'nvoos-docs-hub' ) . '</button>'
			. '</form></noscript>' . "\n";

		$body = $noscript
			. '<div' . self::root_attributes( $config, 'locked' ) . '>'
			. '<article class="dh-prerender"><h1>' . esc_html__( 'Search', 'nvoos-docs-hub' ) . '</h1></article>'
			. '</div>';

		return array(
			'status'  => 200,
			'headers' => $headers,
			'body'    => self::assemble_document( $config, $head, $body ),
		);
	}

	/**
	 * Whether an Accept header prefers Markdown over HTML.
	 *
	 * Only an explicitly listed `text/markdown` with a positive q value and a
	 * q value at least as high as an explicitly listed `text/html` wins.
	 *
	 * @since 0.10.0
	 *
	 * @param string $accept Accept header value.
	 * @return bool
	 */
	public static function prefers_markdown( $accept ) {
		$accept = strtolower( trim( (string) $accept ) );
		if ( '' === $accept || false === strpos( $accept, 'text/markdown' ) ) {
			return false;
		}

		$md_q       = 0.0;
		$html_q     = 0.0;
		$md_found   = false;
		$html_found = false;

		foreach ( explode( ',', $accept ) as $part ) {
			$segments = array_map( 'trim', explode( ';', $part ) );
			$type     = $segments[0];
			$q        = 1.0;
			$count    = count( $segments );
			for ( $i = 1; $i < $count; $i++ ) {
				if ( 0 === strpos( $segments[ $i ], 'q=' ) ) {
					$q = (float) substr( $segments[ $i ], 2 );
				}
			}
			if ( 'text/markdown' === $type ) {
				$md_q     = max( $md_q, $q );
				$md_found = true;
			} elseif ( 'text/html' === $type ) {
				$html_q     = max( $html_q, $q );
				$html_found = true;
			}
		}

		if ( ! $md_found || $md_q <= 0 ) {
			return false;
		}
		if ( ! $html_found ) {
			return true;
		}
		return $md_q >= $html_q;
	}

	/**
	 * Surface a 404 HTML document response.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug Requested slug (escaped into the message).
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function not_found_response( $slug = '' ) {
		$slug = trim( (string) $slug, '/' );
		$head = '<title>' . esc_html( __( 'Page not found', 'nvoos-docs-hub' ) ) . '</title>' . "\n"
			. '<meta name="robots" content="noindex, follow" />' . "\n";

		$message = __( 'No documentation page exists for:', 'nvoos-docs-hub' );
		if ( '' !== $slug ) {
			$message .= ' ' . $slug;
		}

		$body = '<main class="dh-prerender dh-prerender-404">' . "\n"
			. '<h1>' . esc_html__( 'Page Not Found', 'nvoos-docs-hub' ) . '</h1>' . "\n"
			. '<p>' . esc_html( $message ) . '</p>' . "\n"
			. '<p><a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html__( '← Back to documentation home', 'nvoos-docs-hub' ) . '</a></p>' . "\n"
			. '</main>';

		$html = "<!doctype html>\n"
			. '<html ' . get_language_attributes() . ">\n"
			. "<head>\n"
			. '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '" />' . "\n"
			. '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n"
			. $head
			. "</head>\n"
			. "<body class=\"nvoos-docs-hub-route\">\n"
			. $body . "\n"
			. "</body>\n</html>\n";

		return array(
			'status'  => 404,
			'headers' => array(
				'Content-Type'           => 'text/html; charset=utf-8',
				'X-Content-Type-Options' => 'nosniff',
				'Cache-Control'          => 'no-store',
			),
			'body'    => $html,
		);
	}

	// -------------------------------------------------------------------------
	// Document assembly
	// -------------------------------------------------------------------------

	/**
	 * Build the full HTML document for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug     Page slug.
	 * @param array  $payload  Page payload.
	 * @param array  $manifest Manifest.
	 * @param string $url      Canonical page URL.
	 * @return string
	 */
	private static function build_document( $slug, $payload, $manifest, $url ) {
		$slug_map       = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$base           = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		$route_base_url = untrailingslashit( home_url( '/' . $base ) );

		$content_html = self::content_html( $slug, $payload, $slug_map, $route_base_url, $base );
		$config       = self::config(
			array(
				'home'          => $slug,
				'initial_route' => '/' . $slug,
			)
		);

		$head    = class_exists( 'NV_oOS_Docs_Hub_Seo' ) ? NV_oOS_Docs_Hub_Seo::build_head( $slug, $payload, array( 'url' => $url ) ) : '';
		$json_ld = '';
		if ( class_exists( 'NV_oOS_Docs_Hub_Seo' ) ) {
			$graph   = NV_oOS_Docs_Hub_Seo::json_ld(
				$slug,
				$payload,
				array(
					'url'      => $url,
					'slug_map' => $slug_map,
				)
			);
			$json_ld = NV_oOS_Docs_Hub_Seo::json_ld_script( $graph );
		}

		$body  = '<div' . self::root_attributes( $config, 'locked', $slug ) . '>' . "\n";
		$body .= '<article class="dh-prerender">' . "\n";
		$body .= self::render_breadcrumbs( $slug, $payload, $slug_map ) . "\n";
		$body .= '<div class="dh-prerender-content">' . $content_html . '</div>' . "\n";
		$body .= self::render_pager( $payload );
		$body .= "\n</article>\n</div>";

		return self::assemble_document( $config, $head, $body, $json_ld );
	}

	/**
	 * Wrap head/body fragments in a complete HTML5 document.
	 *
	 * @since 0.10.0
	 *
	 * @param array  $config  SPA config (empty for documents without a mount).
	 * @param string $head    Head HTML (already escaped).
	 * @param string $body    Body HTML (already escaped).
	 * @param string $json_ld Optional JSON-LD script tag.
	 * @return string
	 */
	private static function assemble_document( $config, $head, $body, $json_ld = '' ) {
		$html  = "<!doctype html>\n";
		$html .= '<html ' . get_language_attributes() . ">\n";
		$html .= "<head>\n";
		$html .= '<meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '" />' . "\n";
		$html .= '<meta name="viewport" content="width=device-width, initial-scale=1" />' . "\n";
		$html .= '' !== $head ? $head : '';
		if ( '' !== $json_ld ) {
			$html .= $json_ld . "\n";
		}
		if ( ! empty( $config ) ) {
			ob_start();
			wp_print_styles( 'nvoos-docs-hub' );
			$html .= (string) ob_get_clean();
		}
		$html .= "</head>\n<body class=\"nvoos-docs-hub-route\">\n";
		$html .= $body . "\n";
		if ( ! empty( $config ) ) {
			ob_start();
			wp_print_scripts( 'nvoos-docs-hub' );
			$html .= (string) ob_get_clean();
		}
		$html .= "</body>\n</html>\n";

		/**
		 * Filter the complete route-mode HTML document.
		 *
		 * @since 0.10.0
		 *
		 * @param string $html   Full HTML document.
		 * @param array  $config SPA config (empty when no mount is present).
		 * @param string $head   Head fragment.
		 * @param string $body   Body fragment.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_route_document', $html, $config, $head, $body );
	}

	/**
	 * Build the SPA config for a route document (registers assets + localizes).
	 *
	 * @since 0.10.0
	 *
	 * @param array $overrides Config overrides.
	 * @return array
	 */
	private static function config( $overrides = array() ) {
		$pretty = '' !== (string) get_option( 'permalink_structure' );
		$args   = array_merge(
			array(
				'router'        => $pretty ? 'browser' : 'memory',
				'initial_route' => '',
				'layout'        => 'locked',
			),
			is_array( $overrides ) ? $overrides : array()
		);

		$has_shortcode = class_exists( 'NV_oOS_Docs_Hub_Shortcode' );
		if ( $has_shortcode && method_exists( 'NV_oOS_Docs_Hub_Shortcode', 'enqueue_assets' ) ) {
			NV_oOS_Docs_Hub_Shortcode::enqueue_assets();
		}
		if ( $has_shortcode && method_exists( 'NV_oOS_Docs_Hub_Shortcode', 'build_config' ) ) {
			$config = NV_oOS_Docs_Hub_Shortcode::build_config( $args );
			if ( method_exists( 'NV_oOS_Docs_Hub_Shortcode', 'localize_config' ) ) {
				NV_oOS_Docs_Hub_Shortcode::localize_config( $config );
			}
			return $config;
		}

		return array_merge(
			array(
				'api_url' => esc_url_raw( rest_url( 'nvoos-docs/v1' ) ),
				'strings' => array(),
			),
			$args
		);
	}

	/**
	 * Pre-rendered content HTML for a page (stored HTML when fresh, else render).
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug           Page slug.
	 * @param array  $payload        Page payload.
	 * @param array  $slug_map       Manifest slug map.
	 * @param string $route_base_url Absolute route base URL.
	 * @param string $base           Route base slug.
	 * @return string
	 */
	private static function content_html( $slug, $payload, $slug_map, $route_base_url, $base ) {
		$allowed = class_exists( 'NV_oOS_Docs_Hub_Renderer' ) ? NV_oOS_Docs_Hub_Renderer::allowed_html() : null;

		if ( ! empty( $payload['content_html'] ) && 'route' === ( isset( $payload['content_html_mode'] ) ? (string) $payload['content_html_mode'] : '' ) ) {
			$stored_base = isset( $payload['content_html_base'] ) ? (string) $payload['content_html_base'] : '';
			if ( '' === $stored_base || $stored_base === $base ) {
				return null !== $allowed
					? wp_kses( (string) $payload['content_html'], $allowed )
					: esc_html( (string) $payload['content_html'] );
			}
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Renderer' ) ) {
			return '';
		}
		return NV_oOS_Docs_Hub_Renderer::render(
			isset( $payload['content'] ) ? (string) $payload['content'] : '',
			array(
				'mode'               => 'route',
				'route_base_url'     => $route_base_url,
				'route_base'         => $base,
				'page_relative_path' => isset( $payload['relative_path'] ) ? (string) $payload['relative_path'] : '',
				'slugs'              => array_keys( $slug_map ),
				'asset_base_url'     => class_exists( 'NV_oOS_Docs_Hub_Media' ) ? NV_oOS_Docs_Hub_Media::asset_base_url() : '',
			)
		);
	}

	/**
	 * Build mount-div attributes.
	 *
	 * @since 0.10.0
	 *
	 * @param array  $config SPA config.
	 * @param string $layout Layout mode.
	 * @param string $slug   Optional page slug.
	 * @return string Attribute string (all values escaped).
	 */
	private static function root_attributes( $config, $layout = 'locked', $slug = '' ) {
		$json = wp_json_encode( $config );
		if ( false === $json ) {
			$json = '{}';
		}
		$classes = 'nvoos-docs-hub-root';
		if ( function_exists( 'is_rtl' ) && is_rtl() ) {
			$classes .= ' nvoos-docs-hub-rtl';
		}

		$attrs = ' id="nvoos-docs-hub-root" class="' . esc_attr( $classes ) . '"'
			. ' role="application" aria-label="' . esc_attr__( 'Documentation browser', 'nvoos-docs-hub' ) . '"'
			. ' data-config="' . esc_attr( $json ) . '"'
			. ' data-layout="' . esc_attr( $layout ) . '"';
		if ( '' !== (string) $slug ) {
			$attrs .= ' data-slug="' . esc_attr( $slug ) . '"';
		}
		return $attrs;
	}

	/**
	 * Server-rendered breadcrumb navigation for no-JS users.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug     Page slug.
	 * @param array  $payload  Page payload.
	 * @param array  $slug_map Manifest slug map.
	 * @return string
	 */
	private static function render_breadcrumbs( $slug, $payload, $slug_map ) {
		$items   = array();
		$items[] = array(
			'label' => __( 'Home', 'nvoos-docs-hub' ),
			'url'   => home_url( '/' ),
		);

		$slug = trim( (string) $slug, '/' );
		if ( false !== strpos( $slug, '/' ) ) {
			$segments = explode( '/', $slug );
			$prefix   = '';
			$total    = count( $segments );
			for ( $i = 0; $i < $total - 1; $i++ ) {
				$prefix = '' === $prefix ? $segments[ $i ] : $prefix . '/' . $segments[ $i ];
				if ( isset( $slug_map[ $prefix ] ) ) {
					$label   = isset( $slug_map[ $prefix ]['title'] ) && '' !== (string) $slug_map[ $prefix ]['title']
						? (string) $slug_map[ $prefix ]['title']
						: ucwords( str_replace( array( '-', '_' ), ' ', $segments[ $i ] ) );
					$items[] = array(
						'label' => $label,
						'url'   => self::page_url( $prefix ),
					);
				}
			}
		}

		$items[] = array(
			'label' => isset( $payload['title'] ) && '' !== (string) $payload['title'] ? (string) $payload['title'] : $slug,
			'url'   => '',
		);

		$parts = array();
		foreach ( $items as $item ) {
			if ( '' !== $item['url'] ) {
				$parts[] = '<a href="' . esc_url( $item['url'] ) . '">' . esc_html( $item['label'] ) . '</a>';
			} else {
				$parts[] = '<span aria-current="page">' . esc_html( $item['label'] ) . '</span>';
			}
		}

		return '<nav class="dh-prerender-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'nvoos-docs-hub' ) . '">'
			. implode( ' / ', $parts ) . '</nav>';
	}

	/**
	 * Server-rendered previous/next navigation for no-JS users.
	 *
	 * @since 0.10.0
	 *
	 * @param array $payload Page payload.
	 * @return string
	 */
	private static function render_pager( $payload ) {
		$links = array(
			'prev' => __( '← Previous', 'nvoos-docs-hub' ),
			'next' => __( 'Next →', 'nvoos-docs-hub' ),
		);
		$parts = array();
		foreach ( $links as $key => $label ) {
			if ( ! empty( $payload[ $key ]['slug'] ) ) {
				$title   = isset( $payload[ $key ]['title'] ) ? (string) $payload[ $key ]['title'] : '';
				$text    = '' !== $title ? $label . ': ' . $title : $label;
				$parts[] = '<a rel="' . esc_attr( $key ) . '" href="' . esc_url( self::page_url( (string) $payload[ $key ]['slug'] ) ) . '">'
					. esc_html( $text ) . '</a>';
			}
		}
		if ( empty( $parts ) ) {
			return '';
		}
		return '<nav class="dh-prerender-pagination" aria-label="' . esc_attr__( 'Page navigation', 'nvoos-docs-hub' ) . '">'
			. implode( ' ', $parts ) . '</nav>';
	}

	/**
	 * Normalise and validate a route slug.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug Raw slug.
	 * @return string Valid slug or ''.
	 */
	private static function normalize_slug( $slug ) {
		$slug = strtolower( trim( (string) $slug, '/' ) );
		return preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $slug ) ? $slug : '';
	}

	/**
	 * Visibility check for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug     Page slug.
	 * @param array  $payload  Page payload.
	 * @param array  $slug_map Manifest slug map.
	 * @return bool
	 */
	private static function can_read( $slug, $payload, $slug_map ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			return true;
		}
		$entry = isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array();
		$full  = array_merge( $payload, $entry );
		return NV_oOS_Docs_Hub_Visibility::can_read( $slug, $full );
	}

	/**
	 * Weak ETag helper.
	 *
	 * @since 0.10.0
	 *
	 * @param string $cache_version Manifest cache version.
	 * @param string $key           Variant key.
	 * @return string
	 */
	public static function etag( $cache_version, $key ) {
		$seed = (string) $cache_version . '-' . (string) $key;
		return 'W/"' . preg_replace( '/[^A-Za-z0-9._-]/', '-', $seed ) . '"';
	}
}
