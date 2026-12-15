<?php

/**
 * A contact's CRM do-not-disturb row.
 *
 * The row is storage; {@see \Nvoos\Core\Domain\Crm\DndState} is the verdict.
 * `status`, `scope`, `direction` and the reason pack are validated by the value
 * object, so the model accepts them as plain strings.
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

class CrmDnd extends Model {

	use BelongsToTenant;

	/**
	 * The table.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_crm_dnd';

	/**
	 * Columns a writer may set.
	 *
	 * `tenant_id` is absent on purpose: the scope stamps it and a request body
	 * must not select an estate.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'contact_id',
		'status',
		'scope',
		'direction',
		'channels',
		'reason_code',
		'note',
		'set_by',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'contact_id' => 'integer',
		'channels'   => 'array',
		'set_by'     => 'integer',
	);
}
