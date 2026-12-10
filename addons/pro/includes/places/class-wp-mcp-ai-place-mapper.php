<?php
/**
 * Maps a WordPress place post to the Nvoos\Core Place entity and back.
 *
 * The domain layer in `lib/core` knows nothing about WordPress. This adapter is
 * the single place where the `mcp_ai_place` CPT, its `_place_*` meta and its
 * three taxonomies are read into the framework-agnostic entity, and where an
 * entity is turned back into the argument array that
 * `WP_MCP_AI_Place_Helper::save_place_meta()` already owns.
 *
 * Two rules make the mapping safe to reason about:
 *
 * 1. Facts are read defensively. A place imported from a legacy theme is
 *    routinely thin — a name, an address and nothing else — so every lookup has
 *    a null answer and no field is invented to fill a gap.
 * 2. Writing never clobbers what it did not read. Fields absent from the entity
 *    are omitted from the argument array rather than written as empty, because
 *    the helper treats `isset()` as "the caller wants this stored".
 *
 * Opening hours are the one place where a migration needs real parsing work:
 * a directory's source data arrives as `"09:00 - 17:00"`, as `[open, close]`,
 * as `{open, close, closed}`, and often in 12-hour form. All four are accepted
 * here so the importer does not have to pre-normalise them.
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

// The Nvoos\Core domain is camelCase by contract; this adapter reads it.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

// The domain entity only exists in the complete build. On a base+pro install
// lib/core is absent, so this file declares nothing rather than fataling at the
// `use`-resolved constructor signature.
if ( ! class_exists( 'Nvoos\\Core\\Domain\\Entity\\Place' ) ) {
	return;
}

use Nvoos\Core\Domain\Entity\Place;
use Nvoos\Core\Domain\ValueObject\DayOfWeek;
use Nvoos\Core\Domain\ValueObject\GeoPoint;
use Nvoos\Core\Domain\ValueObject\OpeningHours;
use Nvoos\Core\Domain\ValueObject\PlaceAddress;
use Nvoos\Core\Domain\ValueObject\PlaceRating;
use Nvoos\Core\Domain\ValueObject\PlaceSocials;
use Nvoos\Core\Domain\ValueObject\PlaceTerm;
use Nvoos\Core\Domain\ValueObject\ReviewDistribution;

/**
 * Stateless WP_Post / Place translation.
 */
final class WP_MCP_AI_Place_Mapper {

	/**
	 * Post type the mapper reads.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_place';

	/**
	 * Taxonomy that carries the "what to do" axis.
	 *
	 * @var string
	 */
	const TAXONOMY_CATEGORY = 'mcp_ai_place_type';

	/**
	 * Taxonomy that carries the "where to go" axis.
	 *
	 * @var string
	 */
	const TAXONOMY_LOCATION = 'mcp_ai_place_location';

	/**
	 * Taxonomy that carries free-form tags.
	 *
	 * @var string
	 */
	const TAXONOMY_TAG = 'mcp_ai_place_tag';

	/**
	 * Day keys a legacy import may use, mapped to the canonical enum.
	 *
	 * Three-letter and plural spellings are common in exported data; a typo
	 * outside this table is treated as an unknown day (dropped) rather than
	 * guessed, because guessing shifts a place's hours to the wrong day.
	 *
	 * @var array<string, string>
	 */
	const DAY_ALIASES = array(
		'mon'       => 'monday',
		'monday'    => 'monday',
		'tue'       => 'tuesday',
		'tues'      => 'tuesday',
		'tuesday'   => 'tuesday',
		'wed'       => 'wednesday',
		'weds'      => 'wednesday',
		'wednesday' => 'wednesday',
		'thu'       => 'thursday',
		'thur'      => 'thursday',
		'thurs'     => 'thursday',
		'thursday'  => 'thursday',
		'fri'       => 'friday',
		'friday'    => 'friday',
		'sat'       => 'saturday',
		'saturday'  => 'saturday',
		'sun'       => 'sunday',
		'sunday'    => 'sunday',
	);

