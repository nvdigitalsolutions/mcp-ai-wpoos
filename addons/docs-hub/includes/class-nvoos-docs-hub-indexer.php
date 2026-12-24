<?php
/**
 * NV oOS Docs Hub — Indexer
 *
 * Processes scanned file entries into a manifest and per-page payloads.
 * Handles frontmatter extraction, slug derivation, TOC building,
 * internal link resolution, and breadcrumb generation.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the documentation manifest and per-page payloads.
 *
 * @since 1.0.0
 */
class NV_oOS_Docs_Hub_Indexer {

	/**
	 * Flat map of slug => entry data.
	 *
	 * @var array
	 */
	private $slug_map = array();

	/**
	 * Tree structure for navigation.
	 *
	 * @var array
	 */
	private $tree = array();

	/**
	 * Recorded broken internal links.
	 *
	 * @var array
	 */
	private $broken_links = array();

	/**
	 * Map of slug => MD5 content hash for suggestion engine.
	 *
	 * Built during scan and persisted in the manifest so the next rebuild
	 * can detect renamed files via content-hash matching.
	 *
	 * @since 1.3.0
	 * @var array
	 */
	private $content_hashes = array();

	/**
	 * Reference to the scanned entries array, stored for suggestion lookups.
	 *
	 * @since 1.3.0
	 * @var array
	 */
	private $entries = array();

	/**
	 * Levenshtein distance threshold for fuzzy filename matching.
	 *
	 * Filenames with a Levenshtein distance ≤ this value are considered
	 * potential corrections for broken link targets.
	 *
	 * @since 1.3.0
	 * @var int
	 */
	const FUZZY_THRESHOLD = 3;

	/**
	 * Source priority for slug-collision and tree ordering.
	 *
	 * Lower = higher priority. The plugin-root README/CHANGELOG (`root`)
	 * outrank addon READMEs so they own the canonical `readme` /
	 * `changelog` slugs in the SPA.
	 *
	 * Filter via `nvoos_docs_hub_source_priority` to override.
	 *
	 * @var array
	 */
	const SOURCE_PRIORITY = array(
		'root'    => 0,
		'base'    => 1,
		'addons'  => 2,
		'uploads' => 3,
		'context' => 4,
		'remote'  => 5,
	);

	/**
	 * Build the full manifest from scanned entries.
	 *
	 * @since 1.0.0
	 *
	 * @param array $entries           Entries from NV_oOS_Docs_Hub_Scanner::scan().
	 * @param bool  $detect_broken     When false, skip the broken-link pass
	 *                                 (each file is read twice during it).
	 *                                 The chunked rebuild pipeline runs link
	 *                                 detection in a separate phase to spread
	 *                                 the I/O across requests.
	 * @return array
	 */
	public function build_manifest( $entries, $detect_broken = true ) {
		$this->slug_map       = array();
		$this->tree           = array();
		$this->broken_links   = array();
		$this->content_hashes = array();
		$this->entries        = $entries;

		// Sort by source priority FIRST so the slug-collision suffix
		// (`-1`, `-2`, …) lands on the lower-priority entries — the plugin
		// root README owns `readme`, addon READMEs become `readme-1`, etc.
		$entries = $this->sort_entries_by_priority( $entries );

		// First pass: derive slugs and extract metadata.
		$indexed = array();
		foreach ( $entries as $entry ) {
			$content     = $this->read_file( $entry['path'] );
			$parsed      = $this->parse_frontmatter( $content );
			$frontmatter = $parsed['data'];
			$meta        = $this->normalize_frontmatter( $frontmatter );
			$slug        = isset( $frontmatter['slug'] ) && $frontmatter['slug']
				? sanitize_title( $frontmatter['slug'] )
				: $this->derive_slug( $entry['relative_path'] );
			$title       = $this->extract_title( $content, $frontmatter, $entry['relative_path'] );
			$order       = isset( $frontmatter['order'] ) ? (int) $frontmatter['order'] : 999;

			// Avoid duplicate slugs by appending a counter.
			$base_slug    = $slug;
			$slug_counter = 1;
			while ( isset( $this->slug_map[ $slug ] ) ) {
				$slug = $base_slug . '-' . $slug_counter;
				++$slug_counter;
			}

			$description = $this->derive_description( $content, $meta );

			$owner = '' !== (string) $meta['owner'] ? (string) $meta['owner'] : '';
			if ( '' === $owner ) {
				/**
				 * Filters the default owner applied to pages without a frontmatter `owner`.
				 *
				 * The lint engine applies the same filter, so defaulted owners clear
				 * `missing_owner` warnings and populate audit/ownership surfaces.
				 *
				 * @since 0.15.0
				 *
				 * @param string $owner Default owner (empty string).
				 * @param string $slug  Derived page slug.
				 * @param string $rel   Entry relative path.
				 */
				$owner = trim( (string) apply_filters( 'nvoos_docs_hub_default_owner', '', $slug, $entry['relative_path'] ) );
			}

			$this->slug_map[ $slug ] = array(
				'path'                 => $entry['path'],
				'title'                => $title,
				'source'               => $entry['source'],
				'plugin_name'          => $entry['plugin_name'],
				'order'                => $order,
				'frontmatter'          => $frontmatter,
				'relative_path'        => $entry['relative_path'],
				'description'          => $description['description'],
				'description_source'   => $description['source'],
				'tags'                 => $meta['tags'],
				'keywords'             => $meta['keywords'],
				'type'                 => $meta['type'],
				'status'               => $meta['status'],
				'hidden'               => $meta['hidden'],
				'noindex'              => $meta['noindex'],
				'searchable'           => $meta['searchable'],
				'boost'                => $meta['boost'],
				'audience'             => $meta['audience'],
				'owner'                => $owner,
				'sidebarTitle'         => $meta['sidebarTitle'],
				'icon'                 => $meta['icon'],
				'aliases'              => $meta['aliases'],
				'related'              => $meta['related'],
				'canonical'            => $meta['canonical'],
				'metadata'             => $meta['metadata'],
				'structuredData'       => $meta['structuredData'],
				'review_interval_days' => $meta['review_interval_days'],
				'toc'                  => $meta['toc'],
				'verification'         => array(
					'status'        => $meta['verification_effective'],
					'stored_status' => $meta['verification']['status'],
					'expiresAt'     => $meta['verification']['expiresAt'],
					'expires_at'    => $meta['verification']['expires_at'],
					'owner'         => $meta['verification']['owner'],
				),
				'reading_time'         => $this->compute_reading_time( $content ),
				'visibility_signature' => $this->visibility_signature_for( $meta ),
			);

			// For remote entries, carry the GitHub blob URL through so the
			// SPA can rewrite relative links to point at GitHub, plus the
			// repository coordinates used by GitHub PR authoring (0.13.0).
			if ( 'remote' === $entry['source'] ) {
				if ( ! empty( $entry['remote_url'] ) ) {
					$this->slug_map[ $slug ]['remote_url'] = (string) $entry['remote_url'];
				}
				foreach ( array( 'repo_owner', 'repo_name', 'repo_ref', 'repo_path' ) as $nvoos_docs_hub_remote_key ) {
					if ( isset( $entry[ $nvoos_docs_hub_remote_key ] ) && '' !== (string) $entry[ $nvoos_docs_hub_remote_key ] ) {
						$this->slug_map[ $slug ][ $nvoos_docs_hub_remote_key ] = (string) $entry[ $nvoos_docs_hub_remote_key ];
					}
				}
			}

			$indexed[] = array_merge(
				$entry,
				array(
					'slug'  => $slug,
					'title' => $title,
					'order' => $order,
				)
			);
		}

		// Second pass: assign prev/next, build tree.
		$this->assign_prev_next( $indexed );
		$this->build_tree( $indexed );

		// Build content-hash map BEFORE broken-link detection so the
		// suggestion engine can use it for hash matching.
		$this->content_hashes = $this->build_content_hash_map();

		// Third pass: detect broken internal links (skip when chunked
		// rebuild will run this in its own phase).
		if ( $detect_broken ) {
			foreach ( $this->slug_map as $slug => $data ) {
				$content            = $this->read_file( $data['path'] );
				$broken             = $this->detect_broken_links( $content, $data['path'], $data['relative_path'] );
				$this->broken_links = array_merge( $this->broken_links, $broken );
			}
		}

		$built_at = time();

		// Metadata-affecting hash: schema version + page count + per-page
		// title/description/tags/status/type/verification. Ensures session and
		// page caches rebuild whenever metadata (not just slugs) changes, even
		// within the same second (tests build twice back-to-back).
		$meta_hash = array();
		foreach ( $this->slug_map as $slug_key => $slug_data ) {
			$meta_hash[ $slug_key ] = array(
				'title'        => $slug_data['title'],
				'description'  => $slug_data['description'],
				'tags'         => $slug_data['tags'],
				'status'       => $slug_data['status'],
				'type'         => $slug_data['type'],
				'verification' => $slug_data['verification']['status'],
			);
		}

		$manifest = array(
			'schema'         => 2,
			'version'        => NVOOS_DOCS_HUB_VERSION,
			'base_version'   => defined( 'WP_MCP_AI_VERSION' ) ? WP_MCP_AI_VERSION : '',
			'built_at'       => $built_at,
			'cache_version'  => md5(
				(string) $built_at . '|' . wp_json_encode(
					array(
						'schema' => 2,
						'total'  => count( $this->slug_map ),
						'pages'  => $meta_hash,
					)
				)
			),
			'tree'           => $this->tree,
			'slug_map'       => $this->slug_map,
			'total_pages'    => count( $this->slug_map ),
			'broken_links'   => $this->broken_links,
			'content_hashes' => $this->content_hashes,
		);

		/**
		 * Filter the documentation manifest before it is cached.
		 *
		 * @since 1.0.0
		 *
		 * @param array $manifest The manifest array.
		 */
		return apply_filters( 'nvoos_docs_hub_manifest', $manifest );
	}

