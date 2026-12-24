<?php
/**
 * Detect malformed inline HTML and broken block comments in Gutenberg content.
 *
 * A post pasted from an external editor (or generated) can land in
 * `wp_posts.post_content` with stray inline closers dropped mid-sentence
 * (`</strong>`, `</em>`, `</li>`, `</p>`) and sometimes inside block comments
 * (`<!-- wp:</em>paragraph -->`, `<!--</strong> /wp:list -->`,
 * `<ul class="wp-block-list</strong>">`). The browser repairs the tree at
 * render time, so the frontend can look almost fine — but the block editor
 * shows "unexpected content" and `parse_blocks()` returns freeform blocks.
 *
 * Two entry points:
 *
 *  1. Standalone — scan HTML files or a `wp db export` .sql dump:
 *       php bin/check-content-html.php path/to/post.html [more.html ...]
 *       php bin/check-content-html.php --sql=export.sql
 *
 *  2. In WordPress (WP-CLI eval-file) — scan posts/pages of the current site:
 *       wp --allow-root eval-file bin/check-content-html.php
 *       wp --allow-root eval-file bin/check-content-html.php -- --post-type=post
 *
 * Exit code: 0 when clean, 1 when any finding is present.
 *
 * Detection is informational only — it never writes. The repair itself is a
 * separate, anchor-asserted `wp eval-file` pass (see the site-ops runbook).
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.PHP.DevelopmentFunctions, WordPress.Security.EscapeOutput -- CLI utility.

/**
 * Build the signature list of known malformed sequences.
 *
 * @return array<string,string> label => PCRE pattern.
 */
function wp_mcp_ai_bad_html_signatures() {
	return array(
		'</</p>p>'                  => '/<\/<\/p>p>/',
		'</p>p>'                    => '/<\/p>p>/',
		// Note: `</em></em>` is NOT listed as a signature on its own — it is
		// valid nested emphasis (`<em><em>...</em></em>`). Genuine corruption
		// shows up as an unbalanced <em>/</em> pair count below.
		'</strong</em>>'            => '/<\/strong<\/em>>/',
		'<ul class="wp-block-list</strong>' => '/<ul class="wp-block-list<\/strong>/',
		'<!-- wp:</em>paragraph -->' => '/<!-- wp:<\/em>/',
		'<!--</strong> /wp:list -->' => '/<!--<\/strong>/',
		'wp-block-head</p>ing'      => '/wp-block-head<\/p>ing/',
		'</</p>ul>'                 => '/<\/<\/p>ul>/',
	);
}

/**
 * Count opened/closing pairs for an HTML tag, attribute-aware.
 *
 * @param string $html HTML.
 * @param string $tag  Tag name.
 * @return array{open:int,close:int}
 */
function wp_mcp_ai_tag_pair_counts( $html, $tag ) {
	$open  = preg_match_all( '/<' . preg_quote( $tag, '/' ) . '(?:\s[^>]*)?>/i', $html );
	$close = preg_match_all( '/<\/' . preg_quote( $tag, '/' ) . '>/i', $html );
	return array( 'open' => $open, 'close' => $close );
}

/**
 * Analyse a single HTML content string.
 *
 * @param string $html Content string.
 * @return array{signatures:array<string,int>, unbalanced:array<string,string>}
 */
function wp_mcp_ai_analyse_content_html( $html ) {
	$signatures = array();
	foreach ( wp_mcp_ai_bad_html_signatures() as $label => $re ) {
		$n = preg_match_all( $re, $html );
		if ( $n > 0 ) {
			$signatures[ $label ] = $n;
		}
	}

	$unbalanced = array();
	foreach ( array( 'p', 'li', 'em', 'strong' ) as $tag ) {
		$c = wp_mcp_ai_tag_pair_counts( $html, $tag );
		if ( $c['open'] !== $c['close'] ) {
			$unbalanced[ $tag ] = $c['open'] . '/' . $c['close'];
		}
	}

	return array(
		'signatures' => $signatures,
		'unbalanced' => $unbalanced,
	);
}

/**
 * Render one analysis result line.
 *
 * @param string $label Context (file path or "ID title").
 * @param array  $r     Result from wp_mcp_ai_analyse_content_html().
 * @return bool True when a finding exists.
 */
function wp_mcp_ai_print_content_html_result( $label, $r ) {
	$parts = array();
	if ( ! empty( $r['signatures'] ) ) {
		foreach ( $r['signatures'] as $sig => $n ) {
			$parts[] = "$sig x$n";
		}
	}
	if ( ! empty( $r['unbalanced'] ) ) {
		foreach ( $r['unbalanced'] as $tag => $counts ) {
			$parts[] = "<$tag> $counts";
		}
	}
	if ( empty( $parts ) ) {
		return false;
	}
	echo $label . '  ->  ' . implode( ', ', $parts ) . "\n";
	return true;
}

/**
 * Scan rows of (id, title, content) — used for WP posts and SQL dumps.
 *
 * @param iterable $rows     Rows of objects/arrays with id/title/content keys.
 * @param bool     $is_post  True if labels should say post/page.
 * @return int Number of findings.
 */
function wp_mcp_ai_scan_content_rows( $rows, $is_post ) {
	$hits = 0;
	foreach ( $rows as $row ) {
		$id      = $row->id ?? ( $row['id'] ?? '' );
		$title   = $row->title ?? ( $row['title'] ?? '' );
		$content = $row->content ?? ( $row['content'] ?? '' );
		if ( '' === trim( (string) $content ) ) {
			continue;
		}
		$label = $is_post
			? ( is_string( $id ) && '' !== $id ? "post $id" : 'post' ) . ' "' . $title . '"'
			: $id;
		if ( wp_mcp_ai_print_content_html_result( $label, wp_mcp_ai_analyse_content_html( $content ) ) ) {
			$hits++;
		}
	}
	return $hits;
}

