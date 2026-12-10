<?php

/**
 * A saved CRM segment.
 *
 * One row per estate-authored segment. `id` in the contract is the slug, not
 * the numeric key, because the tools and the console route on the id string —
 * the same choice the WordPress store makes with a post slug.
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
use Nvoos\Laravel\Models\Concerns\BelongsToTenant;

class CrmSegment extends Model {

	use BelongsToTenant;

	/**
	 * The table.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_crm_segments';

	/**
	 * The columns a writer may set.
	 *
	 * `tenant_id` is absent on purpose — the scope stamps it.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'slug',
		'name',
		'description',
		'rule',
		'status',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'rule'       => 'array',
		'created_at' => 'datetime',
		'updated_at' => 'datetime',
	);

	/**
	 * The record shape `SegmentStoreInterface` speaks.
	 *
	 * @return array<string, mixed>
	 */
	public function toRecord(): array {
		return array(
			'id'          => (string) $this->getAttribute( 'slug' ),
			'name'        => (string) $this->getAttribute( 'name' ),
			'description' => (string) ( $this->getAttribute( 'description' ) ?? '' ),
			'rule'        => (array) ( $this->getAttribute( 'rule' ) ?? array() ),
			'status'      => (string) ( $this->getAttribute( 'status' ) ?? 'active' ),
			'created_at'  => $this->iso( $this->getAttribute( 'created_at' ) ),
			'updated_at'  => $this->iso( $this->getAttribute( 'updated_at' ) ),
		);
	}

	/**
	 * ISO 8601 UTC for a timestamp attribute.
	 *
	 * @param mixed $value Timestamp.
	 */
	private function iso( mixed $value ): string {
		if ( $value instanceof \DateTimeInterface ) {
			return \Illuminate\Support\Carbon::instance( \DateTimeImmutable::createFromInterface( $value ) )->toIso8601ZuluString();
		}

		return '';
	}
}
