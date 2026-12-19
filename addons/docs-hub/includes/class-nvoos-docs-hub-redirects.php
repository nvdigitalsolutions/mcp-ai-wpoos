<?php
/**
 * NV oOS Docs Hub — Redirects (frontmatter aliases + rename history).
 *
 * Resolves old page slugs to their current slug using two sources:
 *
 *  a) Frontmatter `aliases` (and the legacy `redirect_from` key merged into
 *     `aliases` by the indexer) attached to each page's manifest entry.
 *  b) Automatic rename history recorded during rebuilds: when the same
 *     source file (source + relative path) changed slug, the old slug is
 *     stored in `slug-history.json` (last 200 entries) and 301-redirects to
 *     the new slug.
 *
 * Resolution never loops (max 2 hops, visited-set guard) and never redirects
 * to a slug that does not exist in the current manifest. Callers apply the
 * visibility check on the resolved target.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redirect map builder and resolver.
 *
 * @since 0.10.0
 */
class NV_oOS_Docs_Hub_Redirects {

	/**
	 * Maximum number of historical rename entries kept.
	 *
	 * @var int
	 */
	const HISTORY_LIMIT = 200;

	/**
	 * Maximum redirect hops followed.
	 *
	 * @var int
	 */
	const MAX_HOPS = 2;

	/**
	 * Normalise a slug/alias value into a canonical page slug.
	 *
	 * Strips whitespace, leading/trailing slashes, a `.md` suffix, a leading
	 * legacy `docs/` prefix and the configured route base prefix; lowercases.
	 * Returns '' for values that are not valid slugs.
	 *
	 * @since 0.10.0
	 *
	 * @param string $value Raw alias/slug.
	 * @return string
	 */
	public static function normalize_slug( $value ) {
		$slug = strtolower( trim( (string) $value ) );
		$slug = trim( $slug, '/' );
		if ( preg_match( '/\.md$/i', $slug ) ) {
			$slug = substr( $slug, 0, -3 );
		}
		if ( 0 === strpos( $slug, 'docs/' ) ) {
			$slug = substr( $slug, 5 );
		}
		$base = class_exists( 'NV_oOS_Docs_Hub_Llms' ) ? NV_oOS_Docs_Hub_Llms::route_base() : 'docs';
		if ( '' !== $base && 0 === strpos( $slug, $base . '/' ) ) {
			$slug = substr( $slug, strlen( $base ) + 1 );
		}
		$slug = trim( $slug, '/' );
		return preg_match( '/^[a-z0-9_\-\/]{1,200}$/', $slug ) ? $slug : '';
	}