	/**
	 * Build a page payload for the given slug.
	 *
	 * @since 1.0.0
	 *
	 * @param string $slug Page slug.
	 * @return array|false False when slug not found.
	 */
	public function build_page_payload( $slug ) {
		if ( ! isset( $this->slug_map[ $slug ] ) ) {
			return false;
		}

		$data        = $this->slug_map[ $slug ];
		$content     = $this->read_file( $data['path'] );
		$frontmatter = $data['frontmatter'];
		$toc         = $this->extract_heading_tree( $content );
		$word_count  = str_word_count( wp_strip_all_tags( $content ) );
		$languages   = $this->extract_code_languages( $content );
		$breadcrumbs = $this->build_breadcrumbs( $data );

		$prev = isset( $data['prev_slug'] ) && $data['prev_slug']
			? array(
				'slug'  => $data['prev_slug'],
				'title' => isset( $this->slug_map[ $data['prev_slug'] ] )
					? $this->slug_map[ $data['prev_slug'] ]['title'] : '',
			) : null;

		$next = isset( $data['next_slug'] ) && $data['next_slug']
			? array(
				'slug'  => $data['next_slug'],
				'title' => isset( $this->slug_map[ $data['next_slug'] ] )
					? $this->slug_map[ $data['next_slug'] ]['title'] : '',
			) : null;

		$payload = array(
			'slug'                 => $slug,
			'title'                => $data['title'],
			'content'              => $content,
			'toc'                  => $toc,
			'frontmatter'          => $frontmatter,
			'breadcrumbs'          => $breadcrumbs,
			'prev'                 => $prev,
			'next'                 => $next,
			'source'               => $data['source'],
			'plugin_name'          => $data['plugin_name'],
			'last_modified'        => filemtime( $data['path'] ),
			'relative_path'        => isset( $data['relative_path'] ) ? (string) $data['relative_path'] : '',
			'word_count'           => $word_count,
			'languages'            => $languages,
			'description'          => isset( $data['description'] ) ? (string) $data['description'] : '',
			'description_source'   => isset( $data['description_source'] ) ? (string) $data['description_source'] : 'excerpt',
			'tags'                 => isset( $data['tags'] ) ? (array) $data['tags'] : array(),
			'keywords'             => isset( $data['keywords'] ) ? (array) $data['keywords'] : array(),
			'type'                 => isset( $data['type'] ) ? (string) $data['type'] : '',
			'status'               => isset( $data['status'] ) ? (string) $data['status'] : 'published',
			'hidden'               => ! empty( $data['hidden'] ),
			'noindex'              => ! empty( $data['noindex'] ),
			'searchable'           => ! isset( $data['searchable'] ) || ! empty( $data['searchable'] ),
			'boost'                => isset( $data['boost'] ) ? (float) $data['boost'] : 1.0,
			'audience'             => isset( $data['audience'] ) ? (array) $data['audience'] : array(),
			'owner'                => isset( $data['owner'] ) ? (string) $data['owner'] : '',
			'sidebarTitle'         => isset( $data['sidebarTitle'] ) ? (string) $data['sidebarTitle'] : '',
			'icon'                 => isset( $data['icon'] ) ? (string) $data['icon'] : '',
			'aliases'              => isset( $data['aliases'] ) ? (array) $data['aliases'] : array(),
			'related'              => isset( $data['related'] ) ? (array) $data['related'] : array(),
			'canonical'            => isset( $data['canonical'] ) ? (string) $data['canonical'] : '',
			'metadata'             => isset( $data['metadata'] ) ? (array) $data['metadata'] : array(),
			'structuredData'       => isset( $data['structuredData'] ) ? (array) $data['structuredData'] : array(),
			'review_interval_days' => isset( $data['review_interval_days'] ) ? $data['review_interval_days'] : null,
			'toc_enabled'          => ! isset( $data['toc'] ) || ! empty( $data['toc'] ),
			'verification'         => isset( $data['verification'] )
				? (array) $data['verification']
				: array(
					'status'     => 'not_verified',
					'expiresAt'  => '',
					'expires_at' => null,
					'owner'      => '',
				),
			'reading_time'         => isset( $data['reading_time'] ) ? (int) $data['reading_time'] : $this->compute_reading_time( $content ),
		);

		// Include the GitHub blob URL for remote-sourced pages so the SPA
		// can resolve relative links to absolute GitHub URLs.
		if ( ! empty( $data['remote_url'] ) ) {
			$payload['remote_url'] = (string) $data['remote_url'];
		}

		/**
		 * Filter a page payload before it is returned or cached.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $payload Page payload.
		 * @param string $slug    Page slug.
		 */
		return apply_filters( 'nvoos_docs_hub_page_payload', $payload, $slug );
	}

