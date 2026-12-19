<?php
/**
 * NV oOS Docs Hub — Docs MCP tool definitions and handlers.
 *
 * Read-only `search`, `read_page` and `list_pages` tools plus the
 * rate-limited `submit_feedback` write tool. All handlers enforce the same
 * visibility rules as the REST API (audience groups, drafts, `.context`,
 * hidden pages).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Docs MCP tool registry.
 *
 * @since 0.7.0
 */
class NV_oOS_Docs_Hub_MCP_Tools {

	/**
	 * Tool definitions returned by `tools/list`.
	 *
	 * @since 0.7.0
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function definitions() {
		return array(
			array(
				'name'        => 'search',
				'title'       => __( 'Search documentation', 'nvoos-docs-hub' ),
				'description' => __( 'Search the documentation index and return matching pages with snippets.', 'nvoos-docs-hub' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query'  => array(
							'type'        => 'string',
							'minLength'   => 1,
							'maxLength'   => 200,
							'description' => __( 'Search query text.', 'nvoos-docs-hub' ),
						),
						'limit'  => array(
							'type'        => 'integer',
							'minimum'     => 1,
							'maximum'     => 20,
							'default'     => 10,
							'description' => __( 'Maximum number of results to return.', 'nvoos-docs-hub' ),
						),
						'source' => array(
							'type'        => 'string',
							'description' => __( 'Optional source filter (base, addons, uploads, …).', 'nvoos-docs-hub' ),
						),
						'tag'    => array(
							'type'        => 'string',
							'description' => __( 'Optional tag filter.', 'nvoos-docs-hub' ),
						),
						'offset' => array(
							'type'        => 'integer',
							'minimum'     => 0,
							'default'     => 0,
							'description' => __( 'Optional result offset for pagination.', 'nvoos-docs-hub' ),
						),
					),
					'required'   => array( 'query' ),
				),
				'annotations' => array(
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			),
			array(
				'name'        => 'read_page',
				'title'       => __( 'Read a documentation page', 'nvoos-docs-hub' ),
				'description' => __( 'Read a documentation page as Markdown, optionally limited to a section anchor and a maximum character count.', 'nvoos-docs-hub' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'      => array(
							'type'        => 'string',
							'description' => __( 'Page slug (preferred), e.g. "getting-started".', 'nvoos-docs-hub' ),
						),
						'path'      => array(
							'type'        => 'string',
							'description' => __( 'Alternative page path or URL; normalized to a slug.', 'nvoos-docs-hub' ),
						),
						'section'   => array(
							'type'        => 'string',
							'description' => __( 'Optional heading anchor to return only that section.', 'nvoos-docs-hub' ),
						),
						'max_chars' => array(
							'type'        => 'integer',
							'minimum'     => 100,
							'maximum'     => 100000,
							'default'     => 20000,
							'description' => __( 'Maximum characters of Markdown to return.', 'nvoos-docs-hub' ),
						),
					),
				),
				'annotations' => array(
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			),
			array(
				'name'        => 'list_pages',
				'title'       => __( 'List documentation pages', 'nvoos-docs-hub' ),
				'description' => __( 'List documentation pages visible to the current visitor, with URLs and verification metadata.', 'nvoos-docs-hub' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'prefix' => array(
							'type'        => 'string',
							'description' => __( 'Optional slug prefix filter.', 'nvoos-docs-hub' ),
						),
						'source' => array(
							'type'        => 'string',
							'description' => __( 'Optional source filter.', 'nvoos-docs-hub' ),
						),
					),
				),
				'annotations' => array(
					'readOnlyHint'    => true,
					'destructiveHint' => false,
					'idempotentHint'  => true,
					'openWorldHint'   => false,
				),
			),
			array(
				'name'        => 'submit_feedback',
				'title'       => __( 'Submit documentation feedback', 'nvoos-docs-hub' ),
				'description' => __( 'Report an issue or suggestion about a documentation page. Rate-limited; never include personal data.', 'nvoos-docs-hub' ),
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'slug'    => array(
							'type'        => 'string',
							'description' => __( 'Page slug the feedback refers to.', 'nvoos-docs-hub' ),
						),
						'path'    => array(
							'type'        => 'string',
							'description' => __( 'Alternative page path or URL; normalized to a slug.', 'nvoos-docs-hub' ),
						),
						'message' => array(
							'type'        => 'string',
							'minLength'   => 10,
							'maxLength'   => 2000,
							'description' => __( 'Feedback message (10–2000 characters).', 'nvoos-docs-hub' ),
						),
						'kind'    => array(
							'type'        => 'string',
							'enum'        => array( 'page', 'section', 'code', 'suggestion' ),
							'default'     => 'page',
							'description' => __( 'Feedback category.', 'nvoos-docs-hub' ),
						),
					),
					'required'   => array( 'message' ),
				),
				'annotations' => array(
					'readOnlyHint'    => false,
					'destructiveHint' => false,
					'idempotentHint'  => false,
					'openWorldHint'   => true,
				),
			),
		);
	}

	/**
	 * Dispatch a tool call.
	 *
	 * @since 0.7.0
	 *
	 * @param string $name      Tool name.
	 * @param array  $arguments Tool arguments.
	 * @return array|WP_Error Tool result array or WP_Error.
	 */
	public static function call( $name, $arguments ) {
		$arguments = is_array( $arguments ) ? $arguments : array();

		switch ( $name ) {
			case 'search':
				return self::tool_search( $arguments );
			case 'read_page':
				return self::tool_read_page( $arguments );
			case 'list_pages':
				return self::tool_list_pages( $arguments );
			case 'submit_feedback':
				return self::tool_submit_feedback( $arguments );
			default:
				return new WP_Error( 'unknown_tool', sprintf( /* translators: %s: tool name */ __( 'Unknown tool: %s', 'nvoos-docs-hub' ), (string) $name ) );
		}
	}

