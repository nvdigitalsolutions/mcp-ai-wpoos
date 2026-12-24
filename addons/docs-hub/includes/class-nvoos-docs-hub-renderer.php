<?php
/**
 * NV oOS Docs Hub — Server-side Markdown renderer.
 *
 * Renders the Markdown subset used by the documentation to sanitized HTML for
 * server-side prerendering of pretty page URLs (route mode). Heading ids match
 * the SPA's rehype-slug output (via the shared github-slugger algorithm used by
 * the indexer) so table-of-contents anchors keep working on hydration.
 *
 * Raw HTML in Markdown is escaped (never passed through). The final HTML is
 * always filtered through an explicit `wp_kses()` allowlist so a rendering bug
 * can never inject scripts, event handlers, or dangerous URL schemes.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Markdown → sanitized HTML renderer.
 *
 * @since 0.10.0
 */
class NV_oOS_Docs_Hub_Renderer {

	/**
	 * Maximum stored HTML size per page (bytes). Larger renders are skipped
	 * and the router falls back to rendering on the fly.
	 *
	 * @var int
	 */
	const MAX_HTML_BYTES = 1048576;

	/**
	 * Render Markdown to sanitized HTML.
	 *
	 * @since 0.10.0
	 *
	 * @param string $markdown Markdown content (frontmatter is stripped).
	 * @param array  $args     Optional. mode (hash|route|plain), route_base_url, route_base,
	 *                         page_relative_path, slugs (array of known slugs), asset_base_url.
	 * @return string Sanitized HTML.
	 */
	public static function render( $markdown, $args = array() ) {
		$args = wp_parse_args(
			is_array( $args ) ? $args : array(),
			array(
				'mode'               => 'hash',
				'route_base_url'     => '',
				'route_base'         => '',
				'page_relative_path' => '',
				'slugs'              => array(),
				'asset_base_url'     => '',
			)
		);

		$slugs = is_array( $args['slugs'] ) ? $args['slugs'] : array();
		$flip  = array();
		foreach ( $slugs as $slug ) {
			$flip[ (string) $slug ] = true;
		}
		$args['slugs'] = $flip;

		$content = self::strip_frontmatter( (string) $markdown );
		$lines   = preg_split( '/\r\n|\r|\n/', $content );
		if ( ! is_array( $lines ) ) {
			$lines = array();
		}

		$state = array(
			'seen' => array(),
			'args' => $args,
		);

		$html = self::render_blocks( $lines, $state );

		return wp_kses( $html, self::allowed_html() );
	}

	/**
	 * Attach rendered HTML to a page payload during a rebuild.
	 *
	 * Adds `content_html`, `content_html_mode` and `content_html_base` when the
	 * rendered HTML fits within the configured size cap. Oversized renders are
	 * skipped (flagged with `content_html_skipped`) so the cache stays bounded.
	 *
	 * @since 0.10.0
	 *
	 * @param array $payload Page payload.
	 * @param array $args    Renderer args (see render()).
	 * @return array
	 */
	public static function attach_to_payload( $payload, $args = array() ) {
		if ( ! is_array( $payload ) || ! isset( $payload['content'] ) ) {
			return $payload;
		}

		$args = wp_parse_args(
			is_array( $args ) ? $args : array(),
			array(
				'mode'               => 'route',
				'route_base_url'     => '',
				'route_base'         => '',
				'page_relative_path' => isset( $payload['relative_path'] ) ? (string) $payload['relative_path'] : '',
				'slugs'              => array(),
				'asset_base_url'     => '',
			)
		);

		if ( '' === $args['page_relative_path'] && isset( $payload['relative_path'] ) ) {
			$args['page_relative_path'] = (string) $payload['relative_path'];
		}

		$html = self::render( (string) $payload['content'], $args );

		/**
		 * Filter the maximum stored rendered-HTML size per page.
		 *
		 * @since 0.10.0
		 *
		 * @param int $max_bytes Maximum bytes (default 1 MB).
		 */
		$max = (int) apply_filters( 'nvoos_docs_hub_rendered_html_max_bytes', self::MAX_HTML_BYTES );
		if ( $max > 0 && strlen( $html ) > $max ) {
			$payload['content_html_skipped'] = true;
			return $payload;
		}

		$payload['content_html']      = $html;
		$payload['content_html_mode'] = (string) $args['mode'];
		$payload['content_html_base'] = (string) $args['route_base'];

		return $payload;
	}