	/**
	 * Derive a URL-safe slug from a relative file path.
	 *
	 * Examples:
	 *   docs/README.md         → readme
	 *   docs/features/chat.md  → features/chat
	 *   README.md              → readme
	 *
	 * @since 1.0.0
	 *
	 * @param string $relative_path Relative path to the file.
	 * @return string
	 */
	public function derive_slug( $relative_path ) {
		// Strip leading 'docs/' prefix.
		$path = preg_replace( '#^docs/#i', '', $relative_path );
		// Strip file extension.
		$path = preg_replace( '/\.[a-z]+$/i', '', $path );
		// Lowercase.
		$path = strtolower( $path );
		// Replace spaces and non-alphanumeric/slash/hyphen characters with hyphens.
		$path = preg_replace( '/[^a-z0-9\/\-]/', '-', $path );
		// Collapse multiple hyphens.
		$path = preg_replace( '/-{2,}/', '-', $path );
		// Trim leading/trailing slashes and hyphens.
		$path = trim( $path, '/-' );
		// Normalize path separators.
		$path = str_replace( DIRECTORY_SEPARATOR, '/', $path );

		return $path;
	}

	/**
	 * Extract YAML frontmatter from Markdown content.
	 *
	 * Delegates to NV_oOS_Docs_Hub_Frontmatter (schema v2 parser). Kept as a
	 * public method for backward compatibility with existing callers/tests.
	 *
	 * @since 1.0.0
	 * @since 0.6.0 Delegates to NV_oOS_Docs_Hub_Frontmatter.
	 *
	 * @param string $content Markdown content.
	 * @return array Extracted frontmatter values.
	 */
	public function extract_frontmatter( $content ) {
		$parsed = $this->parse_frontmatter( $content );
		return $parsed['data'];
	}