	/**
	 * Tool: search.
	 *
	 * @since 0.7.0
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_search( $arguments ) {
		$query = isset( $arguments['query'] ) && is_string( $arguments['query'] ) ? trim( $arguments['query'] ) : '';
		if ( '' === $query || strlen( $query ) > 200 ) {
			return new WP_Error( 'invalid_params', __( 'query must be a string between 1 and 200 characters.', 'nvoos-docs-hub' ) );
		}
		$limit = isset( $arguments['limit'] ) ? (int) $arguments['limit'] : 10;
		$limit = max( 1, min( 20, $limit ) );

		$source = isset( $arguments['source'] ) ? sanitize_text_field( (string) $arguments['source'] ) : '';
		$tag    = isset( $arguments['tag'] ) ? sanitize_text_field( (string) $arguments['tag'] ) : '';
		$offset = isset( $arguments['offset'] ) ? max( 0, (int) $arguments['offset'] ) : 0;

		$cache        = new NV_oOS_Docs_Hub_Cache();
		$manifest     = $cache->get_manifest();
		$search_index = $cache->get_search_index();
		$has_bundle   = method_exists( $cache, 'get_search_bundle' ) && is_array( $cache->get_search_bundle() );

		if ( ! is_array( $manifest ) || ( ! is_array( $search_index ) && ! $has_bundle ) ) {
			$result = array(
				'results' => array(),
				'total'   => 0,
				'query'   => $query,
			);
			return self::text_result( $result, __( 'The documentation index has not been built yet.', 'nvoos-docs-hub' ) );
		}

		self::ensure_visibility();
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Search' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-search.php';
		}

		// Delegate to the shared search engine so MCP and REST stay at parity.
		$search  = NV_oOS_Docs_Hub_Search::search(
			$query,
			array(
				'limit'    => $limit,
				'offset'   => $offset,
				'source'   => $source,
				'tag'      => $tag,
				'manifest' => $manifest,
			)
		);
		$results = $search['results'];

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record_search( $query, $results, 'agent', 'mcp' );
		}
		$result = array(
			'results' => $results,
			'total'   => (int) $search['total'],
			'query'   => $query,
		);
		if ( $offset > 0 ) {
			$result['offset'] = $offset;
		}

		return self::text_result( $result, wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Tool: read_page.
	 *
	 * @since 0.7.0
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_read_page( $arguments ) {
		$resolved = self::resolve_page( $arguments );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		list( $slug, $payload ) = $resolved;

		$max_chars = isset( $arguments['max_chars'] ) ? (int) $arguments['max_chars'] : 20000;
		$max_chars = max( 100, min( 100000, $max_chars ) );

		$content = trim( NV_oOS_Docs_Hub_Llms::strip_frontmatter( (string) ( $payload['content'] ?? '' ) ) );

		$section = isset( $arguments['section'] ) ? trim( (string) $arguments['section'] ) : '';
		if ( '' !== $section ) {
			$extracted = self::extract_section( $content, $section );
			if ( null === $extracted ) {
				return new WP_Error( 'invalid_params', __( 'Section anchor not found on this page.', 'nvoos-docs-hub' ) );
			}
			$content = $extracted;
		}

		$truncated = false;
		if ( strlen( $content ) > $max_chars ) {
			$content   = function_exists( 'mb_substr' ) ? mb_substr( $content, 0, $max_chars ) : substr( $content, 0, $max_chars );
			$truncated = true;
		}

		$verification = isset( $payload['verification'] ) && is_array( $payload['verification'] ) ? $payload['verification'] : array();
		$structured   = array(
			'slug'        => $slug,
			'title'       => isset( $payload['title'] ) ? (string) $payload['title'] : $slug,
			'description' => isset( $payload['description'] ) ? (string) $payload['description'] : '',
			'url'         => self::page_url( $slug ),
			'md_url'      => NV_oOS_Docs_Hub_Llms::page_md_url( $slug ),
			'metadata'    => array(
				'last_modified' => isset( $payload['last_modified'] ) ? (int) $payload['last_modified'] : 0,
				'verification'  => isset( $verification['status'] ) ? (string) $verification['status'] : 'not_verified',
				'owner'         => isset( $payload['owner'] ) ? (string) $payload['owner'] : '',
				'tags'          => isset( $payload['tags'] ) && is_array( $payload['tags'] ) ? $payload['tags'] : array(),
				'type'          => isset( $payload['type'] ) ? (string) $payload['type'] : '',
				'source'        => isset( $payload['source'] ) ? (string) $payload['source'] : '',
			),
			'truncated'   => $truncated,
		);

		if ( class_exists( 'NV_oOS_Docs_Hub_Events' ) ) {
			NV_oOS_Docs_Hub_Events::record(
				'page_read',
				array(
					'slug'         => $slug,
					'source_class' => 'agent',
					'meta'         => array( 'surface' => 'mcp' ),
				)
			);
		}

		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => $content,
				),
			),
			'structuredContent' => $structured,
		);
	}

	/**
	 * Tool: list_pages.
	 *
	 * @since 0.7.0
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_list_pages( $arguments ) {
		$prefix = isset( $arguments['prefix'] ) ? trim( (string) $arguments['prefix'] ) : '';
		$source = isset( $arguments['source'] ) ? sanitize_text_field( (string) $arguments['source'] ) : '';

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			$result = array(
				'pages' => array(),
				'total' => 0,
			);
			return self::text_result( $result, __( 'The documentation index has not been built yet.', 'nvoos-docs-hub' ) );
		}

		self::ensure_visibility();
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			$manifest = NV_oOS_Docs_Hub_Visibility::filter_manifest( $manifest );
		}

		$slug_map = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$pages    = array();
		$total    = 0;

		foreach ( ( isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array() ) as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}
			foreach ( ( isset( $group['pages'] ) && is_array( $group['pages'] ) ? $group['pages'] : array() ) as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}
				$slug  = (string) $page['slug'];
				$entry = array_merge( $page, isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array() );
				if ( '' !== $prefix && 0 !== strpos( $slug, $prefix ) ) {
					continue;
				}
				if ( '' !== $source && (string) ( $entry['source'] ?? '' ) !== $source ) {
					continue;
				}
				++$total;
				if ( count( $pages ) >= 500 ) {
					continue;
				}
				$verification = isset( $entry['verification'] ) && is_array( $entry['verification'] )
					? $entry['verification']
					: array();
				$pages[]      = array(
					'slug'         => $slug,
					'title'        => isset( $entry['title'] ) ? (string) $entry['title'] : $slug,
					'description'  => isset( $entry['description'] ) ? (string) $entry['description'] : '',
					'source'       => isset( $entry['source'] ) ? (string) $entry['source'] : '',
					'verification' => isset( $verification['status'] ) ? (string) $verification['status'] : 'not_verified',
					'url'          => self::page_url( $slug ),
					'md_url'       => NV_oOS_Docs_Hub_Llms::page_md_url( $slug ),
				);
			}
		}

		$result = array(
			'pages' => $pages,
			'total' => $total,
		);
		return self::text_result( $result, wp_json_encode( $result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}

	/**
	 * Tool: submit_feedback.
	 *
	 * @since 0.7.0
	 *
	 * @param array $arguments Arguments.
	 * @return array|WP_Error
	 */
	private static function tool_submit_feedback( $arguments ) {
		$message = isset( $arguments['message'] ) && is_string( $arguments['message'] ) ? trim( $arguments['message'] ) : '';
		$length  = function_exists( 'mb_strlen' ) ? mb_strlen( $message ) : strlen( $message );
		if ( $length < 10 || $length > 2000 ) {
			return new WP_Error( 'invalid_params', __( 'message must be between 10 and 2000 characters.', 'nvoos-docs-hub' ) );
		}

		$resolved = self::resolve_page( $arguments );
		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}
		list( $slug ) = $resolved;