/**
 * Parse a SQL dump for wp_posts rows and scan their post_content.
 *
 * @param string $path SQL dump path.
 * @return int Findings count.
 */
function wp_mcp_ai_scan_sql_dump( $path ) {
	$sql = file_get_contents( $path );
	if ( false === $sql ) {
		fwrite( STDERR, "Cannot read $path\n" );
		return 1;
	}

	// Match INSERT INTO <prefix>posts (ID, post_author, post_date, post_date_gmt,
	// post_content, post_title, ...) VALUES (...),(...);
	$hits = 0;
	$re   = '/INSERT INTO `[a-z0-9_]*posts` \([^)]*\) VALUES\s*(.*?);\s*(?:\r?\n|$)/is';
	if ( ! preg_match_all( $re, $sql, $m, PREG_SET_ORDER ) ) {
		echo "No wp_posts INSERT statements found in $path\n";
		return 0;
	}
	foreach ( $m as $stmt ) {
		$values = $stmt[1];
		// Split top-level tuples.
		$tuple_re = '/\(((?:[^()\\\\]|\\\\.|\((?:[^()\\\\]|\\\\.)*\))*)\)/';
		if ( ! preg_match_all( $tuple_re, $values, $tm ) ) {
			continue;
		}
		foreach ( $tm[1] as $tuple ) {
			// Columns: 1=ID, 4=post_content, 5=post_title (0-indexed within tuple).
			$cols = preg_split( '/,(?=\s*\'|\s*"|\s*NULL|\s*-?\d)/', $tuple );
			if ( count( $cols ) < 6 ) {
				continue;
			}
			$id      = trim( $cols[0] );
			$content = trim( $cols[4] );
			$title   = trim( $cols[5] );
			// Unquote SQL string literals.
			$unquote = function ( $s ) {
				$s = trim( $s );
				if ( "'" === substr( $s, 0, 1 ) && "'" === substr( $s, -1 ) ) {
					$s = substr( $s, 1, -1 );
					$s = str_replace( array( "\\'", '\\\\', '\\n', '\\r', '\\0' ), array( "'", "\\", "\n", "\r", '' ), $s );
				}
				return $s;
			};
			$content = $unquote( $content );
			$title   = $unquote( $title );
			if ( '' === trim( $content ) ) {
				continue;
			}
			$label = "post $id \"$title\"";
			if ( wp_mcp_ai_print_content_html_result( $label, wp_mcp_ai_analyse_content_html( $content ) ) ) {
				$hits++;
			}
		}
	}
	return $hits;
}

// ---------------------------------------------------------------------------
// Entry points
// ---------------------------------------------------------------------------

$argv_local = $_SERVER['argv'] ?? array();

// WordPress context (WP-CLI eval-file): POST_TYPE global or --post-type arg.
if ( defined( 'ABSPATH' ) && function_exists( 'get_posts' ) ) {
	$post_type = array( 'post', 'page' );
	foreach ( $argv_local as $arg ) {
		if ( preg_match( '/^--post-type=(.+)$/', $arg, $am ) ) {
			$post_type = array_map( 'trim', explode( ',', $am[1] ) );
		}
	}
	$ids = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
			'posts_per_page' => 500,
			'fields'         => 'ids',
		)
	);
	$rows = array();
	foreach ( $ids as $pid ) {
		$p      = get_post( $pid );
		$rows[] = (object) array(
			'id'      => $pid,
			'title'   => get_the_title( $pid ),
			'content' => $p ? $p->post_content : '',
		);
	}
	$hits = wp_mcp_ai_scan_content_rows( $rows, false );
	echo $hits > 0 ? "FOUND: $hits post(s) with malformed HTML/block comments.\n" : "CLEAN — no malformed HTML across " . count( $ids ) . " posts/pages.\n";
	exit( $hits > 0 ? 1 : 0 );
}

// Standalone: --sql=<dump> or file arguments.
$sql_path = null;
$files    = array();
foreach ( array_slice( $argv_local, 1 ) as $arg ) {
	if ( 0 === strpos( $arg, '--sql=' ) ) {
		$sql_path = substr( $arg, 6 );
	} elseif ( 0 !== strpos( $arg, '--' ) ) {
		$files[] = $arg;
	}
}

$hits = 0;
if ( $sql_path ) {
	$hits += wp_mcp_ai_scan_sql_dump( $sql_path );
}
foreach ( $files as $file ) {
	if ( ! is_file( $file ) ) {
		echo "SKIP (missing): $file\n";
		continue;
	}
	if ( wp_mcp_ai_print_content_html_result( $file, wp_mcp_ai_analyse_content_html( file_get_contents( $file ) ) ) ) {
		$hits++;
	}
}

if ( empty( $sql_path ) && empty( $files ) ) {
	echo "Usage: php bin/check-content-html.php <file> [<file> ...]\n";
	echo "       php bin/check-content-html.php --sql=export.sql\n";
	echo "       (or run as: wp --allow-root eval-file bin/check-content-html.php)\n";
	exit( 0 );
}

echo $hits > 0 ? "FOUND: $hits item(s) with malformed HTML/block comments.\n" : "CLEAN — no malformed HTML found.\n";
exit( $hits > 0 ? 1 : 0 );