	/**
	 * Strip leading YAML frontmatter from Markdown.
	 *
	 * @since 0.10.0
	 *
	 * @param string $markdown Raw Markdown.
	 * @return string
	 */
	public static function strip_frontmatter( $markdown ) {
		$markdown = (string) $markdown;
		if ( preg_match( '/^---[ \t]*\r?\n[\s\S]*?\r?\n---[ \t]*(?:\r?\n|$)/', $markdown ) ) {
			return (string) preg_replace( '/^---[ \t]*\r?\n[\s\S]*?\r?\n---[ \t]*(?:\r?\n|$)/', '', $markdown, 1 );
		}
		return $markdown;
	}

	/**
	 * Allowed HTML tags/attributes for rendered Markdown.
	 *
	 * @since 0.10.0
	 *
	 * @return array
	 */
	public static function allowed_html() {
		$heading = array( 'id' => true );
		return array(
			'p'          => array(),
			'br'         => array(),
			'hr'         => array(),
			'h1'         => $heading,
			'h2'         => $heading,
			'h3'         => $heading,
			'h4'         => $heading,
			'h5'         => $heading,
			'h6'         => $heading,
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'strong'     => array(),
			'em'         => array(),
			'del'        => array(),
			'code'       => array( 'class' => true ),
			'pre'        => array( 'class' => true ),
			'blockquote' => array(),
			'table'      => array(),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => array(),
			'td'         => array(),
			'a'          => array(
				'href'  => true,
				'title' => true,
			),
			'img'        => array(
				'src'     => true,
				'alt'     => true,
				'title'   => true,
				'width'   => true,
				'height'  => true,
				'loading' => true,
			),
			'div'        => array(
				'class' => true,
				'role'  => true,
			),
			'span'       => array( 'class' => true ),
			'input'      => array(
				'type'     => true,
				'checked'  => true,
				'disabled' => true,
			),
			'sup'        => array(),
			'sub'        => array(),
		);
	}

	// -------------------------------------------------------------------------
	// Block parsing
	// -------------------------------------------------------------------------

