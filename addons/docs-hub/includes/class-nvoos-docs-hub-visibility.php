<?php
/**
 * NV oOS Docs Hub — Visibility service.
 *
 * Computes the principal group set, per-entry visibility signatures, cache
 * header policy and the shared read filter used by every surface (manifest,
 * page, search, sitemap, and later llms.txt/Markdown/MCP/assistant/HTML).
 *
 * Default group mapping:
 *   - guest: []
 *   - logged-in: ['logged-in'] + role slugs (+ 'admin' when the user has
 *     manage_options)
 *
 * Filterable via `nvoos_docs_hub_user_groups` (capped at 50 groups).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Visibility, audience and cache-signature helpers.
 *
 * @since 0.6.0
 */
class NV_oOS_Docs_Hub_Visibility {

	/**
	 * Signature for public (unauthenticated/ungrouped) requests.
	 *
	 * @var string
	 */
	const SIGNATURE_PUBLIC = 'public';

	/**
	 * Signature for logged-in requests with no extra groups.
	 *
	 * @var string
	 */
	const SIGNATURE_AUTH = 'auth';

	/**
	 * Maximum number of groups returned for a principal.
	 *
	 * @var int
	 */
	const MAX_GROUPS = 50;

	/**
	 * Capability required to see draft content and raw audience metadata.
	 *
	 * Filterable via `nvoos_docs_hub_editor_capability`. Defaults to
	 * `manage_options` in Phase 0; Phase 6 introduces `nvoos_docs_edit`.
	 *
	 * @since 0.6.0
	 *
	 * @return string
	 */
	public static function editor_capability() {
		/**
		 * Filter the capability required to edit drafts / see audience metadata.
		 *
		 * @since 0.6.0
		 *
		 * @param string $capability Capability name. Default 'manage_options'.
		 */
		return (string) apply_filters( 'nvoos_docs_hub_editor_capability', 'manage_options' );
	}

	/**
	 * Whether the current user is an admin (sees every page, including .context).
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function is_admin() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Whether the current user may see draft content.
	 *
	 * @since 0.6.0
	 *
	 * @return bool
	 */
	public static function is_editor() {
		$capability = self::editor_capability();
		if ( '' === $capability ) {
			return false;
		}
		return current_user_can( $capability );
	}

	/**
	 * Return the current principal's group set.
	 *
	 * @since 0.6.0
	 *
	 * @return string[]
	 */
	public static function user_groups() {
		$user_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$groups  = array();

		if ( $user_id > 0 ) {
			$groups[] = 'logged-in';

			$user = function_exists( 'get_userdata' ) ? get_userdata( $user_id ) : false;
			if ( $user && ! empty( $user->roles ) && is_array( $user->roles ) ) {
				foreach ( $user->roles as $role ) {
					$slug = function_exists( 'sanitize_key' ) ? sanitize_key( (string) $role ) : strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $role ) );
					if ( '' !== $slug ) {
						$groups[] = $slug;
					}
				}
			}

