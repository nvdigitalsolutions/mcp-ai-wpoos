<?php
/**
 * Campaign runner — plan, gate and dispatch one campaign run.
 *
 * The runner does not implement delivery. It freezes the audience if needed,
 * asks the shared planner for admissible recipient×channel units, and calls the
 * existing channel tools so consent, DND, suppression, the send window, the
 * pre-send gate and deliverability are applied exactly once, in one place.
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

use Nvoos\Core\Application\Crm\CampaignPlanner;
use Nvoos\Core\Domain\Crm\Campaign;
use Nvoos\Core\Domain\Crm\CampaignStateMachine;

/**
 * Runs one campaign in bounded batches.
 *
 * @since 3.5.0
 */
final class WP_MCP_AI_CRM_Campaign_Runner {

	/**
	 * Units per batch.
	 *
	 * @var int
	 */
	const DEFAULT_BATCH = 50;

	/**
	 * Hard batch ceiling.
	 *
	 * @var int
	 */
	const MAX_BATCH = 200;

	/**
	 * Campaign store.
	 *
	 * @var WP_MCP_AI_CRM_Campaign_Store
	 */
	private $campaigns;

	/**
	 * Segment store.
	 *
	 * @var WP_MCP_AI_CRM_Segment_Store
	 */
	private $segments;

	/**
	 * Constructor.
	 *
	 * @param WP_MCP_AI_CRM_Campaign_Store|null $campaigns Campaign store.
	 * @param WP_MCP_AI_CRM_Segment_Store|null  $segments  Segment store.
	 */
	public function __construct( $campaigns = null, $segments = null ) {
		$this->campaigns = $campaigns instanceof WP_MCP_AI_CRM_Campaign_Store ? $campaigns : new WP_MCP_AI_CRM_Campaign_Store();
		$this->segments  = $segments instanceof WP_MCP_AI_CRM_Segment_Store ? $segments : new WP_MCP_AI_CRM_Segment_Store();
	}

