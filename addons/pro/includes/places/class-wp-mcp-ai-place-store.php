<?php
/**
 * WordPress storage for the framework-agnostic Places domain.
 *
 * Implements `Nvoos\Core\Domain\Contract\PlaceStoreInterface` over the
 * `mcp_ai_place` CPT, its `_place_*` meta and its three taxonomies, so the
 * application service in `lib/core` can browse, facet, save and delete a place
 * without importing a single WordPress symbol.
 *
 * ## The two non-obvious guarantees
 *
 * **Ordering never drops a row.** The tempting `'meta_key' => '_place_rating'`
 * with `'orderby' => 'meta_value_num'` makes `WP_Meta_Query` build an INNER
 * JOIN, so every place without that key disappears — and a migrated directory
 * is mostly places without that key. Each ordering therefore joins a grouped
 * subquery and sorts on `COALESCE(value, 0)`, which keeps unrated records in the
 * result at the bottom instead of removing them.
 *
 * **Facets are counted over the filtered selection.** `get_terms()` reports a
 * taxonomy's lifetime counts, which include drafts and ignore the active
 * filter, so a filter rail built from it disagrees with the list beside it. The
 * store resolves the filtered id set first and tallies the terms on those rows.
 *
 * `find()` deliberately returns a non-published place (an editor reading a
 * draft), while `query()` publishes only. The catalogue is the public surface;
 * a single-record lookup is not. Both are documented on the interface and
 * pinned by tests.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// The Nvoos\Core domain is camelCase by contract, and its method names are
// fixed by the interfaces this class implements.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

// The domain contract only exists in the complete build (lib/core, PHP 8.2+).
// On a base+pro install the adapter declares nothing so the file can be loaded
// unconditionally from the toolkit bootstrap.
if ( ! interface_exists( 'Nvoos\\Core\\Domain\\Contract\\PlaceStoreInterface' ) ) {
	return;
}

use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;

/**
 * `mcp_ai_place` storage adapter.
 */
final class WP_MCP_AI_Place_Store implements PlaceStoreInterface {

	/**
	 * Post statuses a single-record lookup accepts.
	 *
	 * @var string[]
	 */
	const READABLE_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Meta keys the free-text search looks inside.
	 *
	 * @var string[]
	 */
	const SEARCH_META_KEYS = array(
		'_place_address',
		'_place_city',
		'_place_state',
		'_place_country',
		'_place_postal_code',
	);

	/**
	 * Order alias → meta key.
	 *
	 * @var array<string, string>
	 */
	const ORDER_META = array(
		PlaceQuery::ORDER_FEATURED => '_place_featured',
		PlaceQuery::ORDER_RATING   => '_place_rating',
		PlaceQuery::ORDER_VIEWS    => '_place_view_count',
		PlaceQuery::ORDER_REVIEWS  => '_place_reviews_count',
	);

	/**
	 * One place by its storage id.
	 *
	 * Trashed and auto-draft rows are treated as absent. A draft is returned:
	 * an edit screen and an admin tool must be able to read what they are about
	 * to publish, and the caller already passed a capability check.
	 *
	 * @param int $id Place id.
	 * @return Place|null
	 */
	public function find( int $id ): ?Place {
		if ( $id < 1 ) {
			return null;
		}

		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || WP_MCP_AI_Place_Mapper::POST_TYPE !== $post->post_type ) {
			return null;
		}

		if ( ! in_array( $post->post_status, self::READABLE_STATUSES, true ) ) {
			return null;
		}

