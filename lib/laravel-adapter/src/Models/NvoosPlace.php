<?php
/**
 * Eloquent model for a place.
 *
 * Used by {@see \Nvoos\Laravel\Adapter\PlaceStore}. Filter and order columns
 * are real attributes; the composite facts travel in `data`, which the cast
 * decodes once per row.
 *
 * `slug` is fillable because the store resolves the final unique value before
 * filling. `created_at` and `updated_at` stay out of the fillable list so a
 * caller cannot stamp a row through a mass assignment; the store sets them the
 * way Eloquent normally does.
 *
 * @package Nvoos\Laravel
 * @since   1.7.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NvoosPlace extends Model {

	/**
	 * The table associated with the model.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_places';

	/**
	 * Mass-assignable attributes.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'title',
		'slug',
		'description',
		'address_text',
		'latitude',
		'longitude',
		'featured',
		'rating',
		'views',
		'reviews_count',
		'price_level',
		'type',
		'claimable',
		'claim_approved',
		'legacy_id',
		'data',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'data'           => 'array',
		'featured'       => 'boolean',
		'claimable'      => 'boolean',
		'claim_approved' => 'boolean',
		'rating'         => 'float',
		'latitude'       => 'float',
		'longitude'      => 'float',
		'views'          => 'integer',
		'reviews_count'  => 'integer',
		'price_level'    => 'integer',
		'legacy_id'      => 'integer',
		'created_at'     => 'datetime',
		'updated_at'     => 'datetime',
	);

	/**
	 * Every term on the place, across the three axes.
	 */
	public function terms(): BelongsToMany {
		return $this->belongsToMany( NvoosPlaceTerm::class, 'nvoos_place_term', 'place_id', 'term_id' );
	}

	/**
	 * The amenity index, one row per label.
	 */
	public function amenities(): HasMany {
		return $this->hasMany( NvoosPlaceAmenity::class, 'place_id' );
	}
}
