<?php
/**
 * Create the tables behind PlaceStoreInterface.
 *
 * The Laravel host for the Places contracts. Three tables: the places
 * themselves, one term dictionary, and the pivot between them.
 *
 * ## Promoted columns, JSON facts
 *
 * Every column a query filters or sorts on is a real column: `featured`,
 * `rating`, `views`, `reviews_count`, `price_level`, `type`, `created_at`.
 * Ordering a directory by rating must not depend on a JSON extraction whose
 * spelling differs between MySQL and SQLite, and a promoted column is also what
 * lets the "unrated sort last, and are never dropped" rule be a plain CASE
 * expression rather than a join.
 *
 * The composite facts - address, coordinates, socials, opening hours,
 * amenities, gallery, criteria, provider identifiers - live in `data` as JSON,
 * because nothing filters or orders on them and a column per fact would make
 * the table a schema of its own. `address_text` is the exception: free-text
 * search covers the address, so the one-line form is materialised beside it.
 *
 * ## Terms
 *
 * A term is (taxonomy, slug) unique and carries its display name, which is what
 * a facet bucket prints. The pivot is unique per pair, so attaching a term
 * twice is a no-op rather than a duplicate count. No foreign keys: the store
 * deletes pivots in the same transaction as the place, and the adapter has to
 * run on a host whose engine may not enforce them (the package suite runs on
 * SQLite).
 *
 * ## No tenant column
 *
 * A place catalogue is site content, like posts and products, and the core
 * contracts carry no tenant: the WordPress host has one install per site and
 * the Laravel host serves one directory per deployment. An estate-scoped
 * directory would need a tenant dimension in `Place` and `PlaceQuery` first;
 * adding a column here without it would filter nothing.
 *
 * @package Nvoos\Laravel
 * @since   1.7.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {

	public function up(): void {
		Schema::create( 'nvoos_places', function ( Blueprint $table ) {
			$table->charset   = 'utf8mb4';
			$table->collation = 'utf8mb4_unicode_ci';

			$table->id();
			$table->string( 'title', 191 );
			$table->string( 'slug', 191 )->unique();
			$table->longText( 'description' )->nullable();

			// The one-line form the free-text search matches: the address parts
			// concatenated by the store on every save.
			$table->text( 'address_text' )->nullable();

			// Sort and filter columns. `rating` is nullable because "no rating"
			// is a fact about a listing, not a zero, and the ordering keeps it
			// last without dropping the row.
			$table->boolean( 'featured' )->default( false )->index();
			$table->decimal( 'rating', 3, 2 )->nullable()->index();
			$table->unsignedInteger( 'views' )->default( 0 );
			$table->unsignedInteger( 'reviews_count' )->default( 0 );
			$table->unsignedTinyInteger( 'price_level' )->nullable();
			$table->string( 'type', 191 )->nullable()->index();
			$table->boolean( 'claimable' )->default( false );
			$table->boolean( 'claim_approved' )->default( false );

			// Id in the source system, kept for redirects and re-imports.
			$table->unsignedBigInteger( 'legacy_id' )->nullable()->index();

			// Address, coordinates, socials, hours, amenities, gallery, criteria,
			// provider ids. Facts no query orders on.
			$table->json( 'data' )->nullable();

			$table->timestamps();

			$table->index( array( 'created_at', 'id' ) );
		} );

		Schema::create( 'nvoos_place_terms', function ( Blueprint $table ) {
			$table->charset   = 'utf8mb4';
			$table->collation = 'utf8mb4_unicode_ci';

			$table->id();
			$table->string( 'taxonomy', 32 );
			$table->string( 'name', 191 );
			$table->string( 'slug', 191 )->index();
			$table->timestamps();

			$table->unique( array( 'taxonomy', 'slug' ) );
		} );

		Schema::create( 'nvoos_place_term', function ( Blueprint $table ) {
			$table->charset   = 'utf8mb4';
			$table->collation = 'utf8mb4_unicode_ci';

			$table->unsignedBigInteger( 'place_id' )->index();
			$table->unsignedBigInteger( 'term_id' )->index();

			$table->unique( array( 'place_id', 'term_id' ) );
		} );
	}

	public function down(): void {
		Schema::dropIfExists( 'nvoos_place_term' );
		Schema::dropIfExists( 'nvoos_place_terms' );
		Schema::dropIfExists( 'nvoos_places' );
	}
};
