<?php
/**
 * Laravel adapter: PlaceStoreInterface over Eloquent.
 *
 * The Laravel host for the Places contracts. Seven reads, and the whole of the
 * directory's read policy lives in three of them: `query()` applies every
 * browse filter before it takes the page, `queryWithFilter()` does the same for
 * the four filters `PlaceQuery` cannot carry, and `facets()` counts the same
 * browse selection.
 *
 * ## The query contract, implemented literally
 *
 * The filter axes are the three term taxonomies plus the promoted columns. Each
 * term axis is one `where exists` over the pivot: values inside an axis are
 * alternatives (`whereIn`), axes are conjunctive, and the search clause is an
 * OR across title, description, the materialised address and the term names.
 * Nothing extracts JSON, so MySQL, MariaDB, SQLite and PostgreSQL agree.
 *
 * `total` is counted over the builder before the page is taken, so it covers
 * the whole selection rather than the rows that happened to load.
 *
 * ## Ordering never drops a row
 *
 * A place with no rating sorts after every rated place and is still returned;
 * the same is true of an unfeatured place. That is a CASE prefix, not a join on
 * a meta table, so a null fact can never remove a listing from the page. The
 * CASE is what makes the rule portable: PostgreSQL sorts NULLs first on a DESC
 * order, MySQL sorts them last, and SQLite follows its own rule.
 *
 * ## Terms are written exactly
 *
 * `save()` clears each axis and writes the incoming list, because a place that
 * no longer lists a category must not keep it. An empty list is therefore
 * meaningful: it clears the axis. A term is resolved by (taxonomy, slug) and
 * its display name follows the latest write, which is the label the facet rail
 * prints. Unused term rows are left in place: every facet query joins the
 * pivot, so an orphan cannot be counted, and deleting a term another place
 * still references is the worse mistake.
 *
 * ## Slugs
 *
 * A slug is the URL identity and is unique. An explicit slug is normalised; a
 * missing one is derived from the title; a collision is suffixed (`-2`, `-3`,
 * ...) while excluding the row being updated, so re-saving a place keeps its
 * slug. HTML entities are decoded before slugging: a legacy title of
 * "Jewels &amp; Time" must not become `jewels-amp-time`.
 *
 * ## Hydration is tolerant, one row at a time
 *
 * A malformed opening-hours entry or an out-of-range rating stored by an older
 * import is skipped rather than thrown, because one bad row must not turn a
 * catalogue page into a 500. Everything the store itself writes round-trips
 * exactly; the tolerance exists for data it did not write.
 *
 * @package Nvoos\Laravel
 * @since   1.7.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Nvoos\Core\Domain\Contract\PlaceEnrichmentStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceFilterStoreInterface;
use Nvoos\Core\Domain\Contract\PlaceStoreInterface;
use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\Entity\PlaceCollection;
use Nvoos\Core\Domain\Entity\PlaceFacets;
use Nvoos\Core\Domain\Entity\PlaceQuery;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceFacetBucket;
use Nvoos\Core\Domain\ValueObject\PlaceFilter;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;
use Nvoos\Laravel\Models\NvoosPlace;
use Nvoos\Laravel\Models\NvoosPlaceTerm;

class PlaceStore implements PlaceStoreInterface, PlaceEnrichmentStoreInterface, PlaceFilterStoreInterface {

	/**
	 * The category axis ("what to do").
	 *
	 * Storage-local names, not the WordPress taxonomy strings: the contract
	 * carries typed lists, so the taxonomy a host stores under never crosses it.
	 */
	public const TAXONOMY_CATEGORY = 'category';

	/**
	 * The location axis ("where to go").
	 */
	public const TAXONOMY_LOCATION = 'location';

	/**
	 * The free-form tag axis.
	 */
	public const TAXONOMY_TAG = 'tag';

	/**
	 * One place by storage id.
	 */
	public function find( int $id ): ?Place {
		$row = NvoosPlace::query()->with( 'terms' )->find( $id );

		return null === $row ? null : $this->hydrate( $row );
	}

	/**
	 * One place by URL slug.
	 */
	public function findBySlug( string $slug ): ?Place {
		$row = NvoosPlace::query()->with( 'terms' )->where( 'slug', $slug )->first();

		return null === $row ? null : $this->hydrate( $row );
	}

	/**
	 * One place by its Google Places id.
	 *
	 * The id lives in the `data` JSON beside the other composite facts, so the
	 * query is a JSON path rather than a column. `whereNull` on a JSON path is
	 * true for a missing key as well as a null one, which is exactly the two
	 * states a never-enriched row can be in.
	 */
	public function findByGooglePlaceId( string $googlePlaceId ): ?Place {
		$googlePlaceId = trim( $googlePlaceId );

		if ( '' === $googlePlaceId ) {
			return null;
		}

		$row = NvoosPlace::query()
			->with( 'terms' )
			->where( 'data->googlePlaceId', $googlePlaceId )
			->first();

		return null === $row ? null : $this->hydrate( $row );
	}

	/**
	 * Places with no coordinates, oldest first.
	 */
	public function missingCoordinates( int $limit ): array {
		return $this->missing( 'data->coordinates', $limit );
	}

	/**
	 * Places missing a Google place id OR a rating, oldest first.
	 */
	public function missingDetails( int $limit ): array {
		$rows = NvoosPlace::query()
			->with( 'terms' )
			->where(
				static function ( Builder $query ): void {
					$query->whereNull( 'data->googlePlaceId' )->orWhereNull( 'rating' );
				}
			)
			->orderBy( 'id' )
			->limit( max( 1, $limit ) )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $this->hydrate( $row );
		}

		return $items;
	}

	/**
	 * The shared half of a "missing" read.
	 *
	 * @param string $jsonPath JSON column path that must be null.
	 */
	private function missing( string $jsonPath, int $limit ): array {
		$rows = NvoosPlace::query()
			->with( 'terms' )
			->whereNull( $jsonPath )
			->orderBy( 'id' )
			->limit( max( 1, $limit ) )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $this->hydrate( $row );
		}

		return $items;
	}

	/**
	 * One page of matching places, in the requested order.
	 */
	public function query( PlaceQuery $query ): PlaceCollection {
		$builder = $this->filtered( $query );

		$total = (int) ( clone $builder )->count();

		$this->applyOrder( $builder, $query->orderBy );

		$rows = $builder
			->with( 'terms' )
			->offset( $query->offset() )
			->limit( $query->perPage )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $this->hydrate( $row );
		}

		return new PlaceCollection( $items, $total, $query->page, $query->perPage );
	}

	/**
	 * One page matching the browse query and the directory filter.
	 *
	 * Price and amenity are SQL predicates: both have a column or a pivot. A
	 * radius narrows by a bounding box through the coordinate index and is then
	 * tested exactly in PHP, because haversine has no portable SQL spelling.
	 * "Not closed now" has no SQL spelling at all, so the candidates are
	 * hydrated and the filter decides — which is why this path reads every row
	 * the SQL predicates admit rather than one page of them. The native filter
	 * is still strictly better than the scanning fallback: it replaces n/200
	 * queries with one, and the radius box is what keeps a proximity query's
	 * candidate set small.
	 */
	public function queryWithFilter( PlaceQuery $query, PlaceFilter $filter ): PlaceCollection {
		if ( $filter->isEmpty() ) {
			return $this->query( $query );
		}

		$builder = $this->filtered( $query );

		if ( null !== $filter->priceLevel ) {
			$builder->where( 'price_level', $filter->priceLevel );
		}

		if ( null !== $filter->amenity ) {
			$builder->whereHas(
				'amenities',
				static function ( Builder $amenities ) use ( $filter ): void {
					$amenities->where( 'amenity_key', strtolower( (string) $filter->amenity ) );
				}
			);
		}

		$this->applyBoundingBox( $builder, $filter );

		if ( ! $filter->ordersByDistance() ) {
			$this->applyOrder( $builder, $query->orderBy );
		}

		$rows    = $builder->with( 'terms' )->get();
		$matches = array();
		$now     = $filter->excludeClosed ? $filter->resolveInstant() : null;

		foreach ( $rows as $row ) {
			$place = $this->hydrate( $row );

			if ( $filter->admits( $place, $now ) ) {
				$matches[] = $place;
			}
		}

		if ( $filter->ordersByDistance() ) {
			usort(
				$matches,
				static function ( Place $left, Place $right ) use ( $filter ): int {
					return ( $filter->distanceKm( $left ) ?? INF ) <=> ( $filter->distanceKm( $right ) ?? INF );
				}
			);
		}

		return new PlaceCollection(
			array_values( array_slice( $matches, $query->offset(), $query->perPage ) ),
			count( $matches ),
			$query->page,
			$query->perPage
		);
	}

	/**
	 * Facet counts for the whole filtered selection.
	 */
	public function facets( PlaceQuery $query ): PlaceFacets {
		$matching = $this->filtered( $query )->select( 'nvoos_places.id' )->toBase();

		return new PlaceFacets(
			$this->termBuckets( $matching, self::TAXONOMY_CATEGORY ),
			$this->termBuckets( $matching, self::TAXONOMY_LOCATION ),
			$this->termBuckets( $matching, self::TAXONOMY_TAG ),
			$this->typeBuckets( $this->filtered( $query ) )
		);
	}

	/**
	 * Persist a place and return it as stored.
	 */
	public function save( Place $place ): Place {
		return DB::transaction(
			function () use ( $place ): Place {
				$model = null === $place->id
					? new NvoosPlace()
					: NvoosPlace::query()->findOrFail( $place->id );

				$model->fill(
					array(
						'title'          => $place->title,
						'slug'           => $this->uniqueSlug( $place, null === $place->id ? null : (int) $place->id ),
						'description'    => $place->description,
						'address_text'   => null === $place->address ? null : trim( $place->address->formatted() ),
						'latitude'       => null === $place->coordinates ? null : $place->coordinates->latitude,
						'longitude'      => null === $place->coordinates ? null : $place->coordinates->longitude,
						'featured'       => $place->featured,
						'rating'         => null === $place->rating ? null : $place->rating->value,
						'views'          => $place->views,
						'reviews_count'  => $place->reviewsCount,
						'price_level'    => $place->priceLevel,
						'type'           => $place->type,
						'claimable'      => $place->claimable,
						'claim_approved' => $place->claimApproved,
						'legacy_id'      => $place->legacyId,
						'data'           => $this->packData( $place ),
					)
				);

				$model->save();

				$this->writeTerms( $model, self::TAXONOMY_CATEGORY, $place->categories );
				$this->writeTerms( $model, self::TAXONOMY_LOCATION, $place->locations );
				$this->writeTerms( $model, self::TAXONOMY_TAG, $place->tags );
				$this->writeAmenities( $model, $place->amenities );

				return $this->hydrate( $model->fresh( 'terms' ) );
			}
		);
	}

	/**
	 * Delete a place; false when it was already absent.
	 */
	public function delete( int $id ): bool {
		return (bool) DB::transaction(
			static function () use ( $id ): bool {
				$model = NvoosPlace::query()->find( $id );

				if ( null === $model ) {
					return false;
				}

				DB::table( 'nvoos_place_term' )->where( 'place_id', $id )->delete();
				DB::table( 'nvoos_place_amenities' )->where( 'place_id', $id )->delete();
				$model->delete();

				return true;
			}
		);
	}

	/**
	 * The builder every read starts from.
	 *
	 * One helper, so a filter cannot be applied to the page but forgotten by the
	 * facet count (or the other way around).
	 */
	private function filtered( PlaceQuery $query ): Builder {
		$builder = NvoosPlace::query();

		$search = trim( $query->search );

		if ( '' !== $search ) {
			$like = '%' . self::likeValue( $search ) . '%';

			$builder->where(
				static function ( Builder $outer ) use ( $like ): void {
					$outer->whereRaw( "title like ? escape '!'", array( $like ) )
						->orWhereRaw( "description like ? escape '!'", array( $like ) )
						->orWhereRaw( "address_text like ? escape '!'", array( $like ) )
						->orWhereHas(
							'terms',
							static function ( Builder $terms ) use ( $like ): void {
								$terms->whereRaw( "name like ? escape '!'", array( $like ) )
									->orWhereRaw( "slug like ? escape '!'", array( $like ) );
							}
						);
				}
			);
		}

		$axes = array(
			self::TAXONOMY_CATEGORY => $query->types,
			self::TAXONOMY_LOCATION => $query->locations,
			self::TAXONOMY_TAG      => $query->tags,
		);

		foreach ( $axes as $taxonomy => $slugs ) {
			if ( array() === $slugs ) {
				continue;
			}

			$builder->whereHas(
				'terms',
				static function ( Builder $terms ) use ( $taxonomy, $slugs ): void {
					$terms->where( 'taxonomy', $taxonomy )->whereIn( 'slug', array_values( $slugs ) );
				}
			);
		}

		if ( $query->featuredOnly ) {
			$builder->where( 'featured', true );
		}

		if ( null !== $query->minRating ) {
			$builder->whereNotNull( 'rating' )->where( 'rating', '>=', $query->minRating );
		}

		return $builder;
	}

	/**
	 * Narrow a radius query to a latitude/longitude box.
	 *
	 * One degree of latitude is ~111.32 km everywhere; a degree of longitude
	 * shrinks with the cosine of the latitude. The box is a superset of the
	 * circle, and `PlaceFilter::admits()` applies the exact great-circle test
	 * afterwards. Near a pole the longitude term is unbounded and is omitted
	 * (the latitude band still bounds the read); across the antimeridian the box
	 * would wrap, so the longitude constraint is dropped for the same reason.
	 */
	private function applyBoundingBox( Builder $builder, PlaceFilter $filter ): void {
		if ( null === $filter->near || null === $filter->radiusKm ) {
			return;
		}

		$latitude = $filter->near->latitude;
		$latDelta = $filter->radiusKm / 111.32;

		$builder->whereNotNull( 'latitude' )
			->whereNotNull( 'longitude' )
			->whereBetween( 'latitude', array( $latitude - $latDelta, $latitude + $latDelta ) );

		$cosine = cos( deg2rad( $latitude ) );

		if ( $cosine <= 0.00001 ) {
			return;
		}

		$lngDelta = $filter->radiusKm / ( 111.32 * $cosine );
		$minLng   = $filter->near->longitude - $lngDelta;
		$maxLng   = $filter->near->longitude + $lngDelta;

		if ( $minLng < -180.0 || $maxLng > 180.0 ) {
			return;
		}

		$builder->whereBetween( 'longitude', array( $minLng, $maxLng ) );
	}

	/**
	 * Apply the ordering vocabulary, always ending on a stable tiebreak.
	 */
	private function applyOrder( Builder $builder, string $orderBy ): void {
		switch ( $orderBy ) {
			case PlaceQuery::ORDER_RATING:
				$builder->orderByRaw( 'case when rating is null then 0 else 1 end desc' )
					->orderBy( 'rating', 'desc' );
				break;

			case PlaceQuery::ORDER_VIEWS:
				$builder->orderBy( 'views', 'desc' );
				break;

			case PlaceQuery::ORDER_REVIEWS:
				$builder->orderBy( 'reviews_count', 'desc' );
				break;

			case PlaceQuery::ORDER_LATEST:
				$builder->orderBy( 'created_at', 'desc' )->orderBy( 'id', 'desc' );

				return;

			case PlaceQuery::ORDER_NAME:
				$builder->orderBy( 'title', 'asc' );

				return;

			case PlaceQuery::ORDER_FEATURED:
			default:
				$builder->orderBy( 'featured', 'desc' );
				break;
		}

		$builder->orderBy( 'title', 'asc' )->orderBy( 'id', 'asc' );
	}

	/**
	 * Tally one taxonomy's terms across the filtered selection.
	 *
	 * @return list<PlaceFacetBucket>
	 */
	private function termBuckets( QueryBuilder $matching, string $taxonomy ): array {
		$rows = DB::query()
			->fromSub( $matching, 'matching_places' )
			->join( 'nvoos_place_term', 'nvoos_place_term.place_id', '=', 'matching_places.id' )
			->join( 'nvoos_place_terms', 'nvoos_place_terms.id', '=', 'nvoos_place_term.term_id' )
			->where( 'nvoos_place_terms.taxonomy', $taxonomy )
			->groupBy( 'nvoos_place_terms.slug', 'nvoos_place_terms.name' )
			->select(
				'nvoos_place_terms.slug as bucket_value',
				'nvoos_place_terms.name as bucket_label',
				DB::raw( 'count(*) as bucket_count' )
			)
			->orderByDesc( 'bucket_count' )
			->orderBy( 'bucket_label' )
			->get();

		$buckets = array();

		foreach ( $rows as $row ) {
			$value = (string) $row->bucket_value;
			$label = trim( (string) $row->bucket_label );

			$buckets[] = new PlaceFacetBucket(
				$value,
				'' !== $label ? $label : $value,
				(int) $row->bucket_count
			);
		}

		return $buckets;
	}

	/**
	 * Tally the free-text type column across the filtered selection.
	 *
	 * The value is a slug and the label is the source spelling, the same shape
	 * the WordPress host emits, so both hosts render the same rail.
	 *
	 * @return list<PlaceFacetBucket>
	 */
	private function typeBuckets( Builder $matching ): array {
		$rows = $matching
			->whereNotNull( 'type' )
			->where( 'type', '<>', '' )
			->groupBy( 'type' )
			->select( 'type', DB::raw( 'count(*) as bucket_count' ) )
			->get();

		$counts = array();
		$labels = array();

		foreach ( $rows as $row ) {
			$label = trim( (string) $row->type );
			$value = Str::slug( $label );

			if ( '' === $value ) {
				continue;
			}

			$counts[ $value ] = ( $counts[ $value ] ?? 0 ) + (int) $row->bucket_count;
			$labels[ $value ] = $labels[ $value ] ?? $label;
		}

		$buckets = array();

		foreach ( $counts as $value => $count ) {
			$buckets[] = new PlaceFacetBucket( (string) $value, $labels[ $value ], (int) $count );
		}

		usort(
			$buckets,
			static function ( PlaceFacetBucket $a, PlaceFacetBucket $b ): int {
				return $b->count <=> $a->count ?: strcmp( $a->label, $b->label );
			}
		);

		return $buckets;
	}

	/**
	 * Replace one axis with exactly the given terms.
	 *
	 * @param list<PlaceTerm> $terms Terms for the axis.
	 */
	private function writeTerms( NvoosPlace $model, string $taxonomy, array $terms ): void {
		$ids = array();

		foreach ( $terms as $term ) {
			$row = NvoosPlaceTerm::query()->firstOrCreate(
				array(
					'taxonomy' => $taxonomy,
					'slug'     => $term->slug,
				),
				array(
					'name' => $term->name,
				)
			);

			// A renamed label must travel; pinning the first spelling would make
			// the facet rail disagree with the listing.
			if ( (string) $row->name !== $term->name && '' !== trim( $term->name ) ) {
				$row->name = $term->name;
				$row->save();
			}

			$ids[ (int) $row->id ] = true;
		}

		DB::table( 'nvoos_place_term' )
			->where( 'place_id', $model->id )
			->whereIn(
				'term_id',
				static function ( QueryBuilder $sub ) use ( $taxonomy ): void {
					$sub->select( 'id' )->from( 'nvoos_place_terms' )->where( 'taxonomy', $taxonomy );
				}
			)
			->delete();

		if ( array() === $ids ) {
			return;
		}

		$rows = array();

		foreach ( array_keys( $ids ) as $termId ) {
			$rows[] = array(
				'place_id' => (int) $model->id,
				'term_id'  => (int) $termId,
			);
		}

		DB::table( 'nvoos_place_term' )->insertOrIgnore( $rows );
	}

	/**
	 * Replace the amenity index for a place with exactly the given labels.
	 *
	 * `data.amenities` remains the canonical read; this pivot exists so an
	 * amenity filter can use an index instead of a JSON extraction. Case is
	 * folded for dedupe only — the first spelling is the one stored.
	 *
	 * @param list<string> $amenities Amenity labels.
	 */
	private function writeAmenities( NvoosPlace $model, array $amenities ): void {
		$values = array();

		foreach ( $amenities as $amenity ) {
			$value = trim( (string) $amenity );

			if ( '' === $value ) {
				continue;
			}

			$fold = strtolower( $value );

			if ( ! isset( $values[ $fold ] ) ) {
				$values[ $fold ] = $value;
			}
		}

		DB::table( 'nvoos_place_amenities' )->where( 'place_id', $model->id )->delete();

		if ( array() === $values ) {
			return;
		}

		$rows = array();

		foreach ( $values as $value ) {
			$rows[] = array(
				'place_id'    => (int) $model->id,
				'amenity'     => (string) $value,
				'amenity_key' => strtolower( (string) $value ),
			);
		}

		DB::table( 'nvoos_place_amenities' )->insertOrIgnore( $rows );
	}

	/**
	 * A unique slug for the place, excluding its own row on update.
	 */
	private function uniqueSlug( Place $place, ?int $ignoreId ): string {
		$source = trim( (string) $place->slug );

		if ( '' === $source ) {
			$source = $place->title;
		}

		$base = Str::slug( html_entity_decode( $source, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );

		if ( '' === $base ) {
			$base = 'place';
		}

		$slug   = $base;
		$suffix = 2;

		while ( $this->slugTaken( $slug, $ignoreId ) ) {
			$slug = $base . '-' . $suffix;
			++$suffix;
		}

		return $slug;
	}

	/**
	 * Whether another place already owns the slug.
	 */
	private function slugTaken( string $slug, ?int $ignoreId ): bool {
		return NvoosPlace::query()
			->where( 'slug', $slug )
			->when(
				null !== $ignoreId,
				static fn ( Builder $query ): Builder => $query->where( 'id', '<>', $ignoreId )
			)
			->exists();
	}

	/**
	 * Build a Place from a stored row.
	 */
	private function hydrate( NvoosPlace $row ): Place {
		$data = is_array( $row->data ) ? $row->data : array();

		$categories = array();
		$locations  = array();
		$tags       = array();

		foreach ( $row->terms as $term ) {
			$value = new PlaceTerm( (int) $term->id, (string) $term->name, (string) $term->slug );

			switch ( $term->taxonomy ) {
				case self::TAXONOMY_CATEGORY:
					$categories[] = $value;
					break;

				case self::TAXONOMY_LOCATION:
					$locations[] = $value;
					break;

				case self::TAXONOMY_TAG:
					$tags[] = $value;
					break;
			}
		}

		return new Place(
			(int) $row->id,
			(string) $row->title,
			(string) ( $row->description ?? '' ),
			null === $row->slug ? null : (string) $row->slug,
			isset( $data['address'] ) && is_array( $data['address'] ) ? PlaceAddress::fromArray( $data['address'] ) : null,
			isset( $data['coordinates'] ) && is_array( $data['coordinates'] ) ? GeoPoint::fromArray( $data['coordinates'] ) : null,
			isset( $data['phone'] ) && is_string( $data['phone'] ) ? $data['phone'] : null,
			isset( $data['email'] ) && is_string( $data['email'] ) ? $data['email'] : null,
			isset( $data['website'] ) && is_string( $data['website'] ) ? $data['website'] : null,
			PlaceSocials::fromArray( isset( $data['socials'] ) && is_array( $data['socials'] ) ? $data['socials'] : array() ),
			$this->hydrateRating( $row, $data ),
			null === $row->price_level ? null : (int) $row->price_level,
			$this->hydrateHours( $data['hours'] ?? null ),
			is_array( $data['amenities'] ?? null ) ? array_values( array_map( 'strval', $data['amenities'] ) ) : array(),
			is_array( $data['gallery'] ?? null ) ? array_values( array_map( 'strval', $data['gallery'] ) ) : array(),
			$categories,
			$locations,
			$tags,
			null === $row->type || '' === trim( (string) $row->type ) ? null : (string) $row->type,
			(bool) $row->featured,
			(int) $row->views,
			(int) $row->reviews_count,
			is_array( $data['criteria'] ?? null ) ? $data['criteria'] : array(),
			(bool) $row->claimable,
			(bool) $row->claim_approved,
			isset( $data['googlePlaceId'] ) && is_string( $data['googlePlaceId'] ) ? $data['googlePlaceId'] : null,
			isset( $data['tripadvisorLocationId'] ) && is_string( $data['tripadvisorLocationId'] ) ? $data['tripadvisorLocationId'] : null,
			isset( $data['bookingHotelId'] ) && is_string( $data['bookingHotelId'] ) ? $data['bookingHotelId'] : null,
			isset( $data['ubereatsStoreId'] ) && is_string( $data['ubereatsStoreId'] ) ? $data['ubereatsStoreId'] : null,
			null === $row->legacy_id ? null : (int) $row->legacy_id,
			$this->moment( $row->created_at ),
			$this->moment( $row->updated_at ),
			$this->hydrateParentPlaceId( $data ),
			$this->hydrateRelationshipType( $data ),
			$this->hydrateSourceUrl( $data ),
			$this->hydrateReviewDistribution( $data ),
			$this->hydrateDetails( $data ),
		);
	}

	/**
	 * The rating half of hydration: the promoted column plus its own count.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function hydrateRating( NvoosPlace $row, array $data ): ?PlaceRating {
		if ( null === $row->rating ) {
			return null;
		}

		$count = isset( $data['rating'] ) && is_array( $data['rating'] )
			? (int) ( $data['rating']['reviewsCount'] ?? 0 )
			: 0;

		try {
			return new PlaceRating( (float) $row->rating, $count );
		} catch ( InvalidArgumentException $exception ) {
			return null;
		}
	}

	/**
	 * Rebuild the opening-hours list, skipping entries this build cannot read.
	 *
	 * @param mixed $raw Stored `hours` value.
	 * @return list<OpeningHours>
	 */
	private function hydrateHours( mixed $raw ): array {
		$hours = array();

		if ( ! is_array( $raw ) ) {
			return $hours;
		}

		foreach ( $raw as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$day = DayOfWeek::tryFrom( (string) ( $entry['day'] ?? '' ) );

			if ( null === $day ) {
				continue;
			}

			$opens  = (string) ( $entry['opens'] ?? '00:00' );
			$closes = (string) ( $entry['closes'] ?? '00:00' );

			try {
				$hours[] = ( '00:00' === $opens && '00:00' === $closes )
					? OpeningHours::closed( $day )
					: new OpeningHours( $day, $opens, $closes );
			} catch ( InvalidArgumentException $exception ) {
				continue;
			}
		}

		return $hours;
	}

	/**
	 * The composite facts stored as JSON.
	 *
	 * `details` is written as the residual: the aggregate models criteria,
	 * claim state, `google_url` and the legacy id as first-class fields, so the
	 * catch-all must not carry them a second time.
	 *
	 * @return array<string, mixed>
	 */
	private function packData( Place $place ): array {
		return array(
			'address'               => null === $place->address ? null : $place->address->toArray(),
			'coordinates'           => null === $place->coordinates ? null : $place->coordinates->toArray(),
			'phone'                 => $place->phone,
			'email'                 => $place->email,
			'website'               => $place->website,
			'socials'               => $place->socials->toArray(),
			'rating'                => null === $place->rating ? null : $place->rating->toArray(),
			'hours'                 => array_map(
				static fn ( OpeningHours $hours ): array => $hours->toArray(),
				$place->hours
			),
			'amenities'             => array_values( $place->amenities ),
			'gallery'               => array_values( $place->gallery ),
			'criteria'              => $place->criteria,
			'googlePlaceId'         => $place->googlePlaceId,
			'tripadvisorLocationId' => $place->tripadvisorLocationId,
			'bookingHotelId'        => $place->bookingHotelId,
			'ubereatsStoreId'       => $place->ubereatsStoreId,
			'parentPlaceId'         => $place->parentPlaceId,
			'relationshipType'      => $place->relationshipType,
			'sourceUrl'             => $place->sourceUrl,
			'reviewDistribution'    => null === $place->reviewDistribution ? null : $place->reviewDistribution->toArray(),
			'details'               => Place::residualDetails( $place->details ),
		);
	}

	/**
	 * The stored parent id, when it names a positive place.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function hydrateParentPlaceId( array $data ): ?int {
		$value = $data['parentPlaceId'] ?? null;

		return is_numeric( $value ) && (int) $value > 0 ? (int) $value : null;
	}

	/**
	 * The stored relationship, when it is in the aggregate's vocabulary.
	 *
	 * A legacy row may carry a value the aggregate does not know; it is dropped
	 * rather than failing hydration for the whole place.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function hydrateRelationshipType( array $data ): ?string {
		$value = $data['relationshipType'] ?? null;

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = strtolower( trim( $value ) );

		return in_array( $value, Place::RELATIONSHIPS, true ) ? $value : null;
	}

	/**
	 * The stored provenance URL, when it is an absolute http(s) URL.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function hydrateSourceUrl( array $data ): ?string {
		$value = $data['sourceUrl'] ?? null;

		return is_string( $value ) && Place::isSourceUrl( $value ) ? $value : null;
	}

	/**
	 * The stored per-star counts, when they are a usable map.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function hydrateReviewDistribution( array $data ): ?ReviewDistribution {
		try {
			return ReviewDistribution::fromValue( $data['reviewDistribution'] ?? null );
		} catch ( InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * The stored detail bag, minus the facts the aggregate models.
	 *
	 * @param array<string, mixed> $data Stored composite facts.
	 *
	 * @return array<string, mixed>
	 */
	private function hydrateDetails( array $data ): array {
		return is_array( $data['details'] ?? null ) ? Place::residualDetails( $data['details'] ) : array();
	}

	/**
	 * A stored timestamp as an immutable moment.
	 */
	private function moment( mixed $value ): ?DateTimeImmutable {
		return $value instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface( $value ) : null;
	}

	/**
	 * Escape a LIKE operand so `%`, `_` and the escape character are literal.
	 *
	 * The escape character is `!`, spelled in every clause as
	 * `like ? escape '!'`: SQLite has no default LIKE escape character, so the
	 * MySQL backslash form would behave differently between the suite and
	 * production.
	 */
	private static function likeValue( string $value ): string {
		return str_replace(
			array( '!', '%', '_' ),
			array( '!!', '!%', '!_' ),
			$value
		);
	}
}