		$limited = NV_oOS_Docs_Hub_Rate_Limiter::hit( 'feedback' );
		if ( empty( $limited['allowed'] ) ) {
			return new WP_Error( 'rate_limited', __( 'Too many feedback submissions. Please try again later.', 'nvoos-docs-hub' ) );
		}

		$kind = isset( $arguments['kind'] ) ? sanitize_key( (string) $arguments['kind'] ) : 'page';
		if ( ! in_array( $kind, array( 'page', 'section', 'code', 'suggestion' ), true ) ) {
			$kind = 'page';
		}

		$id = NV_oOS_Docs_Hub_Feedback::add(
			array(
				'slug'         => $slug,
				'kind'         => 'agent',
				'rating'       => 0,
				'comment'      => $message,
				'source_class' => 'agent',
				'meta'         => array( 'requested_kind' => $kind ),
			)
		);
		if ( is_wp_error( $id ) ) {
			return $id;
		}

		$result = array(
			'recorded' => true,
			'id'       => (int) $id,
		);
		return self::text_result( $result, sprintf( /* translators: %d: feedback row id */ __( 'Feedback recorded (id #%d).', 'nvoos-docs-hub' ), (int) $id ) );
	}

	/**
	 * Resolve a readable page payload from slug/path arguments.
	 *
	 * @since 0.7.0
	 *
	 * @param array $arguments Tool arguments.
	 * @return array{0:string,1:array}|WP_Error [slug, payload].
	 */
	private static function resolve_page( $arguments ) {
		$raw = '';
		if ( ! empty( $arguments['slug'] ) && is_string( $arguments['slug'] ) ) {
			$raw = $arguments['slug'];
		} elseif ( ! empty( $arguments['path'] ) && is_string( $arguments['path'] ) ) {
			$raw = $arguments['path'];
		}
		$slug = '' !== $raw ? NV_oOS_Docs_Hub_Feedback::normalize_target( $raw ) : '';
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_params', __( 'Provide a valid page slug or path.', 'nvoos-docs-hub' ) );
		}

		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		$payload  = $cache->get_page( $slug );
		if ( ! is_array( $manifest ) || ! is_array( $payload ) ) {
			return new WP_Error( 'not_found', __( 'Page not found.', 'nvoos-docs-hub' ) );
		}

		$entry = isset( $manifest['slug_map'][ $slug ] ) && is_array( $manifest['slug_map'][ $slug ] )
			? $manifest['slug_map'][ $slug ]
			: array();
		$full  = array_merge( $payload, $entry );

		self::ensure_visibility();
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			if ( ! NV_oOS_Docs_Hub_Visibility::can_read( $slug, $full ) ) {
				return new WP_Error( 'not_found', __( 'Page not found.', 'nvoos-docs-hub' ) );
			}
			$payload = NV_oOS_Docs_Hub_Visibility::filter_page_payload( $payload );
		}

		return array( $slug, $payload );
	}

	/**
	 * Make sure the visibility helper class is loaded.
	 *
	 * @since 0.7.0
	 *
	 * @return void
	 */
	private static function ensure_visibility() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Visibility' ) ) {
			require_once dirname( __DIR__ ) . '/class-nvoos-docs-hub-visibility.php';
		}
	}

	/**
	 * Extract a section from Markdown by GitHub-style heading anchor.
	 *
	 * @since 0.7.0
	 *
	 * @param string $content Markdown content (frontmatter stripped).
	 * @param string $anchor  Heading anchor.
	 * @return string|null Section text or null when not found.
	 */
	public static function extract_section( $content, $anchor ) {
		$anchor = sanitize_title( (string) $anchor );
		if ( '' === $anchor ) {
			return null;
		}
		$lines  = preg_split( '/\r?\n/', (string) $content );
		$count  = count( $lines );
		$start  = null;
		$level  = 0;
		$output = array();

		for ( $i = 0; $i < $count; $i++ ) {
			$line = $lines[ $i ];
			if ( preg_match( '/^(#{1,6})\s+(.+?)\s*#*\s*$/', $line, $m ) ) {
				$heading_level = strlen( $m[1] );
				if ( null === $start ) {
					if ( self::anchor_for( $m[2] ) === $anchor ) {
						$start    = $i;
						$level    = $heading_level;
						$output[] = $line;
					}
					continue;
				}
				if ( $heading_level <= $level ) {
					break;
				}
			}
			if ( null !== $start ) {
				$output[] = $line;
			}
		}

		if ( null === $start ) {
			return null;
		}
		return trim( implode( "\n", $output ) );
	}

	/**
	 * Compute a GitHub-style anchor for a heading text.
	 *
	 * @since 0.7.0
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	private static function anchor_for( $text ) {
		$text = (string) preg_replace( '/`([^`]*)`/', '$1', (string) $text );
		$text = strtolower( trim( wp_strip_all_tags( $text ) ) );
		$text = (string) preg_replace( '/[^\p{L}\p{N}\s-]+/u', '', $text );
		$text = (string) preg_replace( '/\s+/', '-', $text );
		return trim( $text, '-' );
	}

	/**
	 * Build a tool result with text + structured content.
	 *
	 * @since 0.7.0
	 *
	 * @param array  $structured Structured content.
	 * @param string $text       Text block content.
	 * @return array
	 */
	private static function text_result( $structured, $text ) {
		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => (string) $text,
				),
			),
			'structuredContent' => $structured,
		);
	}

	/**
	 * Human page URL for a slug.
	 *
	 * @since 0.7.0
	 *
	 * @param string $slug Page slug.
	 * @return string
	 */
	private static function page_url( $slug ) {
		return home_url( '/' . NV_oOS_Docs_Hub_Llms::route_base() . '/' . ltrim( (string) $slug, '/' ) );
	}
}
