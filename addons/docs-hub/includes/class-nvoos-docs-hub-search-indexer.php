<?php
/**
 * NV oOS Docs Hub — Search index v2 builder.
 *
 * Turns a page's Markdown into heading-aware, plain-text chunks (for snippets
 * and full-body search), computes document-frequency statistics for IDF, and
 * enforces a serialized size budget with deterministic trimming.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.9.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search index v2 builder and chunker.
 *
 * @since 0.9.0
 */
class NV_oOS_Docs_Hub_Search_Indexer {

	/**
	 * Current search index schema version.
	 *
	 * @var int
	 */
	const SCHEMA = 2;

	/**
	 * Default serialized index size budget (8 MB).
	 *
	 * @var int
	 */
	const DEFAULT_MAX_BYTES = 8388608;

	/**
	 * Default maximum chunks per page.
	 *
	 * @var int
	 */
	const DEFAULT_CHUNKS_PER_PAGE = 200;

	/**
	 * Default maximum characters per chunk.
	 *
	 * @var int
	 */
	const DEFAULT_CHUNK_MAX_CHARS = 600;

	/**
	 * Default minimum chunk length before merging with a neighbour.
	 *
	 * @var int
	 */
	const DEFAULT_CHUNK_MIN_CHARS = 80;

	/**
	 * Strip a leading YAML frontmatter block from Markdown.
	 *
	 * @since 0.9.0
	 *
	 * @param string $content Markdown content.
	 * @return string
	 */
	public static function strip_frontmatter( $content ) {
		return (string) preg_replace( '/^-{3}[ \t]*\r?\n[\s\S]*?\r?\n-{3}[ \t]*(?:\r?\n|$)/', '', (string) $content );
	}

