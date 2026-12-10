<?php
/**
 * Eloquent model for one place amenity.
 *
 * A query index beside `nvoos_places.data.amenities`, which stays the
 * canonical read. The pair is unique, so writing the same label twice is a
 * no-op; the index on `amenity` is what makes `has_amenity` a key lookup
 * rather than a JSON extraction.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

class NvoosPlaceAmenity extends Model {

	/**
	 * The table associated with the model.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_place_amenities';

	/**
	 * The pivot has no timestamps.
	 *
	 * @var bool
	 */
	public $timestamps = false;

	/**
	 * Mass-assignable attributes.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array( 'place_id', 'amenity', 'amenity_key' );

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'place_id' => 'integer',
	);
}