	/**
	 * Parse frontmatter and return both data and parse errors.
	 *
	 * @since 0.6.0
	 *
	 * @param string $content Markdown content.
	 * @return array{data: array, errors: array}
	 */
	public function parse_frontmatter( $content ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
		}
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		return $parser->parse( $content );
	}

	/**
	 * Normalize parsed frontmatter into the schema-v2 metadata contract.
	 *
	 * @since 0.6.0
	 *
	 * @param array $frontmatter Parsed frontmatter data.
	 * @return array
	 */
	private function normalize_frontmatter( $frontmatter ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
		}
		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		return $parser->normalize( is_array( $frontmatter ) ? $frontmatter : array() );
	}

	/**
	 * Compute the page-level visibility signature from normalized metadata.
	 *
	 * Public pages carry `public`; audience-gated pages carry a hash of the
	 * sorted group list (`g:<12 hex chars>`). Delegates to
	 * NV_oOS_Docs_Hub_Visibility when loaded.
	 *
	 * @since 0.6.0
	 *
	 * @param array $meta Normalized metadata.
	 * @return string
	 */
	private function visibility_signature_for( $meta ) {
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			return NV_oOS_Docs_Hub_Visibility::signature_for_meta( $meta );
		}
		$audience = isset( $meta['audience'] ) && is_array( $meta['audience'] ) ? $meta['audience'] : array();
		if ( empty( $audience ) ) {
			return 'public';
		}
		sort( $audience );
		return 'g:' . substr( md5( implode( ',', $audience ) ), 0, 12 );
	}

	/**
	 * Derive the page description from frontmatter or the first paragraph.
	 *
	 * @since 0.6.0
	 *
	 * @param string $content Markdown content.
	 * @param array  $meta    Normalized metadata.
	 * @return array{description: string, source: string}
	 */
	private function derive_description( $content, $meta ) {
		if ( ! empty( $meta['description'] ) ) {
			return array(
				'description' => $this->trim_description( (string) $meta['description'] ),
				'source'      => 'frontmatter',
			);
		}

		$body = preg_replace( '/^-{3}[ \t]*\r?\n.*?\r?\n-{3}[ \t]*(?:\r?\n|$)/s', '', (string) $content );
		$body = (string) $body;

		$paragraphs = preg_split( '/\r?\n[ \t]*\r?\n/', $body );
		if ( ! is_array( $paragraphs ) ) {
			$paragraphs = array( $body );
		}

		foreach ( $paragraphs as $paragraph ) {
			$paragraph = trim( (string) $paragraph );
			if ( '' === $paragraph ) {
				continue;
			}
			if ( preg_match( '/^#{1,6}\s/', $paragraph ) ) {
				continue;
			}
			if ( preg_match( '/^(`{3,}|~{3,})/', $paragraph ) ) {
				continue;
			}
			if ( preg_match( '/^([-*_]\s*){3,}$/', $paragraph ) ) {
				continue;
			}
			if ( 0 === strpos( $paragraph, '<!--' ) ) {
				continue;
			}

			$plain = preg_replace( '/^[ \t]*(?:[>\-*+]|\d+\.)[ \t]+/m', '', $paragraph );
			$plain = $this->strip_inline_markdown( (string) $plain );
			$plain = preg_replace( '/\s+/', ' ', $plain );
			$plain = trim( (string) $plain );
			if ( '' !== $plain ) {
				return array(
					'description' => $this->trim_description( $plain ),
					'source'      => 'excerpt',
				);
			}
		}

		return array(
			'description' => '',
			'source'      => 'excerpt',
		);
	}

	/**
	 * Trim a description to the 160-character limit on a word boundary.
	 *
	 * @since 0.6.0
	 *
	 * @param string $text  Description text.
	 * @param int    $limit Maximum characters (default 160).
	 * @return string
	 */
	private function trim_description( $text, $limit = 160 ) {
		$text = trim( preg_replace( '/\s+/', ' ', (string) $text ) );
		if ( function_exists( 'mb_strlen' ) ) {
			if ( mb_strlen( $text, 'UTF-8' ) <= $limit ) {
				return $text;
			}
			$cut   = mb_substr( $text, 0, $limit, 'UTF-8' );
			$space = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
			if ( false !== $space && $space > 0 ) {
				$cut = mb_substr( $cut, 0, $space, 'UTF-8' );
			}
			return rtrim( $cut, " \t\n\r\0\x0B.,;:-" );
		}
		if ( strlen( $text ) <= $limit ) {
			return $text;
		}
		$cut   = substr( $text, 0, $limit );
		$space = strrpos( $cut, ' ' );
		if ( false !== $space && $space > 0 ) {
			$cut = substr( $cut, 0, $space );
		}
		return rtrim( $cut, " \t\n\r\0\x0B.,;:-" );
	}

	/**
	 * Estimate reading time in minutes (200 words per minute, rounded up).
	 *
	 * @since 0.6.0
	 *
	 * @param string $content Markdown content.
	 * @return int Whole minutes; 0 for empty content.
	 */
	private function compute_reading_time( $content ) {
		$body  = preg_replace( '/^-{3}[ \t]*\r?\n.*?\r?\n-{3}[ \t]*(?:\r?\n|$)/s', '', (string) $content );
		$body  = wp_strip_all_tags( (string) $body );
		$body  = html_entity_decode( $body, ENT_QUOTES, 'UTF-8' );
		$words = preg_split( '/\s+/u', trim( $body ), -1, PREG_SPLIT_NO_EMPTY );
		$count = is_array( $words ) ? count( $words ) : 0;
		if ( 0 === $count ) {
			return 0;
		}
		return max( 1, (int) ceil( $count / 200 ) );
	}

	/**
	 * Strip inline Markdown syntax from a heading or title string.
	 *
	 * Removes bold/italic markers, inline links, and inline code spans so that
	 * titles stored in the manifest and sidebar are plain readable text.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Raw heading text that may contain Markdown.
	 * @return string Plain text.
	 */
	private function strip_inline_markdown( $text ) {
		// Links and images: [text](url) → text  |  ![alt](url) → alt.
		$text = preg_replace( '/!?\[([^\]]*)\]\([^)]*\)/', '$1', $text );
		// Reference-style links: [text][ref] → text.
		$text = preg_replace( '/\[([^\]]*)\]\[[^\]]*\]/', '$1', $text );
		// Bold+italic: ***text*** / ___text___ → text.
		$text = preg_replace( '/\*{3}(.+?)\*{3}/s', '$1', $text );
		$text = preg_replace( '/_{3}(.+?)_{3}/s', '$1', $text );
		// Bold: **text** / __text__ → text.
		$text = preg_replace( '/\*{2}(.+?)\*{2}/s', '$1', $text );
		$text = preg_replace( '/_{2}(.+?)_{2}/s', '$1', $text );
		// Italic: *text* / _text_ → text (avoid mangling snake_case by requiring spaces).
		$text = preg_replace( '/(?<!\w)\*([^*\n]+?)\*(?!\w)/', '$1', $text );
		// Inline code: `text` → text.
		$text = preg_replace( '/`([^`]+)`/', '$1', $text );
		// Strip any remaining raw HTML tags.
		$text = wp_strip_all_tags( $text );
		return trim( $text );
	}

	/**
	 * Extract the page title from frontmatter, first H1, or filename.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content       Markdown content.
	 * @param array  $frontmatter   Extracted frontmatter.
	 * @param string $relative_path Relative file path.
	 * @return string
	 */
	public function extract_title( $content, $frontmatter, $relative_path ) {
		if ( ! empty( $frontmatter['title'] ) ) {
			return sanitize_text_field( $frontmatter['title'] );
		}

		// First H1 heading — strip inline Markdown before returning.
		if ( preg_match( '/^#\s+(.+)$/m', $content, $m ) ) {
			return sanitize_text_field( $this->strip_inline_markdown( trim( $m[1] ) ) );
		}

		// Filename without extension, title-cased.
		$basename = pathinfo( $relative_path, PATHINFO_FILENAME );
		$basename = str_replace( array( '-', '_' ), ' ', $basename );
		return ucwords( strtolower( $basename ) );
	}

	/**
	 * Extract the heading tree (TOC) from Markdown content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Markdown content.
	 * @return array Array of [ 'level' => int, 'text' => string, 'anchor' => string ].
	 */
	public function extract_heading_tree( $content ) {
		$toc = array();

		if ( ! preg_match_all( '/^(#{1,4})\s+(.+)$/m', $content, $matches, PREG_SET_ORDER ) ) {
			return $toc;
		}

		// Track previously emitted anchors so duplicates get the same `-1`,
		// `-2`, … suffixes that github-slugger (rehype-slug) applies in the SPA.
		$seen = array();

		foreach ( $matches as $match ) {
			$level = strlen( $match[1] );
			$raw   = trim( $match[2] );
			// Anchor must mirror the id rehype-slug assigns to the rendered
			// heading, otherwise clicking a TOC link silently fails to scroll.
			// rehype-slug slugs the *text content* (markdown stripped), so slug
			// the stripped text — not the raw line — otherwise headings like
			// `### [Core Architecture](core/)` get anchors that don't exist.
			$text   = $this->strip_inline_markdown( $raw );
			$anchor = $this->slugify_heading( $text );
			if ( isset( $seen[ $anchor ] ) ) {
				++$seen[ $anchor ];
				$anchor = $anchor . '-' . $seen[ $anchor ];
			} else {
				$seen[ $anchor ] = 0;
			}
			$toc[] = array(
				'level'  => $level,
				'text'   => $text,
				'anchor' => $anchor,
			);
		}

		return $toc;
	}

	/**
	 * Convert a heading text to an anchor-safe slug.
	 *
	 * @since 1.0.0
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	private function slugify_heading( $text ) {
		// Mirror github-slugger (the library behind rehype-slug) exactly so
		// server-side TOC anchors match the ids the SPA renders: lowercase,
		// strip every character that is not a letter, number, hyphen or
		// underscore, then convert spaces to hyphens. Hyphen runs are NOT
		// collapsed — github-slugger preserves them.
		$slug = function_exists( 'mb_strtolower' )
			? mb_strtolower( (string) $text, 'UTF-8' )
			: strtolower( (string) $text );
		$slug = preg_replace( '/[^\p{L}\p{N}_\- ]/u', '', $slug );
		$slug = preg_replace( '/ /', '-', $slug );
		return $slug;
	}

	/**
	 * Extract programming languages used in fenced code blocks.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content Markdown content.
	 * @return string[]
	 */
	public function extract_code_languages( $content ) {
		if ( ! preg_match_all( '/```(\w+)/', $content, $matches ) ) {
			return array();
		}
		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * Detect broken internal Markdown links in the content.
	 *
	 * @since 1.0.0
	 *
	 * @param string $content       Markdown content.
	 * @param string $file_path     Absolute path to the file being checked.
	 * @param string $relative_path Relative path for reporting.
	 * @return array List of [ 'source' => '...', 'target' => '...' ] entries.
	 */
	public function detect_broken_links( $content, $file_path, $relative_path ) {
		$broken = array();

		if ( ! preg_match_all( '/\[([^\]]+)\]\(([^)]+)\)/', $content, $matches, PREG_SET_ORDER ) ) {
			return $broken;
		}

		$base_dir = dirname( $file_path );

		foreach ( $matches as $match ) {
			$href = $match[2];

			// Skip absolute URLs and anchors.
			if ( preg_match( '#^https?://#', $href ) || '#' === $href[0] ) {
				continue;
			}

			// Strip anchor fragment.
			$href_path = preg_replace( '/#[^)]*$/', '', $href );

			// Directory link (bare path, no extension, optional trailing
			// slash): resolved when the directory has an indexed index page
			// (README / index / folder-name). Not a broken link otherwise.
			if ( ! preg_match( '/\.md$/i', $href_path ) && ! preg_match( '/\.[a-z0-9]+$/i', rtrim( $href_path, '/' ) ) ) {
				if ( null !== $this->resolve_directory_to_slug( $relative_path, $href_path ) ) {
					continue;
				}
				// A directory that exists on disk but has no README/index is
				// still a valid directory to link to; only flag directories
				// whose target does not resolve at all.
				if ( is_dir( $base_dir . DIRECTORY_SEPARATOR . $href_path ) ) {
					continue;
				}
				$is_resolved = false;
			} else {
				// Only check .md links from here on.
				if ( ! preg_match( '/\.md$/i', $href_path ) ) {
					continue;
				}

				// Resolve against the indexed slug map first. This is the only
				// reliable resolution for remote sources, whose local cache
				// files are stored flat under content-hash filenames — a
				// filesystem realpath() there can never resolve repo-relative
				// links even when the target page exists.
				$resolved_slug = $this->resolve_link_to_slug( $relative_path, $href_path );
				$is_resolved   = null !== $resolved_slug;

				if ( ! $is_resolved ) {
					$resolved    = realpath( $base_dir . DIRECTORY_SEPARATOR . $href_path );
					$is_resolved = false !== $resolved && file_exists( $resolved );
				}
			}

			if ( $is_resolved ) {
				continue;
			}

			/**
			 * Filters whether a broken link target is out of scope for this site.
			 *
			 * Some documentation corpora deliberately link to repository files that
			 * are not part of the indexed docs tree (a root CHANGELOG.md, a
			 * .context/ note, or an excluded docs/history/ snapshot). Return true
			 * for such targets to keep them out of the broken-links report.
			 *
			 * @since 0.16.0
			 *
			 * @param bool   $out_of_scope Whether to ignore the link (default false).
			 * @param string $href_path    Link target with any anchor stripped.
			 * @param string $relative_path Source page relative path.
			 * @param string $href         Full raw href (including any anchor).
			 */
			if ( apply_filters( 'nvoos_docs_hub_broken_link_out_of_scope', false, $href_path, $relative_path, $href ) ) {
				continue;
			}

			$suggestions = $this->suggest_fix( $href_path, $file_path );

			$entry = array(
				'source' => $relative_path,
				'target' => $href,
			);

			// Record the source page's slug and source type so the admin UI
			// can distinguish local files (editable via /fix-links) from
			// remote repository files (read-only), and so the REST fixer can
			// resolve the entry unambiguously — relative paths like
			// `README.md` exist in many addons, so matching on relative_path
			// alone can pick the wrong file.
			foreach ( $this->slug_map as $map_slug => $data ) {
				if ( ( isset( $data['relative_path'] ) ? (string) $data['relative_path'] : '' ) === $relative_path ) {
					$entry['slug'] = (string) $map_slug;
					if ( isset( $data['source'] ) ) {
						$entry['source_type'] = (string) $data['source'];
					}
					break;
				}
			}

			if ( ! empty( $suggestions ) ) {
				$entry['suggestions'] = $suggestions;
			}

			$broken[] = $entry;
		}

		return $broken;
	}

	/**
	 * Resolve a link target against the indexed slug map.
	 *
	 * Computes the virtual path of the link target relative to the source
	 * page, normalizes `.`/`..` segments, and maps it back to a slug using
	 * the same normalization as {@see derive_slug()}. Returns null when the
	 * target does not correspond to any indexed page.
	 *
	 * @since 0.4.1
	 *
	 * @param string $source_relative_path Relative path of the page containing the link.
	 * @param string $href_path            Link target with any anchor stripped.
	 * @return string|null Slug when the target resolves to an indexed page, null otherwise.
	 */
	private function resolve_link_to_slug( $source_relative_path, $href_path ) {
		$source_dir = str_replace( DIRECTORY_SEPARATOR, '/', dirname( $source_relative_path ) );
		if ( '.' === $source_dir ) {
			$source_dir = '';
		}

		$target     = '' === $source_dir ? $href_path : $source_dir . '/' . $href_path;
		$normalized = $this->normalize_link_path( $target );
		$slug       = $this->derive_slug( $normalized );

		if ( '' === $slug ) {
			return null;
		}

		return isset( $this->slug_map[ $slug ] ) ? $slug : null;
	}

	/**
	 * Resolve a directory link to its indexed landing page slug.
	 *
	 * A directory link such as `getting-started/` resolves to the first of
	 * `<dir>/readme`, `<dir>/index`, `<dir>` that is in the slug map (the
	 * repo uses README.md for directory indexes — MkDocs accepts README.md
	 * as an index page). Returns null when no directory index is indexed.
	 *
	 * @since 0.17.2
	 *
	 * @param string $source_relative_path Relative path of the page containing the link.
	 * @param string $href_path            Directory link target with any anchor stripped.
	 * @return string|null Slug when the directory resolves to an indexed page, null otherwise.
	 */
	private function resolve_directory_to_slug( $source_relative_path, $href_path ) {
		$source_dir = str_replace( DIRECTORY_SEPARATOR, '/', dirname( $source_relative_path ) );
		if ( '.' === $source_dir ) {
			$source_dir = '';
		}

		$target     = '' === $source_dir ? $href_path : $source_dir . '/' . $href_path;
		$normalized = $this->normalize_link_path( $target );
		$dir_slug   = $this->derive_slug( $normalized );

		if ( '' === $dir_slug ) {
			return null;
		}

		foreach ( array( $dir_slug . '/readme', $dir_slug . '/index', $dir_slug ) as $candidate ) {
			if ( isset( $this->slug_map[ $candidate ] ) ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Normalize a link path by resolving `.` and `..` segments.
	 *
	 * Markdown links use forward slashes, but Windows paths arriving from
	 * local scans are normalized too. The result contains only forward
	 * slashes with all dot segments collapsed.
	 *
	 * @since 0.4.1
	 *
	 * @param string $path Raw link path.
	 * @return string Normalized path.
	 */
	private function normalize_link_path( $path ) {
		$path     = str_replace( '\\', '/', (string) $path );
		$segments = array();

		foreach ( explode( '/', $path ) as $segment ) {
			if ( '' === $segment || '.' === $segment ) {
				continue;
			}
			if ( '..' === $segment ) {
				array_pop( $segments );
				continue;
			}
			$segments[] = $segment;
		}

		return implode( '/', $segments );
	}

	/**
	 * Build the tree structure grouped by source → plugin_name → section → page.
	 *
	 * @since 1.0.0
	 *
	 * @param array $indexed Indexed entries with slug and order.
	 * @return void
	 */
	private function build_tree( $indexed ) {
		// Group pages by source + plugin_name into a flat list of groups.
		// This matches the SPA `Manifest.tree: ManifestGroup[]` contract
		// (see addons/docs-hub/src/api/manifest-client.ts), which calls
		// `tree.flatMap(...)` and `tree.map(group => group.pages)`.
		$groups = array();

		foreach ( $indexed as $entry ) {
			$source      = $entry['source'];
			$plugin_name = $entry['plugin_name'];
			$slug        = $entry['slug'];
			$key         = $source . '|' . $plugin_name;
			$data        = isset( $this->slug_map[ $slug ] ) ? $this->slug_map[ $slug ] : array();

			// Hidden pages are excluded from navigation (still directly readable
			// and present in slug_map).
			if ( ! empty( $data['hidden'] ) ) {
				continue;
			}

			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'source'      => $source,
					'plugin_name' => $plugin_name,
					'group_key'   => $key,
					'pages'       => array(),
				);
			}

			$groups[ $key ]['pages'][] = array(
				'slug'                => $slug,
				'title'               => $entry['title'],
				'order'               => $entry['order'],
				'description'         => isset( $data['description'] ) ? (string) $data['description'] : '',
				'tags'                => isset( $data['tags'] ) ? (array) $data['tags'] : array(),
				'icon'                => isset( $data['icon'] ) ? (string) $data['icon'] : '',
				'sidebarTitle'        => isset( $data['sidebarTitle'] ) ? (string) $data['sidebarTitle'] : '',
				'verification_status' => isset( $data['verification']['status'] ) ? (string) $data['verification']['status'] : 'not_verified',
				'hidden'              => false,
				'depth'               => substr_count( $slug, '/' ),
				'group_key'           => $key,
			);
		}

		// Sort pages within each group by order.
		foreach ( $groups as &$group ) {
			usort(
				$group['pages'],
				function ( $a, $b ) {
					return $a['order'] - $b['order'];
				}
			);
		}
		unset( $group );

		// Reindex to a numeric array so JSON encodes as a JS array (not object).
		$this->tree = array_values( $groups );
	}

	/**
	 * Derive a section label from a relative path.
	 *
	 * @since 1.0.0
	 *
	 * @param string $relative_path Relative file path.
	 * @return string
	 */
	private function derive_section( $relative_path ) {
		// Remove 'docs/' prefix.
		$path = preg_replace( '#^docs/#i', '', $relative_path );
		$dir  = dirname( $path );

		if ( '.' === $dir || '' === $dir ) {
			return 'General';
		}

		$parts = explode( '/', $dir );
		return ucwords( str_replace( array( '-', '_' ), ' ', $parts[0] ) );
	}

	/**
	 * Assign prev/next slugs to each entry based on sorted order.
	 *
	 * @since 1.0.0
	 *
	 * @param array $indexed Indexed entries.
	 * @return void
	 */
	private function assign_prev_next( $indexed ) {
		$count = count( $indexed );
		for ( $i = 0; $i < $count; $i++ ) {
			$slug = $indexed[ $i ]['slug'];
			if ( isset( $this->slug_map[ $slug ] ) ) {
				$this->slug_map[ $slug ]['prev_slug'] = ( $i > 0 )
					? $indexed[ $i - 1 ]['slug'] : null;
				$this->slug_map[ $slug ]['next_slug'] = ( $i < $count - 1 )
					? $indexed[ $i + 1 ]['slug'] : null;
			}
		}
	}

	/**
	 * Build breadcrumbs for a page entry.
	 *
	 * @since 1.0.0
	 *
	 * @param array $data Slug map entry data.
	 * @return array
	 */
	private function build_breadcrumbs( $data ) {
		$crumbs = array(
			array(
				'label' => $data['plugin_name'],
				'slug'  => null,
			),
		);

		// Add section if meaningful.
		$section = $this->derive_section( $data['relative_path'] );
		if ( 'General' !== $section ) {
			$crumbs[] = array(
				'label' => $section,
				'slug'  => null,
			);
		}

		$crumbs[] = array(
			'label' => $data['title'],
			'slug'  => null,
		);

		return $crumbs;
	}

	/**
	 * Read file contents safely.
	 *
	 * @since 1.0.0
	 *
	 * @param string $path Absolute file path.
	 * @return string
	 */
	public function read_file( $path ) {
		if ( ! file_exists( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$contents = file_get_contents( $path );  // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return false === $contents ? '' : $contents;
	}

	/**
	 * Stable-sort scanned entries by source priority.
	 *
	 * Entries from higher-priority sources come first so that they win
	 * the canonical slugs in the dedupe loop (the duplicate suffix is
	 * applied to whatever arrives later).
	 *
	 * @since 1.2.0
	 *
	 * @param array $entries Scanned entries.
	 * @return array
	 */
	public function sort_entries_by_priority( $entries ) {
		/**
		 * Filter the source-priority map.
		 *
		 * @since 1.2.0
		 *
		 * @param array $priority Map of source key => integer priority.
		 */
		$priority = apply_filters( 'nvoos_docs_hub_source_priority', self::SOURCE_PRIORITY );

		// PHP 7.4 has no native stable sort key parameter; use array_multisort
		// with the original index as the secondary key to guarantee stability.
		$keys  = array();
		$index = array();
		foreach ( $entries as $i => $entry ) {
			$source  = isset( $entry['source'] ) ? (string) $entry['source'] : '';
			$keys[]  = isset( $priority[ $source ] ) ? (int) $priority[ $source ] : 999;
			$index[] = $i;
		}
		array_multisort( $keys, SORT_ASC, SORT_NUMERIC, $index, SORT_ASC, SORT_NUMERIC, $entries );
		return $entries;
	}

	// -------------------------------------------------------------------------
	// Broken-link suggestion engine
	// -------------------------------------------------------------------------

	/**
	 * Compute an MD5 content hash for a file.
	 *
	 * Used by the suggestion engine to detect renamed files — if a broken
	 * target filename doesn't exist but another file has the same content
	 * hash, it's likely a rename.
	 *
	 * @since 1.3.0
	 *
	 * @param string $file_path Absolute path to the file.
	 * @return string MD5 hex hash, or empty string on failure.
	 */
	public function compute_content_hash( $file_path ) {
		if ( ! file_exists( $file_path ) || ! is_readable( $file_path ) ) {
			return '';
		}

		$contents = file_get_contents( $file_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $contents ) {
			return '';
		}

		return md5( $contents );
	}

	/**
	 * Build a slug => MD5 content-hash map from the current slug_map.
	 *
	 * Called during build_manifest() so hashes are available during
	 * broken-link detection and persisted in the manifest.
	 *
	 * @since 1.3.0
	 *
	 * @return array Slug => MD5 hash.
	 */
	public function build_content_hash_map() {
		$hashes = array();

		foreach ( $this->slug_map as $slug => $data ) {
			if ( ! isset( $data['path'] ) ) {
				continue;
			}

			$hash = $this->compute_content_hash( $data['path'] );
			if ( '' !== $hash ) {
				$hashes[ $slug ] = $hash;
			}
		}

		return $hashes;
	}

	/**
	 * Suggest a fix for a broken internal link target.
	 *
	 * Employs three strategies in order:
	 *
	 * 1. **Content-hash matching** (confidence: 0.95) — if the filename stem
	 *    of the broken target matches a known slug's content hash (from a
	 *    previous manifest), it's likely a rename.
	 * 2. **Fuzzy filename matching** (confidence: scaled by distance) —
	 *    Levenshtein distance on the filename stem against all slugs.
	 * 3. **Directory-neighbor fallback** (confidence: 0.5) — looks for .md
	 *    files in the same directory as the source file with a similar stem.
	 *
	 * @since 1.3.0
	 *
	 * @param string $broken_target The link target that couldn't be resolved
	 *                              (e.g. "setup.md" or "../api/old-name.md").
	 * @param string $source_path   Absolute path of the file containing the
	 *                              broken link.
	 * @return array List of suggestion arrays, each with keys:
	 *               - 'target'   (string) Suggested corrected target.
	 *               - 'slug'     (string) Suggested slug.
	 *               - 'title'    (string) Page title if known.
	 *               - 'confidence' (float) 0.0–1.0.
	 *               - 'method'   (string) 'content_hash', 'fuzzy', or 'directory_neighbor'.
	 */
	public function suggest_fix( $broken_target, $source_path ) {
		$suggestions = array();

		// Remote-sourced pages live in the flat content-hash cache, so a
		// filesystem-relative target is meaningless for them. Their
		// suggestions stay slug-based (informational only — the REST fixer
		// refuses to edit remote files anyway).
		$source_is_remote = false;
		foreach ( $this->slug_map as $data ) {
			if (
				isset( $data['path'] ) && (string) $data['path'] === (string) $source_path
				&& 'remote' === ( isset( $data['source'] ) ? (string) $data['source'] : '' )
			) {
				$source_is_remote = true;
				break;
			}
		}

		// Normalize: drop anchors and directory parts to get the filename stem.
		$target_basename = basename( $broken_target );
		$target_stem     = preg_replace( '/\.md$/i', '', $target_basename );

		if ( '' === $target_stem ) {
			return $suggestions;
		}

		// ---- Strategy 1: Content-hash matching ----
		$previous_hashes = $this->load_previous_content_hashes();

		// Try to find a slug in the previous manifest that started with the
		// same stem (before any `-1`, `-2` dedupe suffix).
		foreach ( $previous_hashes as $prev_slug => $prev_hash ) {
			// Does this slug start with our target stem?
			if ( 0 !== strpos( $prev_slug, $target_stem ) ) {
				continue;
			}

			// Find a slug in the *current* slug_map whose content hash matches.
			foreach ( $this->content_hashes as $cur_slug => $cur_hash ) {
				if ( $cur_hash === $prev_hash ) {
					// Found a content-hash match — the file was renamed.
					$title = isset( $this->slug_map[ $cur_slug ]['title'] )
						? (string) $this->slug_map[ $cur_slug ]['title']
						: '';

					$suggestions[] = array(
						'target'     => $this->suggestion_target( $cur_slug, $source_path, $source_is_remote ),
						'slug'       => $cur_slug,
						'title'      => $title,
						'confidence' => 0.95,
						'method'     => 'content_hash',
					);
					break 2; // Found a match, don't keep searching.
				}
			}
		}

		// ---- Strategy 2: Fuzzy filename matching ----
		// Query forms: the bare filename stem and the full normalized
		// target path. Candidate lists: full slugs and slug basenames.
		// Every combination is compared and the best distance per slug
		// wins, so both "features/foo.md" → "features/foo" (same path)
		// and "features/foo.md" → "foo" (moved file) are caught.
		$all_slugs        = array_keys( $this->slug_map );
		$slug_basenames   = array_map( 'basename', $all_slugs );
		$target_path_stem = preg_replace( '/\.md$/i', '', $this->normalize_link_path( $broken_target ) );
		$queries          = array_unique( array_filter( array( $target_stem, $target_path_stem ) ) );

		$matches = array();
		foreach ( $queries as $query ) {
			// Full-slug comparisons.
			foreach ( $this->fuzzy_match_slug( $query, $all_slugs ) as $slug => $distance ) {
				if ( ! isset( $matches[ $slug ] ) || $distance < $matches[ $slug ] ) {
					$matches[ $slug ] = $distance;
				}
			}

			// Basename comparisons, mapped back to their full slugs.
			foreach ( $this->fuzzy_match_slug( $query, $slug_basenames ) as $basename => $distance ) {
				foreach ( $all_slugs as $slug ) {
					if ( basename( $slug ) === $basename ) {
						if ( ! isset( $matches[ $slug ] ) || $distance < $matches[ $slug ] ) {
							$matches[ $slug ] = $distance;
						}
						break;
					}
				}
			}
		}

		// Re-sort merged results by distance ascending.
		asort( $matches, SORT_NUMERIC );

		foreach ( $matches as $match_slug => $distance ) {
			$match_data = isset( $this->slug_map[ $match_slug ] ) ? $this->slug_map[ $match_slug ] : array();
			$title      = isset( $match_data['title'] ) ? (string) $match_data['title'] : '';

			// Confidence: 1.0 at distance 0, 0.8 at distance 1, scaling
			// down to a floor of 0.3 — always clamped to [0.3, 1.0].
			$confidence = 0 === $distance
				? 1.0
				: max( 0.3, 0.8 - ( ( $distance - 1 ) * 0.25 ) );
			$confidence = min( 1.0, $confidence );

			$suggestions[] = array(
				'target'     => $this->suggestion_target( $match_slug, $source_path, $source_is_remote ),
				'slug'       => $match_slug,
				'title'      => $title,
				'confidence' => round( $confidence, 2 ),
				'method'     => 'fuzzy',
			);
		}

		// ---- Strategy 3: Directory-neighbor fallback ----
		// Look for .md files in the same directory as the source file (and
		// immediate subdirectories) that share a similar stem.
		$source_dir = dirname( $source_path );

		if ( is_dir( $source_dir ) ) {
			// Collect .md files from the source directory and one level of
			// subdirectories so links like "features/target.md" can be
			// resolved when the source file lives in the parent directory.
			$root_glob      = glob( $source_dir . DIRECTORY_SEPARATOR . '*.md' );
			$sub_glob       = glob( $source_dir . DIRECTORY_SEPARATOR . '*' . DIRECTORY_SEPARATOR . '*.md' );
			$neighbor_files = array_merge(
				is_array( $root_glob ) ? $root_glob : array(),
				is_array( $sub_glob ) ? $sub_glob : array()
			);

			if ( is_array( $neighbor_files ) ) {
				foreach ( $neighbor_files as $neighbor_path ) {
					$neighbor_basename = basename( $neighbor_path );
					$neighbor_stem     = preg_replace( '/\.md$/i', '', $neighbor_basename );

					if ( '' === $neighbor_stem || $neighbor_stem === $target_stem ) {
						continue;
					}

					// Skip if we already suggested this via fuzzy match.
					$already_suggested = false;
					foreach ( $suggestions as $s ) {
						if ( isset( $s['slug'] ) && basename( $s['slug'] ) === $neighbor_stem ) {
							$already_suggested = true;
							break;
						}
					}
					if ( $already_suggested ) {
						continue;
					}

					// Simple similarity: check if stems share a common prefix.
					$common_prefix_len = 0;
					$min_len           = min( strlen( $target_stem ), strlen( $neighbor_stem ) );
					for ( $i = 0; $i < $min_len; $i++ ) {
						if ( $target_stem[ $i ] === $neighbor_stem[ $i ] ) {
							++$common_prefix_len;
						} else {
							break;
						}
					}

					// Require at least 3 common characters or 50% similarity.
					$similarity = $min_len > 0 ? $common_prefix_len / $min_len : 0;
					if ( $common_prefix_len >= 3 || $similarity >= 0.5 ) {
						$suggestions[] = array(
							'target'     => $this->relative_link_target( $source_path, $neighbor_path ),
							'slug'       => $neighbor_stem,
							'title'      => '',
							'confidence' => 0.5,
							'method'     => 'directory_neighbor',
						);
					}
				}
			}
		}

		// ---- Strategy 4: Exact basename match in any subdirectory ----
		// If a slug's basename exactly matches the target stem (e.g.
		// "features/pro-toolkit-optimization" → "pro-toolkit-optimization"),
		// the file was likely moved into a subdirectory. Suggest the
		// first match with high confidence.
		foreach ( $this->slug_map as $slug => $data ) {
			if ( basename( $slug ) !== $target_stem ) {
				continue;
			}

			// Skip if this slug was already suggested.
			$already_suggested = false;
			foreach ( $suggestions as $s ) {
				if ( isset( $s['slug'] ) && $s['slug'] === $slug ) {
					$already_suggested = true;
					break;
				}
			}
			if ( $already_suggested ) {
				continue;
			}

			$title = isset( $data['title'] ) ? (string) $data['title'] : '';

			$suggestions[] = array(
				'target'     => $this->suggestion_target( $slug, $source_path, $source_is_remote ),
				'slug'       => $slug,
				'title'      => $title,
				'confidence' => 0.9,
				'method'     => 'basename_exact',
			);
			break; // First exact match is sufficient.
		}

		// Sort by confidence descending, then deduplicate by slug.
		usort(
			$suggestions,
			static function ( $a, $b ) {
				return $b['confidence'] <=> $a['confidence'];
			}
		);

		$seen   = array();
		$unique = array();
		foreach ( $suggestions as $s ) {
			if ( ! isset( $seen[ $s['slug'] ] ) ) {
				$seen[ $s['slug'] ] = true;
				$unique[]           = $s;
			}
		}

		return $unique;
	}

	/**
	 * Find slugs whose Levenshtein distance from $stem is ≤ FUZZY_THRESHOLD.
	 *
	 * @since 1.3.0
	 *
	 * @param string   $stem      The filename stem to match against.
	 * @param string[] $all_slugs All known slugs.
	 * @return array Slug => distance, sorted by distance ascending.
	 */
	public function fuzzy_match_slug( $stem, $all_slugs ) {
		$results = array();
		$stem_lc = strtolower( (string) $stem );

		foreach ( $all_slugs as $slug ) {
			$distance = levenshtein( $stem_lc, strtolower( (string) $slug ) );
			if ( $distance <= self::FUZZY_THRESHOLD ) {
				$results[ $slug ] = $distance;
			}
		}

		asort( $results, SORT_NUMERIC );

		return $results;
	}

	/**
	 * Build the corrected link target for a suggestion.
	 *
	 * For local files the target is computed relative to the directory of
	 * the file containing the broken link (e.g. `../reference/tools/x.md`),
	 * preserving the on-disk case of the destination filename. Remote-sourced
	 * pages keep the slug-based form because their local cache files are flat
	 * content-hash names with no meaningful relative path.
	 *
	 * @since 0.4.2
	 *
	 * @param string $slug             Suggested slug.
	 * @param string $source_path      Absolute path of the file with the broken link.
	 * @param bool   $source_is_remote Whether the source page is remote-sourced.
	 * @return string Corrected link target.
	 */
	private function suggestion_target( $slug, $source_path, $source_is_remote ) {
		if ( $source_is_remote || ! isset( $this->slug_map[ $slug ]['path'] ) ) {
			return $slug . '.md';
		}

		return $this->relative_link_target( $source_path, (string) $this->slug_map[ $slug ]['path'] );
	}

	/**
	 * Compute a forward-slash relative path from the directory of $source_path
	 * to $dest_path (both absolute).
	 *
	 * Example: source `/repo/docs/admin-guides/a.md`, destination
	 * `/repo/docs/reference/tools/x.md` → `../reference/tools/x.md`.
	 *
	 * @since 0.4.2
	 *
	 * @param string $source_path Absolute path of the source file.
	 * @param string $dest_path   Absolute path of the destination file.
	 * @return string Relative link target (forward slashes).
	 */
	private function relative_link_target( $source_path, $dest_path ) {
		$source_dir  = str_replace( '\\', '/', (string) dirname( $source_path ) );
		$dest        = str_replace( '\\', '/', (string) $dest_path );
		$source_part = array_values( array_filter( explode( '/', $source_dir ), 'strlen' ) );
		$dest_part   = array_values( array_filter( explode( '/', $dest ), 'strlen' ) );

		while ( $source_part && $dest_part && $source_part[0] === $dest_part[0] ) {
			array_shift( $source_part );
			array_shift( $dest_part );
		}

		$rel = str_repeat( '../', count( $source_part ) ) . implode( '/', $dest_part );
		return '' === $rel ? basename( $dest ) : $rel;
	}

	/**
	 * Load content hashes from a previous manifest cache.
	 *
	 * On the first build there is no previous manifest, so this returns an
	 * empty array. On subsequent rebuilds the hashes from the *current*
	 * (pre-rebuild) manifest are used to detect renamed files.
	 *
	 * @since 1.3.0
	 *
	 * @return array Slug => MD5 hash from the previous manifest.
	 */
	public function load_previous_content_hashes() {
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();

		if ( ! is_array( $manifest ) || empty( $manifest['content_hashes'] ) ) {
			return array();
		}

		return (array) $manifest['content_hashes'];
	}

	/**
	 * Get the current content-hash map.
	 *
	 * @since 1.3.0
	 *
	 * @return array Slug => MD5 hash.
	 */
	public function get_content_hashes() {
		return $this->content_hashes;
	}

	/**
	 * Restore content hashes (used by chunked pipeline when re-hydrating
	 * the indexer from a staged manifest).
	 *
	 * @since 1.3.0
	 *
	 * @param array $hashes Slug => MD5 hash.
	 * @return void
	 */
	public function set_content_hashes( $hashes ) {
		$this->content_hashes = is_array( $hashes ) ? $hashes : array();
	}

	/**
	 * Get the current slug map.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_slug_map() {
		return $this->slug_map;
	}

	/**
	 * Restore a previously-built slug map (e.g. between chunked rebuild ticks).
	 *
	 * @since 1.2.0
	 *
	 * @param array $slug_map Slug map keyed by slug.
	 * @return void
	 */
	public function set_slug_map( $slug_map ) {
		$this->slug_map = is_array( $slug_map ) ? $slug_map : array();
	}

	/**
	 * Restore a previously-built tree.
	 *
	 * @since 1.2.0
	 *
	 * @param array $tree Tree structure.
	 * @return void
	 */
	public function set_tree( $tree ) {
		$this->tree = is_array( $tree ) ? $tree : array();
	}

	/**
	 * Restore a previously-built broken-links list.
	 *
	 * @since 1.2.0
	 *
	 * @param array $broken Broken-link entries.
	 * @return void
	 */
	public function set_broken_links( $broken ) {
		$this->broken_links = is_array( $broken ) ? $broken : array();
	}

	/**
	 * Append broken-link entries (used by chunked link-checking).
	 *
	 * @since 1.2.0
	 *
	 * @param array $broken Broken-link entries.
	 * @return void
	 */
	public function append_broken_links( $broken ) {
		if ( ! is_array( $broken ) || empty( $broken ) ) {
			return;
		}
		$this->broken_links = array_merge( $this->broken_links, $broken );
	}

	/**
	 * Get current tree (already built when build_manifest() was called).
	 *
	 * @since 1.2.0
	 *
	 * @return array
	 */
	public function get_tree() {
		return $this->tree;
	}

	/**
	 * Get the current broken links list.
	 *
	 * @since 1.0.0
	 *
	 * @return array
	 */
	public function get_broken_links() {
		return $this->broken_links;
	}
}