	/**
	 * Convert Markdown into searchable plain text (keeps inline code tokens).
	 *
	 * @since 0.9.0
	 *
	 * @param string $markdown Markdown text.
	 * @return string
	 */
	public static function plain_text( $markdown ) {
		$text = self::strip_frontmatter( (string) $markdown );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// Fenced code markers: keep the code text, drop the fence lines.
		$text = (string) preg_replace( '/^[ \t]*(`{3,}|~{3,})[^\n]*$/m', ' ', $text );

		$text = self::strip_inline( $text );

		// Line prefixes: headings, blockquotes and list markers.
		$text = (string) preg_replace( '/^[ \t]{0,3}(?:#{1,6}|>|[-*+]|\d+[.)])[ \t]+/m', '', $text );

		// Table separators and pipes.
		$text = (string) preg_replace( '/^[ \t]*\|?[ \t:|\\-]{3,}\|?[ \t]*$/m', ' ', $text );
		$text = str_replace( '|', ' ', $text );

		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Lowercase helper (multibyte-safe when available).
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function lower( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}

	/**
	 * Character length helper.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Text.
	 * @return int
	 */
	public static function length( $text ) {
		$text = (string) $text;
		return function_exists( 'mb_strlen' ) ? (int) mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Substring helper.
	 *
	 * @since 0.9.0
	 *
	 * @param string   $text   Text.
	 * @param int      $start  Start offset.
	 * @param int|null $length Optional length.
	 * @return string
	 */
	public static function slice( $text, $start, $length = null ) {
		$text = (string) $text;
		if ( function_exists( 'mb_substr' ) ) {
			return null === $length ? mb_substr( $text, (int) $start, null, 'UTF-8' ) : mb_substr( $text, (int) $start, (int) $length, 'UTF-8' );
		}
		return null === $length ? substr( $text, (int) $start ) : substr( $text, (int) $start, (int) $length );
	}

	/**
	 * Tokenize text for indexing and matching.
	 *
	 * Splits on whitespace/punctuation while keeping `-`, `_` and `.` inside
	 * terms (e.g. `wp-json`, `class_name`, `v1.2`). Compound tokens also emit
	 * their sub-parts so `json` matches `wp-json` without losing the compound.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Raw text.
	 * @return string[]
	 */
	public static function tokenize( $text ) {
		$text = self::lower( (string) $text );
		if ( '' === $text ) {
			return array();
		}
		$parts = preg_split( '/[^\p{L}\p{N}_\-\.]+/u', $text, -1, PREG_SPLIT_NO_EMPTY );
		if ( ! is_array( $parts ) ) {
			return array();
		}
		$tokens = array();
		foreach ( $parts as $part ) {
			$token = trim( (string) $part, '-_.' );
			if ( '' === $token || self::length( $token ) > 64 ) {
				continue;
			}
			$tokens[] = $token;
			if ( preg_match( '/[-_.]/', $token ) ) {
				$subs = preg_split( '/[-_.]+/', $token, -1, PREG_SPLIT_NO_EMPTY );
				foreach ( is_array( $subs ) ? $subs : array() as $sub ) {
					$sub = (string) $sub;
					if ( self::length( $sub ) >= 2 && self::length( $sub ) <= 64 ) {
						$tokens[] = $sub;
					}
				}
			}
		}
		return $tokens;
	}

	/**
	 * Convert heading text to an anchor-safe slug (github-slugger parity).
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Heading text (markdown already stripped).
	 * @return string
	 */
	public static function slugify_heading( $text ) {
		$slug = self::lower( (string) $text );
		$slug = (string) preg_replace( '/[^\p{L}\p{N}_\- ]/u', '', $slug );
		$slug = (string) preg_replace( '/ /', '-', $slug );
		return $slug;
	}

	/**
	 * Build plain-text chunks from Markdown, split at H2/H3 boundaries.
	 *
	 * Fenced code blocks are emitted as a single atomic chunk (never split
	 * mid-fence). Chunks shorter than the minimum are merged with a same-anchor
	 * neighbour, and the per-page cap is applied last.
	 *
	 * @since 0.9.0
	 *
	 * @param string $content Markdown content.
	 * @param array  $args    Optional: max_chars, min_chars, max_chunks.
	 * @return array<int, array{text:string, anchor:string}>
	 */
	public static function build_chunks( $content, $args = array() ) {
		$args       = is_array( $args ) ? $args : array();
		$max_chars  = isset( $args['max_chars'] ) ? max( 80, (int) $args['max_chars'] ) : (int) apply_filters( 'nvoos_docs_hub_search_chunk_max_chars', self::DEFAULT_CHUNK_MAX_CHARS );
		$min_chars  = isset( $args['min_chars'] ) ? max( 0, (int) $args['min_chars'] ) : self::DEFAULT_CHUNK_MIN_CHARS;
		$max_chunks = isset( $args['max_chunks'] ) ? max( 1, (int) $args['max_chunks'] ) : (int) apply_filters( 'nvoos_docs_hub_search_chunks_per_page', self::DEFAULT_CHUNKS_PER_PAGE );
		$max_chars  = max( 80, $max_chars );

		$text  = self::strip_frontmatter( (string) $content );
		$text  = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$lines = explode( "\n", $text );

		$chunks     = array();
		$buffer     = '';
		$anchor     = '';
		$seen       = array();
		$in_fence   = false;
		$fence_char = '';
		$fence_buf  = array();

		$flush = static function () use ( &$chunks, &$buffer, &$anchor ) {
			$clean = trim( (string) preg_replace( '/\s+/u', ' ', $buffer ) );
			if ( '' !== $clean ) {
				$chunks[] = array(
					'text'   => $clean,
					'anchor' => $anchor,
				);
			}
			$buffer = '';
		};

		$append = static function ( $fragment ) use ( &$chunks, &$buffer, &$anchor, $max_chars, $flush ) {
			$fragment = trim( (string) $fragment );
			while ( '' !== $fragment ) {
				$buffer_len = self::length( trim( $buffer ) );
				if ( 0 === $buffer_len ) {
					if ( self::length( $fragment ) <= $max_chars ) {
						$buffer   = $fragment;
						$fragment = '';
					} else {
						list( $piece, $fragment ) = self::cut_piece( $fragment, $max_chars );
						if ( '' !== $piece ) {
							$chunks[] = array(
								'text'   => $piece,
								'anchor' => $anchor,
							);
						}
					}
					continue;
				}
				if ( $buffer_len + 1 + self::length( $fragment ) <= $max_chars ) {
					$buffer  .= ' ' . $fragment;
					$fragment = '';
					continue;
				}
				$flush();
			}
		};

		foreach ( $lines as $line ) {
			if ( $in_fence ) {
				if ( preg_match( '/^[ \t]*' . preg_quote( $fence_char, '/' ) . '{3,}[ \t]*$/', $line ) ) {
					$code = trim( (string) preg_replace( '/\s+/u', ' ', implode( ' ', $fence_buf ) ) );
					if ( '' !== $code ) {
						$limit = max( $max_chars, 1200 );
						if ( self::length( $code ) > $limit ) {
							$code = self::slice( $code, 0, $limit );
						}
						$chunks[] = array(
							'text'   => $code,
							'anchor' => $anchor,
						);
					}
					$fence_buf  = array();
					$in_fence   = false;
					$fence_char = '';
				} else {
					$fence_buf[] = $line;
				}
				continue;
			}

			if ( preg_match( '/^[ \t]*(`{3,}|~{3,})/', $line, $fence_match ) ) {
				$flush();
				$in_fence   = true;
				$fence_char = $fence_match[1][0];
				$fence_buf  = array();
				continue;
			}

			if ( preg_match( '/^(#{1,6})[ \t]+(.+?)[ \t]*$/', $line, $heading_match ) ) {
				$flush();
				$level = strlen( $heading_match[1] );
				if ( $level <= 4 ) {
					$heading_text = self::strip_inline( trim( $heading_match[2] ) );
					$slug         = self::slugify_heading( $heading_text );
					if ( isset( $seen[ $slug ] ) ) {
						++$seen[ $slug ];
						$slug = $slug . '-' . $seen[ $slug ];
					} else {
						$seen[ $slug ] = 0;
					}
					if ( 1 === $level ) {
						$anchor = '';
					} elseif ( 2 === $level || 3 === $level ) {
						$anchor = $slug;
					}
				}
				continue;
			}

			$clean = self::strip_inline( $line );
			if ( '' === $clean ) {
				if ( '' !== $buffer ) {
					$buffer .= ' ';
				}
				continue;
			}
			$append( $clean );
		}

		// Unclosed fence at EOF: keep its content as a chunk.
		if ( $in_fence && ! empty( $fence_buf ) ) {
			$code = trim( (string) preg_replace( '/\s+/u', ' ', implode( ' ', $fence_buf ) ) );
			if ( '' !== $code ) {
				$limit = max( $max_chars, 1200 );
				if ( self::length( $code ) > $limit ) {
					$code = self::slice( $code, 0, $limit );
				}
				$chunks[] = array(
					'text'   => $code,
					'anchor' => $anchor,
				);
			}
		}
		$flush();

		if ( $min_chars > 0 && ! empty( $chunks ) ) {
			$chunks = self::merge_short_chunks( $chunks, $min_chars, $max_chars );
		}

		$chunks = array_slice( $chunks, 0, $max_chunks );

		$out = array();
		foreach ( $chunks as $chunk ) {
			$chunk_text = trim( (string) $chunk['text'] );
			if ( '' === $chunk_text ) {
				continue;
			}
			$out[] = array(
				'text'   => $chunk_text,
				'anchor' => (string) $chunk['anchor'],
			);
		}
		return $out;
	}

	/**
	 * Compute document-frequency statistics for IDF.
	 *
	 * @since 0.9.0
	 *
	 * @param array $docs Index documents.
	 * @return array{total_docs:int, doc_freq:array<string,int>}
	 */
	public static function compute_stats( $docs ) {
		$doc_freq = array();
		$total    = 0;

		foreach ( (array) $docs as $doc ) {
			if ( ! is_array( $doc ) ) {
				continue;
			}
			++$total;

			$texts = array(
				isset( $doc['title'] ) ? (string) $doc['title'] : '',
				isset( $doc['description'] ) ? (string) $doc['description'] : '',
				isset( $doc['excerpt'] ) ? (string) $doc['excerpt'] : '',
				self::list_text( isset( $doc['tags'] ) ? $doc['tags'] : array() ),
				self::list_text( isset( $doc['keywords'] ) ? $doc['keywords'] : array() ),
			);

			if ( isset( $doc['headings'] ) && is_array( $doc['headings'] ) ) {
				$heading_texts = array();
				foreach ( $doc['headings'] as $heading ) {
					if ( is_array( $heading ) && isset( $heading['text'] ) ) {
						$heading_texts[] = (string) $heading['text'];
					}
				}
				$texts[] = implode( ' ', $heading_texts );
			}

			if ( isset( $doc['chunks'] ) && is_array( $doc['chunks'] ) ) {
				foreach ( $doc['chunks'] as $chunk ) {
					if ( is_array( $chunk ) && isset( $chunk['text'] ) ) {
						$texts[] = (string) $chunk['text'];
					}
				}
			}

			$seen = array();
			foreach ( $texts as $text ) {
				foreach ( self::tokenize( $text ) as $token ) {
					if ( isset( $seen[ $token ] ) ) {
						continue;
					}
					$seen[ $token ] = true;
					if ( ! isset( $doc_freq[ $token ] ) ) {
						$doc_freq[ $token ] = 0;
					}
					++$doc_freq[ $token ];
				}
			}
		}

		ksort( $doc_freq );
		return array(
			'total_docs' => $total,
			'doc_freq'   => $doc_freq,
		);
	}

	/**
	 * Build a schema v2 search-index bundle from documents.
	 *
	 * @since 0.9.0
	 *
	 * @param array $docs Index documents.
	 * @param array $meta Optional: cache_version, truncated.
	 * @return array
	 */
	public static function build_bundle( $docs, $meta = array() ) {
		$docs  = array_values( array_filter( (array) $docs, 'is_array' ) );
		$stats = self::compute_stats( $docs );
		$meta  = is_array( $meta ) ? $meta : array();

		return array(
			'schema'        => self::SCHEMA,
			'cache_version' => isset( $meta['cache_version'] ) ? (string) $meta['cache_version'] : '',
			'generated_at'  => time(),
			'truncated'     => ! empty( $meta['truncated'] ),
			'total_docs'    => (int) $stats['total_docs'],
			'doc_freq'      => $stats['doc_freq'],
			'docs'          => $docs,
		);
	}

	/**
	 * Finalize a bundle: rebuild stats from docs and enforce the size budget.
	 *
	 * @since 0.9.0
	 *
	 * @param array $bundle Bundle or array of docs.
	 * @return array
	 */
	public static function finalize_bundle( $bundle ) {
		if ( ! is_array( $bundle ) ) {
			$bundle = array();
		}
		$docs = array();
		if ( isset( $bundle['docs'] ) && is_array( $bundle['docs'] ) ) {
			$docs = $bundle['docs'];
		} elseif ( isset( $bundle[0] ) ) {
			$docs = $bundle;
		}
		$meta  = array(
			'cache_version' => isset( $bundle['cache_version'] ) ? (string) $bundle['cache_version'] : '',
			'truncated'     => ! empty( $bundle['truncated'] ),
		);
		$fresh = self::build_bundle( $docs, $meta );
		return self::enforce_size_budget( $fresh );
	}

	/**
	 * Enforce a serialized size budget by dropping trailing chunks, then whole
	 * documents, in deterministic low-priority order.
	 *
	 * @since 0.9.0
	 *
	 * @param array    $bundle    Schema v2 bundle.
	 * @param int|null $max_bytes Optional budget override.
	 * @return array
	 */
	public static function enforce_size_budget( $bundle, $max_bytes = null ) {
		if ( null === $max_bytes ) {
			$max_bytes = (int) apply_filters( 'nvoos_docs_hub_search_index_max_bytes', self::DEFAULT_MAX_BYTES );
		}
		$max_bytes = (int) $max_bytes;
		if ( $max_bytes <= 0 || ! is_array( $bundle ) || empty( $bundle['docs'] ) || ! is_array( $bundle['docs'] ) ) {
			return $bundle;
		}

		$encoded = wp_json_encode( $bundle );
		if ( is_string( $encoded ) && strlen( $encoded ) <= $max_bytes ) {
			return $bundle;
		}

		$docs      = array_values( $bundle['docs'] );
		$order     = array_keys( $docs );
		$truncated = ! empty( $bundle['truncated'] );

		// Deterministic trim order: lowest boost first, then title, then slug.
		usort(
			$order,
			static function ( $a, $b ) use ( $docs ) {
				$ba = isset( $docs[ $a ]['boost'] ) ? (float) $docs[ $a ]['boost'] : 1.0;
				$bb = isset( $docs[ $b ]['boost'] ) ? (float) $docs[ $b ]['boost'] : 1.0;
				if ( $ba !== $bb ) {
					return $ba < $bb ? -1 : 1;
				}
				$ta = strcasecmp( (string) ( $docs[ $a ]['title'] ?? '' ), (string) ( $docs[ $b ]['title'] ?? '' ) );
				if ( 0 !== $ta ) {
					return $ta;
				}
				return strcmp( (string) ( $docs[ $a ]['slug'] ?? '' ), (string) ( $docs[ $b ]['slug'] ?? '' ) );
			}
		);

		$excess = ( is_string( $encoded ) ? strlen( $encoded ) : 0 ) - $max_bytes;

		// Pass 1: drop trailing chunks, leaving at least one chunk per doc.
		foreach ( $order as $idx ) {
			if ( $excess <= 0 ) {
				break;
			}
			if ( empty( $docs[ $idx ]['chunks'] ) || ! is_array( $docs[ $idx ]['chunks'] ) ) {
				continue;
			}
			$chunk_count = count( $docs[ $idx ]['chunks'] );
			while ( $chunk_count > 1 && $excess > 0 ) {
				$removed     = array_pop( $docs[ $idx ]['chunks'] );
				$size        = strlen( (string) wp_json_encode( $removed ) ) + 1;
				$excess     -= max( 1, $size );
				$chunk_count = count( $docs[ $idx ]['chunks'] );
				$truncated   = true;
			}
		}

		// Pass 2: drop the remaining chunk of the lowest-priority docs.
		if ( $excess > 0 ) {
			foreach ( $order as $idx ) {
				if ( $excess <= 0 ) {
					break;
				}
				if ( empty( $docs[ $idx ]['chunks'] ) || ! is_array( $docs[ $idx ]['chunks'] ) ) {
					continue;
				}
				foreach ( $docs[ $idx ]['chunks'] as $removed ) {
					$excess   -= max( 1, strlen( (string) wp_json_encode( $removed ) ) + 1 );
					$truncated = true;
				}
				$docs[ $idx ]['chunks'] = array();
			}
		}

		// Pass 3: drop whole documents if still over budget.
		if ( $excess > 0 ) {
			foreach ( $order as $idx ) {
				if ( $excess <= 0 ) {
					break;
				}
				$excess      -= max( 1, strlen( (string) wp_json_encode( $docs[ $idx ] ) ) + 1 );
				$docs[ $idx ] = null;
				$truncated    = true;
			}
			$docs = array_values( array_filter( $docs ) );
		}

		$metas = array(
			'cache_version' => isset( $bundle['cache_version'] ) ? (string) $bundle['cache_version'] : '',
			'truncated'     => $truncated,
		);

		$fresh  = self::build_bundle( $docs, $metas );
		$guard  = 0;
		$order2 = array_keys( $fresh['docs'] );

		// Safety loop: doc_freq overhead can occasionally push the rebuilt
		// bundle over budget; drop the lowest-priority doc and rebuild.
		while ( $guard < 50 && ! empty( $order2 ) ) {
			$encoded2 = wp_json_encode( $fresh );
			if ( ! is_string( $encoded2 ) || strlen( $encoded2 ) <= $max_bytes ) {
				break;
			}
			$trimmed_docs = $fresh['docs'];
			$last         = count( $trimmed_docs ) - 1;
			array_pop( $trimmed_docs );
			$fresh              = self::build_bundle( $trimmed_docs, $metas );
			$fresh['truncated'] = true;
			$order2             = array_keys( $fresh['docs'] );
			++$guard;
		}

		if ( ! empty( $fresh['truncated'] ) ) {
			/**
			 * Fires when the search index had to be truncated to fit its budget.
			 *
			 * @since 0.9.0
			 *
			 * @param array $bundle Truncated bundle.
			 */
			do_action( 'nvoos_docs_hub_search_index_truncated', $fresh );
		}

		return $fresh;
	}

	/**
	 * Finalize the staged search bundle and record a lint warning when trimmed.
	 *
	 * @since 0.9.0
	 *
	 * @param NV_oOS_Docs_Hub_Cache $cache Cache instance (staging-aware).
	 * @return array|null Finalized bundle or null when unavailable.
	 */
	public static function finalize_staged( $cache ) {
		if ( ! is_object( $cache ) || ! method_exists( $cache, 'get_search_bundle' ) || ! method_exists( $cache, 'set_search_bundle' ) ) {
			return null;
		}
		$manifest = $cache->get_manifest();
		$meta     = array(
			'cache_version' => is_array( $manifest ) && isset( $manifest['cache_version'] ) ? (string) $manifest['cache_version'] : '',
		);
		$bundle   = $cache->get_search_bundle();
		$docs     = is_array( $bundle ) && isset( $bundle['docs'] ) && is_array( $bundle['docs'] ) ? $bundle['docs'] : array();
		$bundle   = self::build_bundle( $docs, array_merge( $meta, array( 'truncated' => is_array( $bundle ) && ! empty( $bundle['truncated'] ) ) ) );
		$bundle   = self::enforce_size_budget( $bundle );
		$cache->set_search_bundle( $bundle );

		if ( ! empty( $bundle['truncated'] ) ) {
			self::record_truncation_warning( $cache );
		}
		return $bundle;
	}

	/**
	 * Append a lint warning to the manifest when the search index is truncated.
	 *
	 * @since 0.9.0
	 *
	 * @param NV_oOS_Docs_Hub_Cache $cache Cache instance (staging-aware).
	 * @return void
	 */
	public static function record_truncation_warning( $cache ) {
		if ( ! is_object( $cache ) || ! method_exists( $cache, 'get_manifest' ) || ! method_exists( $cache, 'set_manifest' ) ) {
			return;
		}
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			return;
		}
		$summary = isset( $manifest['lint_summary'] ) && is_array( $manifest['lint_summary'] ) ? $manifest['lint_summary'] : array();

		/**
		 * Filters whether the search bundle truncation lint warning is recorded.
		 *
		 * The bundle's own `truncated` flag is unaffected; return false to
		 * acknowledge an expected truncation (for example a large knowledge base
		 * tuned to a deliberate client-payload budget) and omit the manifest
		 * lint warning.
		 *
		 * @since 0.15.0
		 *
		 * @param bool  $record  Whether to append the warning (default true).
		 * @param array $summary Current lint summary.
		 */
		if ( ! apply_filters( 'nvoos_docs_hub_lint_search_truncation_warning', true, $summary ) ) {
			return;
		}

		$summary['errors']   = (int) ( $summary['errors'] ?? 0 );
		$summary['warnings'] = (int) ( $summary['warnings'] ?? 0 ) + 1;
		if ( ! isset( $summary['by_code'] ) || ! is_array( $summary['by_code'] ) ) {
			$summary['by_code'] = array();
		}
		$summary['by_code']['search_index_truncated'] = (int) ( $summary['by_code']['search_index_truncated'] ?? 0 ) + 1;
		$manifest['lint_summary']                     = $summary;
		$cache->set_manifest( $manifest );
	}

	/**
	 * Strip inline Markdown syntax from a line of text.
	 *
	 * Keeps the text inside inline code spans (so code tokens remain
	 * searchable) and drops link URLs, emphasis markers and raw HTML.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text Raw line.
	 * @return string
	 */
	private static function strip_inline( $text ) {
		$text = (string) $text;

		// Images and links: ![alt](url) → alt, [text](url) → text.
		$text = (string) preg_replace( '/!\[([^\]]*)\]\([^)]*\)/u', '$1', $text );
		$text = (string) preg_replace( '/\[([^\]]*)\]\([^)]*\)/u', '$1', $text );
		$text = (string) preg_replace( '/\[([^\]]*)\]\[[^\]]*\]/u', '$1', $text );

		// Inline code: keep the content.
		$text = (string) preg_replace( '/`+([^`]*)`+/u', '$1', $text );

		// Emphasis, bold, strikethrough.
		$text = (string) preg_replace( '/\*{1,3}([^*\n]+)\*{1,3}/u', '$1', $text );
		$text = (string) preg_replace( '/(?<!\w)_{1,3}([^_\n]+)_{1,3}(?!\w)/u', '$1', $text );
		$text = (string) preg_replace( '/~~([^~\n]+)~~/u', '$1', $text );

		// Raw HTML tags.
		$text = wp_strip_all_tags( $text );

		// Backslash escapes.
		$text = str_replace( '\\', '', $text );

		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Cut a long string into a bounded piece and a remainder.
	 *
	 * Prefers a word boundary in the second half of the window.
	 *
	 * @since 0.9.0
	 *
	 * @param string $text      Text to cut.
	 * @param int    $max_chars Maximum characters.
	 * @return array{0:string,1:string}
	 */
	private static function cut_piece( $text, $max_chars ) {
		$text = (string) $text;
		if ( self::length( $text ) <= $max_chars ) {
			return array( $text, '' );
		}
		$cut = self::slice( $text, 0, $max_chars );
		$pos = function_exists( 'mb_strrpos' ) ? mb_strrpos( $cut, ' ', 0, 'UTF-8' ) : strrpos( $cut, ' ' );
		if ( false !== $pos && $pos > (int) ( $max_chars * 0.5 ) ) {
			$piece = trim( self::slice( $cut, 0, (int) $pos ) );
			$rest  = trim( self::slice( $text, (int) $pos + 1 ) );
			return array( $piece, $rest );
		}
		return array( trim( $cut ), trim( self::slice( $text, $max_chars ) ) );
	}

	/**
	 * Merge chunks shorter than the minimum with a same-anchor neighbour.
	 *
	 * @since 0.9.0
	 *
	 * @param array $chunks    Chunk list.
	 * @param int   $min_chars Minimum length.
	 * @param int   $max_chars Maximum length.
	 * @return array
	 */
	private static function merge_short_chunks( $chunks, $min_chars, $max_chars ) {
		$limit = $max_chars + $min_chars;

		// Pass 1: merge into the previous chunk when anchors match.
		$merged = array();
		foreach ( $chunks as $chunk ) {
			$last = count( $merged ) - 1;
			if (
				$last >= 0
				&& self::length( $chunk['text'] ) < $min_chars
				&& $merged[ $last ]['anchor'] === $chunk['anchor']
			) {
				$combined = $merged[ $last ]['text'] . ' ' . $chunk['text'];
				if ( self::length( $combined ) <= $limit ) {
					$merged[ $last ]['text'] = $combined;
					continue;
				}
			}
			$merged[] = $chunk;
		}

		// Pass 2: a remaining short chunk merges into the next same-anchor chunk.
		$final = array();
		$count = count( $merged );
		for ( $i = 0; $i < $count; $i++ ) {
			$chunk = $merged[ $i ];
			if (
				self::length( $chunk['text'] ) < $min_chars
				&& $i + 1 < $count
				&& $merged[ $i + 1 ]['anchor'] === $chunk['anchor']
			) {
				$combined = $chunk['text'] . ' ' . $merged[ $i + 1 ]['text'];
				if ( self::length( $combined ) <= $limit ) {
					$merged[ $i + 1 ]['text'] = $combined;
					continue;
				}
			}
			$final[] = $chunk;
		}
		return $final;
	}

	/**
	 * Join a list of scalar values into a space-separated string.
	 *
	 * @since 0.9.0
	 *
	 * @param mixed $list List value.
	 * @return string
	 */
	private static function list_text( $list ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.listFound -- List text helper.
		if ( ! is_array( $list ) ) {
			return is_scalar( $list ) ? (string) $list : '';
		}
		$out = array();
		foreach ( $list as $item ) {
			if ( is_scalar( $item ) && '' !== (string) $item ) {
				$out[] = (string) $item;
			}
		}
		return implode( ' ', $out );
	}
}
