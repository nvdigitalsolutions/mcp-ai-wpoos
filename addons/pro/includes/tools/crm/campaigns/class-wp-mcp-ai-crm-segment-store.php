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
	 * @param int    $max_scan Scan bound.
	 * @return array{count: int, sample: array<int, array<string, mixed>>, scanned: int, truncated: bool}|null
	 */
	public function previewSegment( string $id, int $limit = 10, int $max_scan = 2000 ): ?array {
		$scan = $this->scan( $id, $limit, $max_scan );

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
	 * @param int    $max_scan Scan bound.
	 * @return AudienceSnapshot|null
	 */
	public function snapshotSegment( string $id, int $limit = 10, int $max_scan = 2000 ): ?AudienceSnapshot {
		if ( ! self::is_available() ) {
			return null;
		}

		$scan = $this->scan( $id, $limit, $max_scan );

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
	 * @param int    $max_scan Scan bound.
	 * @return array<int, int>|null Null when the segment is missing.
	 */
	public function matching_ids( string $id, int $max_scan = 2000 ) {
		$scan = $this->scan( $id, 0, $max_scan );

		return null === $scan ? null : $scan['ids'];
	}

	/**
	 * Scan the bounded lead set once and evaluate the rule.
	 *
	 * @param string $id      Segment id.
	 * @param int    $limit   Sample size (0 for none).
	 * @param int    $max_scan Scan bound.
	 * @return array{rule: SegmentRule, preview: array{count: int, sample: array<int, array<string, mixed>>, scanned: int, truncated: bool}, ids: array<int, int>}|null
	 */
	private function scan( string $id, int $limit, int $max_scan ) {
		if ( ! self::is_available() ) {
			return null;
		}

		$segment = $this->getSegment( $id );

		if ( null === $segment ) {
			return null;
		}

		$rule = SegmentRule::fromArray( is_array( $segment['rule'] ?? null ) ? $segment['rule'] : array() );

		$max_scan = min( max( 1, $max_scan ), self::MAX_SCAN );
		$limit    = max( 0, $limit );

		$leads   = $this->lead_ids( $max_scan );
		$scanned = count( $leads );

		$deal_stages   = $this->deal_stages( $leads );
		$last_activity = $this->last_activity( $leads );

		$ids     = array();
		$sample  = array();
		$matched = 0;

		foreach ( $leads as $lead_id ) {
			$row = $this->contact_row( $lead_id, $deal_stages, $last_activity );

			if ( ! $rule->matches( $row ) ) {
				continue;
			}

			++$matched;
			$ids[] = $lead_id;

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
	 * @param int $max_scan Scan bound.
	 * @return array<int, int>
	 */
	private function lead_ids( int $max_scan ) {
		$ids = get_posts(
			array(
				'post_type'        => 'mcp_ai_lead',
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page'   => $max_scan,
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
	 * @param array<int, int> $lead_ids Scanned lead ids.
	 * @return array<int, string>
	 */
	private function deal_stages( array $lead_ids ) {
		if ( array() === $lead_ids ) {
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
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded ID-IN lookup on an indexed meta key.
					'relation' => 'OR',
					array(
						'key'     => 'lead_id',
						'value'   => $lead_ids,
						'compare' => 'IN',
					),
					array(
						'key'     => '_lead_id',
						'value'   => $lead_ids,
						'compare' => 'IN',
					),
				),
			)
		);

		$stages = array();

		foreach ( is_array( $deals ) ? $deals : array() as $deal_id ) {
			$lead_id = absint( get_post_meta( $deal_id, 'lead_id', true ) );

			if ( ! $lead_id ) {
				$lead_id = absint( get_post_meta( $deal_id, '_lead_id', true ) );
			}

			if ( ! $lead_id || isset( $stages[ $lead_id ] ) ) {
				continue;
			}

			$stage = (string) get_post_meta( $deal_id, 'deal_stage', true );

			if ( '' === $stage ) {
				$stage = (string) get_post_meta( $deal_id, '_deal_stage', true );
			}

			if ( '' !== $stage ) {
				$stages[ $lead_id ] = $stage;
			}
		}

		return $stages;
	}

	/**
	 * Map each lead to the timestamp of its latest activity in one query.
	 *
	 * @param array<int, int> $lead_ids Scanned lead ids.
	 * @return array<int, int> Unix timestamps.
	 */
	private function last_activity( array $lead_ids ) {
		if ( array() === $lead_ids ) {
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
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded ID-IN lookup on an indexed meta key.
					'relation' => 'OR',
					array(
						'key'     => '_activity_contact_id',
						'value'   => $lead_ids,
						'compare' => 'IN',
					),
					array(
						'key'     => 'related_id',
						'value'   => $lead_ids,
						'compare' => 'IN',
					),
				),
			)
		);

		$latest = array();

		foreach ( is_array( $activities ) ? $activities : array() as $activity_id ) {
			$lead_id = absint( get_post_meta( $activity_id, '_activity_contact_id', true ) );

			if ( ! $lead_id ) {
				$lead_id = absint( get_post_meta( $activity_id, 'related_id', true ) );
			}

			if ( ! $lead_id || isset( $latest[ $lead_id ] ) ) {
				continue;
			}

			$latest[ $lead_id ] = (int) get_post_time( 'U', true, $activity_id );
		}

		return $latest;
	}

	/**
	 * Build the segment row for one lead.
	 *
	 * @param int                $lead_id     Lead id.
	 * @param array<int, string> $deal_stages Lead id → deal stage.
	 * @param array<int, int>    $last_active Lead id → last activity timestamp.
	 * @return array<string, mixed>
	 */
	private function contact_row( int $lead_id, array $deal_stages, array $last_active ) {
		$created = (int) get_post_time( 'U', true, $lead_id );
		$now     = time();

		$last_activity_at = $last_active[ $lead_id ] ?? $created;
		$timezone         = (string) get_post_meta( $lead_id, 'timezone', true );

		if ( '' === $timezone ) {
			$timezone = wp_timezone_string();
		}

		$row = array(
			'id'                 => $lead_id,
			'lifecycle_stage'    => (string) get_post_meta( $lead_id, 'lifecycle_stage', true ),
			'lead_status'        => (string) get_post_meta( $lead_id, 'lead_status', true ),
			'pipeline_stage'     => $deal_stages[ $lead_id ] ?? (string) get_post_meta( $lead_id, 'pipeline_stage', true ),
			'tags'               => $this->tags( $lead_id ),
			'lead_score'         => (float) get_post_meta( $lead_id, 'lead_score', true ),
			'fit_score'          => $this->first_meta( $lead_id, array( '_crm_profile_fit_score', '_icp_fit_score', 'fit_score' ) ),
			'intent_score'       => $this->first_meta( $lead_id, array( '_icp_intent_score', 'intent_score' ) ),
			'engagement_score'   => (float) get_post_meta( $lead_id, '_engagement_score', true ),
			'consent_email'      => $this->consent( $lead_id, 'email' ),
			'consent_sms'        => $this->consent( $lead_id, 'sms' ),
			'consent_whatsapp'   => $this->consent( $lead_id, 'whatsapp' ),
			'source'             => (string) get_post_meta( $lead_id, 'source', true ),
			'timezone'           => $timezone,
			'last_activity_days' => max( 0, (int) floor( ( $now - $last_activity_at ) / DAY_IN_SECONDS ) ),
			'created_days'       => max( 0, (int) floor( ( $now - $created ) / DAY_IN_SECONDS ) ),
			'profile_fit_status' => (string) get_post_meta( $lead_id, '_crm_profile_fit_status', true ),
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
		 * @param int                  $lead_id Lead id.
		 */
		return apply_filters( 'wp_mcp_ai_crm_segment_contact_row', $row, $lead_id );
	}

	/**
	 * Read the first non-empty numeric meta value.
	 *
	 * @param int                $lead_id Lead id.
	 * @param array<int, string> $keys Meta keys.
	 * @return float
	 */
	private function first_meta( int $lead_id, array $keys ) {
		foreach ( $keys as $key ) {
			$value = get_post_meta( $lead_id, $key, true );

			if ( '' !== $value && null !== $value ) {
				return (float) $value;
			}
		}

		return 0.0;
	}

	/**
	 * Tags for a contact.
	 *
	 * @param int $lead_id Lead id.
	 * @return array<int, string>
	 */
	private function tags( int $lead_id ) {
		$tags = get_post_meta( $lead_id, 'tags', true );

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
		 * @param int                $lead_id Lead id.
		 */
		$tags = apply_filters( 'wp_mcp_ai_crm_segment_tags', $tags, $lead_id );

		return array_values( array_map( 'strval', is_array( $tags ) ? $tags : array() ) );
	}

	/**
	 * Consent state for a channel.
	 *
	 * @param int    $lead_id  Lead id.
	 * @param string $channel Channel.
	 * @return bool
	 */
	private function consent( int $lead_id, string $channel ) {
		if ( ! class_exists( 'WP_MCP_AI_CRM_Consent' ) ) {
			return false;
		}

		return (bool) WP_MCP_AI_CRM_Consent::is_permitted( $lead_id, $channel );
	}
}
