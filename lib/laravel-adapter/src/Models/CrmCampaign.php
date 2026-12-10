<?php

/**
 * A CRM campaign.
 *
 * The row owns identity, copy, channels and counters. Status moves only through
 * `CampaignStoreInterface::transitionCampaign()`, which asks the shared state
 * machine first — so `status` is not mass-assignable.
 *
 * `snapshot` and `audience` are frozen evidence written when the send is
 * scheduled; they are JSON because nothing queries inside them.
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

class CrmCampaign extends Model {

	use BelongsToTenant;

	/**
	 * The table.
	 *
	 * @var string
	 */
	protected $table = 'nvoos_crm_campaigns';

	/**
	 * The columns a writer may set.
	 *
	 * `tenant_id` and `status` are absent on purpose: the scope stamps the
	 * first, the state machine owns the second.
	 *
	 * @var array<int, string>
	 */
	protected $fillable = array(
		'slug',
		'name',
		'segment_id',
		'channels',
		'subject',
		'body',
		'scheduled_at',
		'audience_count',
		'last_run_at',
		'owner_id',
	);

	/**
	 * Attribute casting.
	 *
	 * @var array<string, string>
	 */
	protected $casts = array(
		'channels'       => 'array',
		'counters'       => 'array',
		'snapshot'       => 'array',
		'audience'       => 'array',
		'audience_count' => 'integer',
		'owner_id'       => 'integer',
		'created_at'     => 'datetime',
		'updated_at'     => 'datetime',
	);

	/**
	 * The record shape `CampaignStoreInterface` speaks.
	 *
	 * @return array<string, mixed>
	 */
	public function toRecord(): array {
		return array(
			'id'             => (string) $this->getAttribute( 'slug' ),
			'name'           => (string) $this->getAttribute( 'name' ),
			'segment_id'     => (string) ( $this->getAttribute( 'segment_id' ) ?? '' ),
			'channels'       => array_values( (array) ( $this->getAttribute( 'channels' ) ?? array() ) ),
			'status'         => (string) ( $this->getAttribute( 'status' ) ?? 'draft' ),
			'scheduled_at'   => (string) ( $this->getAttribute( 'scheduled_at' ) ?? '' ),
			'audience_count' => (int) ( $this->getAttribute( 'audience_count' ) ?? 0 ),
			'counters'       => (array) ( $this->getAttribute( 'counters' ) ?? array() ),
			'subject'        => (string) ( $this->getAttribute( 'subject' ) ?? '' ),
			'body'           => (string) ( $this->getAttribute( 'body' ) ?? '' ),
			'owner_id'       => (int) ( $this->getAttribute( 'owner_id' ) ?? 0 ),
			'last_run_at'    => (string) ( $this->getAttribute( 'last_run_at' ) ?? '' ),
			'created_at'     => $this->iso( $this->getAttribute( 'created_at' ) ),
			'updated_at'     => $this->iso( $this->getAttribute( 'updated_at' ) ),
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
