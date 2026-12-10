<?php
/**
 * Segment store — saved rules over the CRM contact vocabulary.
 *
 * Rules are evaluated by the shared `lib/core` engine; this class owns storage
 * and the WordPress contact row. A scan is bounded and uses three queries in
 * total (leads, their deals, their last activity), never one query per contact.
 *
 * @package WP_MCP_AI_Pro
 * @since   3.5.0
 *
 * @license Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Nvoos\Core\Domain\Contract\SegmentStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\SegmentRule;

/**
 * Option-backed segment store implementing the core contract.
 *
 * @since 3.5.0
 */
final class WP_MCP_AI_CRM_Segment_Store implements SegmentStoreInterface {

	/**
	 * Option key holding every segment.
	 *
	 * @var string
	 */
	const OPTION = 'wp_mcp_ai_crm_segments';

	/**
	 * Storage schema version.
	 *
	 * @var int
	 */
	const SCHEMA = 1;

	/**
	 * Hard bound on leads scanned in one preview.
	 *
	 * @var int
	 */
	const MAX_SCAN = 5000;

	/**
	 * Whether the shared rule engine is present.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( SegmentRule::class );
	}

	/**
	 * Read the stored document, tolerating a missing or corrupt option.
	 *
	 * @return array{version: int, segments: array<string, array<string, mixed>>}
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$segments = isset( $stored['segments'] ) && is_array( $stored['segments'] ) ? $stored['segments'] : array();

		return array(
			'version'  => isset( $stored['version'] ) ? (int) $stored['version'] : self::SCHEMA,
			'segments' => $segments,
		);
	}

	/**
	 * List segments, newest first.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Offset.
	 * @return array<int, array<string, mixed>>
	 */
	public function listSegments( int $limit = 50, int $offset = 0 ): array {
		$rows = array_values( self::all()['segments'] );

		usort(
			$rows,
			static function ( $a, $b ) {
				return strcmp( (string) ( $b['updated_at'] ?? '' ), (string) ( $a['updated_at'] ?? '' ) );
			}
		);

		return array_slice( $rows, max( 0, $offset ), max( 1, $limit ) );
	}

	/**
	 * Read one segment.
	 *
	 * @param string $id Segment id.
	 * @return array<string, mixed>|null
	 */
	public function getSegment( string $id ): ?array {
		$rows = self::all()['segments'];

		return isset( $rows[ $id ] ) && is_array( $rows[ $id ] ) ? $rows[ $id ] : null;
	}

