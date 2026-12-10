<?php

/**
 * Read access to CRM content on this runtime.
 *
 * The WordPress CRM surfaces read five post types (`mcp_ai_lead`,
 * `mcp_ai_deal`, `mcp_ai_company`, `mcp_ai_crm_activity`, `mcp_crm_message`).
 * The Laravel runtime owns no post types, so the same records live in
 * `nvoos_posts` rows discriminated by `type`: `lead`, `deal`, `company`,
 * `crm_activity` and `crm_message`. Field names live in the row's JSON `meta`,
 * using the unprefixed names the WordPress tools write (`lead_score`,
 * `pipeline_stage`, `deal_amount`, …); the prefixed families are read as
 * fallbacks so an export written either way round-trips.
 *
 * This class is the one reader. The REST controller and the segment store both
 * go through it, so a contact row the console lists and a contact row a
 * segment evaluates can never disagree.
 *
 * JSON meta is not a query surface by design: every list is bounded and every
 * filter is a column (`type`, `status`, `created_at`). The two exceptions —
 * "deals for this contact" and "pipeline counts" — read a bounded row set and
 * group in PHP, because `json_extract` on SQLite and `JSON_EXTRACT` on MySQL
 * do not share a type model and a mismatch there would silently drop rows.
 * The WordPress controller reads three meta key families for the same values;
 * this class honours the same families.
 *
 * Tenancy: `nvoos_posts` predates the tenancy seam and carries no `tenant_id`.
 * These reads are therefore estate-agnostic — the documented single-content-
 * table limitation of this runtime, not a choice made here. Segments and
 * campaigns, which do carry `tenant_id`, are isolated by their models.
 *
 * @package Nvoos\Laravel
 * @since   1.8.0
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

declare(strict_types=1);

namespace Nvoos\Laravel\Adapter;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CrmContactDirectory {

	/**
	 * Content table holding every CRM record.
	 */
	private const TABLE = 'nvoos_posts';

	/**
	 * How many messages the inbox groups in one read.
	 *
	 * The log has no GROUP BY query, so the newest window is read and grouped,
	 * exactly as the WordPress inbox does.
	 */
	private const INBOX_WINDOW = 200;

	/**
	 * Stage slug => win probability.
	 *
	 * Mirrors the WordPress `WP_MCP_AI_CRM_Pipeline_Stages::defaults()` names
	 * (note `value_prop` / `id_decision_makers`, which the WP REST fallback list
	 * spells differently — the registry is authoritative there and here).
	 *
	 * @var array<string, float>
	 */
	public const STAGES = array(
		'prospecting'         => 0.05,
		'qualification'       => 0.10,
		'needs_analysis'      => 0.20,
		'value_prop'          => 0.35,
		'id_decision_makers'  => 0.45,
		'perception_analysis' => 0.55,
		'proposal'            => 0.65,
		'negotiation'         => 0.80,
		'closed_won'          => 1.00,
		'closed_lost'         => 0.00,
	);

	/**
	 * Stage that marks a won deal (drives the contact cascade).
	 */
	private const WON_STAGE = 'closed_won';

	/**
	 * Entries kept in a deal's stage ledger.
	 */
	private const HISTORY_LIMIT = 100;

	/**
	 * One page of contacts, companies or deals.
	 *
	 * @param string               $type One of lead|company|deal.
	 * @param array<string, mixed> $args search, page, per_page, orderby, order.
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function listing( string $type, array $args = array() ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
		$search   = trim( (string) ( $args['search'] ?? '' ) );

		$query = DB::table( self::TABLE )
			->where( 'type', $type )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' );

		if ( '' !== $search ) {
			$term = '%' . $this->escapeLike( $search ) . '%';

			$query->where(
				static function ( $scoped ) use ( $term ): void {
					$scoped->where( 'title', 'like', $term )
						->orWhere( 'content', 'like', $term );
				}
			);
		}

		$total = (int) ( clone $query )->count();

		$rows = $query
			->orderBy( $this->orderColumn( (string) ( $args['orderby'] ?? 'date' ) ), $this->orderDirection( (string) ( $args['order'] ?? 'desc' ) ) )
			->orderBy( 'id', 'desc' )
			->offset( ( $page - 1 ) * $per_page )
			->limit( $per_page )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$items[] = $this->record( $type, $row );
		}

		return array(
			'items'    => $items,
			'total'    => $total,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * One contact, company or deal by id.
	 *
	 * @return array<string, mixed>|null Null when the row is not of that type.
	 */
	public function find( string $type, int $id ): ?array {
		$row = $this->row( $id, $type );

		return null === $row ? null : $this->record( $type, $row );
	}

	/**
	 * Shape a deal with its stage ledger (the single-deal response).
	 *
	 * @return array<string, mixed>|null
	 */
	public function findDealWithHistory( int $id ): ?array {
		$deal = $this->find( 'deal', $id );

		if ( null === $deal ) {
			return null;
		}

		$deal['stage_history'] = $this->stageHistory( $id );

		return $deal;
	}

	/**
	 * Deals linked to one contact, newest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function contactDeals( int $contactId, int $limit = 100 ): array {
		$rows = DB::table( self::TABLE )
			->where( 'type', 'deal' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->where(
				static function ( $scoped ) use ( $contactId ): void {
					$scoped->where( 'meta->lead_id', $contactId )
						->orWhere( 'meta->_lead_id', $contactId )
						->orWhere( 'meta->contact_id', $contactId );
				}
			)
			->orderBy( 'id', 'desc' )
			->limit( max( 1, $limit ) )
			->get();

		$items = array();

		foreach ( $rows as $row ) {
			$deal = $this->record( 'deal', $row );

			// A JSON number and a JSON string both satisfy the query on one
			// driver and not the other; re-check in PHP so the result is the
			// same set on MySQL and SQLite.
			if ( (int) $deal['lead_id'] === $contactId || (int) $deal['contact_id'] === $contactId ) {
				$items[] = $deal;
			}
		}

		return $items;
	}

	/**
	 * Per-stage deal counts and totals, in pipeline order.
	 *
	 * @return list<array{stage: string, count: int, value: float}>
	 */
	public function pipeline(): array {
		return $this->pipelineRows( $this->dealMetrics( 14 )['stages'] );
	}

	/**
	 * Aggregate deal metrics over a bounded scan.
	 *
	 * The definitions mirror the WordPress digest: a deal is open when its
	 * stage is neither won nor lost, and stalled when its stage anchor
	 * (`stage_changed_at`, falling back to `updated_at`) is at least
	 * `stale_days` old. The overview cards and the filtered deal views share
	 * this method, so their numbers cannot disagree.
	 *
	 * @param int $staleDays Stalled threshold in days.
	 * @return array{stages: array<string, array{count: int, value: float, weighted: float}>, open: int, pipeline_value: float, weighted_value: float, stale: list<array<string, mixed>>, stale_count: int}
	 */
	public function dealMetrics( int $staleDays ): array {
		$rows = $this->dealRows();
		$now  = Carbon::now()->getTimestamp();

		$stages         = array();
		$open           = 0;
		$pipelineValue  = 0.0;
		$weightedValue  = 0.0;
		$stale          = array();
		$staleCount     = 0;

		foreach ( $rows as $row ) {
			$deal  = $this->dealFields( $this->meta( $row->meta ) );
			$stage = (string) $deal['stage'];
			$value = (float) $deal['amount'];
			$odds  = max( 0.0, min( 1.0, (float) $deal['probability'] ) );

			if ( ! isset( $stages[ $stage ] ) ) {
				$stages[ $stage ] = array(
					'count'    => 0,
					'value'    => 0.0,
					'weighted' => 0.0,
				);
			}

			++$stages[ $stage ]['count'];
			$stages[ $stage ]['value']    += $value;
			$stages[ $stage ]['weighted'] += $value * $odds;

			if ( $this->isClosedStage( $stage ) ) {
				continue;
			}

			++$open;
			$pipelineValue += $value;
			$weightedValue += $value * $odds;

			$days = $this->unchangedDays( $deal, $now, $row->updated_at );

			if ( null !== $days && $days >= $staleDays ) {
				++$staleCount;
				$stale[] = array(
					'id'                 => (int) $row->id,
					'title'              => (string) $row->title,
					'stage'              => $stage,
					'amount'             => $value,
					'unchanged_for_days' => $days,
				);
			}
		}

		usort(
			$stale,
			static function ( array $a, array $b ): int {
				return $b['unchanged_for_days'] <=> $a['unchanged_for_days'];
			}
		);

		return array(
			'stages'         => $stages,
			'open'           => $open,
			'pipeline_value' => $pipelineValue,
			'weighted_value' => $weightedValue,
			'stale'          => array_slice( $stale, 0, 5 ),
			'stale_count'    => $staleCount,
		);
	}

	/**
	 * A filtered deal page (`view=open|stale`).
	 *
	 * The filter runs before pagination over a bounded scan so `total` matches
	 * the overview card that links here.
	 *
	 * @param array<string, mixed> $args      search, page, per_page, orderby, order.
	 * @param string               $view      open|stale.
	 * @param int                  $staleDays Stalled threshold in days.
	 * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int}
	 */
	public function dealListing( array $args, string $view, int $staleDays ): array {
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$perPage  = min( 100, max( 1, (int) ( $args['per_page'] ?? 25 ) ) );
		$search   = strtolower( trim( (string) ( $args['search'] ?? '' ) ) );
		$rows     = $this->dealRows();
		$now      = Carbon::now()->getTimestamp();
		$items    = array();

		foreach ( $rows as $row ) {
			if ( '' !== $search && false === strpos( strtolower( (string) $row->title ), $search ) ) {
				continue;
			}

			$deal = $this->dealFields( $this->meta( $row->meta ) );

			if ( $this->isClosedStage( (string) $deal['stage'] ) ) {
				continue;
			}

			if ( 'stale' === $view ) {
				$days = $this->unchangedDays( $deal, $now, $row->updated_at );

				if ( null === $days || $days < $staleDays ) {
					continue;
				}

				$deal['unchanged_for_days'] = $days;
			}

			$deal['id']         = (int) $row->id;
			$deal['title']      = (string) $row->title;
			$deal['notes']      = (string) ( $row->content ?? '' );
			$deal['created_at'] = $this->iso( $row->created_at );
			$deal['updated_at'] = $this->iso( $row->updated_at );

			$items[] = $deal;
		}

		return array(
			'items'    => array_slice( $items, ( $page - 1 ) * $perPage, $perPage ),
			'total'    => count( $items ),
			'page'     => $page,
			'per_page' => $perPage,
		);
	}

	/**
	 * Tasks due within the window, overdue first.
	 *
	 * A CRM task is an activity with `activity_type=task` that is not
	 * completed. A date-only due value covers the whole day, so a task due
	 * today is not overdue until the day ends.
	 *
	 * @param int $windowDays Look-ahead window in days.
	 * @return array{due: int, overdue: int, due_soon: int, items: list<array<string, mixed>>}
	 */
	public function taskMetrics( int $windowDays ): array {
		$rows = DB::table( self::TABLE )
			->where( 'type', 'crm_activity' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'created_at', 'desc' )
			->limit( 500 )
			->get( array( 'id', 'title', 'meta', 'created_at' ) );

		$now      = Carbon::now();
		$overdue  = 0;
		$upcoming = 0;
		$items    = array();

		foreach ( $rows as $row ) {
			$meta = $this->meta( $row->meta );

			if ( 'task' !== ( $meta['activity_type'] ?? '' ) ) {
				continue;
			}

			if ( '' !== (string) ( $meta['completed'] ?? '' ) ) {
				continue;
			}

			$due = (string) ( $meta['due_date'] ?? $meta['due_at'] ?? '' );

			if ( '' === $due ) {
				continue;
			}

			$start = 10 === strlen( $due )
				? Carbon::parse( $due, (string) config( 'app.timezone', 'UTC' ) )->startOfDay()
				: Carbon::parse( $due );

			$end = 10 === strlen( $due ) ? $start->copy()->endOfDay() : $start->copy();

			if ( $end->lessThan( $now ) ) {
				++$overdue;
			} elseif ( $start->lessThanOrEqualTo( $now->copy()->addDays( $windowDays ) ) ) {
				++$upcoming;
			} else {
				continue;
			}

			$items[] = array(
				'id'         => (int) $row->id,
				'title'      => (string) $row->title,
				'due'        => $due,
				'overdue'    => $end->lessThan( $now ),
				'contact_id' => $this->activityContactId( $meta ),
			);
		}

		usort(
			$items,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['due'], (string) $b['due'] );
			}
		);

		return array(
			'due'      => $overdue + $upcoming,
			'overdue'  => $overdue,
			'due_soon' => $upcoming,
			'items'    => array_slice( $items, 0, 5 ),
		);
	}

	/**
	 * The newest CRM activity and message rows.
	 *
	 * @param int $limit Maximum entries.
	 * @return list<array<string, mixed>>
	 */
	public function recentActivity( int $limit = 8 ): array {
		$rows = DB::table( self::TABLE )
			->whereIn( 'type', array( 'crm_activity', 'crm_message' ) )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'created_at', 'desc' )
			->orderBy( 'id', 'desc' )
			->limit( 40 )
			->get( array( 'id', 'type', 'title', 'meta', 'created_at' ) );

		$entries = array();
		$names   = array();

		foreach ( $rows as $row ) {
			$meta = $this->meta( $row->meta );

			if ( 'crm_activity' === $row->type ) {
				$type    = (string) ( $meta['activity_type'] ?? 'note' );
				$channel = '';
			} else {
				$channel = $this->slug( (string) ( $meta['channel'] ?? $meta['_channel'] ?? '' ) );
				$type    = '' === $channel ? 'note' : $channel;
			}

			$contactId = 'crm_activity' === $row->type
				? $this->activityContactId( $meta )
				: (int) ( $meta['contact_id'] ?? $meta['_contact_id'] ?? 0 );

			$entries[] = array(
				'id'           => ( 'crm_activity' === $row->type ? 'activity:' : 'message:' ) . (int) $row->id,
				'type'         => $type,
				'contact_id'   => $contactId,
				'contact_name' => '',
				'summary'      => (string) $row->title,
				'channel'      => $channel,
				'occurred_at'  => $this->iso( $row->created_at ),
			);

			if ( $contactId > 0 ) {
				$names[ $contactId ] = true;
			}
		}

		if ( array() !== $names ) {
			$leads = DB::table( self::TABLE )
				->whereIn( 'id', array_keys( $names ) )
				->get( array( 'id', 'title' ) );

			$titles = array();

			foreach ( $leads as $lead ) {
				$titles[ (int) $lead->id ] = (string) $lead->title;
			}

			foreach ( $entries as $index => $entry ) {
				$entries[ $index ]['contact_name'] = $titles[ (int) $entry['contact_id'] ] ?? '';
			}
		}

		usort(
			$entries,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $b['occurred_at'], (string) $a['occurred_at'] );
			}
		);

		return array_slice( $entries, 0, $limit );
	}

	/**
	 * Stage rows in pipeline order, including unknown stages.
	 *
	 * @param array<string, array{count: int, value: float, weighted: float}> $stages Stage totals.
	 * @return list<array{stage: string, count: int, value: float, weighted: float}>
	 */
	private function pipelineRows( array $stages ): array {
		$rows = array();

		foreach ( array_keys( self::STAGES ) as $stage ) {
			$totals = $stages[ $stage ] ?? array(
				'count'    => 0,
				'value'    => 0.0,
				'weighted' => 0.0,
			);

			$rows[] = array(
				'stage'    => $stage,
				'count'    => (int) $totals['count'],
				'value'    => (float) $totals['value'],
				'weighted' => (float) $totals['weighted'],
			);

			unset( $stages[ $stage ] );
		}

		// Unknown stages keep their rows visible instead of vanishing.
		foreach ( $stages as $stage => $totals ) {
			$rows[] = array(
				'stage'    => (string) $stage,
				'count'    => (int) $totals['count'],
				'value'    => (float) $totals['value'],
				'weighted' => (float) $totals['weighted'],
			);
		}

		return $rows;
	}

	/**
	 * All deal rows for a dashboard scan.
	 *
	 * @return \Illuminate\Support\Collection<int, object>
	 */
	private function dealRows() {
		return DB::table( self::TABLE )
			->where( 'type', 'deal' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'id', 'desc' )
			->limit( 500 )
			->get( array( 'id', 'title', 'content', 'meta', 'created_at', 'updated_at' ) );
	}

	/**
	 * Whether a stage is won or lost.
	 */
	private function isClosedStage( string $stage ): bool {
		return in_array( $stage, array( 'closed_won', 'closed_lost' ), true );
	}

	/**
	 * Days a deal has held its current stage.
	 *
	 * The anchor is `stage_changed_at`, falling back to the row's modified
	 * time — the same precedence the WordPress digest uses, so the stale card
	 * counts the same deals on both hosts.
	 *
	 * @param array<string, mixed> $deal     Deal fields.
	 * @param int                  $now      Current UTC timestamp.
	 * @param mixed                $fallback Modified timestamp when no anchor exists.
	 */
	private function unchangedDays( array $deal, int $now, mixed $fallback = null ): ?int {
		$anchor = (string) ( $deal['stage_changed_at'] ?? '' );

		if ( '' === $anchor ) {
			$anchor = (string) ( $fallback ?? '' );
		}

		if ( '' === $anchor ) {
			return null;
		}

		// Stored timestamps are UTC; an ISO value carries its own offset.
		$parsed = preg_match( '/Z$|[+-]\d{2}:\d{2}$/', $anchor )
			? Carbon::parse( $anchor )
			: Carbon::parse( $anchor, 'UTC' );

		return (int) floor( ( $now - $parsed->getTimestamp() ) / 86400 );
	}

	/**
	 * Resolve the contact id an activity is attached to.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 */
	private function activityContactId( array $meta ): int {
		$contactId = (int) ( $meta['_activity_contact_id'] ?? $meta['contact_id'] ?? 0 );

		if ( $contactId > 0 ) {
			return $contactId;
		}

		$relatedType = (string) ( $meta['related_type'] ?? '' );

		return in_array( $relatedType, array( 'lead', 'contact' ), true )
			? (int) ( $meta['related_id'] ?? 0 )
			: 0;
	}

	/**
	 * Move one deal to a new stage and append the ledger entry.
	 *
	 * Mirrors `move_deal_stage`: an unknown stage is refused, a no-op move is
	 * reported without writing, and a `closed_won` move cascades the linked
	 * contact's lifecycle stage to `customer`.
	 *
	 * @param int    $dealId Deal id.
	 * @param string $stage  Target stage slug.
	 * @param int    $userId Acting user id.
	 * @param string $source Transition source (tool|agent|workflow|mail_reply).
	 * @return array{ok: bool, code?: string, message?: string, deal?: array<string, mixed>, from?: string, to?: string, skipped?: bool}
	 */
	public function moveDealStage( int $dealId, string $stage, int $userId, string $source = 'tool' ): array {
		$stage = $this->slug( $stage );

		if ( ! isset( self::STAGES[ $stage ] ) ) {
			return array(
				'ok'      => false,
				'code'    => 'invalid_stage',
				'message' => sprintf( 'Invalid pipeline stage: "%s".', $stage ),
			);
		}

		$row = $this->row( $dealId, 'deal' );

		if ( null === $row ) {
			return array(
				'ok'      => false,
				'code'    => 'not_found',
				'message' => 'Deal not found.',
			);
		}

		$meta  = $this->meta( $row->meta );
		$from  = (string) ( $this->first( $meta, array( 'deal_stage', '_deal_stage', 'pipeline_stage' ), 'prospecting' ) );
		$entry = array(
			'from'   => $from,
			'to'     => $stage,
			'at'     => Carbon::now()->toIso8601ZuluString(),
			'source' => $this->source( $source ),
		);

		if ( $from === $stage ) {
			return array(
				'ok'      => true,
				'skipped' => true,
				'from'    => $from,
				'to'      => $stage,
				'deal'    => $this->record( 'deal', $row ),
			);
		}

		$history = $this->stageHistory( $dealId );
		$history[] = $entry;
		$history   = array_slice( $history, -self::HISTORY_LIMIT );

		$meta['pipeline_stage']    = $stage;
		$meta['deal_stage']        = $stage;
		$meta['win_probability']   = self::STAGES[ $stage ];
		// A writer may have seeded any of the three probability families; the
		// read prefers `deal_probability` first, so leaving the seed in place
		// would report the old stage's odds after a move.
		$meta['deal_probability']  = self::STAGES[ $stage ];
		$meta['_deal_probability'] = self::STAGES[ $stage ];
		$meta['stage_history']     = $history;
		$meta['stage_changed_at'] = $entry['at'];
		$meta['stage_changed_by'] = $userId;

		DB::table( self::TABLE )
			->where( 'id', $dealId )
			->update(
				array(
					'meta'       => $this->encode( $meta ),
					'updated_at' => Carbon::now(),
				)
			);

		if ( self::WON_STAGE === $stage ) {
			$this->cascadeWon( $this->dealFields( $meta ), $userId, $entry['at'] );
		}

		$fresh = $this->row( $dealId, 'deal' );

		return array(
			'ok'   => true,
			'from' => $from,
			'to'   => $stage,
			'deal' => null === $fresh ? array() : $this->record( 'deal', $fresh ),
		);
	}

	/**
	 * Contact rows for the segment scan, bounded and oldest first.
	 *
	 * The row shape is the closed vocabulary `SegmentCondition::FIELDS` reads;
	 * the WordPress store builds the identical shape from post meta.
	 *
	 * @param int $maxScan Scan bound.
	 * @return list<array<string, mixed>>
	 */
	public function contactRows( int $maxScan ): array {
		$rows = DB::table( self::TABLE )
			->where( 'type', 'lead' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'id' )
			->limit( max( 1, $maxScan ) )
			->get( array( 'id', 'meta', 'created_at' ) );

		$ids = array();

		foreach ( $rows as $row ) {
			$ids[] = (int) $row->id;
		}

		$deal_stages   = $this->dealStageMap( $ids );
		$last_activity = $this->lastActivityMap( $ids );
		$now           = Carbon::now()->getTimestamp();

		$contact_rows = array();

		foreach ( $rows as $row ) {
			$id   = (int) $row->id;
			$meta = $this->meta( $row->meta );

			$created          = null === $row->created_at ? $now : Carbon::parse( $row->created_at )->getTimestamp();
			$last_activity_at = $last_activity[ $id ] ?? $created;
			$timezone         = (string) ( $meta['timezone'] ?? config( 'app.timezone', 'UTC' ) );

			$contact_rows[] = array(
				'id'                 => $id,
				'lifecycle_stage'    => (string) ( $meta['lifecycle_stage'] ?? '' ),
				'lead_status'        => (string) ( $meta['lead_status'] ?? '' ),
				'pipeline_stage'     => $deal_stages[ $id ] ?? (string) ( $meta['pipeline_stage'] ?? '' ),
				'tags'               => $this->tags( $meta['tags'] ?? null ),
				'lead_score'         => (float) ( $meta['lead_score'] ?? 0 ),
				'fit_score'          => (float) $this->first( $meta, array( '_crm_profile_fit_score', '_icp_fit_score', 'fit_score' ), 0 ),
				'intent_score'       => (float) $this->first( $meta, array( '_icp_intent_score', 'intent_score' ), 0 ),
				'engagement_score'   => (float) ( $meta['_engagement_score'] ?? 0 ),
				'consent_email'      => $this->consent( $meta, 'email' ),
				'consent_sms'        => $this->consent( $meta, 'sms' ),
				'consent_whatsapp'   => $this->consent( $meta, 'whatsapp' ),
				'source'             => (string) ( $meta['source'] ?? '' ),
				'timezone'           => '' === $timezone ? 'UTC' : $timezone,
				'last_activity_days' => max( 0, (int) floor( ( $now - $last_activity_at ) / 86400 ) ),
				'created_days'       => max( 0, (int) floor( ( $now - $created ) / 86400 ) ),
				'profile_fit_status' => (string) $this->first( $meta, array( '_crm_profile_fit_status', 'profile_fit_status' ), '' ),
			);
		}

		return $contact_rows;
	}

	/**
	 * Total lead count, for the honest truncated flag.
	 */
	public function contactCount(): int {
		return (int) DB::table( self::TABLE )
			->where( 'type', 'lead' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->count();
	}

	/**
	 * Grouped inbox conversations, newest first.
	 *
	 * @param array<string, mixed> $args search, channel, page, per_page.
	 * @return array{items: list<array<string, mixed>>, total: int, unread: int, page: int, per_page: int}
	 */
	public function conversations( array $args = array(), int $userId = 0 ): array {
		$channel  = $this->slug( (string) ( $args['channel'] ?? '' ) );
		$search   = strtolower( trim( (string) ( $args['search'] ?? '' ) ) );
		$page     = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = min( 100, max( 1, (int) ( $args['per_page'] ?? 50 ) ) );

		$rows = DB::table( self::TABLE )
			->where( 'type', 'crm_message' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'created_at', 'desc' )
			->orderBy( 'id', 'desc' )
			->limit( self::INBOX_WINDOW )
			->get( array( 'id', 'title', 'content', 'meta', 'created_at' ) );

		$groups = array();

		foreach ( $rows as $row ) {
			$message    = $this->messageFields( $row );
			$contact_id = (int) $message['contact_id'];
			$row_chan   = (string) $message['channel'];

			if ( $contact_id <= 0 || '' === $row_chan ) {
				continue;
			}

			if ( '' !== $channel && $row_chan !== $channel ) {
				continue;
			}

			$key = $contact_id . ':' . $row_chan;

			if ( isset( $groups[ $key ] ) ) {
				++$groups[ $key ]['message_count'];
				continue;
			}

			$groups[ $key ] = array(
				'id'            => $key,
				'contact_id'    => $contact_id,
				'contact_name'  => $this->contactName( $contact_id ),
				'channel'       => $row_chan,
				'last_subject'  => (string) $message['subject'],
				'last_message'  => $this->excerpt( (string) $message['body'] ),
				'last_at'       => (string) $message['logged_at'],
				'message_count' => 1,
			);
		}

		$items = array_values( $groups );

		if ( '' !== $search ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( array $item ) use ( $search ): bool {
						return false !== strpos( strtolower( $item['contact_name'] ), $search )
							|| false !== strpos( strtolower( $item['last_message'] ), $search )
							|| false !== strpos( strtolower( $item['last_subject'] ), $search );
					}
				)
			);
		}

		foreach ( $items as $index => $item ) {
			$seen                    = $this->seenAt( $item['contact_id'], $item['channel'], $userId );
			$items[ $index ]['unread'] = '' !== $item['last_at'] && ( '' === $seen || $item['last_at'] > $seen );
		}

		$total  = count( $items );
		$unread = count( array_filter( $items, static fn ( array $item ): bool => ! empty( $item['unread'] ) ) );
		$items  = array_slice( $items, ( $page - 1 ) * $per_page, $per_page );

		return array(
			'items'    => array_values( $items ),
			'total'    => $total,
			'unread'   => $unread,
			'page'     => $page,
			'per_page' => $per_page,
		);
	}

	/**
	 * One thread, oldest first.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function messages( int $contactId, string $channel = '', int $limit = 50 ): array {
		$rows = DB::table( self::TABLE )
			->where( 'type', 'crm_message' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'created_at' )
			->orderBy( 'id' )
			->limit( min( 100, max( 1, $limit ) ) )
			->get( array( 'id', 'title', 'content', 'meta', 'created_at' ) );

		$channel = $this->slug( $channel );
		$items   = array();

		foreach ( $rows as $row ) {
			$message = $this->messageFields( $row );

			if ( (int) $message['contact_id'] !== $contactId ) {
				continue;
			}

			if ( '' !== $channel && (string) $message['channel'] !== $channel ) {
				continue;
			}

			$items[] = $message;
		}

		return $items;
	}

	/**
	 * Record a conversation as seen for one user.
	 */
	public function markSeen( int $contactId, string $channel, int $userId ): bool {
		$channel = $this->slug( $channel );

		if ( $contactId <= 0 || '' === $channel || $userId <= 0 ) {
			return false;
		}

		Cache::put(
			$this->seenKey( $contactId, $channel, $userId ),
			Carbon::now()->toIso8601ZuluString(),
			Carbon::now()->addDays( 90 )
		);

		return true;
	}

	/**
	 * Unread conversation count for the badge.
	 */
	public function unreadCount( int $userId ): int {
		return (int) $this->conversations( array(), $userId )['unread'];
	}

	/**
	 * First and last attribution touch for one contact.
	 *
	 * The attribution capture stores two meta records on the contact; this
	 * runtime has no capture writer of its own, so a contact with no captured
	 * touch answers with two nulls rather than an invented one.
	 *
	 * @return array{contact_id: int, first: array<string, mixed>|null, last: array<string, mixed>|null}|null
	 */
	public function attribution( int $contactId ): ?array {
		$row = $this->row( $contactId, 'lead' );

		if ( null === $row ) {
			return null;
		}

		$meta  = $this->meta( $row->meta );
		$first = $this->first( $meta, array( '_crm_attribution_first', 'crm_attribution_first' ), null );
		$last  = $this->first( $meta, array( '_crm_attribution_last', 'crm_attribution_last' ), null );

		return array(
			'contact_id' => $contactId,
			'first'      => is_array( $first ) ? $first : null,
			'last'       => is_array( $last ) ? $last : null,
		);
	}

	/**
	 * Map contact ids to their newest deal stage.
	 *
	 * @param list<int> $contactIds Contact ids.
	 * @return array<int, string>
	 */
	private function dealStageMap( array $contactIds ): array {
		if ( array() === $contactIds ) {
			return array();
		}

		$wanted = array_flip( $contactIds );
		$map    = array();

		$rows = DB::table( self::TABLE )
			->where( 'type', 'deal' )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->get( array( 'id', 'meta' ) );

		foreach ( $rows as $row ) {
			$deal = $this->dealFields( $this->meta( $row->meta ) );
			$id   = (int) $deal['lead_id'];

			if ( $id > 0 && isset( $wanted[ $id ] ) ) {
				$map[ $id ] = (string) $deal['stage'];
			}
		}

		return $map;
	}

	/**
	 * Map contact ids to their newest activity timestamp (UTC seconds).
	 *
	 * @param list<int> $contactIds Contact ids.
	 * @return array<int, int>
	 */
	private function lastActivityMap( array $contactIds ): array {
		if ( array() === $contactIds ) {
			return array();
		}

		$wanted = array_flip( $contactIds );
		$map    = array();

		$rows = DB::table( self::TABLE )
			->whereIn( 'type', array( 'crm_activity', 'crm_message' ) )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->orderBy( 'created_at', 'desc' )
			->get( array( 'meta', 'created_at' ) );

		foreach ( $rows as $row ) {
			$meta       = $this->meta( $row->meta );
			$contact_id = (int) ( $meta['contact_id'] ?? 0 );

			if ( $contact_id <= 0 || ! isset( $wanted[ $contact_id ] ) ) {
				continue;
			}

			$at = null === $row->created_at ? 0 : Carbon::parse( $row->created_at )->getTimestamp();

			if ( ! isset( $map[ $contact_id ] ) || $at > $map[ $contact_id ] ) {
				$map[ $contact_id ] = $at;
			}
		}

		return $map;
	}

	/**
	 * Cascade a won deal to its linked contact.
	 *
	 * @param array<string, mixed> $deal Deal fields.
	 */
	private function cascadeWon( array $deal, int $userId, string $at ): void {
		$contact_id = (int) ( $deal['lead_id'] ?? 0 );

		if ( $contact_id <= 0 ) {
			return;
		}

		$row = $this->row( $contact_id, 'lead' );

		if ( null === $row ) {
			return;
		}

		$meta = $this->meta( $row->meta );

		$meta['lifecycle_stage']    = 'customer';
		$meta['lifecycle_changed_at'] = $at;
		$meta['lifecycle_changed_by'] = $userId;

		DB::table( self::TABLE )
			->where( 'id', $contact_id )
			->update(
				array(
					'meta'       => $this->encode( $meta ),
					'updated_at' => Carbon::now(),
				)
			);
	}

	/**
	 * Leading stage ledger for one deal.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function stageHistory( int $dealId ): array {
		$row = $this->row( $dealId, 'deal' );

		if ( null === $row ) {
			return array();
		}

		$history = $this->meta( $row->meta )['stage_history'] ?? array();

		if ( ! is_array( $history ) ) {
			return array();
		}

		$entries = array();

		foreach ( $history as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$entries[] = array(
				'from'   => (string) ( $entry['from'] ?? '' ),
				'to'     => (string) ( $entry['to'] ?? '' ),
				'at'     => (string) ( $entry['at'] ?? '' ),
				'source' => (string) ( $entry['source'] ?? 'tool' ),
			);
		}

		return $entries;
	}

	/**
	 * Shape one row by type.
	 *
	 * @param object $row Row.
	 * @return array<string, mixed>
	 */
	private function record( string $type, object $row ): array {
		$meta = $this->meta( $row->meta );

		return match ( $type ) {
			'lead'    => $this->contactRecord( $row, $meta ),
			'company' => $this->companyRecord( $row, $meta ),
			'deal'    => $this->dealRecord( $row, $meta ),
			default   => array( 'id' => (int) $row->id ),
		};
	}

	/**
	 * Contact record for the console.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 * @return array<string, mixed>
	 */
	private function contactRecord( object $row, array $meta ): array {
		return array(
			'id'              => (int) $row->id,
			'full_name'       => (string) $row->title,
			'email'           => (string) ( $meta['email'] ?? '' ),
			'phone'           => (string) ( $meta['phone'] ?? '' ),
			'company'         => (string) ( $meta['company'] ?? '' ),
			'stage'           => (string) ( $meta['lead_status'] ?? 'new' ),
			'lifecycle_stage' => (string) ( $meta['lifecycle_stage'] ?? 'lead' ),
			'lead_score'      => (float) ( $meta['lead_score'] ?? 0 ),
			'owner_id'        => (int) $this->first( $meta, array( 'contact_owner', 'owner_id' ), 0 ),
			'tags'            => $this->tags( $meta['tags'] ?? null ),
			'created_at'      => $this->iso( $row->created_at ),
			'updated_at'      => $this->iso( $row->updated_at ),
		);
	}

	/**
	 * Company record for the console.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 * @return array<string, mixed>
	 */
	private function companyRecord( object $row, array $meta ): array {
		$contacts = $meta['_company_contacts'] ?? array();

		return array(
			'id'            => (int) $row->id,
			'name'          => (string) $row->title,
			'website'       => (string) $this->first( $meta, array( '_company_website', 'website' ), '' ),
			'phone'         => (string) $this->first( $meta, array( '_company_phone', 'phone' ), '' ),
			'industry'      => (string) $this->first( $meta, array( '_company_industry', 'industry' ), '' ),
			'size'          => (string) $this->first( $meta, array( '_company_size', 'company_size' ), '' ),
			'city'          => (string) $this->first( $meta, array( '_company_city' ), '' ),
			'state'         => (string) $this->first( $meta, array( '_company_state' ), '' ),
			'country'       => (string) $this->first( $meta, array( '_company_country' ), '' ),
			'target_status' => (string) $this->first( $meta, array( '_company_target_status' ), '' ),
			'contact_count' => is_array( $contacts ) ? count( $contacts ) : 0,
			'created_at'    => $this->iso( $row->created_at ),
			'updated_at'    => $this->iso( $row->updated_at ),
		);
	}

	/**
	 * Deal record for the console.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 * @return array<string, mixed>
	 */
	private function dealRecord( object $row, array $meta ): array {
		$deal = $this->dealFields( $meta );

		$deal['id']         = (int) $row->id;
		$deal['title']      = (string) $row->title;
		$deal['notes']      = (string) ( $row->content ?? '' );
		$deal['created_at'] = $this->iso( $row->created_at );
		$deal['updated_at'] = $this->iso( $row->updated_at );

		return $deal;
	}

	/**
	 * The meta-derived half of a deal record.
	 *
	 * @param array<string, mixed> $meta Row meta.
	 * @return array<string, mixed>
	 */
	private function dealFields( array $meta ): array {
		$stage       = (string) $this->first( $meta, array( 'deal_stage', '_deal_stage', 'pipeline_stage' ), 'prospecting' );
		$probability = $this->first( $meta, array( 'deal_probability', '_deal_probability', 'win_probability' ), null );
		$lead_id     = (int) $this->first( $meta, array( 'lead_id', '_lead_id', 'contact_id' ), 0 );

		return array(
			'amount'           => (float) $this->first( $meta, array( 'deal_amount', '_deal_amount', 'amount' ), 0 ),
			'currency'         => (string) $this->first( $meta, array( 'deal_currency', '_deal_currency' ), 'USD' ),
			'stage'            => $stage,
			'probability'      => null === $probability ? ( self::STAGES[ $stage ] ?? 0.0 ) : (float) $probability,
			'lead_id'          => $lead_id,
			'contact_id'       => $lead_id,
			'owner_id'         => (int) $this->first( $meta, array( 'owner_id', '_deal_owner' ), 0 ),
			'close_date'       => (string) $this->first( $meta, array( 'close_date', '_deal_close_date' ), '' ),
			'lost_reason'      => (string) $this->first( $meta, array( 'lost_reason', '_deal_lost_reason' ), '' ),
			'stage_changed_at' => (string) $this->first( $meta, array( 'stage_changed_at' ), '' ),
		);
	}

	/**
	 * Message record from a `crm_message` row.
	 *
	 * @param object $row Row.
	 * @return array<string, mixed>
	 */
	private function messageFields( object $row ): array {
		$meta = $this->meta( $row->meta );

		return array(
			'id'           => (int) $row->id,
			'message_id'   => (string) ( $meta['message_id'] ?? $meta['_message_id'] ?? '' ),
			'thread_id'    => (string) ( $meta['thread_id'] ?? $meta['_thread_id'] ?? '' ),
			'channel'      => $this->slug( (string) ( $meta['channel'] ?? $meta['_channel'] ?? '' ) ),
			'sender_email' => (string) ( $meta['sender_email'] ?? $meta['_sender_email'] ?? '' ),
			'sender_name'  => (string) ( $meta['sender_name'] ?? $meta['_sender_name'] ?? '' ),
			'subject'      => (string) ( $meta['subject'] ?? $meta['_subject'] ?? $row->title ),
			'body'         => (string) ( $row->content ?? '' ),
			'contact_id'   => (int) ( $meta['contact_id'] ?? $meta['_contact_id'] ?? 0 ),
			'source'       => (string) ( $meta['source'] ?? $meta['_source'] ?? '' ),
			'logged_at'    => (string) ( $meta['logged_at'] ?? $meta['_logged_at'] ?? $this->iso( $row->created_at ) ),
			'date'         => $this->iso( $row->created_at ),
			'direction'    => (string) ( $meta['direction'] ?? 'inbound' ),
		);
	}

	/**
	 * Fetch one row of a type.
	 */
	private function row( int $id, string $type ): ?object {
		return DB::table( self::TABLE )
			->where( 'id', $id )
			->where( 'type', $type )
			->whereIn( 'status', array( 'publish', 'draft', 'pending', 'private' ) )
			->whereNull( 'deleted_at' )
			->first( array( 'id', 'title', 'content', 'meta', 'created_at', 'updated_at' ) );
	}

	/**
	 * Contact display name for an inbox row.
	 */
	private function contactName( int $contactId ): string {
		$row = $this->row( $contactId, 'lead' );

		return null === $row ? '' : (string) $row->title;
	}

	/**
	 * Seen timestamp for one user's conversation.
	 */
	private function seenAt( int $contactId, string $channel, int $userId ): string {
		if ( $userId <= 0 ) {
			return '';
		}

		$value = Cache::get( $this->seenKey( $contactId, $channel, $userId ) );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Cache key for a user's seen marker.
	 */
	private function seenKey( int $contactId, string $channel, int $userId ): string {
		// The adapter package must load without the app namespace (its test
		// harness is a scratch directory), so the estate segment is resolved
		// defensively. A host that pins tenants gets isolation; a bare package
		// falls back to the default estate like the rest of the seam does.
		$tenant = class_exists( \App\Support\TenantContext::class )
			? (string) \App\Support\TenantContext::current()
			: 'default';

		return 'crm_inbox_seen:' . $tenant . ':' . $userId . ':' . $contactId . ':' . $channel;
	}

	/**
	 * Decode a JSON meta column.
	 *
	 * @param mixed $value Raw column.
	 * @return array<string, mixed>
	 */
	private function meta( mixed $value ): array {
		if ( is_array( $value ) ) {
			return $value;
		}

		$decoded = json_decode( (string) ( $value ?? '' ), true );

		return is_array( $decoded ) ? $decoded : array();
	}

	/**
	 * Encode meta for storage.
	 *
	 * @param array<string, mixed> $meta Meta.
	 */
	private function encode( array $meta ): string {
		$encoded = json_encode( $meta, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		return is_string( $encoded ) ? $encoded : '{}';
	}

	/**
	 * First non-empty value from a list of keys.
	 *
	 * @param array<string, mixed> $meta     Meta.
	 * @param list<string>         $keys     Candidate keys.
	 * @param mixed                $fallback Value when none is set.
	 * @return mixed
	 */
	private function first( array $meta, array $keys, mixed $fallback = '' ): mixed {
		foreach ( $keys as $key ) {
			if ( isset( $meta[ $key ] ) && '' !== $meta[ $key ] && null !== $meta[ $key ] ) {
				return $meta[ $key ];
			}
		}

		return $fallback;
	}

	/**
	 * Consent flag for one channel.
	 *
	 * This runtime has no consent ledger yet, so the flag is the lead's own
	 * meta and defaults to false — an unrecorded consent is not a consent.
	 *
	 * @param array<string, mixed> $meta    Meta.
	 * @param string               $channel Channel.
	 */
	private function consent( array $meta, string $channel ): bool {
		foreach ( array( 'consent_' . $channel, '_crm_consent_' . $channel, 'crm_consent_' . $channel ) as $key ) {
			if ( array_key_exists( $key, $meta ) ) {
				return $this->truthy( $meta[ $key ] );
			}
		}

		return false;
	}

	/**
	 * Normalise a scalar to a boolean.
	 */
	private function truthy( mixed $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}

		if ( is_numeric( $value ) ) {
			return (float) $value > 0;
		}

		return is_string( $value ) && in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
	}

	/**
	 * Normalise tags to a list of strings.
	 *
	 * @param mixed $value Raw tags.
	 * @return list<string>
	 */
	private function tags( mixed $value ): array {
		if ( is_string( $value ) ) {
			$value = explode( ',', $value );
		}

		if ( ! is_array( $value ) ) {
			return array();
		}

		$tags = array();

		foreach ( $value as $tag ) {
			if ( is_scalar( $tag ) && '' !== trim( (string) $tag ) ) {
				$tags[] = trim( (string) $tag );
			}
		}

		return array_values( array_unique( $tags ) );
	}

	/**
	 * The source slug a transition may claim.
	 */
	private function source( string $source ): string {
		$source = $this->slug( $source );

		return in_array( $source, array( 'tool', 'agent', 'workflow', 'mail_reply' ), true ) ? $source : 'tool';
	}

	/**
	 * Normalise a slug.
	 */
	private function slug( string $value ): string {
		return trim( (string) preg_replace( '/[^a-z0-9_\-]+/', '-', strtolower( $value ) ), '-' );
	}

	/**
	 * ISO 8601 UTC for a database timestamp.
	 */
	private function iso( mixed $value ): string {
		if ( null === $value || '' === $value ) {
			return '';
		}

		return Carbon::parse( (string) $value )->toIso8601ZuluString();
	}

	/**
	 * A short plain-text excerpt for an inbox row.
	 */
	private function excerpt( string $body ): string {
		$text = trim( (string) preg_replace( '/\s+/', ' ', strip_tags( $body ) ) );

		if ( strlen( $text ) <= 140 ) {
			return $text;
		}

		return rtrim( substr( $text, 0, 140 ) ) . '…';
	}

	/**
	 * Escape LIKE wildcards in a caller's search term.
	 */
	private function escapeLike( string $term ): string {
		return addcslashes( $term, '%_' . chr( 92 ) );
	}

	/**
	 * Whitelisted sort column.
	 */
	private function orderColumn( string $orderby ): string {
		return match ( strtolower( $orderby ) ) {
			'title'   => 'title',
			'id'      => 'id',
			'updated', 'modified' => 'updated_at',
			default   => 'created_at',
		};
	}

	/**
	 * Sort direction.
	 */
	private function orderDirection( string $order ): string {
		return 'asc' === strtolower( $order ) ? 'asc' : 'desc';
	}
}
