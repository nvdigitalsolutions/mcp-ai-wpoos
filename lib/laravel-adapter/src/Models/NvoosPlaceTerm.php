<?php
/**
 * Eloquent model for a place term.
 *
 * One dictionary across three axes, distinguished by `taxonomy`. A separate
 * table per axis would triplicate the resolver and give a shared slug
 * ("family-friendly") three ids; the axes are already typed on the `Place`
 * entity, so the storage does not need to repeat the split.
 *
 * The display name follows the latest write. It is what a facet bucket prints,
 * so a renamed label must travel rather than pinning the first spelling.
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

class NvoosPlaceTerm extends Model {

	/**
	 * The table associated with the model.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_place_terms';

	/**
	 * Mass-assignable attributes.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'taxonomy',
		'name',
		'slug',
	);
}