	/**
	 * Read one place post into the domain entity.
	 *
	 * Returns null when the post is not a place, or when it has no usable title
	 * — the entity refuses a blank name, and inventing one ("Untitled") would
	 * publish a fact nobody supplied.
	 *
	 * @param \WP_Post $post Post to read.
	 * @return Place|null
	 */
	public static function to_place( $post ) {
		if ( ! $post instanceof \WP_Post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$title = trim( (string) $post->post_title );

		if ( '' === $title ) {
			return null;
		}

		$place_id = (int) $post->ID;
		$details  = get_post_meta( $place_id, '_place_details', true );
		$details  = is_array( $details ) ? $details : array();

		try {
			return new Place(
				$place_id,
				$title,
				(string) $post->post_content,
				'' !== (string) $post->post_name ? (string) $post->post_name : null,
				self::read_address( $place_id ),
				self::read_coordinates( $place_id ),
				self::read_string_meta( $place_id, '_place_phone' ),
				self::read_string_meta( $place_id, '_place_email' ),
				self::read_string_meta( $place_id, '_place_website' ),
				self::read_socials( $place_id, $details ),
				self::read_rating( $place_id ),
				self::read_price_level( $place_id ),
				self::parse_business_hours( get_post_meta( $place_id, '_place_business_hours', true ) ),
				self::read_string_list( $place_id, '_place_amenities' ),
				self::read_gallery( $place_id ),
				self::read_terms( $place_id, self::TAXONOMY_CATEGORY ),
				self::read_terms( $place_id, self::TAXONOMY_LOCATION ),
				self::read_terms( $place_id, self::TAXONOMY_TAG ),
				self::read_string_meta( $place_id, '_place_type' ),
				self::read_flag( $place_id, '_place_featured' ),
				absint( get_post_meta( $place_id, '_place_view_count', true ) ),
				absint( get_post_meta( $place_id, '_place_reviews_count', true ) ),
				self::read_criteria( $details ),
				self::read_detail_flag( $details, 'claimable' ),
				self::read_detail_flag( $details, 'claim_approved' ),
				self::read_string_meta( $place_id, '_place_google_place_id' ),
				self::read_string_meta( $place_id, '_place_tripadvisor_location_id' ),
				self::read_string_meta( $place_id, '_place_booking_hotel_id' ),
				self::read_string_meta( $place_id, '_place_ubereats_store_id' ),
				self::read_legacy_id( $details ),
				self::read_date( (string) $post->post_date_gmt ),
				self::read_date( (string) $post->post_modified_gmt ),
				self::read_parent_place_id( $post ),
				self::read_relationship_type( $place_id ),
				self::read_source_url( $place_id ),
				self::read_review_distribution( $place_id ),
				Place::residualDetails( $details )
			);
		} catch ( \InvalidArgumentException $exception ) {
			// A malformed legacy row must not take a whole catalogue render
			// down. The store reports the skipped row through its own query.
			return null;
		}
	}

	/**
	 * Build the argument array `save_place_meta()` understands.
	 *
	 * Only facts that are present are emitted: the helper writes every key the
	 * caller `isset()`s, so a null would become a stored empty value and erase
	 * data the entity never carried.
	 *
	 * @param Place $place Entity to write.
	 * @return array<string, mixed>
	 */
	public static function to_arguments( Place $place ) {
		$arguments = array(
			'name'        => $place->title,
			'description' => $place->description,
		);

		if ( null !== $place->slug ) {
			$arguments['slug'] = $place->slug;
		}

		if ( null !== $place->address ) {
			$arguments['address'] = $place->address->formatted();

			foreach ( self::address_parts( $place->address ) as $key => $value ) {
				if ( null !== $value ) {
					$arguments[ $key ] = $value;
				}
			}
		}

		if ( null !== $place->coordinates ) {
			$arguments['latitude']  = $place->coordinates->latitude;
			$arguments['longitude'] = $place->coordinates->longitude;
		}

		if ( null !== $place->phone ) {
			$arguments['phone'] = $place->phone;
		}

		if ( null !== $place->email ) {
			$arguments['email'] = $place->email;
		}

		if ( null !== $place->website ) {
			$arguments['website'] = $place->website;
		}

		$socials = array(
			'facebook'    => $place->socials->facebook,
			'instagram'   => $place->socials->instagram,
			'twitter'     => $place->socials->twitter,
			'youtube'     => $place->socials->youtube,
			'tripadvisor' => $place->socials->tripadvisor,
			'booking'     => $place->socials->booking,
			'ubereats'    => $place->socials->ubereats,
			'google_url'  => $place->socials->google,
		);

		foreach ( $socials as $key => $url ) {
			if ( null !== $url ) {
				$arguments[ $key ] = $url;
			}
		}

		if ( null !== $place->rating ) {
			$arguments['rating']        = $place->rating->value;
			$arguments['reviews_count'] = $place->rating->reviewsCount;
		} elseif ( $place->reviewsCount > 0 ) {
			$arguments['reviews_count'] = $place->reviewsCount;
		}

		if ( null !== $place->priceLevel ) {
			$arguments['price_level'] = $place->priceLevel;
		}

		if ( array() !== $place->hours ) {
			$arguments['business_hours'] = self::format_business_hours( $place->hours );
		}

		if ( array() !== $place->amenities ) {
			$arguments['amenities'] = $place->amenities;
		}

		if ( array() !== $place->gallery ) {
			$arguments['gallery'] = $place->gallery;
		}

		$arguments['place_type'] = self::term_slugs( $place->categories );
		$arguments['location']   = self::term_slugs( $place->locations );
		$arguments['tags']       = self::term_slugs( $place->tags );

		if ( null !== $place->type ) {
			$arguments['type'] = $place->type;
		}

		$arguments['featured'] = $place->featured;
		$arguments['views']    = $place->views;

		if ( array() !== $place->criteria ) {
			$arguments['criteria'] = $place->criteria;
		}

		$arguments['claimable']      = $place->claimable;
		$arguments['claim_approved'] = $place->claimApproved;

		if ( null !== $place->googlePlaceId ) {
			$arguments['google_place_id'] = $place->googlePlaceId;
		}

		if ( null !== $place->tripadvisorLocationId ) {
			$arguments['tripadvisor_location_id'] = $place->tripadvisorLocationId;
		}

		if ( null !== $place->bookingHotelId ) {
			$arguments['booking_hotel_id'] = $place->bookingHotelId;
		}

		if ( null !== $place->ubereatsStoreId ) {
			$arguments['ubereats_store_id'] = $place->ubereatsStoreId;
		}

		if ( null !== $place->legacyId ) {
			$arguments['legacy_id'] = $place->legacyId;
		}

		if ( null !== $place->relationshipType ) {
			$arguments['relationship_type'] = $place->relationshipType;
		}

		if ( null !== $place->sourceUrl ) {
			$arguments['source_url'] = $place->sourceUrl;
		}

		if ( null !== $place->reviewDistribution ) {
			$arguments['review_distribution'] = $place->reviewDistribution->toArray();
		}

		if ( array() !== $place->details ) {
			$arguments['details'] = $place->details;
		}

		return $arguments;
	}

	/**
	 * The parent post, when one is set.
	 *
	 * WordPress stores the hierarchy in `post_parent`, not in meta.
	 *
	 * @param \WP_Post $post Place post.
	 * @return int|null
	 */
	private static function read_parent_place_id( $post ) {
		$parent = isset( $post->post_parent ) ? (int) $post->post_parent : 0;

		return $parent > 0 ? $parent : null;
	}

	/**
	 * The relationship meta, when it is in the aggregate's vocabulary.
	 *
	 * A legacy row may carry a word the aggregate does not know; it maps to null
	 * rather than failing the whole place.
	 *
	 * @param int $place_id Place id.
	 * @return string|null
	 */
	private static function read_relationship_type( $place_id ) {
		$value = self::read_string_meta( $place_id, '_place_relationship_type' );

		if ( null === $value ) {
			return null;
		}

		$value = strtolower( $value );

		return in_array( $value, Place::RELATIONSHIPS, true ) ? $value : null;
	}

	/**
	 * The provenance URL, when it is an absolute http(s) URL.
	 *
	 * @param int $place_id Place id.
	 * @return string|null
	 */
	private static function read_source_url( $place_id ) {
		$value = self::read_string_meta( $place_id, '_place_source_url' );

		return null !== $value && Place::isSourceUrl( $value ) ? $value : null;
	}

	/**
	 * The per-star review counts, when the stored map is usable.
	 *
	 * @param int $place_id Place id.
	 * @return ReviewDistribution|null
	 */
	private static function read_review_distribution( $place_id ) {
		$value = get_post_meta( $place_id, '_place_review_distribution', true );

		try {
			return is_array( $value ) ? ReviewDistribution::fromArray( $value ) : null;
		} catch ( \InvalidArgumentException ) {
			return null;
		}
	}

	/**
	 * The four address parts, keyed by the helper's argument names.
	 *
	 * @param PlaceAddress $address Address value.
	 * @return array<string, string|null>
	 */
	private static function address_parts( PlaceAddress $address ) {
		return array(
			'street'      => $address->street,
			'city'        => $address->city,
			'state'       => $address->state,
			'country'     => $address->country,
			'postal_code' => $address->postalCode,
		);
	}

	/**
	 * Read the address, preferring the structured components.
	 *
	 * A legacy row that only has one formatted line keeps that line as the
	 * street: it is the only street fact available, and dropping it would lose
	 * the address entirely.
	 *
	 * @param int $place_id Place id.
	 * @return PlaceAddress|null
	 */
	private static function read_address( $place_id ) {
		$components = get_post_meta( $place_id, '_place_address_components', true );
		$components = is_array( $components ) ? $components : array();

		$address = PlaceAddress::fromArray( $components );

		if ( ! $address->isEmpty() ) {
			return $address;
		}

		$line = self::read_string_meta( $place_id, '_place_address' );

		if ( null === $line ) {
			return null;
		}

		$address = new PlaceAddress( $line );

		return $address->isEmpty() ? null : $address;
	}

	/**
	 * Read coordinates, rejecting out-of-range or absent pairs.
	 *
	 * @param int $place_id Place id.
	 * @return GeoPoint|null
	 */
	private static function read_coordinates( $place_id ) {
		return GeoPoint::fromArray(
			array(
				'latitude'  => get_post_meta( $place_id, '_place_latitude', true ),
				'longitude' => get_post_meta( $place_id, '_place_longitude', true ),
			)
		);
	}

	/**
	 * Read the site's own rating, ignoring out-of-range legacy values.
	 *
	 * A 0–100 score belongs to a different key (`rating_score` in the legacy
	 * theme) and the importer converts it. A `_place_rating` above five is a
	 * write-side bug, and silently dividing it would hide the bug.
	 *
	 * @param int $place_id Place id.
	 * @return PlaceRating|null
	 */
	private static function read_rating( $place_id ) {
		$raw = get_post_meta( $place_id, '_place_rating', true );

		if ( '' === $raw || null === $raw || ! is_numeric( $raw ) ) {
			return null;
		}

		$value = (float) $raw;

		if ( $value < 0.0 || $value > 5.0 ) {
			return null;
		}

		return new PlaceRating( $value, absint( get_post_meta( $place_id, '_place_reviews_count', true ) ) );
	}

	/**
	 * Read the price tier, clamped to the 1–4 vocabulary.
	 *
	 * @param int $place_id Place id.
	 * @return int|null
	 */
	private static function read_price_level( $place_id ) {
		$level = absint( get_post_meta( $place_id, '_place_price_level', true ) );

		return ( $level >= 1 && $level <= 4 ) ? $level : null;
	}

	/**
	 * Read the outbound profiles.
	 *
	 * Google is not a `_place_*` key: the toolkit stores it in the details
	 * object as `google_url`, matching the legacy theme's `et_google_url`.
	 *
	 * @param int                 $place_id Place id.
	 * @param array<string,mixed> $details  Details object.
	 * @return PlaceSocials
	 */
	private static function read_socials( $place_id, array $details ) {
		return new PlaceSocials(
			self::read_string_meta( $place_id, '_place_facebook' ),
			self::read_string_meta( $place_id, '_place_instagram' ),
			self::read_string_meta( $place_id, '_place_twitter' ),
			self::read_string_meta( $place_id, '_place_youtube' ),
			self::read_string_meta( $place_id, '_place_tripadvisor' ),
			isset( $details['google_url'] ) && is_string( $details['google_url'] ) ? $details['google_url'] : null,
			self::read_string_meta( $place_id, '_place_booking' ),
			self::read_string_meta( $place_id, '_place_ubereats' )
		);
	}

	/**
	 * Read a single trimmed meta string as null when blank.
	 *
	 * @param int    $place_id Place id.
	 * @param string $key      Meta key.
	 * @return string|null
	 */
	private static function read_string_meta( $place_id, $key ) {
		$value = get_post_meta( $place_id, $key, true );

		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );

		return '' === $value ? null : $value;
	}

