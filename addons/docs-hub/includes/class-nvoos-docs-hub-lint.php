<?php
/**
 * NV oOS Docs Hub — Content lint engine.
 *
 * Runs structural and metadata checks over indexed Markdown pages and
 * returns structured items ({ level, code, slug, relative_path, message }).
 * Used by WP-CLI (`wp nvoos-docs lint`), the admin REST endpoint
 * (`GET /nvoos-docs/v1/lint`) and the rebuild finalize phase (manifest
 * `lint_summary`).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lint rules for Docs Hub pages.
 *
 * @since 0.6.0
 */
class NV_oOS_Docs_Hub_Lint {

	/**
	 * Maximum words before a page-length warning is emitted.
	 *
	 * @var int
	 */
	const MAX_WORDS = 5000;

	/**
	 * Run lint checks over a slug map (or the cached manifest).
	 *
	 * @since 0.6.0
	 *
	 * @param array|null $slug_map Optional slug_map (slug => entry). Defaults
	 *                             to the cached manifest slug_map.
	 * @return array{items: array, counts: array, by_code: array, generated_at: int}
	 */
	public static function run( $slug_map = null ) {
		if ( null === $slug_map ) {
			$cache    = new NV_oOS_Docs_Hub_Cache();
			$manifest = $cache->get_manifest();
			$slug_map = is_array( $manifest ) && isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] )
				? $manifest['slug_map']
				: array();
		}

		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
		}

		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$pages  = array();

		// First pass: parse each page and collect titles for duplicate checks.
		foreach ( (array) $slug_map as $slug => $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['path'] ) ) {
				continue;
			}

			$path = (string) $entry['path'];
			if ( ! is_readable( $path ) ) {
				continue;
			}

			$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local indexed file.
			if ( false === $content ) {
				continue;
			}

			$parsed      = $parser->parse( $content );
			$frontmatter = $parsed['data'];
			$meta        = $parser->normalize( $frontmatter );

			$title = isset( $entry['title'] ) && '' !== (string) $entry['title']
				? (string) $entry['title']
				: (string) $meta['title'];

			$pages[] = array(
				'slug'          => (string) $slug,
				'path'          => $path,
				'relative_path' => isset( $entry['relative_path'] ) ? (string) $entry['relative_path'] : (string) $slug,
				'title'         => trim( $title ),
				'description'   => isset( $entry['description'] ) ? (string) $entry['description'] : '',
				'owner'         => isset( $entry['owner'] ) ? (string) $entry['owner'] : '',
				'content'       => (string) $content,
				'frontmatter'   => $frontmatter,
				'errors'        => $parsed['errors'],
				'meta'          => $meta,
			);
		}

		$title_counts = array();
		foreach ( $pages as $page ) {
			if ( '' === $page['title'] ) {
				continue;
			}
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $page['title'], 'UTF-8' ) : strtolower( $page['title'] );
			if ( ! isset( $title_counts[ $key ] ) ) {
				$title_counts[ $key ] = 0;
			}
			++$title_counts[ $key ];
		}

		$interval_default = 90;
		if ( class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			$settings         = NV_oOS_Docs_Hub_Plugin::get_settings();
			$interval_default = isset( $settings['review_interval_days'] ) ? max( 1, (int) $settings['review_interval_days'] ) : 90;
		}

		$items = array();

		foreach ( $pages as $page ) {
			$items = array_merge(
				$items,
				self::lint_page( $page, $title_counts, $interval_default )
			);
		}

		return self::result_from_items( $items );
	}

	/**
	 * Lint a single page from raw Markdown (used by the Docs Editor preview
	 * and save responses before the manifest has been rebuilt).
	 *
	 * Cross-page rules that need the manifest (duplicate titles) and the
	 * file-mtime staleness rule are skipped because no indexed path exists.
	 *
	 * @since 0.12.0
	 *
	 * @param string $slug          Page slug.
	 * @param string $relative_path Relative path shown in lint items.
	 * @param string $content       Full Markdown document (frontmatter + body).
	 * @return array{items: array, counts: array, by_code: array, generated_at: int}
	 */
	public static function lint_one( $slug, $relative_path, $content ) {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Frontmatter' ) ) {
			require_once __DIR__ . '/class-nvoos-docs-hub-frontmatter.php';
		}

		$parser = new NV_oOS_Docs_Hub_Frontmatter();
		$parsed = $parser->parse( (string) $content );
		$meta   = $parser->normalize( $parsed['data'] );

		$title = isset( $parsed['data']['title'] ) && is_scalar( $parsed['data']['title'] )
			? trim( (string) $parsed['data']['title'] )
			: '';

		$interval_default = 90;
		if ( class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			$settings         = NV_oOS_Docs_Hub_Plugin::get_settings();
			$interval_default = isset( $settings['review_interval_days'] ) ? max( 1, (int) $settings['review_interval_days'] ) : 90;
		}

		$page = array(
			'slug'          => (string) $slug,
			'path'          => '',
			'relative_path' => (string) $relative_path,
			'title'         => $title,
			'description'   => '',
			'owner'         => '',
			'content'       => (string) $content,
			'frontmatter'   => $parsed['data'],
			'errors'        => $parsed['errors'],
			'meta'          => $meta,
		);

		return self::result_from_items( self::lint_page( $page, array(), $interval_default ) );
	}

	/**
	 * Sort lint items and build the canonical result envelope.
	 *
	 * @since 0.12.0
	 *
	 * @param array $items Unsorted lint items.
	 * @return array{items: array, counts: array, by_code: array, generated_at: int}
	 */
	private static function result_from_items( $items ) {
		// Deterministic ordering: errors before warnings, then slug, then code.
		usort(
			$items,
			static function ( $a, $b ) {
				$rank = array(
					'error'   => 0,
					'warning' => 1,
				);
				$ra   = $rank[ $a['level'] ] ?? 2;
				$rb   = $rank[ $b['level'] ] ?? 2;
				if ( $ra !== $rb ) {
					return $ra - $rb;
				}
				$slug_cmp = strcmp( $a['slug'], $b['slug'] );
				if ( 0 !== $slug_cmp ) {
					return $slug_cmp;
				}
				return strcmp( $a['code'], $b['code'] );
			}
		);

		$errors   = 0;
		$warnings = 0;
		$by_code  = array();
		foreach ( $items as $item ) {
			if ( 'error' === $item['level'] ) {
				++$errors;
			} elseif ( 'warning' === $item['level'] ) {
				++$warnings;
			}
			$code = $item['code'];
			if ( ! isset( $by_code[ $code ] ) ) {
				$by_code[ $code ] = 0;
			}
			++$by_code[ $code ];
		}
		ksort( $by_code );

		return array(
			'items'        => $items,
			'counts'       => array(
				'errors'   => $errors,
				'warnings' => $warnings,
			),
			'by_code'      => $by_code,
			'generated_at' => time(),
		);
	}

	/**
	 * Build the manifest `lint_summary` shape from a lint result.
	 *
	 * @since 0.6.0
	 *
	 * @param array $result Result from run().
	 * @return array{errors: int, warnings: int, by_code: array}
	 */
	public static function summary( $result ) {
		return array(
			'errors'   => isset( $result['counts']['errors'] ) ? (int) $result['counts']['errors'] : 0,
			'warnings' => isset( $result['counts']['warnings'] ) ? (int) $result['counts']['warnings'] : 0,
			'by_code'  => isset( $result['by_code'] ) && is_array( $result['by_code'] ) ? $result['by_code'] : array(),
		);
	}

	/**
	 * Lint a --strict result (0 = ok, 1 = errors, or warnings with --strict).
	 *
	 * @since 0.6.0
	 *
	 * @param array $result Lint result.
	 * @param bool  $strict Whether warnings should fail the run.
	 * @return int Exit code (0 or 1).
	 */
	public static function exit_code( $result, $strict = false ) {
		$errors   = isset( $result['counts']['errors'] ) ? (int) $result['counts']['errors'] : 0;
		$warnings = isset( $result['counts']['warnings'] ) ? (int) $result['counts']['warnings'] : 0;

		if ( $errors > 0 ) {
			return 1;
		}
		if ( $strict && $warnings > 0 ) {
			return 1;
		}
		return 0;
	}

	/**
	 * Lint one parsed page.
	 *
	 * @since 0.6.0
	 *
	 * @param array $page             Parsed page data.
	 * @param array $title_counts     Lowercased title => occurrence count.
	 * @param int   $default_interval Default review interval in days.
	 * @return array Lint items.
	 */
	private static function lint_page( $page, $title_counts, $default_interval ) {
		$items         = array();
		$slug          = $page['slug'];
		$rel           = $page['relative_path'];
		$meta          = $page['meta'];
		$raw           = $page['frontmatter'];
		$is_plain_text = 'txt' === strtolower( (string) pathinfo( $rel, PATHINFO_EXTENSION ) );
		$body          = $is_plain_text
			? (string) $page['content']
			: (string) preg_replace( '/^-{3}[ \t]*\r?\n.*?\r?\n-{3}[ \t]*(?:\r?\n|$)/s', '', $page['content'] );

		// Frontmatter parse errors (Markdown pages only — plain-text files are
		// not frontmatter documents, so YAML delimiters in them are prose).
		foreach ( $is_plain_text ? array() : (array) $page['errors'] as $err ) {
			$items[] = self::item(
				'error',
				'frontmatter_parse_error',
				$slug,
				$rel,
				sprintf(
					'Frontmatter parse error (%1$s, line %2$d): %3$s',
					isset( $err['code'] ) ? $err['code'] : 'invalid',
					isset( $err['line'] ) ? (int) $err['line'] : 0,
					isset( $err['message'] ) ? $err['message'] : ''
				)
			);
		}

		// Heading/code/image scan (ignoring fenced code blocks for headings/images).
		// Plain-text pages (.txt) are not Markdown — ASCII diagrams, narration
		// scripts and config files have no heading, fence, image or anchor grammar.
		$scan = $is_plain_text
			? array(
				'h1_count'           => 0,
				'hierarchy_skips'    => array(),
				'unlabeled_fences'   => 0,
				'images_missing_alt' => 0,
				'image_srcs'         => array(),
				'broken_anchors'     => array(),
				'headings'           => array(),
				'anchors'            => array(),
			)
			: self::scan_markdown( $body );

		$has_h1        = $scan['h1_count'] > 0;
		$has_title_raw = isset( $raw['title'] ) && '' !== trim( (string) ( is_scalar( $raw['title'] ) ? $raw['title'] : '' ) );

		if ( ! $is_plain_text && ! $has_title_raw && ! $has_h1 ) {
			$items[] = self::item( 'error', 'missing_title', $slug, $rel, 'Page has no frontmatter title and no H1 heading.' );
		}

		// A page has a description when frontmatter declares one or the
		// indexer can derive an excerpt from the opening paragraph.
		if ( '' === self::resolve_description( $page, $meta, $body ) ) {
			$items[] = self::item( 'warning', 'missing_description', $slug, $rel, 'Page has no description (frontmatter description or opening paragraph).' );
		}

		$type_raw = isset( $raw['type'] ) && is_scalar( $raw['type'] ) ? strtolower( trim( (string) $raw['type'] ) ) : '';
		if ( '' !== $type_raw && ! in_array( $type_raw, NV_oOS_Docs_Hub_Frontmatter::TYPES, true ) ) {
			$items[] = self::item(
				'error',
				'invalid_type',
				$slug,
				$rel,
				sprintf( 'Unknown content type "%s" (allowed: tutorial, how-to, reference, explanation).', $type_raw )
			);
		}

		$status_raw = isset( $raw['status'] ) && is_scalar( $raw['status'] ) ? strtolower( trim( (string) $raw['status'] ) ) : '';
		if ( '' !== $status_raw && ! in_array( $status_raw, NV_oOS_Docs_Hub_Frontmatter::STATUSES, true ) ) {
			$items[] = self::item(
				'error',
				'invalid_status',
				$slug,
				$rel,
				sprintf( 'Unknown status "%s" (allowed: published, draft, deprecated).', $status_raw )
			);
		}

		if ( isset( $raw['boost'] ) && ! is_array( $raw['boost'] ) ) {
			$boost_raw = $raw['boost'];
			$is_valid  = is_numeric( $boost_raw ) && (float) $boost_raw >= 0.1 && (float) $boost_raw <= 10;
			if ( ! $is_valid ) {
				$items[] = self::item( 'warning', 'invalid_boost', $slug, $rel, 'boost must be a number between 0.1 and 10.' );
			}
		}

		if ( '' !== $page['title'] ) {
			$key = function_exists( 'mb_strtolower' ) ? mb_strtolower( $page['title'], 'UTF-8' ) : strtolower( $page['title'] );
			if ( isset( $title_counts[ $key ] ) && $title_counts[ $key ] > 1 ) {
				$items[] = self::item(
					'warning',
					'duplicate_title',
					$slug,
					$rel,
					sprintf( 'Title "%s" is shared by %d pages.', $page['title'], (int) $title_counts[ $key ] )
				);
			}
		}

		if ( $scan['h1_count'] > 1 ) {
			$items[] = self::item( 'warning', 'multiple_h1', $slug, $rel, sprintf( 'Page has %d H1 headings.', $scan['h1_count'] ) );
		}

		foreach ( $scan['hierarchy_skips'] as $skip ) {
			$items[] = self::item(
				'warning',
				'heading_hierarchy_skip',
				$slug,
				$rel,
				sprintf( 'Heading level jumped from H%d to H%d.', $skip['from'], $skip['to'] )
			);
		}

		if ( $scan['unlabeled_fences'] > 0 ) {
			$items[] = self::item(
				'warning',
				'unlabeled_code_fence',
				$slug,
				$rel,
				sprintf( '%d code fence(s) have no language label.', $scan['unlabeled_fences'] )
			);
		}

		if ( $scan['images_missing_alt'] > 0 ) {
			$items[] = self::item(
				'warning',
				'image_missing_alt',
				$slug,
				$rel,
				sprintf( '%d image(s) are missing alt text.', $scan['images_missing_alt'] )
			);
		}

		if ( ! empty( $scan['image_srcs'] ) ) {
			$items = array_merge( $items, self::lint_assets( $scan['image_srcs'], $slug, $rel, $page['relative_path'], $page['path'] ) );
		}

		foreach ( $scan['broken_anchors'] as $anchor ) {
			$items[] = self::item(
				'warning',
				'broken_anchor',
				$slug,
				$rel,
				sprintf( 'Link target #%s does not match any heading on this page.', $anchor )
			);
		}

		if ( 'expired' === $meta['verification_effective'] ) {
			$items[] = self::item(
				'warning',
				'verification_expired',
				$slug,
				$rel,
				sprintf( 'Verification expired on %s.', '' !== $meta['verification']['expiresAt'] ? $meta['verification']['expiresAt'] : 'an earlier date' )
			);
		}

		$owner = isset( $page['owner'] ) ? trim( (string) $page['owner'] ) : '';
		if ( '' === $owner ) {
			$owner = trim( (string) $meta['owner'] );
		}
		if ( '' === $owner ) {
			/**
			 * Filters the default page owner used when a page has no frontmatter owner.
			 *
			 * The indexer also applies this filter, so a value returned here is stored
			 * on the manifest entry and reflected in audit/ownership surfaces too.
			 *
			 * @since 0.15.0
			 *
			 * @param string $owner Default owner (empty string).
			 * @param string $slug  Page slug.
			 * @param string $rel   Page relative path.
			 */
			$owner = trim( (string) apply_filters( 'nvoos_docs_hub_default_owner', '', $slug, $rel ) );
		}
		if ( '' === $owner ) {
			$items[] = self::item( 'warning', 'missing_owner', $slug, $rel, 'Page has no owner.' );
		}

		$interval = null !== $meta['review_interval_days'] ? (int) $meta['review_interval_days'] : (int) $default_interval;
		if ( $interval > 0 && is_readable( $page['path'] ) ) {
			$mtime = filemtime( $page['path'] );
			if ( false !== $mtime && ( time() - $mtime ) > ( $interval * DAY_IN_SECONDS ) ) {
				$items[] = self::item(
					'warning',
					'stale_page',
					$slug,
					$rel,
					sprintf( 'Page has not been modified in %d days (review interval: %d days).', (int) floor( ( time() - $mtime ) / DAY_IN_SECONDS ), $interval )
				);
			}
		}

		/**
		 * Filters the word-count limit before a `page_too_long` warning is emitted.
		 *
		 * Return 0 to disable the length check for a page.
		 *
		 * @since 0.15.0
		 *
		 * @param int    $max_words Word limit (default self::MAX_WORDS).
		 * @param string $slug      Page slug.
		 * @param string $rel       Page relative path.
		 */
		$max_words = (int) apply_filters( 'nvoos_docs_hub_lint_max_words', self::MAX_WORDS, $slug, $rel );
		if ( $max_words > 0 ) {
			$words = self::word_count( $body );
			if ( $words > $max_words ) {
				$items[] = self::item(
					'warning',
					'page_too_long',
					$slug,
					$rel,
					sprintf( 'Page has %d words (limit: %d).', $words, $max_words )
				);
			}
		}

		return $items;
	}

	/**
	 * Scan Markdown structure: headings, fences, images and in-page anchors.
	 *
	 * @since 0.6.0
	 *
	 * @param string $markdown Markdown body (frontmatter removed).
	 * @return array
	 */
	private static function scan_markdown( $markdown ) {
		$lines            = preg_split( '/\r?\n/', (string) $markdown );
		$lines            = is_array( $lines ) ? $lines : array( (string) $markdown );
		$h1_count         = 0;
		$hierarchy_skips  = array();
		$unlabeled_fences = 0;
		$images_missing   = 0;
		$image_srcs       = array();
		$headings         = array();
		$anchors          = array();
		$anchor_links     = array();
		$seen_anchors     = array();
		$in_fence         = false;
		$fence_char       = '';
		$fence_len        = 0;
		$prev_level       = null;

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );

			// Fence handling.
			if ( preg_match( '/^(`{3,}|~{3,})(.*)$/', $trimmed, $m ) ) {
				$delim     = $m[1];
				$rest      = trim( $m[2] );
				$first     = $delim[0];
				$delim_len = strlen( $delim );

				if ( ! $in_fence ) {
					$in_fence   = true;
					$fence_char = $first;
					$fence_len  = $delim_len;
					if ( '' === $rest ) {
						++$unlabeled_fences;
					}
					continue;
				}

				if ( $first === $fence_char && $delim_len >= $fence_len && '' === $rest ) {
					$in_fence = false;
					continue;
				}
			}

			if ( $in_fence ) {
				continue;
			}

			// Headings.
			if ( preg_match( '/^(#{1,6})\s+(.+)$/', $trimmed, $hm ) ) {
				$level = strlen( $hm[1] );
				if ( 1 === $level ) {
					++$h1_count;
				}
				if ( null !== $prev_level && $level > $prev_level + 1 ) {
					$hierarchy_skips[] = array(
						'from' => $prev_level,
						'to'   => $level,
					);
				}
				$prev_level = $level;

				$text   = self::strip_inline( $hm[2] );
				$anchor = self::slugify( $text );
				if ( isset( $seen_anchors[ $anchor ] ) ) {
					++$seen_anchors[ $anchor ];
					$anchor = $anchor . '-' . $seen_anchors[ $anchor ];
				} else {
					$seen_anchors[ $anchor ] = 0;
				}
				$headings[] = $text;
				$anchors[]  = $anchor;
			}

			// Ignore inline code spans when detecting images so prose that
			// mentions `<img>` or markdown image syntax is not flagged.
			$line_no_inline_code = (string) preg_replace( '/``[^`]*``|`[^`]*`/', '', (string) $line );

			// Markdown images without alt text.
			if ( preg_match_all( '/!\[\s*\]\([^)]*\)/', $line_no_inline_code, $im ) ) {
				$images_missing += count( $im[0] );
			}
			// Raw HTML images without alt.
			if ( preg_match_all( '/<img\b(?![^>]*\balt\s*=)[^>]*>/i', $line_no_inline_code, $html_imgs ) ) {
				$images_missing += count( $html_imgs[0] );
			}

			// Collect image sources for asset checks (Markdown + raw HTML).
			if ( preg_match_all( '/!\[[^\]]*\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $line_no_inline_code, $ms ) ) {
				foreach ( $ms[1] as $src ) {
					if ( count( $image_srcs ) < 50 ) {
						$image_srcs[] = $src;
					}
				}
			}
			if ( preg_match_all( '/<img\b[^>]*\bsrc\s*=\s*["\']([^"\']+)["\'][^>]*>/i', $line_no_inline_code, $hs ) ) {
				foreach ( $hs[1] as $src ) {
					if ( count( $image_srcs ) < 50 ) {
						$image_srcs[] = $src;
					}
				}
			}

			// In-page anchor links (skip `#/` route links). Runs on the line
			// with inline code removed so prose examples such as `](#...)`
			// are not treated as real links.
			if ( preg_match_all( '/\]\(#(?!\/)([^)\s]+)\)/', $line_no_inline_code, $am ) ) {
				foreach ( $am[1] as $linked ) {
					$anchor_links[] = rawurldecode( $linked );
				}
			}
		}

		$broken_anchors = array();
		foreach ( array_unique( $anchor_links ) as $anchor ) {
			if ( ! in_array( $anchor, $anchors, true ) ) {
				$broken_anchors[] = $anchor;
			}
		}

		return array(
			'h1_count'           => $h1_count,
			'hierarchy_skips'    => $hierarchy_skips,
			'unlabeled_fences'   => $unlabeled_fences,
			'images_missing_alt' => $images_missing,
			'image_srcs'         => $image_srcs,
			'broken_anchors'     => $broken_anchors,
			'headings'           => $headings,
			'anchors'            => $anchors,
		);
	}

	/**
	 * Check content-relative image references against the asset allowlist
	 * and (for pages inside the uploads content root, or editor linting where
	 * the path is empty) the files on disk.
	 *
	 * @since 0.12.0
	 *
	 * @param string[] $srcs        Image sources found in the page.
	 * @param string   $slug        Page slug.
	 * @param string   $rel         Page relative path (for lint items).
	 * @param string   $page_rel    Page relative path (for resolving assets).
	 * @param string   $page_path   Absolute page path ('' when linting unsaved content).
	 * @return array Lint items.
	 */
	private static function lint_assets( $srcs, $slug, $rel, $page_rel, $page_path ) {
		$items = array();
		if ( ! is_array( $srcs ) || empty( $srcs ) ) {
			return $items;
		}

		$allowed = array( 'png', 'jpg', 'jpeg', 'webp', 'gif', 'avif' );
		if ( class_exists( 'NV_oOS_Docs_Hub_Media' ) ) {
			$allowed = NV_oOS_Docs_Hub_Media::allowed_extensions();
		}

		$root = '';
		if ( class_exists( 'NV_oOS_Docs_Hub_Writer' ) ) {
			$root = NV_oOS_Docs_Hub_Writer::allowed_root();
		}

		// Disk checks only run for pages inside the uploads content root (or
		// unsaved editor content), so repo docs never produce false positives.
		$check_disk = '' !== $root;
		if ( $check_disk && '' !== (string) $page_path ) {
			$real_page  = is_readable( $page_path ) ? realpath( $page_path ) : false;
			$check_disk = false !== $real_page && 0 === strpos( $real_page, rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR );
		}

		$max_bytes = 5242880;
		if ( class_exists( 'NV_oOS_Docs_Hub_Media' ) ) {
			$max_bytes = NV_oOS_Docs_Hub_Media::max_bytes();
		}

		$dir = dirname( (string) $page_rel );
		if ( '.' === $dir || '/' === $dir ) {
			$dir = '';
		}

		$seen    = array();
		$checked = 0;
		foreach ( $srcs as $src ) {
			if ( ++$checked > 20 ) {
				break;
			}
			$src = rawurldecode( trim( (string) $src ) );
			if ( '' === $src || isset( $seen[ $src ] ) ) {
				continue;
			}
			$seen[ $src ] = true;

			// Absolute, protocol-relative, data: and site-root URLs are not content-relative assets.
			if ( '#' === substr( $src, 0, 1 ) || '/' === substr( $src, 0, 1 ) || preg_match( '/^[a-z][a-z0-9+\-.]*:/i', $src ) ) {
				continue;
			}

			$path = (string) preg_replace( '/[?#].*$/', '', $src );
			$ext  = strtolower( (string) pathinfo( $path, PATHINFO_EXTENSION ) );
			if ( '' === $ext ) {
				continue;
			}
			if ( ! in_array( $ext, $allowed, true ) ) {
				$items[] = self::item(
					'warning',
					'unsupported_asset',
					$slug,
					$rel,
					sprintf( 'Image "%1$s" uses an unsupported file type (allowed: %2$s).', $src, implode( ', ', $allowed ) )
				);
				continue;
			}

			if ( ! $check_disk ) {
				continue;
			}

			$segments = array();
			foreach ( explode( '/', '' !== $dir ? $dir . '/' . $path : $path ) as $segment ) {
				if ( '' === $segment || '.' === $segment ) {
					continue;
				}
				if ( '..' === $segment ) {
					array_pop( $segments );
					continue;
				}
				$segments[] = $segment;
			}
			if ( empty( $segments ) ) {
				continue;
			}

			$candidate = $root . DIRECTORY_SEPARATOR . implode( DIRECTORY_SEPARATOR, $segments );
			if ( ! is_file( $candidate ) ) {
				$items[] = self::item(
					'warning',
					'missing_asset',
					$slug,
					$rel,
					sprintf( 'Image "%s" was not found in the docs content folder.', $src )
				);
				continue;
			}

			$size = (int) filesize( $candidate );
			if ( $size > $max_bytes ) {
				$items[] = self::item(
					'warning',
					'oversized_asset',
					$slug,
					$rel,
					sprintf(
						'Image "%1$s" is %2$s KB (limit: %3$s KB).',
						$src,
						number_format_i18n( (int) round( $size / 1024 ) ),
						number_format_i18n( (int) round( $max_bytes / 1024 ) )
					)
				);
			}
		}

		return $items;
	}

	/**
	 * Resolve the page description: manifest-derived, frontmatter, or excerpt.
	 *
	 * Mirrors NV_oOS_Docs_Hub_Indexer::derive_description() so lint agrees with
	 * the description shown on cards, search results and SEO tags.
	 *
	 * @since 0.15.0
	 *
	 * @param array  $page Page data (may carry the manifest `description`).
	 * @param array  $meta Normalized frontmatter metadata.
	 * @param string $body Page body (frontmatter removed).
	 * @return string Resolved description, or '' when none can be found.
	 */
	private static function resolve_description( $page, $meta, $body ) {
		if ( isset( $page['description'] ) && '' !== trim( (string) $page['description'] ) ) {
			return trim( (string) $page['description'] );
		}

		if ( '' !== trim( (string) $meta['description'] ) ) {
			return trim( (string) $meta['description'] );
		}

		$paragraphs = preg_split( '/\r?\n[ \t]*\r?\n/', (string) $body );
		if ( ! is_array( $paragraphs ) ) {
			$paragraphs = array( (string) $body );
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
			$plain = self::strip_inline( (string) $plain );
			$plain = preg_replace( '/\s+/', ' ', (string) $plain );
			$plain = trim( (string) $plain );
			if ( '' !== $plain ) {
				return $plain;
			}
		}

		return '';
	}

	/**
	 * Strip inline Markdown syntax for heading text (mirror of indexer helper).
	 *
	 * @since 0.6.0
	 *
	 * @param string $text Raw heading text.
	 * @return string
	 */
	private static function strip_inline( $text ) {
		$text = preg_replace( '/!?\[([^\]]*)\]\([^)]*\)/', '$1', (string) $text );
		$text = preg_replace( '/\[([^\]]*)\]\[[^\]]*\]/', '$1', (string) $text );
		$text = preg_replace( '/\*{3}(.+?)\*{3}/s', '$1', (string) $text );
		$text = preg_replace( '/_{3}(.+?)_{3}/s', '$1', (string) $text );
		$text = preg_replace( '/\*{2}(.+?)\*{2}/s', '$1', (string) $text );
		$text = preg_replace( '/_{2}(.+?)_{2}/s', '$1', (string) $text );
		$text = preg_replace( '/`([^`]+)`/', '$1', (string) $text );
		$text = wp_strip_all_tags( (string) $text );
		return trim( (string) $text );
	}

	/**
	 * Slugify heading text the same way github-slugger does.
	 *
	 * @since 0.6.0
	 *
	 * @param string $text Heading text.
	 * @return string
	 */
	private static function slugify( $text ) {
		$slug = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) $text, 'UTF-8' ) : strtolower( (string) $text );
		$slug = preg_replace( '/[^\p{L}\p{N}_\- ]/u', '', $slug );
		$slug = preg_replace( '/ /', '-', (string) $slug );
		return (string) $slug;
	}

	/**
	 * Count words in plain text.
	 *
	 * @since 0.6.0
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function word_count( $text ) {
		$plain = wp_strip_all_tags( (string) $text );
		$plain = html_entity_decode( $plain, ENT_QUOTES, 'UTF-8' );
		$words = preg_split( '/\s+/u', trim( $plain ), -1, PREG_SPLIT_NO_EMPTY );
		return is_array( $words ) ? count( $words ) : 0;
	}

	/**
	 * Build a lint item.
	 *
	 * @since 0.6.0
	 *
	 * @param string $level         error|warning.
	 * @param string $code          Rule code.
	 * @param string $slug          Page slug.
	 * @param string $relative_path Relative file path.
	 * @param string $message       Human-readable message.
	 * @return array
	 */
	private static function item( $level, $code, $slug, $relative_path, $message ) {
		return array(
			'level'         => $level,
			'code'          => $code,
			'slug'          => (string) $slug,
			'relative_path' => (string) $relative_path,
			'message'       => (string) $message,
		);
	}
}
