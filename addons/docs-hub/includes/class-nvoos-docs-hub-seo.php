<?php
/**
 * NV oOS Docs Hub — SEO head builder and JSON-LD @graph.
 *
 * Produces the document `<head>` metadata (title, description, canonical,
 * robots, Open Graph, Twitter, keywords, prev/next) and the schema.org JSON-LD
 * `@graph` for server-rendered documentation pages. Both are pure builders
 * returning escaped strings/arrays — the router prints them in the document.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * SEO metadata and structured-data builders.
 *
 * @since 0.10.0
 */
class NV_oOS_Docs_Hub_Seo {

	/**
	 * Default route-mode page URL for a slug.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug Page slug.
	 * @return string Absolute URL without trailing slash.
	 */
	public static function default_url( $slug ) {
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		$slug = ltrim( (string) $slug, '/' );
		return home_url( '/' . $base . ( '' !== $slug ? '/' . $slug : '' ) );
	}

	/**
	 * Documentation site title.
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public static function site_title() {
		if ( class_exists( 'NV_oOS_Docs_Hub_Llms' ) ) {
			return NV_oOS_Docs_Hub_Llms::site_title();
		}
		$name = trim( (string) get_bloginfo( 'name' ) );
		return '' !== $name ? $name . ' Docs' : 'Docs';
	}

	/**
	 * Whether a page must be excluded from search indexing.
	 *
	 * @since 0.10.0
	 *
	 * @param array $payload Page payload.
	 * @return bool
	 */
	public static function is_noindex( $payload ) {
		$payload = is_array( $payload ) ? $payload : array();
		if ( ! empty( $payload['noindex'] ) || ! empty( $payload['hidden'] ) ) {
			return true;
		}
		$status = isset( $payload['status'] ) ? (string) $payload['status'] : 'published';
		if ( '' !== $status && 'published' !== $status ) {
			return true;
		}
		if ( 'context' === ( isset( $payload['source'] ) ? (string) $payload['source'] : '' ) ) {
			return true;
		}
		if ( ! empty( $payload['audience'] ) && is_array( $payload['audience'] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Robots meta content for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @return string
	 */
	public static function robots( $slug, $payload ) {
		$value = self::is_noindex( $payload ) ? 'noindex, follow' : 'index, follow, max-image-preview:large';

		/**
		 * Filter the robots meta content.
		 *
		 * @since 0.10.0
		 *
		 * @param string $value   Robots directives.
		 * @param string $slug    Page slug.
		 * @param array  $payload Page payload.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_seo_robots', $value, $slug, $payload );
	}

	/**
	 * Meta description for a page (frontmatter description or trimmed excerpt).
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @return string
	 */
	public static function description( $slug, $payload ) {
		$payload = is_array( $payload ) ? $payload : array();
		$text    = isset( $payload['description'] ) ? trim( (string) $payload['description'] ) : '';

		if ( '' === $text && ! empty( $payload['content'] ) ) {
			$content = class_exists( 'NV_oOS_Docs_Hub_Llms' )
				? NV_oOS_Docs_Hub_Llms::strip_frontmatter( (string) $payload['content'] )
				: (string) $payload['content'];
			if ( class_exists( 'NV_oOS_Docs_Hub_Search_Indexer' ) ) {
				$text = NV_oOS_Docs_Hub_Search_Indexer::plain_text( $content );
			} else {
				$text = wp_strip_all_tags( $content );
			}
			$text = trim( (string) preg_replace( '/\s+/', ' ', $text ) );
		}

		if ( function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) > 155 ) {
				$text = rtrim( mb_substr( $text, 0, 154, 'UTF-8' ) ) . '…';
			}
		} elseif ( strlen( $text ) > 155 ) {
			$text = rtrim( substr( $text, 0, 154 ) ) . '…';
		}

		/**
		 * Filter the meta description.
		 *
		 * @since 0.10.0
		 *
		 * @param string $text    Description.
		 * @param string $slug    Page slug.
		 * @param array  $payload Page payload.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_seo_description', $text, $slug, $payload );
	}

	/**
	 * Page title (document `<title>` content).
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @return string
	 */
	public static function title( $slug, $payload ) {
		$payload = is_array( $payload ) ? $payload : array();
		$title   = isset( $payload['title'] ) ? trim( (string) $payload['title'] ) : '';

		/**
		 * Filter the page title before the site title is appended.
		 *
		 * @since 0.10.0
		 *
		 * @param string $title   Page title.
		 * @param string $slug    Page slug.
		 * @param array  $payload Page payload.
		 */
		$title = (string) apply_filters( 'nvoos_docs_hub_seo_title', $title, $slug, $payload );

		/**
		 * Filter the separator between the page title and site title.
		 *
		 * @since 0.10.0
		 *
		 * @param string $separator Separator (default em dash).
		 */
		$separator = (string) apply_filters( 'nvoos_docs_hub_seo_title_separator', ' — ' );
		$site      = self::site_title();

		if ( '' === $title ) {
			return $site;
		}
		if ( '' === $site ) {
			return $title;
		}
		return $title . $separator . $site;
	}

	/**
	 * Canonical URL for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @param array  $args    Optional args (url).
	 * @return string
	 */
	public static function canonical( $slug, $payload, $args = array() ) {
		$payload   = is_array( $payload ) ? $payload : array();
		$canonical = isset( $payload['canonical'] ) ? trim( (string) $payload['canonical'] ) : '';
		if ( '' === $canonical ) {
			$canonical = isset( $args['url'] ) && '' !== (string) $args['url']
				? (string) $args['url']
				: self::default_url( $slug );
		}

		/**
		 * Filter the canonical URL.
		 *
		 * @since 0.10.0
		 *
		 * @param string $canonical Canonical URL.
		 * @param string $slug      Page slug.
		 * @param array  $payload   Page payload.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_seo_canonical', $canonical, $slug, $payload );
	}

	/**
	 * Open Graph / Twitter image for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param array $payload Page payload.
	 * @return string Absolute image URL or ''.
	 */
	public static function image( $payload ) {
		$payload = is_array( $payload ) ? $payload : array();
		$fm      = isset( $payload['frontmatter'] ) && is_array( $payload['frontmatter'] ) ? $payload['frontmatter'] : array();

		$candidates = array();
		if ( ! empty( $fm['og_image'] ) ) {
			$candidates[] = (string) $fm['og_image'];
		}
		if ( ! empty( $fm['image'] ) ) {
			$candidates[] = (string) $fm['image'];
		}
		if ( class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
			if ( ! empty( $settings['og_image_default'] ) ) {
				$candidates[] = (string) $settings['og_image_default'];
			}
		}

		foreach ( $candidates as $candidate ) {
			$candidate = self::valid_remote_url( $candidate );
			if ( '' !== $candidate ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * Build the head metadata HTML for a documentation page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @param array  $args    Optional: url (page URL).
	 * @return string Escaped head tags (no charset/viewport).
	 */
	public static function build_head( $slug, $payload, $args = array() ) {
		$payload = is_array( $payload ) ? $payload : array();
		$args    = is_array( $args ) ? $args : array();
		$url     = isset( $args['url'] ) && '' !== (string) $args['url'] ? (string) $args['url'] : self::default_url( $slug );

		$title       = self::title( $slug, $payload );
		$description = self::description( $slug, $payload );
		$canonical   = self::canonical( $slug, $payload, array( 'url' => $url ) );
		$robots      = self::robots( $slug, $payload );
		$image       = self::image( $payload );
		$site        = self::site_title();

		$tags   = array();
		$tags[] = '<title>' . esc_html( $title ) . '</title>';
		if ( '' !== $description ) {
			$tags[] = self::meta( 'name', 'description', $description );
		}
		if ( '' !== $canonical ) {
			$tags[] = '<link rel="canonical" href="' . esc_url( $canonical ) . '" />';
		}
		$tags[] = self::meta( 'name', 'robots', $robots );

		// Open Graph.
		$tags[] = self::meta( 'property', 'og:type', 'article' );
		$tags[] = self::meta( 'property', 'og:title', isset( $payload['title'] ) ? (string) $payload['title'] : $title );
		if ( '' !== $description ) {
			$tags[] = self::meta( 'property', 'og:description', $description );
		}
		$tags[] = self::meta( 'property', 'og:url', $canonical );
		$tags[] = self::meta( 'property', 'og:site_name', $site );
		if ( '' !== $image ) {
			$tags[] = self::meta( 'property', 'og:image', $image );
		}

		// Twitter.
		$tags[] = self::meta( 'name', 'twitter:card', '' !== $image ? 'summary_large_image' : 'summary' );
		$tags[] = self::meta( 'name', 'twitter:title', isset( $payload['title'] ) ? (string) $payload['title'] : $title );
		if ( '' !== $description ) {
			$tags[] = self::meta( 'name', 'twitter:description', $description );
		}
		if ( '' !== $image ) {
			$tags[] = self::meta( 'name', 'twitter:image', $image );
		}

		// Keywords from frontmatter keywords + tags.
		$keywords = array();
		foreach ( array( 'keywords', 'tags' ) as $key ) {
			if ( ! empty( $payload[ $key ] ) && is_array( $payload[ $key ] ) ) {
				foreach ( $payload[ $key ] as $term ) {
					$term = trim( (string) $term );
					if ( '' !== $term && ! in_array( $term, $keywords, true ) ) {
						$keywords[] = $term;
					}
				}
			}
		}
		if ( ! empty( $keywords ) ) {
			$tags[] = self::meta( 'name', 'keywords', implode( ', ', array_slice( $keywords, 0, 20 ) ) );
		}

		// Prev / next relations.
		foreach ( array( 'prev', 'next' ) as $rel ) {
			if ( ! empty( $payload[ $rel ]['slug'] ) ) {
				$tags[] = '<link rel="' . esc_attr( $rel ) . '" href="' . esc_url( self::default_url( (string) $payload[ $rel ]['slug'] ) ) . '" />';
			}
		}

		$icon = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( 32 ) : '';
		if ( '' !== $icon ) {
			$tags[] = '<link rel="icon" href="' . esc_url( $icon ) . '" />';
		}

		$head = implode( "\n", $tags ) . "\n";

		/**
		 * Filter the complete SEO head markup.
		 *
		 * @since 0.10.0
		 *
		 * @param string $head    Head tags.
		 * @param string $slug    Page slug.
		 * @param array  $payload Page payload.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_seo_head', $head, $slug, $payload );
	}

	/**
	 * Build the head metadata HTML for the search route (always noindex).
	 *
	 * @since 0.10.0
	 *
	 * @return string
	 */
	public static function build_search_head() {
		$site        = self::site_title();
		$description = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::site_summary() : trim( (string) get_bloginfo( 'description' ) );

		$tags   = array();
		$tags[] = '<title>' . esc_html( __( 'Search', 'nvoos-docs-hub' ) . ' — ' . $site ) . '</title>';
		if ( '' !== $description ) {
			$tags[] = self::meta( 'name', 'description', $description );
		}
		$tags[] = self::meta( 'name', 'robots', 'noindex, follow' );
		$tags[] = self::meta( 'property', 'og:type', 'website' );
		$tags[] = self::meta( 'property', 'og:title', __( 'Search', 'nvoos-docs-hub' ) );
		$tags[] = self::meta( 'property', 'og:site_name', $site );

		$head = implode( "\n", $tags ) . "\n";

		/** This filter is documented in includes/class-nvoos-docs-hub-seo.php */
		return (string) apply_filters( 'nvoos_docs_hub_seo_head', $head, 'search', array() );
	}

	/**
	 * Build the schema.org JSON-LD `@graph` for a page.
	 *
	 * Returns an empty array for noindex pages (D9).
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param array  $payload Page payload.
	 * @param array  $args    Optional: url, slug_map.
	 * @return array Graph array with @context + @graph, or empty array.
	 */
	public static function json_ld( $slug, $payload, $args = array() ) {
		$payload = is_array( $payload ) ? $payload : array();
		$args    = is_array( $args ) ? $args : array();
		if ( self::is_noindex( $payload ) ) {
			return array();
		}

		$url   = isset( $args['url'] ) && '' !== (string) $args['url'] ? (string) $args['url'] : self::default_url( $slug );
		$home  = trailingslashit( home_url( '/' ) );
		$org   = $home . '#organization';
		$site  = $home . '#website';
		$page  = $url . '#webpage';
		$crumb = $url . '#breadcrumb';
		$art   = $url . '#article';

		$settings = class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ? NV_oOS_Docs_Hub_Plugin::get_settings() : array();
		$org_name = isset( $settings['org_name'] ) && '' !== trim( (string) $settings['org_name'] )
			? trim( (string) $settings['org_name'] )
			: trim( (string) get_bloginfo( 'name' ) );
		if ( '' === $org_name ) {
			$org_name = self::site_title();
		}
		$org_logo = isset( $settings['org_logo_url'] ) ? self::valid_remote_url( (string) $settings['org_logo_url'] ) : '';
		if ( '' === $org_logo && function_exists( 'get_site_icon_url' ) ) {
			$org_logo = (string) get_site_icon_url( 512 );
		}

		$title       = isset( $payload['title'] ) ? trim( (string) $payload['title'] ) : '';
		$description = self::description( $slug, $payload );
		$image       = self::image( $payload );
		$language    = (string) get_bloginfo( 'language' );
		$modified    = isset( $payload['last_modified'] ) && (int) $payload['last_modified'] > 0
			? gmdate( 'c', (int) $payload['last_modified'] )
			: '';

		$fm        = isset( $payload['frontmatter'] ) && is_array( $payload['frontmatter'] ) ? $payload['frontmatter'] : array();
		$published = '';
		if ( ! empty( $fm['date'] ) && is_string( $fm['date'] ) ) {
			$ts = strtotime( $fm['date'] );
			if ( false !== $ts ) {
				$published = gmdate( 'c', $ts );
			}
		}

		$graph = array();

		$organization = array(
			'@type' => 'Organization',
			'@id'   => $org,
			'name'  => $org_name,
			'url'   => $home,
		);
		if ( '' !== $org_logo ) {
			$organization['logo'] = array(
				'@type' => 'ImageObject',
				'url'   => $org_logo,
			);
		}
		$graph[] = $organization;

		$graph[] = array(
			'@type'     => 'WebSite',
			'@id'       => $site,
			'name'      => self::site_title(),
			'url'       => $home,
			'publisher' => array( '@id' => $org ),
		);

		$webpage = array(
			'@type'      => 'WebPage',
			'@id'        => $page,
			'url'        => $url,
			'name'       => $title,
			'isPartOf'   => array( '@id' => $site ),
			'breadcrumb' => array( '@id' => $crumb ),
		);
		if ( '' !== $description ) {
			$webpage['description'] = $description;
		}
		if ( '' !== $modified ) {
			$webpage['dateModified'] = $modified;
		}
		if ( '' !== $language ) {
			$webpage['inLanguage'] = $language;
		}
		$graph[] = $webpage;

		$graph[] = array(
			'@type'           => 'BreadcrumbList',
			'@id'             => $crumb,
			'itemListElement' => self::breadcrumb_items( $slug, $title, $url, $args ),
		);

		$author_name = isset( $payload['owner'] ) ? trim( (string) $payload['owner'] ) : '';
		if ( '' === $author_name && ! empty( $fm['author'] ) && is_string( $fm['author'] ) ) {
			$author_name = trim( $fm['author'] );
		}
		$author = '' !== $author_name
			? array(
				'@type' => 'Organization',
				'name'  => $author_name,
			)
			: array( '@id' => $org );

		$article = array(
			'@type'            => 'TechArticle',
			'@id'              => $art,
			'headline'         => $title,
			'mainEntityOfPage' => array( '@id' => $page ),
			'author'           => $author,
			'publisher'        => array( '@id' => $org ),
		);
		if ( '' !== $description ) {
			$article['description'] = $description;
		}
		if ( '' !== $modified ) {
			$article['dateModified'] = $modified;
		}
		if ( '' !== $published ) {
			$article['datePublished'] = $published;
		}
		if ( '' !== $image ) {
			$article['image'] = $image;
		}
		if ( '' !== $language ) {
			$article['inLanguage'] = $language;
		}
		$graph[] = $article;

		// Append author-provided structuredData entities (require @type).
		$custom = isset( $payload['structuredData'] ) && is_array( $payload['structuredData'] ) ? $payload['structuredData'] : array();
		if ( ! empty( $custom ) ) {
			if ( isset( $custom['@type'] ) ) {
				$custom = array( $custom );
			}
			foreach ( $custom as $entity ) {
				if ( is_array( $entity ) && ! empty( $entity['@type'] ) && is_string( $entity['@type'] ) ) {
					$graph[] = $entity;
				}
			}
		}

		$result = array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);

		/**
		 * Filter the JSON-LD graph.
		 *
		 * @since 0.10.0
		 *
		 * @param array  $graph   Graph array.
		 * @param string $slug    Page slug.
		 * @param array  $payload Page payload.
		 */
		return (array) apply_filters( 'nvoos_docs_hub_json_ld', $result, $slug, $payload );
	}

	/**
	 * Render the JSON-LD script tag for a graph.
	 *
	 * @since 0.10.0
	 *
	 * @param array $graph Graph array from json_ld().
	 * @return string Script tag or '' when the graph is empty.
	 */
	public static function json_ld_script( $graph ) {
		if ( empty( $graph ) || ! is_array( $graph ) ) {
			return '';
		}
		$json = wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG );
		if ( false === $json || '' === $json ) {
			return '';
		}
		return '<script type="application/ld+json">' . $json . '</script>';
	}

	/**
	 * Build BreadcrumbList items for a page.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug    Page slug.
	 * @param string $title   Page title.
	 * @param string $url     Page URL.
	 * @param array  $args    Optional args (slug_map).
	 * @return array
	 */
	private static function breadcrumb_items( $slug, $title, $url, $args ) {
		$items = array();

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => 1,
			'name'     => __( 'Home', 'nvoos-docs-hub' ),
			'item'     => home_url( '/' ),
		);

		$slug_map = isset( $args['slug_map'] ) && is_array( $args['slug_map'] ) ? $args['slug_map'] : array();
		$slug     = trim( (string) $slug, '/' );

		// Derive the URL base from the current page URL so ancestor links match
		// the host/scheme of the requested page.
		$base = $url;
		$tail = '/' . $slug;
		if ( '' !== $slug && strlen( $url ) > strlen( $tail ) && substr( $url, -strlen( $tail ) ) === $tail ) {
			$base = substr( $url, 0, -strlen( $tail ) );
		}
		$base = untrailingslashit( $base );

		if ( '' !== $slug && false !== strpos( $slug, '/' ) ) {
			$segments = explode( '/', $slug );
			$prefix   = '';
			$total    = count( $segments );
			for ( $i = 0; $i < $total - 1; $i++ ) {
				$prefix    = '' === $prefix ? $segments[ $i ] : $prefix . '/' . $segments[ $i ];
				$item_name = isset( $slug_map[ $prefix ]['title'] )
					? (string) $slug_map[ $prefix ]['title']
					: ucwords( str_replace( array( '-', '_' ), ' ', $segments[ $i ] ) );
				$items[]   = array(
					'@type'    => 'ListItem',
					'position' => count( $items ) + 1,
					'name'     => $item_name,
					'item'     => $base . '/' . $prefix,
				);
			}
		}

		$items[] = array(
			'@type'    => 'ListItem',
			'position' => count( $items ) + 1,
			'name'     => '' !== $title ? $title : __( 'Home', 'nvoos-docs-hub' ),
			'item'     => $url,
		);

		return $items;
	}

	/**
	 * Build a `<meta>` tag string with escaped attributes.
	 *
	 * @since 0.10.0
	 *
	 * @param string $attr    Attribute name (name|property).
	 * @param string $key     Attribute value.
	 * @param string $content Content value.
	 * @return string
	 */
	private static function meta( $attr, $key, $content ) {
		return '<meta ' . esc_attr( $attr ) . '="' . esc_attr( $key ) . '" content="' . esc_attr( $content ) . '" />';
	}

	/**
	 * Validate an absolute http(s) URL.
	 *
	 * @since 0.10.0
	 *
	 * @param string $url Candidate URL.
	 * @return string Valid URL or ''.
	 */
	private static function valid_remote_url( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		if ( ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		return esc_url_raw( $url );
	}
}