	/**
	 * Read a meta list of non-empty strings.
	 *
	 * @param int    $place_id Place id.
	 * @param string $key      Meta key.
	 * @return list<string>
	 */
	private static function read_string_list( $place_id, $key ) {
		$value = get_post_meta( $place_id, $key, true );

		if ( ! is_array( $value ) ) {
			return array();
		}

		$list = array();

		foreach ( $value as $entry ) {
			if ( is_string( $entry ) && '' !== trim( $entry ) ) {
				$list[] = trim( $entry );
			}
		}

		return array_values( array_unique( $list ) );
	}

	/**
	 * Read a boolean meta flag.
	 *
	 * @param int    $place_id Place id.
	 * @param string $key      Meta key.
	 * @return bool
	 */
	private static function read_flag( $place_id, $key ) {
		return (bool) get_post_meta( $place_id, $key, true );
	}

	/**
	 * Read a boolean from the details object.
	 *
	 * @param array<string,mixed> $details Details.
	 * @param string              $key     Detail key.
	 * @return bool
	 */
	private static function read_detail_flag( array $details, $key ) {
		return ! empty( $details[ $key ] );
	}

	/**
	 * Read per-criterion averages, dropping non-numeric entries.
	 *
	 * @param array<string,mixed> $details Details.
	 * @return array<string, float>
	 */
	private static function read_criteria( array $details ) {
		if ( empty( $details['criteria'] ) || ! is_array( $details['criteria'] ) ) {
			return array();
		}

		$criteria = array();

		foreach ( $details['criteria'] as $name => $value ) {
			if ( is_string( $name ) && is_numeric( $value ) ) {
				$criteria[ $name ] = (float) $value;
			}
		}

		return $criteria;
	}