			if ( current_user_can( 'manage_options' ) ) {
				$groups[] = 'admin';
			}
		}

		/**
		 * Filter the principal's group set.
		 *
		 * @since 0.6.0
		 *
		 * @param string[] $groups  Group names.
		 * @param int      $user_id Current user ID (0 for guests).
		 */
		$groups = apply_filters( 'nvoos_docs_hub_user_groups', array_values( array_unique( $groups ) ), $user_id );

		if ( ! is_array( $groups ) ) {
			$groups = array();
		}

		$clean = array();
		foreach ( $groups as $group ) {
			if ( ! is_scalar( $group ) ) {
				continue;
			}
			$group = trim( (string) $group );
			if ( '' !== $group ) {
				$clean[] = $group;
			}
		}

		$clean = array_values( array_unique( $clean ) );
		$clean = array_slice( $clean, 0, self::MAX_GROUPS );

		sort( $clean );

		return $clean;
	}

	/**
	 * Compute the visibility signature for a principal group set.
	 *
	 * `public` (no groups) · `auth` (only the generic logged-in group) ·
	 * `g:<12 hex>` (any other group combination).
	 *
	 * @since 0.6.0
	 *
	 * @param string[]|null $groups Group set (defaults to current user's groups).
	 * @return string
	 */
	public static function signature( $groups = null ) {
		if ( null === $groups ) {
			$groups = self::user_groups();
		}

		$groups = is_array( $groups ) ? $groups : array();
		$clean  = array();
		foreach ( $groups as $group ) {
			if ( is_scalar( $group ) && '' !== (string) $group ) {
				$clean[] = (string) $group;
			}
		}
		$clean = array_values( array_unique( $clean ) );
		sort( $clean );

		if ( empty( $clean ) ) {
			return self::SIGNATURE_PUBLIC;
		}
		if ( array( 'logged-in' ) === $clean ) {
			return self::SIGNATURE_AUTH;
		}

		return 'g:' . substr( md5( implode( ',', $clean ) ), 0, 12 );
	}

	/**
	 * Compute the per-entry visibility signature from normalized metadata.
	 *
	 * Audience-free pages are `public`; grouped pages are `g:<12 hex>` over
	 * the sorted audience list.
	 *
	 * @since 0.6.0
	 *
	 * @param array $meta Normalized metadata (or a manifest entry).
	 * @return string
	 */
	public static function signature_for_meta( $meta ) {
		$audience = isset( $meta['audience'] ) && is_array( $meta['audience'] ) ? $meta['audience'] : array();
		$clean    = array();
		foreach ( $audience as $group ) {
			if ( is_scalar( $group ) ) {
				$group = trim( (string) $group );
				if ( '' !== $group ) {
					$clean[] = $group;
				}
			}
		}

		if ( empty( $clean ) ) {
			return self::SIGNATURE_PUBLIC;
		}

		$clean = array_values( array_unique( $clean ) );
		sort( $clean );

		return 'g:' . substr( md5( implode( ',', $clean ) ), 0, 12 );
	}

	/**
	 * Cache filename/transient suffix for a signature.
	 *
	 * Public keeps the historic unsuffixed names; every other signature gets
	 * a filesystem-safe suffix (`-auth`, `-g-abc123…`).
	 *
	 * @since 0.6.0
	 *
	 * @param string $signature Visibility signature.
	 * @return string Empty string for public, otherwise a `-…` suffix.
	 */
	public static function cache_suffix( $signature ) {
		$signature = (string) $signature;
		if ( '' === $signature || self::SIGNATURE_PUBLIC === $signature ) {
			return '';
		}
		$safe = preg_replace( '/[^A-Za-z0-9-]+/', '-', str_replace( ':', '-', $signature ) );
		$safe = trim( (string) $safe, '-' );
		return '' === $safe ? '-private' : '-' . $safe;
	}

	/**
	 * Build the cache header map for a signature.
	 *
	 * Public responses are cacheable (5 minutes) and carry a weak ETag when
	 * supplied; every non-public principal gets `private, no-store`.
	 *
	 * @since 0.6.0
	 *
	 * @param string $signature Visibility signature.
	 * @param string $etag      Optional ETag token (public only).
	 * @return array<string,string>
	 */
	public static function cache_headers( $signature, $etag = '' ) {
		if ( '' === (string) $signature || self::SIGNATURE_PUBLIC === $signature ) {
			$headers = array( 'Cache-Control' => 'public, max-age=300' );
			$etag    = trim( (string) $etag, '"' );
			if ( '' !== $etag ) {
				$headers['ETag'] = 'W/"' . $etag . '"';
			}
			return $headers;
		}
		return array( 'Cache-Control' => 'private, no-store' );
	}

	/**
	 * Whether the current principal may read a page entry.
	 *
	 * Rules: admins see everything; `.context` is admin-only; drafts require
	 * the editor capability; audience groups must intersect the principal's
	 * groups; audience-free pages follow the `public_access` setting for
	 * guests. Hidden pages remain directly readable.
	 *
	 * @since 0.6.0
	 *
	 * @param string $slug  Page slug.
	 * @param array  $entry Page entry / payload metadata.
	 * @return bool
	 */
	public static function can_read( $slug, $entry ) {
		$entry = is_array( $entry ) ? $entry : array();

		if ( self::is_admin() ) {
			/**
			 * Filter the final read decision.
			 *
			 * @since 0.6.0
			 *
			 * @param bool   $allowed Whether to allow the read.
			 * @param string $slug    Page slug.
			 * @param array  $entry   Entry metadata.
			 */
			return (bool) apply_filters( 'nvoos_docs_hub_can_read_page', true, (string) $slug, $entry );
		}

		$source = isset( $entry['source'] ) ? (string) $entry['source'] : '';
		if ( 'context' === $source ) {
			return false;
		}

		$status = isset( $entry['status'] ) && '' !== (string) $entry['status'] ? (string) $entry['status'] : 'published';
		if ( 'draft' === $status && ! self::is_editor() ) {
			return false;
		}

		$audience = isset( $entry['audience'] ) && is_array( $entry['audience'] ) ? $entry['audience'] : array();
		$audience = array_values( array_filter( array_map( 'strval', $audience ), 'strlen' ) );

		if ( ! empty( $audience ) ) {
			$groups = self::user_groups();
			$found  = false;
			foreach ( $audience as $group ) {
				if ( in_array( $group, $groups, true ) ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return false;
			}
		} elseif ( ! is_user_logged_in() && class_exists( 'NV_oOS_Docs_Hub_Plugin' ) ) {
			$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
			if ( isset( $settings['public_access'] ) && empty( $settings['public_access'] ) ) {
				return false;
			}
		}

		/**
		 * Filter the final read decision.
		 *
		 * @since 0.6.0
		 *
		 * @param bool   $allowed Whether to allow the read.
		 * @param string $slug    Page slug.
		 * @param array  $entry   Entry metadata.
		 */
		return (bool) apply_filters( 'nvoos_docs_hub_can_read_page', true, (string) $slug, $entry );
	}

	/**
	 * Filter a manifest for the current principal.
	 *
	 * Strips unauthorized tree groups/pages and slug_map entries, excludes
	 * hidden pages from the manifest, and recomputes `total_pages`.
	 *
	 * @since 0.6.0
	 *
	 * @param array $manifest Raw manifest.
	 * @return array Filtered manifest copy.
	 */
	public static function filter_manifest( $manifest ) {
		if ( ! is_array( $manifest ) ) {
			return $manifest;
		}

		$slug_map = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$tree     = isset( $manifest['tree'] ) && is_array( $manifest['tree'] ) ? $manifest['tree'] : array();

		$allowed_slugs = array();
		$filtered_tree = array();

		foreach ( $tree as $group ) {
			if ( ! is_array( $group ) ) {
				continue;
			}

			$source = isset( $group['source'] ) ? (string) $group['source'] : '';
			if ( 'context' === $source && ! self::is_admin() ) {
				continue;
			}

			$pages = isset( $group['pages'] ) && is_array( $group['pages'] ) ? $group['pages'] : array();
			$kept  = array();

			foreach ( $pages as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}

				$slug = (string) $page['slug'];
				$map  = isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array();
				$full = array_merge( $page, $map );

				if ( 'context' === ( $full['source'] ?? '' ) && ! self::is_admin() ) {
					continue;
				}
				if ( ! empty( $full['hidden'] ) ) {
					continue;
				}
				if ( ! self::can_read( $slug, $full ) ) {
					continue;
				}

				$kept[]                 = $page;
				$allowed_slugs[ $slug ] = true;
			}

			if ( empty( $kept ) ) {
				continue;
			}

			$group['pages']  = array_values( $kept );
			$filtered_tree[] = $group;
		}

		$filtered_slug_map = array();
		foreach ( $slug_map as $slug => $entry ) {
			if ( isset( $allowed_slugs[ $slug ] ) ) {
				$filtered_slug_map[ $slug ] = $entry;
			}
		}

		$manifest['tree']        = array_values( $filtered_tree );
		$manifest['slug_map']    = $filtered_slug_map;
		$manifest['total_pages'] = count( $allowed_slugs );

		return $manifest;
	}

	/**
	 * Filter search index entries for the current principal.
	 *
	 * Excludes hidden, non-searchable, `.context` (non-admin), draft
	 * (non-editor) and audience-restricted entries before scoring.
	 *
	 * @since 0.6.0
	 *
	 * @param array      $entries  Search index entries.
	 * @param array|null $manifest Optional manifest for metadata lookups.
	 * @return array Filtered entries.
	 */
	public static function filter_search_index( $entries, $manifest = null ) {
		if ( ! is_array( $entries ) ) {
			return array();
		}

		$slug_map = array();
		if ( null === $manifest && class_exists( 'NV_oOS_Docs_Hub_Cache' ) ) {
			$cache    = new NV_oOS_Docs_Hub_Cache();
			$manifest = $cache->get_manifest();
		}
		if ( is_array( $manifest ) && isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ) {
			$slug_map = $manifest['slug_map'];
		}

		$out = array();
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$slug = isset( $entry['slug'] ) ? (string) $entry['slug'] : '';
			$map  = isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array();
			$full = array_merge( $map, $entry );

			if ( 'context' === ( $full['source'] ?? '' ) && ! self::is_admin() ) {
				continue;
			}
			if ( ! empty( $full['hidden'] ) ) {
				continue;
			}
			if ( isset( $full['searchable'] ) && empty( $full['searchable'] ) ) {
				continue;
			}
			if ( ! self::can_read( $slug, $full ) ) {
				continue;
			}

			$out[] = $entry;
		}

		return array_values( $out );
	}

	/**
	 * Whether an entry is eligible for the public XML sitemap.
	 *
	 * Public sitemap entries must be published, audience-free, not hidden,
	 * not noindex and not from the admin-only `.context` source.
	 *
	 * @since 0.6.0
	 *
	 * @param array $entry Entry metadata.
	 * @return bool
	 */
	public static function is_sitemap_visible( $entry ) {
		$entry = is_array( $entry ) ? $entry : array();

		if ( 'context' === ( $entry['source'] ?? '' ) ) {
			return false;
		}
		$status = isset( $entry['status'] ) ? (string) $entry['status'] : 'published';
		if ( 'published' !== $status ) {
			return false;
		}
		if ( ! empty( $entry['hidden'] ) || ! empty( $entry['noindex'] ) ) {
			return false;
		}
		if ( isset( $entry['audience'] ) && is_array( $entry['audience'] ) && ! empty( $entry['audience'] ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Flatten tree pages into public-indexable sitemap entries.
	 *
	 * @since 0.6.0
	 *
	 * @param array $manifest Manifest array.
	 * @return array Flat list of page entries.
	 */
	public static function sitemap_entries( $manifest ) {
		if ( ! is_array( $manifest ) || empty( $manifest['tree'] ) || ! is_array( $manifest['tree'] ) ) {
			return array();
		}

		$slug_map = isset( $manifest['slug_map'] ) && is_array( $manifest['slug_map'] ) ? $manifest['slug_map'] : array();
		$entries  = array();

		foreach ( $manifest['tree'] as $group ) {
			if ( ! is_array( $group ) || empty( $group['pages'] ) || ! is_array( $group['pages'] ) ) {
				continue;
			}
			foreach ( $group['pages'] as $page ) {
				if ( ! is_array( $page ) || empty( $page['slug'] ) ) {
					continue;
				}
				$slug = (string) $page['slug'];
				$map  = isset( $slug_map[ $slug ] ) && is_array( $slug_map[ $slug ] ) ? $slug_map[ $slug ] : array();
				$full = array_merge( $page, $map );

				if ( ! self::is_sitemap_visible( $full ) ) {
					continue;
				}
				$entries[] = $page;
			}
		}

		return $entries;
	}

	/**
	 * Remove audience metadata from a page payload for non-editors.
	 *
	 * @since 0.6.0
	 *
	 * @param array $payload Page payload.
	 * @return array
	 */
	public static function filter_page_payload( $payload ) {
		if ( ! is_array( $payload ) || self::is_editor() ) {
			return $payload;
		}

		unset( $payload['audience'] );
		if ( isset( $payload['frontmatter'] ) && is_array( $payload['frontmatter'] ) ) {
			unset( $payload['frontmatter']['audience'], $payload['frontmatter']['groups'] );
		}

		return $payload;
	}
}
