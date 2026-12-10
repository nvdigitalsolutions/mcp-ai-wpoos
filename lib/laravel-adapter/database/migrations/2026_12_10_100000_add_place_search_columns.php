<?php
/**
 * Promote the place facts a directory filter reads.
 *
 * `PlaceFilterStoreInterface` adds four filters to the browse contract: an
 * exact price tier, one amenity, a radius and "not closed now". Two of them
 * need a column the create migration deliberately did not have:
 *
 * - **Coordinates.** The create migration stored them in `data` because
 *   nothing ordered on them. A radius query must, so latitude and longitude
 *   become real columns with one composite index — the standard portable
 *   shape: a bounding box narrows the candidate set through the index and the
 *   exact great-circle test runs in PHP, because trig in SQL is spelled
 *   differently on MySQL, SQLite and PostgreSQL.
 * - **Amenities.** Same rule, and the documented one: a value that is
 *   filtered, sorted or joined on belongs in a normalised table, not a JSON
 *   document. `nvoos_place_amenities` is that table; `data.amenities` stays
 *   the canonical read so hydration does not depend on this migration having
 *   run, and the pivot is the query index beside it.
 *
 * The backfill is in PHP rather than SQL: it has to decode a JSON document, and
 * `json_decode` reads the same on all four engines the package supports.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

	public function up(): void {
		Schema::table(
			'nvoos_places',
			static function ( Blueprint $table ): void {
				$table->decimal( 'latitude', 10, 7 )->nullable();
				$table->decimal( 'longitude', 10, 7 )->nullable();

				$table->index( array( 'latitude', 'longitude' ) );
			}
		);

		Schema::create(
			'nvoos_place_amenities',
			static function ( Blueprint $table ): void {
				$table->charset   = 'utf8mb4';
				$table->collation = 'utf8mb4_unicode_ci';

				$table->id();
				$table->unsignedBigInteger( 'place_id' );
				$table->string( 'amenity', 191 );

				// The filter key: `strtolower()` of the label, written and queried
				// by the store in PHP so MySQL, SQLite and PostgreSQL agree. A
				// plain column comparison would be case-insensitive on MySQL's
				// collation and case-sensitive on SQLite, which is the kind of
				// drift a shared contract cannot have.
				$table->string( 'amenity_key', 191 );

				$table->unique( array( 'place_id', 'amenity_key' ) );
				$table->index( 'amenity_key' );
			}
		);

		$this->backfill();
	}

	public function down(): void {
		Schema::dropIfExists( 'nvoos_place_amenities' );

		Schema::table(
			'nvoos_places',
			static function ( Blueprint $table ): void {
				$table->dropIndex( array( 'latitude', 'longitude' ) );
				$table->dropColumn( array( 'latitude', 'longitude' ) );
			}
		);
	}

	/**
	 * Fill the new columns from the JSON facts already stored.
	 */
	private function backfill(): void {
		DB::table( 'nvoos_places' )
			->select( array( 'id', 'data' ) )
			->orderBy( 'id' )
			->chunkById(
				500,
				function ( $rows ): void {
					foreach ( $rows as $row ) {
						$data = is_string( $row->data ) ? json_decode( $row->data, true ) : null;

						if ( ! is_array( $data ) ) {
							continue;
						}

						$this->backfillCoordinates( (int) $row->id, $data );
						$this->backfillAmenities( (int) $row->id, $data );
					}
				}
			);
	}

	/**
	 * Promote a stored coordinate pair.
	 *
	 * @param int                  $id   Place id.
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function backfillCoordinates( int $id, array $data ): void {
		$coordinates = $data['coordinates'] ?? null;

		if ( ! is_array( $coordinates ) ) {
			return;
		}

		$latitude  = $coordinates['latitude'] ?? null;
		$longitude = $coordinates['longitude'] ?? null;

		if ( ! is_numeric( $latitude ) || ! is_numeric( $longitude ) ) {
			return;
		}

		DB::table( 'nvoos_places' )->where( 'id', $id )->update(
			array(
				'latitude'  => (float) $latitude,
				'longitude' => (float) $longitude,
			)
		);
	}

	/**
	 * Index a stored amenity list.
	 *
	 * @param int                  $id   Place id.
	 * @param array<string, mixed> $data Stored composite facts.
	 */
	private function backfillAmenities( int $id, array $data ): void {
		$amenities = $data['amenities'] ?? null;

		if ( ! is_array( $amenities ) || array() === $amenities ) {
			return;
		}

		$values = array();

		foreach ( $amenities as $amenity ) {
			if ( ! is_string( $amenity ) ) {
				continue;
			}

			$value = trim( $amenity );

			if ( '' !== $value ) {
				$values[ $value ] = true;
			}
		}

		if ( array() === $values ) {
			return;
		}

		$rows = array();

		foreach ( array_keys( $values ) as $value ) {
			$rows[] = array(
				'place_id'    => $id,
				'amenity'     => (string) $value,
				'amenity_key' => strtolower( (string) $value ),
			);
		}

		DB::table( 'nvoos_place_amenities' )->insertOrIgnore( $rows );
	}
};