	/**
	 * Whether the shared planner is present.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( CampaignPlanner::class )
			&& class_exists( CampaignStateMachine::class )
			&& class_exists( 'WP_MCP_AI_CRM_Campaign_Store' )
			&& class_exists( 'WP_MCP_AI_CRM_Segment_Store' );
	}

	/**
	 * Run one campaign.
	 *
	 * @param string $id      Campaign id (post slug).
	 * @param array  $options Run options: batch (units per batch), max_scan.
	 * @return array|WP_Error Summary, or an error before any send.
	 */
	public function run( string $id, array $options = array() ) {
		if ( ! self::is_available() ) {
			return new WP_Error( 'campaign_runner_unavailable', __( 'The shared campaign planner is not available.', 'mcp-ai-wpoos-pro' ) );
		}

		$campaign = $this->campaigns->getCampaign( $id );

		if ( null === $campaign ) {
			return new WP_Error( 'campaign_not_found', __( 'No campaign with that id exists.', 'mcp-ai-wpoos-pro' ) );
		}

		try {
			$campaign = $this->start( $id, $campaign );
		} catch ( InvalidArgumentException $exception ) {
			return new WP_Error( 'campaign_not_runnable', $exception->getMessage() );
		}

		if ( is_wp_error( $campaign ) ) {
			return $campaign;
		}

		$channels = isset( $campaign['channels'] ) && is_array( $campaign['channels'] )
			? array_values( array_intersect( array_map( 'strval', $campaign['channels'] ), Campaign::CHANNELS ) )
			: array();

		if ( array() === $channels ) {
			return new WP_Error( 'campaign_no_channels', __( 'The campaign has no supported channel.', 'mcp-ai-wpoos-pro' ) );
		}

		$subject = isset( $campaign['subject'] ) ? (string) $campaign['subject'] : '';
		$body    = isset( $campaign['body'] ) ? (string) $campaign['body'] : '';

		if ( in_array( 'email', $channels, true ) && '' === trim( $subject ) ) {
			return new WP_Error( 'campaign_subject_missing', __( 'An email campaign needs a subject.', 'mcp-ai-wpoos-pro' ) );
		}

		if ( '' === trim( $body ) ) {
			return new WP_Error( 'campaign_body_missing', __( 'The campaign needs a message body.', 'mcp-ai-wpoos-pro' ) );
		}

		$audience = $this->audience( $id, $campaign, max( 1, (int) ( $options['max_scan'] ?? 2000 ) ) );

		if ( is_wp_error( $audience ) ) {
			return $audience;
		}

		if ( array() === $audience ) {
			return new WP_Error( 'campaign_empty_audience', __( 'The campaign audience is empty.', 'mcp-ai-wpoos-pro' ) );
		}

		$owner = absint( $campaign['owner_id'] ?? 0 );

		if ( ! $owner ) {
			$admins = get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				)
			);
			$owner  = isset( $admins[0] ) ? (int) $admins[0] : 0;
		}

		if ( ! $owner ) {
			return new WP_Error( 'campaign_no_actor', __( 'A campaign run needs a user with edit_posts.', 'mcp-ai-wpoos-pro' ) );
		}

		$recipients = array();

		foreach ( $audience as $lead_id ) {
			$recipients[] = $this->recipient( absint( $lead_id ) );
		}

		$batch = min( max( (int) ( $options['batch'] ?? self::DEFAULT_BATCH ), 1 ), self::MAX_BATCH );

		$plan = ( new CampaignPlanner() )->plan(
			$recipients,
			$channels,
			$batch,
			0,
			function ( array $recipient, string $channel ): bool|string {
				return $this->admissible( $recipient, $channel );
			}
		);

		$context = array(
			'user_id'     => $owner,
			'source'      => 'campaign',
			'campaign_id' => (int) ( $campaign['post_id'] ?? 0 ),
		);

		$summary = array(
			'campaign_id'    => $id,
			'planned'        => (int) $plan['planned'],
			'sent'           => 0,
			'failed'         => 0,
			'skipped'        => count( $plan['skipped'] ),
			'deferred'       => (int) $plan['deferred'],
			'skip_reasons'   => array(),
			'failed_reasons' => array(),
		);

		foreach ( $plan['skipped'] as $skip ) {
			$reason                             = (string) $skip['reason'];
			$summary['skip_reasons'][ $reason ] = (int) ( $summary['skip_reasons'][ $reason ] ?? 0 ) + 1;

			$this->campaigns->recordResult(
				$id,
				array(
					'recipient_id' => $skip['recipient_id'] ?? 0,
					'channel'      => (string) $skip['channel'],
					'outcome'      => 'skipped',
					'reason'       => $reason,
				)
			);
		}

		foreach ( $plan['batches'] as $units ) {
			foreach ( $units as $unit ) {
				$recipient = $unit['recipient'];
				$channel   = $unit['channel'];

				$arguments = array(
					'lead_id'     => (int) $recipient['id'],
					'campaign_id' => (int) ( $campaign['post_id'] ?? 0 ),
				);

				if ( 'email' === $channel ) {
					$arguments['subject'] = $subject;
					$arguments['body']    = $body;
				} else {
					$arguments['message'] = $body;
				}

				/**
				 * Short-circuit or observe one campaign dispatch.
				 *
				 * Returning a value skips the real channel tool; returning null
				 * lets the runner dispatch normally. Tests and host plugins use
				 * this seam instead of replacing transport code.
				 *
				 * @since 3.5.0
				 *
				 * @param mixed  $pre       Pre-computed result, or null.
				 * @param string $channel   Channel slug.
				 * @param array  $arguments Tool arguments.
				 * @param array  $campaign  Hydrated campaign row.
				 * @param array  $context   Execution context.
				 */
				$pre = apply_filters( 'wp_mcp_ai_crm_campaign_dispatch', null, $channel, $arguments, $campaign, $context );

				$result = null !== $pre ? $pre : $this->dispatch( $channel, $arguments, $context );

				if ( is_wp_error( $result ) ) {
					$reason = $result->get_error_code();
					++$summary['failed'];
					$summary['failed_reasons'][ $reason ] = (int) ( $summary['failed_reasons'][ $reason ] ?? 0 ) + 1;
				} elseif ( is_array( $result ) && ! empty( $result['success'] ) ) {
					$reason = '';
					++$summary['sent'];
				} else {
					$reason = 'unknown_result';
					++$summary['failed'];
					$summary['failed_reasons'][ $reason ] = (int) ( $summary['failed_reasons'][ $reason ] ?? 0 ) + 1;
				}

				$this->campaigns->recordResult(
					$id,
					array(
						'recipient_id' => (int) $recipient['id'],
						'channel'      => $channel,
						'outcome'      => '' === $reason ? 'sent' : 'failed',
						'reason'       => $reason,
					)
				);
			}
		}

		$this->finish( $id, (int) $plan['deferred'] );

		return $summary;
	}

	/**
	 * Move a scheduled campaign to running.
	 *
	 * @param string $id       Campaign id.
	 * @param array  $campaign Hydrated row.
	 * @return array|WP_Error
	 */
	private function start( string $id, array $campaign ) {
		$status = (string) ( $campaign['status'] ?? '' );

		if ( CampaignStateMachine::SCHEDULED === $status ) {
			$campaign = $this->campaigns->transitionCampaign( $id, CampaignStateMachine::RUNNING );

			return null === $campaign
				? new WP_Error( 'campaign_not_found', __( 'No campaign with that id exists.', 'mcp-ai-wpoos-pro' ) )
				: $campaign;
		}

		if ( CampaignStateMachine::RUNNING !== $status ) {
			return new WP_Error(
				'campaign_not_runnable',
				sprintf(
					/* translators: %s: campaign status */
					__( 'A campaign in %s cannot run.', 'mcp-ai-wpoos-pro' ),
					$status
				)
			);
		}

		return $campaign;
	}

	/**
	 * Freeze the audience if needed and return the ids.
	 *
	 * @param string $id      Campaign id.
	 * @param array  $campaign Hydrated row.
	 * @param int    $max_scan Scan bound.
	 * @return array<int, int>|WP_Error
	 */
	private function audience( string $id, array $campaign, int $max_scan ) {
		$audience = $this->campaigns->audience( $id );

		if ( array() !== $audience ) {
			return $audience;
		}

		$segment_id = (string) ( $campaign['segment_id'] ?? '' );

		if ( '' === $segment_id ) {
			return new WP_Error( 'campaign_no_segment', __( 'The campaign has no segment and no frozen audience.', 'mcp-ai-wpoos-pro' ) );
		}

		$ids = $this->segments->matching_ids( $segment_id, $max_scan );

		if ( null === $ids ) {
			return new WP_Error( 'segment_not_found', __( 'The campaign segment no longer exists.', 'mcp-ai-wpoos-pro' ) );
		}

		$snapshot = $this->segments->snapshotSegment( $segment_id, 10, $max_scan );

		if ( null === $snapshot ) {
			return new WP_Error( 'segment_not_found', __( 'The campaign segment no longer exists.', 'mcp-ai-wpoos-pro' ) );
		}

		$this->campaigns->storeSnapshot( $id, $snapshot, $ids );

		return $ids;
	}

	/**
	 * Build a recipient row with the addresses admissibility needs.
	 *
	 * @param int $lead_id Lead id.
	 * @return array<string, mixed>
	 */
	private function recipient( int $lead_id ) {
		return array(
			'id'               => $lead_id,
			'email'            => (string) get_post_meta( $lead_id, 'email', true ),
			'phone'            => (string) get_post_meta( $lead_id, 'phone', true ),
			'consent_email'    => $this->consent( $lead_id, 'email' ),
			'consent_sms'      => $this->consent( $lead_id, 'sms' ),
			'consent_whatsapp' => $this->consent( $lead_id, 'whatsapp' ),
		);
	}

	/**
	 * Consent state, failing closed when the engine is absent.
	 *
	 * @param int    $lead_id  Lead id.
	 * @param string $channel Channel.
	 * @return bool
	 */
	private function consent( int $lead_id, string $channel ) {
		return class_exists( 'WP_MCP_AI_CRM_Consent' )
			&& (bool) WP_MCP_AI_CRM_Consent::is_permitted( $lead_id, $channel );
	}

	/**
	 * Host policy for one recipient×channel unit.
	 *
	 * @param array  $recipient Recipient row.
	 * @param string $channel   Channel.
	 * @return bool|string True allows; a string is the skip reason.
	 */
	private function admissible( array $recipient, string $channel ) {
		$consent_key = 'consent_' . $channel;

		if ( in_array( $channel, array( 'email', 'sms', 'whatsapp' ), true ) && empty( $recipient[ $consent_key ] ) ) {
			return 'consent_required';
		}

		$lead_id = (int) ( $recipient['id'] ?? 0 );
		$to      = 'email' === $channel ? (string) ( $recipient['email'] ?? '' ) : (string) ( $recipient['phone'] ?? '' );

		if ( '' === $to ) {
			return 'email' === $channel ? 'no_email' : 'no_phone';
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Engine' ) && WP_MCP_AI_CRM_Engine::check_dnc( $to, $channel ) ) {
			return 'do_not_contact';
		}

		$block = apply_filters( 'wp_mcp_ai_crm_suppression_check', null, $lead_id, $channel );

		if ( is_wp_error( $block ) ) {
			return (string) $block->get_error_code();
		}

		if ( class_exists( 'WP_MCP_AI_CRM_Send_Window' ) && method_exists( 'WP_MCP_AI_CRM_Send_Window', 'is_open' )
			&& ! WP_MCP_AI_CRM_Send_Window::is_open( $lead_id, $channel, 'marketing' ) ) {
			return 'outside_send_window';
		}

		if ( 'email' === $channel && class_exists( 'WP_MCP_AI_CRM_Deliverability' ) ) {
			$settings = WP_MCP_AI_CRM_Deliverability::get_settings();
			$mailbox  = isset( $settings['from_email'] ) ? (string) $settings['from_email'] : '';
			$can      = WP_MCP_AI_CRM_Deliverability::can_send_now( $mailbox, 'email' );

			if ( is_wp_error( $can ) ) {
				return (string) $can->get_error_code();
			}
		}

		return true;
	}

	/**
	 * Call the existing channel tool.
	 *
	 * @param string $channel   Channel.
	 * @param array  $arguments Tool arguments.
	 * @param array  $context   Context.
	 * @return mixed
	 */
	private function dispatch( string $channel, array $arguments, array $context ) {
		$map = array(
			'email'    => array( 'WP_MCP_AI_Tool_Send_Lead_Email', 'class-wp-mcp-ai-tool-send-lead-email.php' ),
			'sms'      => array( 'WP_MCP_AI_Tool_Send_Lead_SMS', 'class-wp-mcp-ai-tool-send-lead-sms.php' ),
			'whatsapp' => array( 'WP_MCP_AI_Tool_Send_Lead_Whatsapp', 'class-wp-mcp-ai-tool-send-lead-whatsapp.php' ),
		);

		if ( ! isset( $map[ $channel ] ) ) {
			return new WP_Error( 'unsupported_channel', __( 'That channel has no sender.', 'mcp-ai-wpoos-pro' ) );
		}

		list( $class, $file ) = $map[ $channel ];

		if ( ! class_exists( $class ) && defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$path = WP_MCP_AI_PRO_PATH . 'includes/tools/crm/outbound/' . $file;

			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}

		if ( ! class_exists( $class ) ) {
			return new WP_Error( 'sender_unavailable', __( 'The channel sender is not loaded.', 'mcp-ai-wpoos-pro' ) );
		}

		$tool = new $class();

		return $tool->execute( $arguments, $context );
	}

	/**
	 * Complete or pause after a run.
	 *
	 * @param string $id       Campaign id.
	 * @param int    $deferred Units left for a later run.
	 * @return void
	 */
	private function finish( string $id, int $deferred ): void {
		$target = $deferred > 0 ? CampaignStateMachine::PAUSED : CampaignStateMachine::COMPLETED;

		try {
			$this->campaigns->transitionCampaign( $id, $target );
		} catch ( InvalidArgumentException $exception ) {
			// A concurrent run already moved it; the counters remain accurate.
			unset( $exception );
		}
	}
}
