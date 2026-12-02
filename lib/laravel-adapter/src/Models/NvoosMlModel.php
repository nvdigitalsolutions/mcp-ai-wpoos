<?php
/**
 * Eloquent model for a stored ML artifact.
 *
 * @package Nvoos\Laravel
 * @since   3.2.0
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Models;

use Illuminate\Database\Eloquent\Model;

class NvoosMlModel extends Model {

	/**
	 * The table associated with the model.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_ml_models';

	/**
	 * Mass-assignable attributes.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'tenant_id',
		'algorithm',
		'version',
		'parent_version',
		'params',
		'seed',
		'feature_spec',
		'metrics',
		'model_card',
		'calibration',
		'payload',
		'payload_bytes',
		'payload_checksum',
		'content_hash',
		'training_data_hash',
		'code_version',
		'size_bytes',
		'created_by',
	);

	/**
	 * Attribute casting.
	 *
	 * The payload stays a string on purpose: it is serialiser output, not an
	 * attribute bag, and must never be hydrated as a PHP object.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'tenant_id'      => 'integer',
		'version'        => 'integer',
		'parent_version' => 'integer',
		'params'         => 'array',
		'seed'           => 'integer',
		'feature_spec'   => 'array',
		'metrics'        => 'array',
		'model_card'     => 'array',
		'calibration'    => 'array',
		'payload_bytes'  => 'integer',
		'size_bytes'     => 'integer',
		'created_by'     => 'integer',
	);
}
