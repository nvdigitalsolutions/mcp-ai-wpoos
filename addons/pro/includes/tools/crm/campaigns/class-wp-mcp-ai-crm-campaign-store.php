<?php
/**
 * Campaign store — records, counters and audience snapshots.
 *
 * A campaign is a one-off send, not a sequence. The post stores identity and
 * the title; everything that moves lives in meta, and every transition is
 * checked by the shared `CampaignStateMachine`.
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

use Nvoos\Core\Domain\Contract\CampaignStoreInterface;
use Nvoos\Core\Domain\Crm\AudienceSnapshot;
use Nvoos\Core\Domain\Crm\Campaign;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;

/**
 * CPT-backed campaign store implementing the core contract.
 *
 * @since 3.5.0
 */
final class WP_MCP_AI_CRM_Campaign_Store implements CampaignStoreInterface {

	/**
	 * Campaign post type.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_crm_campaign';

	/**
	 * Results kept per campaign.
	 *
	 * @var int
	 */
	const MAX_RESULTS = 500;

	/**
	 * Per-request id → post id cache.
	 *
	 * @var array<string, int>
	 */
	private static $post_ids = array();

	/**
	 * Initialize.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_post_type' ) );
	}

	/**
	 * Register the (hidden) campaign post type.
	 *
	 * Campaigns are managed by tools and the console SPA, so the CPT is not a
	 * public content type and has no standalone admin screen.
	 *
	 * @return void
	 */
	public static function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'CRM Campaigns', 'mcp-ai-wpoos-pro' ),
					'singular_name' => __( 'CRM Campaign', 'mcp-ai-wpoos-pro' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
				'rewrite'             => false,
				'query_var'           => false,
			)
		);
	}

	/**
	 * Whether the shared domain is present.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( Campaign::class ) && class_exists( CampaignStateMachine::class );
	}

	/**
	 * List campaigns, newest first.
	 *
	 * @param int $limit  Page size.
	 * @param int $offset Offset.
	 * @return array<int, array<string, mixed>>
	 */
	public function listCampaigns( int $limit = 50, int $offset = 0 ): array {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'posts_per_page' => max( 1, $limit ),
				'offset'         => max( 0, $offset ),
				'fields'         => 'ids',
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => true,
			)
		);

		$rows = array();

		foreach ( is_array( $posts ) ? $posts : array() as $post_id ) {
			$row = $this->hydrate( (int) $post_id );

			if ( null !== $row ) {
				$rows[] = $row;
			}
		}

		return $rows;
	}

	/**
	 * Read one campaign.
	 *
	 * @param string $id Campaign id (post slug).
	 * @return array<string, mixed>|null
	 */
	public function getCampaign( string $id ): ?array {
		$post_id = self::post_id( $id );

		return $post_id > 0 ? $this->hydrate( $post_id ) : null;
	}

	/**
	 * Create or update a campaign.
	 *
	 * @param array<string, mixed> $campaign Campaign row.
	 * @return array<string, mixed>|null
	 */
	public function saveCampaign( array $campaign ): ?array {
		if ( ! self::is_available() ) {
			return null;
		}

		$id   = isset( $campaign['id'] ) ? (string) $campaign['id'] : '';
		$name = isset( $campaign['name'] ) ? (string) $campaign['name'] : '';

		if ( '' === $id || '' === $name ) {
			return null;
		}

		$post_id = self::post_id( $id );

		$postarr = array(
			'post_type'   => self::POST_TYPE,
			'post_status' => 'publish',
			'post_title'  => $name,
			'post_name'   => $id,
		);

		if ( $post_id > 0 ) {
			$postarr['ID'] = $post_id;
			$result        = wp_update_post( $postarr, true );
		} else {
			$result = wp_insert_post( $postarr, true );
		}

		if ( is_wp_error( $result ) || ! $result ) {
			return null;
		}

		$post_id               = (int) $result;
		self::$post_ids[ $id ] = $post_id;

		$channels = isset( $campaign['channels'] ) && is_array( $campaign['channels'] )
			? array_values( array_map( 'strval', $campaign['channels'] ) )
			: array();

		update_post_meta( $post_id, '_crm_campaign_segment_id', isset( $campaign['segment_id'] ) ? (string) $campaign['segment_id'] : '' );
		update_post_meta( $post_id, '_crm_campaign_channels', $channels );
		update_post_meta( $post_id, '_crm_campaign_subject', isset( $campaign['subject'] ) ? (string) $campaign['subject'] : '' );
		update_post_meta( $post_id, '_crm_campaign_body', isset( $campaign['body'] ) ? (string) $campaign['body'] : '' );
		update_post_meta( $post_id, '_crm_campaign_scheduled_at', isset( $campaign['scheduled_at'] ) ? (string) $campaign['scheduled_at'] : '' );

		if ( '' === (string) get_post_meta( $post_id, '_crm_campaign_owner', true ) ) {
			update_post_meta( $post_id, '_crm_campaign_owner', get_current_user_id() );
		}

		if ( '' === (string) get_post_meta( $post_id, '_crm_campaign_status', true ) ) {
			update_post_meta( $post_id, '_crm_campaign_status', CampaignStateMachine::DRAFT );
		}

		return $this->hydrate( $post_id );
	}

	/**
	 * Trash a campaign.
	 *
	 * @param string $id Campaign id.
	 * @return bool
	 */
	public function deleteCampaign( string $id ): bool {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return false;
		}

		unset( self::$post_ids[ $id ] );

		return false !== wp_trash_post( $post_id );
	}

	/**
	 * Move a campaign through its lifecycle.
	 *
	 * @param string $id Campaign id.
	 * @param string $to Target state.
	 * @return array<string, mixed>|null
	 *
	 * @throws InvalidArgumentException When the transition is illegal.
	 */
	public function transitionCampaign( string $id, string $to ): ?array {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return null;
		}

		$machine = new CampaignStateMachine();
		$from    = (string) get_post_meta( $post_id, '_crm_campaign_status', true );

		if ( '' === $from ) {
			$from = CampaignStateMachine::DRAFT;
		}

		$machine->assertTransition( $from, $to );

		$to = CampaignStateMachine::normalise( $to );
		update_post_meta( $post_id, '_crm_campaign_status', $to );

		if ( CampaignStateMachine::RUNNING === $to ) {
			update_post_meta( $post_id, '_crm_campaign_started_at', gmdate( 'Y-m-d\TH:i:s\Z' ) );
		}

		if ( $machine->isTerminal( $to ) ) {
			update_post_meta( $post_id, '_crm_campaign_finished_at', gmdate( 'Y-m-d\TH:i:s\Z' ) );
		}

		return $this->hydrate( $post_id );
	}

	/**
	 * Freeze the audience.
	 *
	 * @param string                 $id       Campaign id.
	 * @param AudienceSnapshot       $snapshot Snapshot.
	 * @param array<int, int|string> $audience Recipient ids.
	 * @return bool
	 */
	public function storeSnapshot( string $id, AudienceSnapshot $snapshot, array $audience ): bool {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return false;
		}

		update_post_meta( $post_id, '_crm_campaign_snapshot', $snapshot->toArray() );
		update_post_meta( $post_id, '_crm_campaign_audience', array_values( $audience ) );
		update_post_meta( $post_id, '_crm_campaign_audience_count', count( $audience ) );

		return true;
	}

	/**
	 * The frozen audience ids.
	 *
	 * Not part of the shared contract: a runner needs every id it may send to,
	 * which the preview sample deliberately does not provide.
	 *
	 * @param string $id Campaign id.
	 * @return array<int, int>
	 */
	public function audience( string $id ) {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return array();
		}

		$audience = get_post_meta( $post_id, '_crm_campaign_audience', true );

		return is_array( $audience ) ? array_map( 'absint', $audience ) : array();
	}

	/**
	 * Read the frozen snapshot.
	 *
	 * @param string $id Campaign id.
	 * @return AudienceSnapshot|null
	 */
	public function snapshotOf( string $id ): ?AudienceSnapshot {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return null;
		}

		$stored = get_post_meta( $post_id, '_crm_campaign_snapshot', true );

		return is_array( $stored ) && array() !== $stored ? AudienceSnapshot::fromArray( $stored ) : null;
	}

	/**
	 * Record one recipient outcome.
	 *
	 * @param string                                                                                          $id     Campaign id.
	 * @param array{recipient_id: int|string, channel: string, outcome: string, reason?: string, at?: string} $result Result.
	 * @return void
	 */
	public function recordResult( string $id, array $result ): void {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return;
		}

		$outcome = isset( $result['outcome'] ) ? sanitize_key( (string) $result['outcome'] ) : 'unknown';
		$channel = isset( $result['channel'] ) ? sanitize_key( (string) $result['channel'] ) : '';

		$counters = get_post_meta( $post_id, '_crm_campaign_counters', true );
		$counters = is_array( $counters ) ? $counters : array();

		$counters[ $outcome ] = (int) ( $counters[ $outcome ] ?? 0 ) + 1;

		if ( '' !== $channel ) {
			if ( ! isset( $counters['by_channel'] ) || ! is_array( $counters['by_channel'] ) ) {
				$counters['by_channel'] = array();
			}

			if ( ! isset( $counters['by_channel'][ $channel ] ) || ! is_array( $counters['by_channel'][ $channel ] ) ) {
				$counters['by_channel'][ $channel ] = array();
			}

			$counters['by_channel'][ $channel ][ $outcome ] = (int) ( $counters['by_channel'][ $channel ][ $outcome ] ?? 0 ) + 1;
		}

		update_post_meta( $post_id, '_crm_campaign_counters', $counters );
		update_post_meta( $post_id, '_crm_campaign_last_run_at', gmdate( 'Y-m-d\TH:i:s\Z' ) );

		$results   = get_post_meta( $post_id, '_crm_campaign_results', true );
		$results   = is_array( $results ) ? $results : array();
		$results[] = array(
			'recipient_id' => $result['recipient_id'] ?? 0,
			'channel'      => $channel,
			'outcome'      => $outcome,
			'reason'       => isset( $result['reason'] ) ? (string) $result['reason'] : '',
			'at'           => isset( $result['at'] ) ? (string) $result['at'] : gmdate( 'Y-m-d\TH:i:s\Z' ),
		);

		if ( count( $results ) > self::MAX_RESULTS ) {
			$results = array_slice( $results, -self::MAX_RESULTS );
		}

		update_post_meta( $post_id, '_crm_campaign_results', $results );
	}

	/**
	 * Aggregated counters.
	 *
	 * @param string $id Campaign id.
	 * @return array<string, mixed>
	 */
	public function performance( string $id ): array {
		$post_id = self::post_id( $id );

		if ( $post_id <= 0 ) {
			return array();
		}

		$counters = get_post_meta( $post_id, '_crm_campaign_counters', true );
		$counters = is_array( $counters ) ? $counters : array();

		return array(
			'sent'           => (int) ( $counters['sent'] ?? 0 ),
			'failed'         => (int) ( $counters['failed'] ?? 0 ),
			'skipped'        => (int) ( $counters['skipped'] ?? 0 ),
			'deferred'       => (int) ( $counters['deferred'] ?? 0 ),
			'by_channel'     => isset( $counters['by_channel'] ) && is_array( $counters['by_channel'] ) ? $counters['by_channel'] : array(),
			'audience_count' => (int) get_post_meta( $post_id, '_crm_campaign_audience_count', true ),
			'last_run_at'    => (string) get_post_meta( $post_id, '_crm_campaign_last_run_at', true ),
		);
	}

	/**
	 * Resolve a campaign id to a post id.
	 *
	 * @param string $id Campaign id.
	 * @return int Zero when not found.
	 */
	private static function post_id( string $id ) {
		if ( isset( self::$post_ids[ $id ] ) ) {
			$cached = self::$post_ids[ $id ];

			// A cached id can outlive the post (trash, rollback, another
			// request on a persistent worker). Read through the object cache:
			// a stale in-memory object must not vouch for a reused id.
			if ( $cached > 0 ) {
				wp_cache_delete( $cached, 'posts' );
				$post = get_post( $cached );

				if ( $post instanceof WP_Post && self::POST_TYPE === $post->post_type ) {
					return $cached;
				}
			}

			unset( self::$post_ids[ $id ] );
		}

		$posts = get_posts(
			array(
				'post_type'        => self::POST_TYPE,
				'post_status'      => array( 'publish', 'draft', 'pending', 'private' ),
				'name'             => $id,
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		$post_id = is_array( $posts ) && isset( $posts[0] ) ? (int) $posts[0] : 0;

		if ( $post_id > 0 ) {
			self::$post_ids[ $id ] = $post_id;
		}

		return $post_id;
	}

	/**
	 * Hydrate a post into the contract row.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, mixed>|null
	 */
	private function hydrate( int $post_id ): ?array {
		if ( ! self::is_available() ) {
			return null;
		}

		$post = get_post( $post_id );

		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		$channels = get_post_meta( $post_id, '_crm_campaign_channels', true );
		$counters = get_post_meta( $post_id, '_crm_campaign_counters', true );
		$audience = get_post_meta( $post_id, '_crm_campaign_audience', true );

		$campaign = Campaign::fromArray(
			array(
				'id'             => $post->post_name,
				'name'           => $post->post_title,
				'segment_id'     => (string) get_post_meta( $post_id, '_crm_campaign_segment_id', true ),
				'channels'       => is_array( $channels ) ? $channels : array(),
				'status'         => (string) get_post_meta( $post_id, '_crm_campaign_status', true ),
				'scheduled_at'   => (string) get_post_meta( $post_id, '_crm_campaign_scheduled_at', true ),
				'audience_count' => is_array( $audience ) ? count( $audience ) : 0,
				'counters'       => is_array( $counters ) ? $counters : array(),
				'meta'           => array(
					'post_id' => $post_id,
					'subject' => (string) get_post_meta( $post_id, '_crm_campaign_subject', true ),
					'body'    => (string) get_post_meta( $post_id, '_crm_campaign_body', true ),
				),
			)
		);

		$row             = $campaign->toArray();
		$row['post_id']  = $post_id;
		$row['subject']  = (string) get_post_meta( $post_id, '_crm_campaign_subject', true );
		$row['body']     = (string) get_post_meta( $post_id, '_crm_campaign_body', true );
		$row['owner_id'] = (int) get_post_meta( $post_id, '_crm_campaign_owner', true );

		return $row;
	}
}