	/**
	 * Build the alias → current slug map from a manifest.
	 *
	 * Existing page slugs always win over aliases; the first page claiming an
	 * alias wins when duplicates exist.
	 *
	 * @since 0.10.0
	 *
	 * @param array $manifest Manifest array.
	 * @return array<string,string>
	 */
	public static function alias_map( $manifest ) {
		$map      = array();
		$slug_map = is_array( $manifest ) && isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] )
			? $manifest['slug_map']
			: array();

		foreach ( $slug_map as $slug => $entry ) {
			$slug = (string) $slug;
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$aliases = array();
			if ( ! empty( $entry['aliases'] ) && is_array( $entry['aliases'] ) ) {
				$aliases = array_merge( $aliases, $entry['aliases'] );
			}
			if ( ! empty( $entry['frontmatter'] ) && is_array( $entry['frontmatter'] ) ) {
				if ( ! empty( $entry['frontmatter']['aliases'] ) && is_array( $entry['frontmatter']['aliases'] ) ) {
					$aliases = array_merge( $aliases, $entry['frontmatter']['aliases'] );
				}
				if ( ! empty( $entry['frontmatter']['redirect_from'] ) && is_array( $entry['frontmatter']['redirect_from'] ) ) {
					$aliases = array_merge( $aliases, $entry['frontmatter']['redirect_from'] );
				}
			}

			foreach ( $aliases as $alias ) {
				if ( ! is_string( $alias ) && ! is_numeric( $alias ) ) {
					continue;
				}
				$norm = self::normalize_slug( (string) $alias );
				if ( '' === $norm || $norm === $slug || isset( $slug_map[ $norm ] ) || isset( $map[ $norm ] ) ) {
					continue;
				}
				$map[ $norm ] = $slug;
			}
		}

		return $map;
	}

	/**
	 * Read the persisted rename history.
	 *
	 * @since 0.10.0
	 *
	 * @return array<string,string>
	 */
	public static function history() {
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
			return array();
		}
		$cache = new NV_oOS_Docs_Hub_Cache();
		return $cache->get_slug_history();
	}

	/**
	 * Resolve a slug against the live manifest.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug Requested slug.
	 * @return string|null Target slug when a redirect is needed, or null.
	 */
	public static function resolve( $slug ) {
		$slug = self::normalize_slug( (string) $slug );
		if ( '' === $slug || ! class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
			return null;
		}
		$cache    = new NV_oOS_Docs_Hub_Cache();
		$manifest = $cache->get_manifest();
		if ( ! is_array( $manifest ) ) {
			return null;
		}
		return self::resolve_from_manifest( $slug, $manifest );
	}

	/**
	 * Resolve a slug against a given manifest.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug     Requested slug.
	 * @param array  $manifest Manifest array.
	 * @return string|null Target slug when a redirect is needed, or null.
	 */
	public static function resolve_from_manifest( $slug, $manifest ) {
		if ( ! is_array( $manifest ) || empty( $manifest['slug_map'] ) || ! is_array( $manifest['slug_map'] ) ) {
			return null;
		}
		$slug_map = $manifest['slug_map'];
		$slug     = self::normalize_slug( (string) $slug );
		if ( '' === $slug || isset( $slug_map[ $slug ] ) ) {
			return null;
		}

		$alias   = self::alias_map( $manifest );
		$history = self::history();
		return self::resolve_with_maps( $slug, $slug_map, $alias, $history );
	}

	/**
	 * Follow redirect mappings with loop protection and bounded hops.
	 *
	 * @since 0.10.0
	 *
	 * @param string $slug     Start slug.
	 * @param array  $slug_map Current manifest slug map.
	 * @param array  $alias    Alias map.
	 * @param array  $history  Rename history map.
	 * @return string|null
	 */
	private static function resolve_with_maps( $slug, $slug_map, $alias, $history ) {
		$visited = array( $slug => true );
		$current = $slug;
		$hops    = 0;

		while ( $hops <= self::MAX_HOPS ) {
			$next = isset( $alias[ $current ] ) ? (string) $alias[ $current ] : '';
			if ( '' === $next && isset( $history[ $current ] ) ) {
				$next = (string) $history[ $current ];
			}
			if ( '' === $next ) {
				return null;
			}
			$next = self::normalize_slug( $next );
			if ( '' === $next || isset( $visited[ $next ] ) ) {
				return null;
			}
			if ( isset( $slug_map[ $next ] ) ) {
				return $next;
			}
			$visited[ $next ] = true;
			$current          = $next;
			++$hops;
		}

		return null;
	}

	/**
	 * Record slug renames between two manifests.
	 *
	 * Pages are matched by stable identity (source + relative path); when the
	 * slug changed, old → new is appended to the persisted history.
	 *
	 * @since 0.10.0
	 *
	 * @param array $previous_manifest Manifest from before the rebuild.
	 * @param array $new_manifest      Manifest from after the rebuild.
	 * @return void
	 */
	public static function record_history( $previous_manifest, $new_manifest ) {
		if ( ! is_array( $new_manifest ) || empty( $new_manifest['slug_map'] ) || ! is_array( $new_manifest['slug_map'] ) ) {
			return;
		}

		$prev_map = is_array( $previous_manifest ) && isset( $previous_manifest['slug_map'] ) && is_array( $previous_manifest['slug_map'] )
			? $previous_manifest['slug_map']
			: array();

		$prev_by_identity = array();
		foreach ( $prev_map as $old_slug => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$identity = self::identity( $entry );
			if ( '' !== $identity ) {
				$prev_by_identity[ $identity ] = (string) $old_slug;
			}
		}

		$updates = array();
		foreach ( $new_manifest['slug_map'] as $new_slug => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$identity = self::identity( $entry );
			if ( '' === $identity || ! isset( $prev_by_identity[ $identity ] ) ) {
				continue;
			}
			$old_slug = $prev_by_identity[ $identity ];
			if ( $old_slug !== (string) $new_slug ) {
				$updates[ $old_slug ] = (string) $new_slug;
			}
		}

		if ( empty( $updates ) ) {
			return;
		}

		$history = self::history();
		foreach ( $updates as $from => $to ) {
			// Move updated entries to the end so pruning keeps the newest.
			unset( $history[ $from ] );
			$history[ $from ] = $to;
		}
		if ( count( $history ) > self::HISTORY_LIMIT ) {
			$history = array_slice( $history, -self::HISTORY_LIMIT, null, true );
		}

		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_slug_history( $history );
	}

	/**
	 * Full resolvable redirect map (for CLI listing / diagnostics).
	 *
	 * @since 0.10.0
	 *
	 * @param array|null $manifest Optional manifest (defaults to live cache).
	 * @return array<string,string> Source slug → resolved target slug.
	 */
	public static function build_map( $manifest = null ) {
		if ( null === $manifest ) {
			if ( ! class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
				return array();
			}
			$cache    = new NV_oOS_Docs_Hub_Cache();
			$manifest = $cache->get_manifest();
		}
		if ( ! is_array( $manifest ) || empty( $manifest['slug_map'] ) || ! is_array( $manifest['slug_map'] ) ) {
			return array();
		}

		$slug_map = $manifest['slug_map'];
		$alias    = self::alias_map( $manifest );
		$history  = self::history();
		$sources  = array_unique( array_merge( array_keys( $history ), array_keys( $alias ) ) );
		$map      = array();

		foreach ( $sources as $from ) {
			$from = (string) $from;
			if ( isset( $slug_map[ $from ] ) ) {
				continue;
			}
			$target = self::resolve_with_maps( $from, $slug_map, $alias, $history );
			if ( null !== $target ) {
				$map[ $from ] = $target;
			}
		}

		return $map;
	}

	/**
	 * Build a 301 redirect response array.
	 *
	 * @since 0.10.0
	 *
	 * @param string $location     Absolute target URL.
	 * @param int    $status       HTTP status (default 301).
	 * @param string $query_string Query string to preserve (without leading ?).
	 * @return array{status:int, headers:array<string,string>, body:string}
	 */
	public static function redirect_response( $location, $status = 301, $query_string = '' ) {
		$location = (string) $location;
		$query    = ltrim( (string) $query_string, '?' );
		if ( '' !== $query ) {
			$location .= ( false === strpos( $location, '?' ) ? '?' : '&' ) . $query;
		}

		$cache_control = 'public, max-age=300';
		if ( class_exists( 'NV_oOS_Docs_Hub_Visibility' ) && 'public' !== NV_oOS_Docs_Hub_Visibility::signature() ) {
			$cache_control = 'private, no-store';
		}

		return array(
			'status'  => (int) $status,
			'headers' => array(
				'Location'               => $location,
				'Cache-Control'          => $cache_control,
				'X-Content-Type-Options' => 'nosniff',
			),
			'body'    => '',
		);
	}

	/**
	 * Stable identity for a slug-map entry (source + relative path).
	 *
	 * @since 0.10.0
	 *
	 * @param array $entry Slug-map entry.
	 * @return string
	 */
	private static function identity( $entry ) {
		$path = isset( $entry['relative_path'] ) ? (string) $entry['relative_path'] : '';
		if ( '' === $path ) {
			return '';
		}
		$source = isset( $entry['source'] ) ? (string) $entry['source'] : '';
		return $source . '|' . $path;
	}
}