	/**
	 * Render an array of lines into block HTML.
	 *
	 * @since 0.10.0
	 *
	 * @param string[] $lines Lines.
	 * @param array    $state Parser state (seen anchor counts + args).
	 * @return string
	 */
	private static function render_blocks( $lines, &$state ) {
		$out  = '';
		$n    = count( $lines );
		$i    = 0;
		$args = $state['args'];

		while ( $i < $n ) {
			$line = $lines[ $i ];

			if ( '' === trim( $line ) ) {
				++$i;
				continue;
			}

			// Fenced code block.
			if ( preg_match( '/^ {0,3}(`{3,}|~{3,})\s*([^\s`]*)/', $line, $m ) ) {
				$fence = $m[1];
				$char  = $fence[0];
				$len   = strlen( $fence );
				$lang  = preg_replace( '/[^A-Za-z0-9_+#.\-]/', '', $m[2] );
				$code  = array();
				++$i;
				while ( $i < $n ) {
					if ( preg_match( '/^ {0,3}' . preg_quote( $char, '/' ) . '{' . $len . ',}\s*$/', $lines[ $i ] ) ) {
						++$i;
						break;
					}
					$code[] = $lines[ $i ];
					++$i;
				}
				$class = '' !== $lang ? ' class="language-' . esc_attr( $lang ) . '"' : '';
				$out  .= '<pre class="dh-code"><code' . $class . '>' . esc_html( implode( "\n", $code ) ) . '</code></pre>' . "\n";
				continue;
			}

			// phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- Syntax example in prose.
			// Callout directive (:::note, :::tip, :::warning, :::danger).
			if ( preg_match( '/^ {0,3}:::(note|tip|warning|danger)\b[ \t]*(.*)$/i', $line, $m ) ) {
				$variant      = strtolower( $m[1] );
				$custom_title = trim( $m[2] );
				$inner        = array();
				$depth        = 1;
				++$i;
				while ( $i < $n ) {
					$l = $lines[ $i ];
					if ( preg_match( '/^ {0,3}:::(note|tip|warning|danger)\b/i', $l ) ) {
						++$depth;
						$inner[] = $l;
						++$i;
						continue;
					}
					if ( preg_match( '/^ {0,3}:::\s*$/', $l ) ) {
						--$depth;
						if ( 0 === $depth ) {
							++$i;
							break;
						}
						$inner[] = $l;
						++$i;
						continue;
					}
					$inner[] = $l;
					++$i;
				}
				$label = '' !== $custom_title ? $custom_title : self::callout_label( $variant );
				$body  = self::render_blocks( $inner, $state );
				$out  .= '<div class="dh-callout dh-callout-' . esc_attr( $variant ) . '" role="note">'
					. '<div class="dh-callout-header">' . esc_html( $label ) . '</div>'
					. '<div class="dh-callout-body">' . $body . '</div></div>' . "\n";
				continue;
			}

			// Heading.
			if ( preg_match( '/^ {0,3}(#{1,6})\s+(.+?)(?:\s+#+)?\s*$/', $line, $m ) ) {
				$level = strlen( $m[1] );
				$raw   = trim( $m[2] );
				$plain = self::plain_inline_text( $raw );
				$id    = self::slugify_heading( $plain );
				if ( isset( $state['seen'][ $id ] ) ) {
					++$state['seen'][ $id ];
					$id .= '-' . $state['seen'][ $id ];
				} else {
					$state['seen'][ $id ] = 0;
				}
				$out .= '<h' . $level . ' id="' . esc_attr( $id ) . '">' . self::render_inline( $raw, $args ) . '</h' . $level . '>' . "\n";
				++$i;
				continue;
			}

			// Horizontal rule.
			if ( preg_match( '/^ {0,3}(?:(?:\*\s*){3,}|(?:-\s*){3,}|(?:_\s*){3,})$/', $line ) ) {
				$out .= "<hr />\n";
				++$i;
				continue;
			}

			// Blockquote.
			if ( preg_match( '/^ {0,3}>/', $line ) ) {
				$quote = array();
				while ( $i < $n && preg_match( '/^ {0,3}>/', $lines[ $i ] ) ) {
					$quote[] = (string) preg_replace( '/^ {0,3}> ?/', '', $lines[ $i ], 1 );
					++$i;
				}
				$out .= '<blockquote>' . trim( self::render_blocks( $quote, $state ) ) . '</blockquote>' . "\n";
				continue;
			}

			// List.
			if ( preg_match( '/^ {0,3}([-*+]|\d+[.)])\s+/', $line ) ) {
				$out .= self::consume_list( $lines, $i, $state );
				$out .= "\n";
				continue;
			}

			// GFM table.
			if ( false !== strpos( $line, '|' ) && $i + 1 < $n && preg_match( '/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)+\|?\s*$/', $lines[ $i + 1 ] ) ) {
				$header = self::split_table_row( $line );
				$rows   = array();
				$i     += 2;
				while ( $i < $n && '' !== trim( $lines[ $i ] ) && false !== strpos( $lines[ $i ], '|' ) ) {
					$rows[] = self::split_table_row( $lines[ $i ] );
					++$i;
				}
				$html = '<table><thead><tr>';
				foreach ( $header as $cell ) {
					$html .= '<th>' . self::render_inline( trim( $cell ), $args ) . '</th>';
				}
				$html .= '</tr></thead><tbody>';
				$cols  = count( $header );
				foreach ( $rows as $row ) {
					$html .= '<tr>';
					for ( $c = 0; $c < $cols; $c++ ) {
						$cell  = isset( $row[ $c ] ) ? $row[ $c ] : '';
						$html .= '<td>' . self::render_inline( trim( $cell ), $args ) . '</td>';
					}
					$html .= '</tr>';
				}
				$html .= '</tbody></table>' . "\n";
				$out  .= $html;
				continue;
			}

			// Paragraph: collect until a blank line or another block construct.
			$para = array();
			while ( $i < $n && '' !== trim( $lines[ $i ] ) && ! self::is_block_start( $lines, $i ) ) {
				$para[] = $lines[ $i ];
				++$i;
			}
			if ( empty( $para ) ) {
				// Defensive: avoid an infinite loop if a line was misclassified.
				$para[] = $lines[ $i ];
				++$i;
			}
			$out .= '<p>' . self::render_inline( implode( "\n", $para ), $args ) . '</p>' . "\n";
		}

		return $out;
	}