		return WP_MCP_AI_Place_Mapper::to_place( $post );
	}

	/**
	 * One place by its URL slug.
	 *
	 * @param string $slug Slug.
	 * @return Place|null
	 */
	public function findBySlug( string $slug ): ?Place {
		$slug = sanitize_title( $slug );

		if ( '' === $slug ) {
			return null;
		}

		$post = get_page_by_path( $slug, OBJECT, WP_MCP_AI_Place_Mapper::POST_TYPE );

		if ( ! $post instanceof \WP_Post || ! in_array( $post->post_status, self::READABLE_STATUSES, true ) ) {
			return null;
		}

		return WP_MCP_AI_Place_Mapper::to_place( $post );
	}

	/**
	 * One page of places matching the query, in the requested order.
	 *
	 * @param PlaceQuery $query Query.
	 * @return PlaceCollection
	 */
	public function query( PlaceQuery $query ): PlaceCollection {
		$args                   = $this->query_args( $query );
		$args['paged']          = $query->page;
		$args['posts_per_page'] = $query->perPage;
		$args['no_found_rows']  = false;

		$result = $this->run( $args, $query->orderBy );

		$items = array();

		foreach ( $result->posts as $post ) {
			$place = WP_MCP_AI_Place_Mapper::to_place( $post );

			if ( null !== $place ) {
				$items[] = $place;
			}
		}

		return new PlaceCollection( $items, (int) $result->found_posts, $query->page, $query->perPage );
	}

	/**
	 * Facet counts for the whole filtered selection.
	 *
	 * The page and the page size are ignored by construction: the id set is
	 * resolved before any limit is applied.
	 *
	 * @param PlaceQuery $query Query.
	 * @return PlaceFacets
	 */
	public function facets( PlaceQuery $query ): PlaceFacets {
		$ids = $this->matching_ids( $query );

		if ( array() === $ids ) {
			return new PlaceFacets();
		}

		// Prime the meta cache once so the free-text type tally below is one
		// query for the whole set rather than one per place.
		update_meta_cache( 'post', $ids );

		return new PlaceFacets(
			$this->term_buckets( $ids, WP_MCP_AI_Place_Mapper::TAXONOMY_CATEGORY ),
			$this->term_buckets( $ids, WP_MCP_AI_Place_Mapper::TAXONOMY_LOCATION ),
			$this->term_buckets( $ids, WP_MCP_AI_Place_Mapper::TAXONOMY_TAG ),
			$this->type_buckets( $ids )
		);
	}

	/**
	 * Persist a place and return it as stored.
	 *
	 * The post row is written directly so the slug and the status are under the
	 * caller's control; every `_place_*` fact goes through
	 * `WP_MCP_AI_Place_Helper::save_place_meta()`, which stays the single
	 * authority for the meta contract. The three taxonomies are written first
	 * and exactly — an empty list clears the axis, because an entity that no
	 * longer lists a category must not keep it.
	 *
	 * `_thumbnail_id` is never touched: the entity carries image URLs, not
	 * attachment ids, and writing a URL there would corrupt the media relation.
	 *
	 * @param Place $place Place to store.
	 * @return Place
	 *
	 * @throws \InvalidArgumentException When the target id is not a place.
	 * @throws \RuntimeException When WordPress refuses the write.
	 */
	public function save( Place $place ): Place {
		$postarr = array(
			'post_type'    => WP_MCP_AI_Place_Mapper::POST_TYPE,
			'post_title'   => sanitize_text_field( $place->title ),
			'post_content' => wp_kses_post( $place->description ),
			'post_status'  => 'publish',
		);

		if ( null !== $place->slug && '' !== trim( $place->slug ) ) {
			$postarr['post_name'] = sanitize_title( $place->slug );
		}

		// The hierarchy lives in post_parent, not in meta. The entity is the
		// desired state, so a null parent on an update detaches the place.
		if ( null !== $place->parentPlaceId ) {
			$postarr['post_parent'] = $place->parentPlaceId;
		} elseif ( null !== $place->id ) {
			$postarr['post_parent'] = 0;
		}

		if ( null !== $place->id ) {
			$existing = get_post( $place->id );

			if ( ! $existing instanceof \WP_Post || WP_MCP_AI_Place_Mapper::POST_TYPE !== $existing->post_type ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- An integer id in a message that is never echoed.
				throw new \InvalidArgumentException( 'Cannot update a place that does not exist: ' . $place->id . '.' );
			}

			$postarr['ID']          = $place->id;
			$postarr['post_status'] = $existing->post_status;
		}

		// wp_insert_post() expects slashed data; without this a title or a
		// paragraph containing a backslash loses it on the way in.
		$post_id = wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- A WordPress error message, never echoed.
			throw new \RuntimeException( 'Could not save the place: ' . $post_id->get_error_message() );
		}

		$post_id   = (int) $post_id;
		$arguments = WP_MCP_AI_Place_Mapper::to_arguments( $place );

		// Create any missing term with its display label *before* the helper
		// associates by slug; otherwise the helper's `wp_set_object_terms()`
		// creates it from the slug and "Duty Free" becomes "duty-free".
		$this->set_terms( $post_id, $place->categories, WP_MCP_AI_Place_Mapper::TAXONOMY_CATEGORY, $arguments['place_type'] );
		$this->set_terms( $post_id, $place->locations, WP_MCP_AI_Place_Mapper::TAXONOMY_LOCATION, $arguments['location'] );
		$this->set_terms( $post_id, $place->tags, WP_MCP_AI_Place_Mapper::TAXONOMY_TAG, $arguments['tags'] );

		WP_MCP_AI_Place_Helper::save_place_meta( $post_id, $arguments );

		$stored = $this->find( $post_id );

		if ( null === $stored ) {
			throw new \RuntimeException( 'The place was written but could not be read back.' );
		}

		return $stored;
	}

	/**
	 * Delete a place; false when it was already absent.
	 *
	 * @param int $id Place id.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$post = get_post( $id );

		if ( ! $post instanceof \WP_Post || WP_MCP_AI_Place_Mapper::POST_TYPE !== $post->post_type ) {
			return false;
		}

		return (bool) wp_delete_post( $id, true );
	}

	/**
	 * Write a taxonomy axis exactly, creating terms as needed.
	 *
	 * A missing term is created with its **name** before association, because
	 * `wp_set_object_terms()` given only a slug creates the term as
	 * `duty-free` and loses the label a directory imported.
	 *
	 * @param int    $post_id  Place id.
	 * @param array  $terms    Terms.
	 * @param string $taxonomy Taxonomy.
	 * @param mixed  $fallback Slugs already sanitised by the mapper.
	 * @return void
	 */
	private function set_terms( $post_id, array $terms, $taxonomy, $fallback ) {
		$slugs = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof PlaceTerm || '' === $term->slug ) {
				continue;
			}

			$slugs[] = $term->slug;

			if ( $term->id > 0 || false !== get_term_by( 'slug', $term->slug, $taxonomy ) ) {
				continue;
			}

			$created = wp_insert_term( $term->name, $taxonomy, array( 'slug' => $term->slug ) );

			if ( is_wp_error( $created ) && 'term_exists' !== $created->get_error_code() ) {
				continue;
			}
		}

		if ( array() === $slugs && is_array( $fallback ) ) {
			$slugs = $fallback;
		}

		$slugs = array_values( array_unique( array_filter( array_map( 'sanitize_title', $slugs ) ) ) );

		// An empty list is intentional: it clears the axis.
		wp_set_object_terms( $post_id, $slugs, $taxonomy, false );
	}

	/**
	 * Build the shared WP_Query arguments for a query.
	 *
	 * @param PlaceQuery $query Query.
	 * @return array<string, mixed>
	 */
	private function query_args( PlaceQuery $query ) {
		$args = array(
			'post_type'              => WP_MCP_AI_Place_Mapper::POST_TYPE,
			'post_status'            => 'publish',
			'ignore_sticky_posts'    => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
			'fields'                 => 'all',
			'orderby'                => 'none',
		);

		$tax_query = array( 'relation' => 'AND' );

		$axes = array(
			WP_MCP_AI_Place_Mapper::TAXONOMY_CATEGORY => $query->types,
			WP_MCP_AI_Place_Mapper::TAXONOMY_LOCATION => $query->locations,
			WP_MCP_AI_Place_Mapper::TAXONOMY_TAG      => $query->tags,
		);

		foreach ( $axes as $taxonomy => $slugs ) {
			if ( array() === $slugs ) {
				continue;
			}

			$tax_query[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'slug',
				'terms'            => array_values( $slugs ),
				'operator'         => 'IN',
				'include_children' => WP_MCP_AI_Place_Mapper::TAXONOMY_TAG !== $taxonomy,
			);
		}

		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- The directory's three browse axes are taxonomies by design.
		}

		$meta_query = array( 'relation' => 'AND' );

		if ( $query->featuredOnly ) {
			$meta_query[] = array(
				'key'     => '_place_featured',
				'value'   => '1',
				'compare' => '=',
			);
		}

		if ( null !== $query->minRating ) {
			$meta_query[] = array(
				'key'     => '_place_rating',
				'value'   => $query->minRating,
				'compare' => '>=',
				'type'    => 'NUMERIC',
			);
		}

		if ( count( $meta_query ) > 1 ) {
			$args['meta_query'] = $meta_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Featured and rating are meta facts, not taxonomy terms.
		}

		$search = trim( $query->search );

		if ( '' !== $search ) {
			// `s` keeps WP_Query in search context (and its relevance ordering
			// when no explicit order is asked for); the `posts_search` filter
			// widens the clause to the address fields.
			$args['s']                      = $search;
			$args['wp_mcp_ai_place_search'] = $search;
		}

		return $args;
	}

	/**
	 * Resolve the filtered id set, ignoring paging.
	 *
	 * @param PlaceQuery $query Query.
	 * @return list<int>
	 */
	private function matching_ids( PlaceQuery $query ) {
		$args                   = $this->query_args( $query );
		$args['fields']         = 'ids';
		$args['posts_per_page'] = -1;
		$args['no_found_rows']  = true;

		$result = $this->run( $args, PlaceQuery::ORDER_LATEST );

		return array_values( array_map( 'intval', (array) $result->posts ) );
	}

	/**
	 * Run a WP_Query with the scoped search and ordering filters installed.
	 *
	 * The filters are closures attached for the duration of one query and
	 * removed in `finally`, so nothing leaks into an unrelated query and no
	 * `remove_filter()` bookkeeping is needed elsewhere.
	 *
	 * @param array<string, mixed> $args     Query arguments.
	 * @param string               $order_by Order alias.
	 * @return \WP_Query
	 */
	private function run( array $args, $order_by ) {
		$search = isset( $args['wp_mcp_ai_place_search'] ) ? (string) $args['wp_mcp_ai_place_search'] : '';
		$order  = isset( self::ORDER_META[ $order_by ] ) ? $order_by : '';

		if ( PlaceQuery::ORDER_LATEST === $order_by ) {
			$args['orderby'] = 'date';
			$args['order']   = 'DESC';
		} elseif ( PlaceQuery::ORDER_NAME === $order_by ) {
			$args['orderby'] = 'title';
			$args['order']   = 'ASC';
		}

		$search_filter = null;
		$order_filter  = null;

		if ( '' !== $search ) {
			$search_filter = $this->search_filter( $search );
			add_filter( 'posts_search', $search_filter, 10, 2 );
		}

		if ( '' !== $order ) {
			$order_filter = $this->order_filter();
			add_filter( 'posts_clauses', $order_filter, 20, 2 );
			$args['wp_mcp_ai_place_order'] = $order;
		}

		try {
			$result = new \WP_Query( $args );
		} finally {
			if ( null !== $search_filter ) {
				remove_filter( 'posts_search', $search_filter, 10 );
			}

			if ( null !== $order_filter ) {
				remove_filter( 'posts_clauses', $order_filter, 20 );
			}
		}

		return $result;
	}

	/**
	 * Build the search clause filter.
	 *
	 * WordPress searches title, excerpt and content. A directory's most useful
	 * search field is the address, which lives in meta, so the clause is
	 * widened to an OR across the address keys. The marker query var keeps the
	 * filter scoped to this one query.
	 *
	 * @param string $term Search term.
	 * @return callable
	 */
	private function search_filter( $term ) {
		global $wpdb;

		$like = '%' . $wpdb->esc_like( $term ) . '%';

		// The keys are class constants, never input; interpolating them keeps
		// the placeholder count honest for the sniff and for a reviewer.
		$keys = "'" . implode( "', '", self::SEARCH_META_KEYS ) . "'";

		$clause = $wpdb->prepare(
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table and column names come from $wpdb, never from input.
			" AND ( ( {$wpdb->posts}.post_title LIKE %s ) OR ( {$wpdb->posts}.post_content LIKE %s ) OR EXISTS ( SELECT 1 FROM {$wpdb->postmeta} AS place_search_meta WHERE place_search_meta.post_id = {$wpdb->posts}.ID AND place_search_meta.meta_key IN ( {$keys} ) AND place_search_meta.meta_value LIKE %s ) )",
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$like,
			$like,
			$like
		);

		return static function ( $search, $query ) use ( $term, $clause ) {
			if ( $query->get( 'wp_mcp_ai_place_search' ) !== $term ) {
				return $search;
			}

			return $clause;
		};
	}

	/**
	 * Build the ordering clause filter.
	 *
	 * A grouped subquery guarantees one row per place, so a duplicated legacy
	 * meta row cannot multiply results, and `COALESCE(…, 0)` keeps places
	 * without the key in the result instead of dropping them.
	 *
	 * @return callable
	 */
	private function order_filter() {
		global $wpdb;

		return static function ( $clauses, $query ) use ( $wpdb ) {
			$order = $query->get( 'wp_mcp_ai_place_order' );

			if ( ! is_string( $order ) || ! isset( self::ORDER_META[ $order ] ) ) {
				return $clauses;
			}

			$key = self::ORDER_META[ $order ];

			$join = $wpdb->prepare(
				// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from $wpdb, never from input.
				" LEFT JOIN ( SELECT place_order_meta.post_id, MAX( place_order_meta.meta_value + 0 ) AS sort_value FROM {$wpdb->postmeta} AS place_order_meta WHERE place_order_meta.meta_key = %s GROUP BY place_order_meta.post_id ) AS place_order ON ( {$wpdb->posts}.ID = place_order.post_id ) ",
				// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$key
			);

			$clauses['join']   .= $join;
			$clauses['orderby'] = "COALESCE( place_order.sort_value, 0 ) DESC, {$wpdb->posts}.post_title ASC";

			return $clauses;
		};
	}

	/**
	 * Tally a taxonomy's terms across the given places.
	 *
	 * @param array  $ids      Place ids.
	 * @param string $taxonomy Taxonomy.
	 * @return list<PlaceFacetBucket>
	 */
	private function term_buckets( array $ids, $taxonomy ) {
		$terms = wp_get_object_terms(
			$ids,
			$taxonomy,
			array(
				'fields' => 'all_with_object_id',
			)
		);

		if ( ! is_array( $terms ) ) {
			return array();
		}

		$counts = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$key = (string) $term->term_id;

			if ( ! isset( $counts[ $key ] ) ) {
				$counts[ $key ] = array(
					'value' => (string) $term->slug,
					'label' => '' !== trim( (string) $term->name ) ? (string) $term->name : (string) $term->slug,
					'count' => 0,
				);
			}

			++$counts[ $key ]['count'];
		}

		return self::buckets( $counts );
	}

	/**
	 * Tally the free-text `_place_type` values across the given places.
	 *
	 * @param array $ids Place ids.
	 * @return list<PlaceFacetBucket>
	 */
	private function type_buckets( array $ids ) {
		$counts = array();

		foreach ( $ids as $id ) {
			$type = get_post_meta( $id, '_place_type', true );

			if ( ! is_string( $type ) || '' === trim( $type ) ) {
				continue;
			}

			$type = trim( $type );
			$slug = sanitize_title( $type );

			if ( '' === $slug ) {
				continue;
			}

			if ( ! isset( $counts[ $slug ] ) ) {
				$counts[ $slug ] = array(
					'value' => $slug,
					'label' => $type,
					'count' => 0,
				);
			}

			++$counts[ $slug ]['count'];
		}

		return self::buckets( $counts );
	}

	/**
	 * Convert tallies into ordered buckets.
	 *
	 * Ordering is count descending, then label — the interface's contract, so a
	 * Laravel host and this one render the same rail without re-sorting.
	 *
	 * @param array<string, array{value: string, label: string, count: int}> $counts Tallies.
	 * @return list<PlaceFacetBucket>
	 */
	private static function buckets( array $counts ) {
		$buckets = array();

		foreach ( $counts as $row ) {
			try {
				$buckets[] = new PlaceFacetBucket( $row['value'], $row['label'], (int) $row['count'] );
			} catch ( \InvalidArgumentException ) {
				continue;
			}
		}

		usort(
			$buckets,
			static function ( PlaceFacetBucket $a, PlaceFacetBucket $b ) {
				if ( $a->count !== $b->count ) {
					return $b->count <=> $a->count;
				}

				return strcasecmp( $a->label, $b->label );
			}
		);

		return $buckets;
	}
}