	/**
	 * Read the legacy id, when one was imported.
	 *
	 * @param array<string,mixed> $details Details.
	 * @return int|null
	 */
	private static function read_legacy_id( array $details ) {
		if ( ! isset( $details['legacy_id'] ) || ! is_numeric( $details['legacy_id'] ) ) {
			return null;
		}

		$legacy = (int) $details['legacy_id'];

		return $legacy > 0 ? $legacy : null;
	}

	/**
	 * Read the gallery plus the featured image.
	 *
	 * `_thumbnail_id` is an attachment id, not a URL, so `save()` never writes
	 * it — but a caller reading a place needs the hero image it represents.
	 * The featured image is prepended when it is not already in the gallery.
	 *
	 * @param int $place_id Place id.
	 * @return list<string>
	 */
	private static function read_gallery( $place_id ) {
		$gallery = self::read_string_list( $place_id, '_place_gallery' );
		$thumb   = get_the_post_thumbnail_url( $place_id, 'full' );

		if ( is_string( $thumb ) && '' !== $thumb && ! in_array( $thumb, $gallery, true ) ) {
			array_unshift( $gallery, $thumb );
		}

		return $gallery;
	}

	/**
	 * Read a taxonomy as `PlaceTerm` values.
	 *
	 * @param int    $place_id Place id.
	 * @param string $taxonomy Taxonomy.
	 * @return list<PlaceTerm>
	 */
	private static function read_terms( $place_id, $taxonomy ) {
		$terms = wp_get_object_terms( $place_id, $taxonomy );

		if ( ! is_array( $terms ) ) {
			return array();
		}

		$out = array();

		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}