	/**
	 * Whether the line at $index starts a non-paragraph block.
	 *
	 * @since 0.10.0
	 *
	 * @param string[] $lines Lines.
	 * @param int      $index Line index.
	 * @return bool
	 */
	private static function is_block_start( $lines, $index ) {
		$line = $lines[ $index ];
		if ( preg_match( '/^ {0,3}(#{1,6})\s+/', $line ) ) {
			return true;
		}
		if ( preg_match( '/^ {0,3}(`{3,}|~{3,})/', $line ) ) {
			return true;
		}
		if ( preg_match( '/^ {0,3}:::/', $line ) ) {
			return true;
		}
		if ( preg_match( '/^ {0,3}(?:(?:\*\s*){3,}|(?:-\s*){3,}|(?:_\s*){3,})$/', $line ) ) {
			return true;
		}
		if ( preg_match( '/^ {0,3}>/', $line ) ) {
			return true;
		}
		if ( preg_match( '/^ {0,3}([-*+]|\d+[.)])\s+/', $line ) ) {
			return true;
		}
		if ( false !== strpos( $line, '|' ) && isset( $lines[ $index + 1 ] ) && preg_match( '/^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)+\|?\s*$/', $lines[ $index + 1 ] ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Consume a (possibly nested) list starting at $index.
	 *
	 * @since 0.10.0
	 *
	 * @param string[] $lines       Lines.
	 * @param int      $i           Current index (advanced).
	 * @param array    $state       Parser state.
	 * @param int|null $base_indent Forced base indent for nested lists.
	 * @return string
	 */
	private static function consume_list( $lines, &$i, &$state, $base_indent = null ) {
		$n     = count( $lines );
		$first = $lines[ $i ];
		if ( ! preg_match( '/^(\s*)([-*+]|\d+[.)])\s+/', $first, $fm ) ) {
			return '';
		}
		if ( null === $base_indent ) {
			$base_indent = strlen( $fm[1] );
		}
		$ordered = (bool) preg_match( '/^\d/', $fm[2] );
		$tag     = $ordered ? 'ol' : 'ul';
		$args    = $state['args'];
		$html    = '<' . $tag . '>';

		while ( $i < $n ) {
			$line = $lines[ $i ];

			if ( '' === trim( $line ) ) {
				// A blank line continues the list only when a sibling item follows.
				$j = $i + 1;
				while ( $j < $n && '' === trim( $lines[ $j ] ) ) {
					++$j;
				}
				if ( $j < $n && preg_match( '/^(\s*)([-*+]|\d+[.)])\s+/', $lines[ $j ], $nm ) && strlen( $nm[1] ) >= $base_indent ) {
					$i = $j;
					continue;
				}
				break;
			}

			if ( ! preg_match( '/^(\s*)([-*+]|\d+[.)])\s+(.*)$/', $line, $m ) ) {
				break;
			}
			$indent = strlen( $m[1] );
			if ( $indent < $base_indent ) {
				break;
			}
			if ( $indent > $base_indent ) {
				// Handled inside the item loop below; guard against runaway.
				break;
			}

			$item_ordered = (bool) preg_match( '/^\d/', $m[2] );
			if ( $item_ordered !== $ordered ) {
				break;
			}

			$text = $m[3];
			++$i;
			$children = '';

			while ( $i < $n ) {
				$next = $lines[ $i ];
				if ( '' === trim( $next ) ) {
					break;
				}
				if ( preg_match( '/^(\s*)([-*+]|\d+[.)])\s+(.*)$/', $next, $nm ) ) {
					$nindent = strlen( $nm[1] );
					if ( $nindent > $base_indent ) {
						$children .= self::consume_list( $lines, $i, $state, $nindent );
						continue;
					}
					break;
				}
				if ( preg_match( '/^\s+/', $next ) ) {
					$text .= ' ' . trim( $next );
					++$i;
					continue;
				}
				break;
			}

			$checkbox = '';
			if ( preg_match( '/^\[( |x|X)\]\s+(.*)$/', $text, $tm ) ) {
				$checkbox = '<input type="checkbox" disabled' . ( ' ' === $tm[1] ? '' : ' checked' ) . ' /> ';
				$text     = $tm[2];
			}

			$html .= '<li>' . $checkbox . self::render_inline( $text, $args ) . $children . '</li>';
		}

		$html .= '</' . $tag . '>';

		return $html;
	}

	/**
	 * Split a GFM table row into cells.
	 *
	 * @since 0.10.0
	 *
	 * @param string $row Row text.
	 * @return string[]
	 */
	private static function split_table_row( $row ) {
		$row = trim( $row );
		$row = (string) preg_replace( '/^\|/', '', $row );
		$row = (string) preg_replace( '/\|$/', '', $row );
		return array_map( 'trim', explode( '|', $row ) );
	}

	// -------------------------------------------------------------------------
	// Inline parsing
	// -------------------------------------------------------------------------

	/**
	 * Render inline Markdown (code spans, images, links, emphasis).
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Inline text.
	 * @param array  $args Renderer args.
	 * @return string
	 */
	private static function render_inline( $text, $args ) {
		$placeholders = array();
		$store        = static function ( $html ) use ( &$placeholders ) {
			$key                  = "\x01" . count( $placeholders ) . "\x01";
			$placeholders[ $key ] = $html;
			return $key;
		};

		// 1. Inline code spans (protect content from emphasis/escaping).
		$text = self::replace_callback(
			'/(`+)([^`]|[^`].*?[^`])\1(?!`)/s',
			function ( $m ) use ( $store ) {
				$code = trim( $m[2] );
				return $store( '<code>' . esc_html( $code ) . '</code>' );
			},
			$text
		);

		// phpcs:ignore Squiz.PHP.CommentedOutCode.Found -- Syntax example in prose.
		// 2. Images: ![alt](url "title").
		$text = self::replace_callback(
			'/!\[([^\]]*)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/',
			function ( $m ) use ( $store, $args ) {
				$url = self::resolve_asset_url( $m[2], $args );
				if ( '' === $url ) {
					return '';
				}
				$title = isset( $m[3] ) && '' !== $m[3] ? ' title="' . esc_attr( $m[3] ) . '"' : '';
				return $store( '<img src="' . esc_attr( $url ) . '" alt="' . esc_attr( $m[1] ) . '"' . $title . ' loading="lazy" />' );
			},
			$text
		);

		// 3. Links: [label](url "title").
		$text = self::replace_callback(
			'/\[([^\]]+)\]\(([^)\s]+)(?:\s+"([^"]*)")?\)/',
			function ( $m ) use ( $store, $args ) {
				$label    = self::render_inline( $m[1], $args );
				$resolved = self::resolve_link_url( $m[2], $args );
				if ( '' === $resolved ) {
					return $store( $label );
				}
				$title = isset( $m[3] ) && '' !== $m[3] ? ' title="' . esc_attr( $m[3] ) . '"' : '';
				return $store( '<a href="' . esc_attr( $resolved ) . '"' . $title . '>' . $label . '</a>' );
			},
			$text
		);

		// 4. Escape any remaining raw HTML / entities.
		$text = esc_html( $text );

		// 5. Emphasis (operates on escaped text; placeholders use control chars).
		$text = (string) preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/__(.+?)__/s', '<strong>$1</strong>', $text );
		$text = (string) preg_replace( '/(?<!\w)\*(?!\s)(.+?)\*(?!\w)/s', '<em>$1</em>', $text );
		$text = (string) preg_replace( '/(?<!\w)_(?!\s)(.+?)_(?!\w)/s', '<em>$1</em>', $text );
		$text = (string) preg_replace( '/~~(.+?)~~/s', '<del>$1</del>', $text );

		// 6. Restore protected fragments.
		return strtr( $text, $placeholders );
	}

	/**
	 * Safe preg_replace_callback wrapper that tolerates invalid regex matches.
	 *
	 * @since 0.10.0
	 *
	 * @param string   $pattern Pattern.
	 * @param callable $callback Callback.
	 * @param string   $subject Subject.
	 * @return string
	 */
	private static function replace_callback( $pattern, $callback, $subject ) {
		$result = preg_replace_callback( $pattern, $callback, $subject );
		return is_string( $result ) ? $result : (string) $subject;
	}

	/**
	 * Resolve a Markdown link URL for the active render mode.
	 *
	 * Internal `.md` links to indexed slugs become SPA route URLs (route mode)
	 * or hash routes (hash mode); everything else is protocol-checked.
	 *
	 * @since 0.10.0
	 *
	 * @param string $href Raw href.
	 * @param array  $args Renderer args.
	 * @return string Resolved URL, or '' to drop the link target.
	 */
	private static function resolve_link_url( $href, $args ) {
		$href = self::sanitize_url( $href, false );
		if ( '' === $href ) {
			return '';
		}

		if ( '#' === substr( $href, 0, 1 ) ) {
			return $href;
		}

		// Absolute URLs pass through untouched.
		if ( preg_match( '/^[a-z][a-z0-9+\-.]*:/i', $href ) ) {
			return $href;
		}

		// Relative links that are not .md pass through untouched.
		$fragment = '';
		$path     = $href;
		$hash_pos = strpos( $href, '#' );
		if ( false !== $hash_pos ) {
			$fragment = substr( $href, $hash_pos );
			$path     = substr( $href, 0, $hash_pos );
		}

		$source = (string) $args['page_relative_path'];
		$dir    = '';
		$slash  = strrpos( $source, '/' );
		if ( false !== $slash ) {
			$dir = substr( $source, 0, $slash );
		}
		$target = '' !== $dir ? $dir . '/' . $path : $path;
		$target = self::normalize_path( $target );

		if ( ! preg_match( '/\.md$/i', $path ) ) {
			if ( preg_match( '/\.(png|jpe?g|webp|gif|avif)$/i', $path ) && '' !== trim( (string) ( $args['asset_base_url'] ?? '' ) ) ) {
				$asset = self::resolve_asset_url( $href, $args );
				if ( '' !== $asset ) {
					return $asset;
				}
			}

			// Directory link (no extension): resolve to the directory index
			// page (README / index / folder-name) when one is indexed, so a
			// bare `getting-started/` link lands on its landing page.
			if ( ! preg_match( '/\.[a-z0-9]+$/i', rtrim( $path, '/' ) ) ) {
				$dir_slug = self::derive_slug_from_path( $target );
				foreach ( self::directory_index_slugs( $dir_slug ) as $candidate ) {
					if ( ! empty( $args['slugs'][ $candidate ] ) ) {
						return self::route_url_for_slug( $candidate, $fragment, $args, $href );
					}
				}
			}

			return $href;
		}

		$slug = self::derive_slug_from_path( $target );

		if ( '' === $slug || empty( $args['slugs'][ $slug ] ) ) {
			return $href;
		}

		return self::route_url_for_slug( $slug, $fragment, $args, $href );
	}

	/**
	 * Directory index page candidate slugs, in priority order.
	 *
	 * Mirrors the SPA resolver (ContentArea.tsx directoryIndexSlugs): a
	 * directory link resolves to `<dir>/readme`, then `<dir>/index`, then
	 * `<dir>` itself (the repo uses README.md for directory indexes).
	 *
	 * @since 0.17.2
	 *
	 * @param string $dir_slug The directory path as a slug (e.g. `getting-started/chat`).
	 * @return string[] Candidate slugs in priority order.
	 */
	private static function directory_index_slugs( $dir_slug ) {
		$dir_slug = trim( (string) $dir_slug, '/' );
		if ( '' === $dir_slug ) {
			return array();
		}
		return array( $dir_slug . '/readme', $dir_slug . '/index', $dir_slug );
	}

	/**
	 * Build the rendered URL for a resolved slug in the active render mode.
	 *
	 * @since 0.17.2
	 *
	 * @param string $slug     Resolved page slug.
	 * @param string $fragment Heading anchor fragment ('' when none).
	 * @param array  $args     Renderer args.
	 * @param string $href     Original href returned for unchanged modes.
	 * @return string
	 */
	private static function route_url_for_slug( $slug, $fragment, $args, $href ) {
		if ( 'route' === $args['mode'] && '' !== (string) $args['route_base_url'] ) {
			return rtrim( (string) $args['route_base_url'], '/' ) . '/' . $slug . $fragment;
		}
		if ( 'hash' === $args['mode'] ) {
			return '#/' . $slug . $fragment;
		}
		return $href;
	}

	/**
	 * Resolve an image / relative asset URL for the active render mode.
	 *
	 * Absolute URLs, protocol-relative URLs and site-root paths are only
	 * protocol-sanitized. Relative paths are resolved against the page's
	 * directory and rewritten to `{asset_base_url}/{resolved}` when an asset
	 * base URL is configured (see NV_oOS_Docs_Hub_Media::asset_base_url()).
	 *
	 * @since 0.12.0
	 *
	 * @param string $src  Raw URL.
	 * @param array  $args Renderer args.
	 * @return string Resolved URL, or '' when disallowed.
	 */
	private static function resolve_asset_url( $src, $args ) {
		$src = trim( (string) $src );
		if ( '' === $src || '#' === substr( $src, 0, 1 ) ) {
			return '';
		}
		if ( 0 === strpos( $src, '//' ) || '/' === substr( $src, 0, 1 ) || preg_match( '/^[a-z][a-z0-9+\-.]*:/i', $src ) ) {
			return self::sanitize_url( $src, true );
		}

		$base = isset( $args['asset_base_url'] ) ? trim( (string) $args['asset_base_url'] ) : '';
		if ( '' === $base ) {
			return self::sanitize_url( $src, true );
		}

		$suffix = '';
		$path   = $src;
		$sep    = strcspn( $path, '?#' );
		if ( $sep < strlen( $path ) ) {
			$suffix = substr( $path, $sep );
			$path   = substr( $path, 0, $sep );
		}
		$path = rawurldecode( $path );

		$source = (string) $args['page_relative_path'];
		$dir    = '';
		$slash  = strrpos( $source, '/' );
		if ( false !== $slash ) {
			$dir = substr( $source, 0, $slash );
		}
		$combined   = '' !== $dir ? $dir . '/' . $path : $path;
		$normalized = self::normalize_path( $combined );
		if ( '' === $normalized ) {
			return '';
		}
		$encoded = implode( '/', array_map( 'rawurlencode', explode( '/', $normalized ) ) );
		return self::sanitize_url( rtrim( $base, '/' ) . '/' . $encoded . $suffix, true );
	}

	/**
	 * Protocol-sanitize a URL.
	 *
	 * @since 0.10.0
	 *
	 * @param string $url      Raw URL.
	 * @param bool   $is_image Whether the URL is an image source.
	 * @return string Sanitized URL or '' when disallowed.
	 */
	private static function sanitize_url( $url, $is_image = false ) {
		$url = trim( html_entity_decode( (string) $url, ENT_QUOTES, 'UTF-8' ) );
		$url = (string) preg_replace( '/[\x00-\x1f\x7f]/', '', $url );
		if ( '' === $url ) {
			return '';
		}
		if ( preg_match( '/^\s*(javascript|vbscript|data)\s*:/i', $url ) ) {
			return '';
		}
		if ( preg_match( '/^[a-z][a-z0-9+\-.]*:/i', $url ) ) {
			$colon  = strpos( $url, ':' );
			$scheme = strtolower( substr( $url, 0, $colon ) );
			$allow  = $is_image ? array( 'http', 'https' ) : array( 'http', 'https', 'mailto', 'tel' );
			if ( ! in_array( $scheme, $allow, true ) ) {
				return '';
			}
		}
		return $url;
	}

	/**
	 * Normalize `.` and `..` segments in a relative path.
	 *
	 * @since 0.10.0
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function normalize_path( $path ) {
		$segments = array();
		foreach ( explode( '/', (string) $path ) as $segment ) {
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
	 * Derive a page slug from a relative Markdown path (mirrors the SPA).
	 *
	 * @since 0.10.0
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function derive_slug_from_path( $path ) {
		$slug = (string) preg_replace( '/^docs\//i', '', (string) $path );
		$slug = (string) preg_replace( '/\.[a-z]+$/i', '', $slug );
		$slug = strtolower( $slug );
		$slug = (string) preg_replace( '/[^a-z0-9\/\-]/', '-', $slug );
		$slug = (string) preg_replace( '/-{2,}/', '-', $slug );
		$slug = trim( $slug, '/-' );
		return $slug;
	}

	// -------------------------------------------------------------------------
	// Heading parity helpers (mirror NV_oOS_Docs_Hub_Indexer)
	// -------------------------------------------------------------------------

	/**
	 * Strip inline Markdown to plain text (parity with the indexer).
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Raw heading text.
	 * @return string
	 */
	public static function plain_inline_text( $text ) {
		$text = (string) preg_replace( '/!?\[([^\]]*)\]\([^)]*\)/', '$1', (string) $text );
		$text = (string) preg_replace( '/\[([^\]]*)\]\[[^\]]*\]/', '$1', $text );
		$text = (string) preg_replace( '/\*{3}(.+?)\*{3}/s', '$1', $text );
		$text = (string) preg_replace( '/_{3}(.+?)_{3}/s', '$1', $text );
		$text = (string) preg_replace( '/\*{2}(.+?)\*{2}/s', '$1', $text );
		$text = (string) preg_replace( '/_{2}(.+?)_{2}/s', '$1', $text );
		$text = (string) preg_replace( '/(?<!\w)\*([^*\n]+?)\*(?!\w)/', '$1', $text );
		$text = (string) preg_replace( '/`([^`]+)`/', '$1', $text );
		$text = wp_strip_all_tags( $text );
		return trim( $text );
	}

	/**
	 * Convert heading text to an anchor slug (github-slugger parity).
	 *
	 * @since 0.10.0
	 *
	 * @param string $text Plain heading text.
	 * @return string
	 */
	public static function slugify_heading( $text ) {
		$slug = function_exists( 'mb_strtolower' )
			? mb_strtolower( (string) $text, 'UTF-8' )
			: strtolower( (string) $text );
		$slug = (string) preg_replace( '/[^\p{L}\p{N}_\- ]/u', '', $slug );
		$slug = (string) preg_replace( '/ /', '-', $slug );
		return $slug;
	}

	/**
	 * Translated callout header label.
	 *
	 * @since 0.10.0
	 *
	 * @param string $variant note|tip|warning|danger.
	 * @return string
	 */
	private static function callout_label( $variant ) {
		switch ( $variant ) {
			case 'note':
				return __( 'Note', 'nvoos-docs-hub' );
			case 'tip':
				return __( 'Tip', 'nvoos-docs-hub' );
			case 'warning':
				return __( 'Warning', 'nvoos-docs-hub' );
			case 'danger':
				return __( 'Danger', 'nvoos-docs-hub' );
		}
		return ucfirst( (string) $variant );
	}
}