	/**
	 * Create or replace a segment.
	 *
	 * @param array<string, mixed> $segment Segment row.
	 * @return array<string, mixed>|null
	 */
	public function saveSegment( array $segment ): ?array {
		if ( ! self::is_available() ) {
			return null;
		}

		$id = isset( $segment['id'] ) ? (string) $segment['id'] : '';

		if ( '' === $id ) {
			return null;
		}

		$rule = SegmentRule::fromArray( is_array( $segment['rule'] ?? null ) ? $segment['rule'] : array() );

		if ( array() === $rule->groups ) {
			return null;
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$all = self::all();

		$row = array(
			'id'          => $id,
			'name'        => isset( $segment['name'] ) ? (string) $segment['name'] : $id,
			'description' => isset( $segment['description'] ) ? (string) $segment['description'] : '',
			'status'      => isset( $segment['status'] ) ? (string) $segment['status'] : 'active',
			'rule'        => $rule->toArray(),
			'created_at'  => isset( $all['segments'][ $id ]['created_at'] ) ? (string) $all['segments'][ $id ]['created_at'] : $now,
			'updated_at'  => $now,
		);

		$all['segments'][ $id ] = $row;
		$all['version']         = self::SCHEMA;

		update_option( self::OPTION, $all, false );

		return $row;
	}

	/**
	 * Delete a segment.
	 *
	 * @param string $id Segment id.
	 * @return bool
	 */
	public function deleteSegment( string $id ): bool {
		$all = self::all();

		if ( ! isset( $all['segments'][ $id ] ) ) {
			return false;
		}

		unset( $all['segments'][ $id ] );
		update_option( self::OPTION, $all, false );

		return true;
	}

	/**
	 * Count and sample a segment.
	 *
	 * @param string $id      Segment id.
	 * @param int    $limit   Sample size.
	 * @param int    $maxScan Scan bound.
	 * @return array{count: int, sample: array<int, array<string, mixed>>, scanned: int, truncated: bool}|null
	 */
	public function previewSegment( string $id, int $limit = 10, int $maxScan = 2000 ): ?array {
		$scan = $this->scan( $id, $limit, $maxScan );

		if ( null === $scan ) {
			return null;
		}

		return $scan['preview'];
	}

	/**
	 * Freeze the segment as an audience snapshot.
	 *
	 * @param string $id      Segment id.
	 * @param int    $limit   Sample size.
	 * @param int    $maxScan Scan bound.
	 * @return AudienceSnapshot|null
	 */
	public function snapshotSegment( string $id, int $limit = 10, int $maxScan = 2000 ): ?AudienceSnapshot {
		if ( ! self::is_available() ) {
			return null;
		}

		$scan = $this->scan( $id, $limit, $maxScan );

		if ( null === $scan ) {
			return null;
		}

		return AudienceSnapshot::fromRule( $id, $scan['rule'], $scan['preview'] );
	}

	/**
	 * The full bounded audience, in scan order.
	 *
	 * The contract's preview carries a sample only; a runner needs every id it
	 * may send to, so this extra method returns the bounded list.
	 *
	 * @param string $id      Segment id.
	 * @param int    $maxScan Scan bound.
	 * @return array<int, int>|null Null when the segment is missing.
	 */
	public function matching_ids( string $id, int $maxScan = 2000 ) {
		$scan = $this->scan( $id, 0, $maxScan );

		return null === $scan ? null : $scan['ids'];
	}

	/**
	 * Scan the bounded lead set once and evaluate the rule.
	 *
	 * @param string $id      Segment id.
	 * @param int    $limit   Sample size (0 for none).
	 * @param int    $maxScan Scan bound.
	 * @return array{rule: SegmentRule, preview: array{count: int, sample: array<int, array<string, mixed>>, scanned: int, truncated: bool}, ids: array<int, int>}|null
	 */
	private function scan( string $id, int $limit, int $maxScan ) {
		if ( ! self::is_available() ) {
			return null;
		}

		$segment = $this->getSegment( $id );

		if ( null === $segment ) {
			return null;
		}

		$rule = SegmentRule::fromArray( is_array( $segment['rule'] ?? null ) ? $segment['rule'] : array() );

		$maxScan = min( max( 1, $maxScan ), self::MAX_SCAN );
		$limit   = max( 0, $limit );

		$leads  = $this->lead_ids( $maxScan );
		$scanned = count( $leads );

		$dealStages   = $this->deal_stages( $leads );
		$lastActivity = $this->last_activity( $leads );

		$ids     = array();
		$sample  = array();
		$matched = 0;

		foreach ( $leads as $leadId ) {
			$row = $this->contact_row( $leadId, $dealStages, $lastActivity );

			if ( ! $rule->matches( $row ) ) {
				continue;
			}

			++$matched;
			$ids[] = $leadId;

			if ( $limit > 0 && count( $sample ) < $limit ) {
				$sample[] = $row;
			}
		}

		return array(
			'rule'    => $rule,
			'preview' => array(
				'count'     => $matched,
				'sample'    => $sample,
				'scanned'   => $scanned,
				'truncated' => $this->lead_count() > $scanned,
			),
			'ids'     => $ids,
		);
	}

	/**
	 * Bounded lead ids, oldest first.
	 *
	 * @param int $maxScan Scan bound.
	 * @return array<int, int>
	 */
	private function lead_ids( int $maxScan ) {
		$ids = get_posts(
			array(
				'post_type'        => 'mcp_ai_lead',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'   => $maxScan,
				'fields'           => 'ids',
				'orderby'          => 'ID',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		return array_map( 'absint', is_array( $ids ) ? $ids : array() );
	}

	/**
	 * Total lead count, for the honest truncated flag.
	 *
	 * @return int
	 */
	private function lead_count() {
		$counts = wp_count_posts( 'mcp_ai_lead' );

		$total = 0;

		foreach ( array( 'publish', 'draft', 'pending', 'private' ) as $status ) {
			$total += isset( $counts->$status ) ? (int) $counts->$status : 0;
		}

		return $total;
	}

	/**
	 * Map each lead to its (first found) deal stage in one query.
	 *
	 * @param array<int, int> $leadIds Scanned lead ids.
	 * @return array<int, string>
	 */
	private function deal_stages( array $leadIds ) {
		if ( array() === $leadIds ) {
			return array();
		}

		$deals = get_posts(
			array(
				'post_type'      => 'mcp_ai_deal',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'modified',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => 'lead_id',
						'value'   => $leadIds,
						'compare' => 'IN',
					),
					array(
						'key'     => '_lead_id',
						'value'   => $leadIds,
						'compare' => 'IN',
					),
				),
			)
		);

		$stages = array();

		foreach ( is_array( $deals ) ? $deals : array() as $dealId ) {
			$leadId = absint( get_post_meta( $dealId, 'lead_id', true ) );

			if ( ! $leadId ) {
				$leadId = absint( get_post_meta( $dealId, '_lead_id', true ) );
			}

			if ( ! $leadId || isset( $stages[ $leadId ] ) ) {
				continue;
			}

			$stage = (string) get_post_meta( $dealId, 'deal_stage', true );

			if ( '' === $stage ) {
				$stage = (string) get_post_meta( $dealId, '_deal_stage', true );
			}

			if ( '' !== $stage ) {
				$stages[ $leadId ] = $stage;
			}
		}

		return $stages;
	}

	/**
	 * Map each lead to the timestamp of its latest activity in one query.
	 *
	 * @param array<int, int> $leadIds Scanned lead ids.
	 * @return array<int, int> Unix timestamps.
	 */
	private function last_activity( array $leadIds ) {
		if ( array() === $leadIds ) {
			return array();
		}

		$activities = get_posts(
			array(
				'post_type'      => 'mcp_ai_crm_activity',
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
				'meta_query'     => array(
					'relation' => 'OR',
					array(
						'key'     => '_activity_contact_id',
						'value'   => $leadIds,
						'compare' => 'IN',
					),
					array(
						'key'     => 'related_id',
						'value'   => $leadIds,
						'compare' => 'IN',
					),
				),
			)
		);

		$latest = array();

		foreach ( is_array( $activities ) ? $activities : array() as $activityId ) {
			$leadId = absint( get_post_meta( $activityId, '_activity_contact_id', true ) );

			if ( ! $leadId ) {
				$leadId = absint( get_post_meta( $activityId, 'related_id', true ) );
			}

			if ( ! $leadId || isset( $latest[ $leadId ] ) ) {
				continue;
			}

			$latest[ $leadId ] = (int) get_post_time( 'U', true, $activityId );
		}

		return $latest;
	}

	/**
	 * Build the segment row for one lead.
	 *
	 * @param int                $leadId     Lead id.
	 * @param array<int, string> $dealStages Lead id → deal stage.
	 * @param array<int, int>    $lastActive Lead id → last activity timestamp.
	 * @return array<string, mixed>
	 */
	private function contact_row( int $leadId, array $dealStages, array $lastActive ) {
		$created = (int) get_post_time( 'U', true, $leadId );
		$now     = time();

		$lastActivityAt = $lastActive[ $leadId ] ?? $created;
		$timezone       = (string) get_post_meta( $leadId, 'timezone', true );

		if ( '' === $timezone ) {
			$timezone = wp_timezone_string();
		}

		$row = array(
			'id'                  => $leadId,
			'lifecycle_stage'     => (string) get_post_meta( $leadId, 'lifecycle_stage', true ),
			'lead_status'         => (string) get_post_meta( $leadId, 'lead_status', true ),
			'pipeline_stage'      => $dealStages[ $leadId ] ?? (string) get_post_meta( $leadId, 'pipeline_stage', true ),
			'tags'                => $this->tags( $leadId ),
			'lead_score'          => (float) get_post_meta( $leadId, 'lead_score', true ),
			'fit_score'           => $this->first_meta( $leadId, array( '_crm_profile_fit_score', '_icp_fit_score', 'fit_score' ) ),
			'intent_score'        => $this->first_meta( $leadId, array( '_icp_intent_score', 'intent_score' ) ),
			'engagement_score'    => (float) get_post_meta( $leadId, '_engagement_score', true ),
			'consent_email'       => $this->consent( $leadId, 'email' ),
			'consent_sms'         => $this->consent( $leadId, 'sms' ),
			'consent_whatsapp'    => $this->consent( $leadId, 'whatsapp' ),
			'source'              => (string) get_post_meta( $leadId, 'source', true ),
			'timezone'            => $timezone,
			'last_activity_days'  => max( 0, (int) floor( ( $now - $lastActivityAt ) / DAY_IN_SECONDS ) ),
			'created_days'        => max( 0, (int) floor( ( $now - $created ) / DAY_IN_SECONDS ) ),
			'profile_fit_status'  => (string) get_post_meta( $leadId, '_crm_profile_fit_status', true ),
		);

		/**
		 * Filter one contact row before a segment rule evaluates it.
		 *
		 * A host plugin can add a field family (for example a tag taxonomy)
		 * without forking the store.
		 *
		 * @since 3.5.0
		 *
		 * @param array<string, mixed> $row    Contact row.
		 * @param int                  $leadId Lead id.
		 */
		return apply_filters( 'wp_mcp_ai_crm_segment_contact_row', $row, $leadId );
	}

	/**
	 * Read the first non-empty numeric meta value.
	 *
	 * @param int              $leadId Lead id.
	 * @param array<int, string> $keys Meta keys.
	 * @return float
	 */
	private function first_meta( int $leadId, array $keys ) {
		foreach ( $keys as $key ) {
			$value = get_post_meta( $leadId, $key, true );

			if ( '' !== $value && null !== $value ) {
				return (float) $value;
			}
		}

		return 0.0;
	}

	/**
	 * Tags for a contact.
	 *
	 * @param int $leadId Lead id.
	 * @return array<int, string>
	 */
	private function tags( int $leadId ) {
		$tags = get_post_meta( $leadId, 'tags', true );

		if ( is_string( $tags ) ) {
			$tags = array_filter( array_map( 'trim', explode( ',', $tags ) ) );
		}

		if ( ! is_array( $tags ) ) {
			$tags = array();
		}

		/**
		 * Filter a contact's tags for segment matching.
		 *
		 * @since 3.5.0
		 *
		 * @param array<int, string> $tags   Tag list.
		 * @param int                $leadId Lead id.
		 */
		$tags = apply_filters( 'wp_mcp_ai_crm_segment_tags', $tags, $leadId );

		return array_values( array_map( 'strval', is_array( $tags ) ? $tags : array() ) );
	}

	/**
	 * Consent state for a channel.
	 *
	 * @param int    $leadId  Lead id.
	 * @param string $channel Channel.
	 * @return bool
	 */
	private function consent( int $leadId, string $channel ) {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Consent' ) ) {
			return false;
		}

		return (bool) WP_MCP_AI_CRM_Consent::is_permitted( $leadId, $channel );
	}
}