			$name = trim( (string) $term->name );
			$slug = trim( (string) $term->slug );

			if ( '' === $name || '' === $slug ) {
				continue;
			}

			$out[] = new PlaceTerm( (int) $term->term_id, $name, $slug );
		}

		return $out;
	}

	/**
	 * Parse a WordPress GMT date into an immutable value.
	 *
	 * WordPress stores `0000-00-00 00:00:00` for "not set"; that is not a date
	 * and must not become 1970 or a negative timestamp.
	 *
	 * @param string $value GMT date string.
	 * @return \DateTimeImmutable|null
	 */
	private static function read_date( $value ) {
		$value = trim( $value );

		if ( '' === $value || 0 === strpos( $value, '0000-00-00' ) ) {
			return null;
		}

		try {
			return new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $exception ) {
			return null;
		}
	}

	/**
	 * Turn `PlaceTerm` values into their slugs.
	 *
	 * @param array<array-key, PlaceTerm> $terms Terms.
	 * @return list<string>
	 */
	private static function term_slugs( array $terms ) {
		$slugs = array();

		foreach ( $terms as $term ) {
			if ( $term instanceof PlaceTerm && '' !== $term->slug ) {
				$slugs[] = $term->slug;
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Parse the stored hours value into domain values.
	 *
	 * Accepted shapes (a migration has all of them):
	 *
	 *   [ 'monday' => '09:00 - 17:00', 'tuesday' => 'Closed' ]
	 *   [ 'monday' => [ 'open' => '09:00', 'close' => '17:00' ] ]
	 *   [ 'monday' => [ 'open' => '09:00', 'close' => '17:00', 'closed' => false ] ]
	 *   [ [ 'day' => 'monday', 'open' => '09:00', 'close' => '17:00' ] ]
	 *
	 * A day absent from the source stays absent — "unknown", not "closed".
	 *
	 * @param mixed $raw Stored value.
	 * @return list<OpeningHours>
	 */
	public static function parse_business_hours( $raw ) {
		if ( ! is_array( $raw ) || array() === $raw ) {
			return array();
		}

		$by_day = array();

		foreach ( $raw as $key => $entry ) {
			$day = is_string( $key ) ? self::day_from( $key ) : null;

			if ( null === $day && is_array( $entry ) && isset( $entry['day'] ) && is_string( $entry['day'] ) ) {
				$day = self::day_from( $entry['day'] );
			}

			if ( null === $day || isset( $by_day[ $day->value ] ) ) {
				continue;
			}

			$hours = self::parse_day( $day, $entry );

			if ( null !== $hours ) {
				$by_day[ $day->value ] = $hours;
			}
		}

		$ordered = array();

		foreach ( DayOfWeek::sequence() as $day ) {
			if ( isset( $by_day[ $day->value ] ) ) {
				$ordered[] = $by_day[ $day->value ];
			}
		}

		return $ordered;
	}

	/**
	 * Synthesize a canonical hours map from a legacy line and open days.
	 *
	 * A migration that carries only `hours_text` plus the legacy `serve_day`
	 * shorthand still has enough to build structured hours, and dropping them
	 * would render a human line where schema.org data could have been emitted.
	 * The index mapping is documented in the source theme
	 * (`includes/template.php`): `0` = every day, `1`-`7` = Monday-Sunday.
	 *
	 * @param string                 $text       Human window (`9:00 am - 5:00 pm`).
	 * @param array|string|int|float $serve_days Open-days shorthand.
	 * @return array<string, string> Canonical map, empty when no day is known.
	 */
	public static function hours_from_serve_days( $text, $serve_days ) {
		$days = self::serve_days( $serve_days );

		if ( array() === $days ) {
			return array();
		}

		$map = array();

		foreach ( $days as $day ) {
			$hours = self::parse_window_text( $day, (string) $text );

			if ( null === $hours ) {
				continue;
			}

			$map[ $day->value ] = $hours->closed ? 'Closed' : $hours->opens . ' - ' . $hours->closes;
		}

		return $map;
	}

	/**
	 * Normalise the legacy open-days shorthand to ordered days.
	 *
	 * Accepts `0` (every day), `1`-`7`, a list of either, or day names and
	 * three-letter abbreviations. An unknown token is skipped, never guessed.
	 *
	 * @param mixed $value Raw shorthand.
	 * @return list<DayOfWeek>
	 */
	public static function serve_days( $value ) {
		$sequence = DayOfWeek::sequence();
		$tokens   = array();

		if ( is_array( $value ) ) {
			$tokens = $value;
		} elseif ( is_string( $value ) ) {
			$tokens = preg_split( '/[\s,;|]+/', strtolower( trim( $value ) ) );
		} elseif ( is_numeric( $value ) ) {
			$tokens = array( $value );
		}

		$wanted = array();

		foreach ( (array) $tokens as $token ) {
			if ( is_numeric( $token ) ) {
				$index = (int) $token;

				if ( 0 === $index ) {
					return $sequence;
				}

				if ( $index >= 1 && $index <= 7 ) {
					$wanted[ $sequence[ $index - 1 ]->value ] = true;
				}

				continue;
			}

			if ( ! is_string( $token ) ) {
				continue;
			}

			$token = strtolower( trim( $token ) );

			if ( '' === $token ) {
				continue;
			}

			$aliases = array(
				'mon'   => 'monday',
				'tue'   => 'tuesday',
				'tues'  => 'tuesday',
				'wed'   => 'wednesday',
				'thu'   => 'thursday',
				'thur'  => 'thursday',
				'thurs' => 'thursday',
				'fri'   => 'friday',
				'sat'   => 'saturday',
				'sun'   => 'sunday',
			);

			$slug = $aliases[ $token ] ?? $token;

			if ( null !== DayOfWeek::tryFrom( $slug ) ) {
				$wanted[ $slug ] = true;
			}
		}

		$days = array();

		foreach ( $sequence as $day ) {
			if ( isset( $wanted[ $day->value ] ) ) {
				$days[] = $day;
			}
		}

		return $days;
	}

	/**
	 * Parse one day's entry.
	 *
	 * @param DayOfWeek $day   Day.
	 * @param mixed     $entry Raw entry.
	 * @return OpeningHours|null
	 */
	private static function parse_day( DayOfWeek $day, $entry ) {
		if ( is_bool( $entry ) ) {
			return $entry ? null : OpeningHours::closed( $day );
		}

		if ( is_string( $entry ) ) {
			return self::parse_window_text( $day, $entry );
		}

		if ( ! is_array( $entry ) ) {
			return null;
		}

		if ( ! empty( $entry['closed'] ) ) {
			return OpeningHours::closed( $day );
		}

		$opens  = $entry['open'] ?? $entry['opens'] ?? null;
		$closes = $entry['close'] ?? $entry['closes'] ?? null;

		// A list pair, `[ '09:00', '17:00' ]`.
		if ( null === $opens && null === $closes ) {
			$pair = array_values( $entry );

			if ( 2 === count( $pair ) ) {
				$opens  = $pair[0];
				$closes = $pair[1];
			}
		}

		return self::make_hours( $day, $opens, $closes );
	}

	/**
	 * Parse a textual window (`"09:00 - 17:00"`, `"Closed"`, `"24 hours"`).
	 *
	 * @param DayOfWeek $day  Day.
	 * @param string    $text Window text.
	 * @return OpeningHours|null
	 */
	private static function parse_window_text( DayOfWeek $day, $text ) {
		$text = trim( $text );

		if ( '' === $text ) {
			return null;
		}

		$lower = strtolower( $text );

		if ( in_array( $lower, array( 'closed', 'close', 'off', 'rest', 'n/a', 'na' ), true ) ) {
			return OpeningHours::closed( $day );
		}

		if ( false !== strpos( $lower, '24' ) && false !== strpos( $lower, 'hour' ) ) {
			return OpeningHours::allDay( $day );
		}

		if ( in_array( $lower, array( 'all day', 'allday', 'open all day' ), true ) ) {
			return OpeningHours::allDay( $day );
		}

		$parts = preg_split( '/\s*(?:-|–|—|\bto\b)\s*/i', $text );

		if ( ! is_array( $parts ) || 2 !== count( $parts ) ) {
			return null;
		}

		return self::make_hours( $day, $parts[0], $parts[1] );
	}

	/**
	 * Build a day from two clock values, normalising the closed markers.
	 *
	 * `00:00 - 00:00` is the other common legacy spelling of "closed", and a
	 * window ending at `24:00` is clamped to `23:59` because schema.org uses
	 * `23:59` for the end of the day.
	 *
	 * @param DayOfWeek $day    Day.
	 * @param mixed     $opens  Opening value.
	 * @param mixed     $closes Closing value.
	 * @return OpeningHours|null
	 */
	private static function make_hours( DayOfWeek $day, $opens, $closes ) {
		$opens  = self::parse_clock( $opens );
		$closes = self::parse_clock( $closes );

		if ( null === $opens || null === $closes ) {
			return null;
		}

		if ( '00:00' === $opens && '00:00' === $closes ) {
			return OpeningHours::closed( $day );
		}

		if ( '00:00' === $opens && '23:59' === $closes ) {
			return OpeningHours::allDay( $day );
		}

		return new OpeningHours( $day, $opens, $closes );
	}

	/**
	 * Normalise one clock value to `HH:MM`, or null.
	 *
	 * Accepts 24-hour (`9:00`, `09:00`), 12-hour (`9:00 am`, `5pm`) and the
	 * historical `24:00` end-of-day spelling.
	 *
	 * @param mixed $value Raw clock.
	 * @return string|null
	 */
	public static function parse_clock( $value ) {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return null;
		}

		$text = strtolower( trim( (string) $value ) );

		if ( '' === $text ) {
			return null;
		}

		$text = str_replace( '.', ':', $text );

		$meridiem = '';

		if ( preg_match( '/\s*(am|pm)\.?$/', $text, $match ) ) {
			$meridiem = $match[1];
			$text     = trim( substr( $text, 0, -strlen( $match[0] ) ) );
		}

		$hour   = null;
		$minute = 0;

		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $text, $match ) ) {
			$hour   = (int) $match[1];
			$minute = (int) $match[2];
		} elseif ( preg_match( '/^(\d{1,2})$/', $text, $match ) && '' !== $meridiem ) {
			$hour   = (int) $match[1];
			$minute = 0;
		}

		if ( null === $hour ) {
			return null;
		}

		if ( 'pm' === $meridiem ) {
			if ( $hour < 12 ) {
				$hour += 12;
			}
		} elseif ( 'am' === $meridiem ) {
			if ( 12 === $hour ) {
				$hour = 0;
			}
		}

		if ( $minute > 59 || $hour > 24 || $hour < 0 ) {
			return null;
		}

		if ( 24 === $hour ) {
			return 0 === $minute ? '23:59' : null;
		}

		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Render domain hours back into the canonical storage map.
	 *
	 * @param array<array-key, OpeningHours> $hours Hours.
	 * @return array<string, array<string, mixed>>
	 */
	public static function format_business_hours( array $hours ) {
		$out = array();

		foreach ( $hours as $entry ) {
			if ( ! $entry instanceof OpeningHours ) {
				continue;
			}

			if ( $entry->closed ) {
				$out[ $entry->day->value ] = array( 'closed' => true );
				continue;
			}

			$out[ $entry->day->value ] = array(
				'open'  => (string) $entry->opens,
				'close' => (string) $entry->closes,
			);
		}

		return $out;
	}

	/**
	 * Resolve a legacy day key to the canonical enum.
	 *
	 * @param string $key Raw key.
	 * @return DayOfWeek|null
	 */
	private static function day_from( $key ) {
		$key = strtolower( trim( $key ) );
		$key = rtrim( $key, '.' );

		if ( ! isset( self::DAY_ALIASES[ $key ] ) ) {
			return null;
		}

		return DayOfWeek::from( self::DAY_ALIASES[ $key ] );
	}
}
