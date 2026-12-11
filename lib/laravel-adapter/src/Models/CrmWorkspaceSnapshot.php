<?php

/**
 * A CRM workspace snapshot row.
 *
 * `sections` is the applied section map the import service returns; `unknown`
 * holds sections from a newer bundle so a later version can read them.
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

class CrmWorkspaceSnapshot extends Model {

	use BelongsToTenant;

	/**
	 * The table.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_crm_workspace_snapshots';

	/**
	 * Columns a writer may set.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'workspace_id',
		'sections',
		'unknown',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'sections' => 'array',
		'unknown'  => 'array',
	);
}
