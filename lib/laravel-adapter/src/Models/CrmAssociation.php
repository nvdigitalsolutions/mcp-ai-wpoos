<?php

/**
 * A typed association edge.
 *
 * The row is storage; the type pack and cardinality live in
 * {@see \Nvoos\Core\Domain\Crm\AssociationType} and
 * {@see \Nvoos\Core\Application\Crm\AssociationService}.
 *
 * @package Nvoos\Laravel
 * @since   1.9.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Models;

use Illuminate\Database\Eloquent\Model;
use Nvoos\Laravel\Models\Concerns\BelongsToTenant;

class CrmAssociation extends Model {

	use BelongsToTenant;

	/**
	 * The table.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_crm_associations';

	/**
	 * Columns a writer may set.
	 *
	 * `tenant_id` is absent on purpose.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'from_type',
		'from_id',
		'to_type',
		'to_id',
		'relation',
		'meta',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'from_id' => 'integer',
		'to_id'   => 'integer',
		'meta'    => 'array',
	);
}
