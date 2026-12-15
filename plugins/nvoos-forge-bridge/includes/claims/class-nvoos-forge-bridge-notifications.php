<?php
/**
 * Claim lifecycle emails.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Claims;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One template per transition, each with a reason and a next step.
 *
 * A rejection must carry a reason and an appeal path: that is the difference
 * between a moderation queue and a wall.
 */
class Notifications {

	/**
	 * Send a lifecycle email.
	 *
	 * @param string $template received|verified|rejected|disputed|expiring.
	 * @param array  $claim    Claim row.
	 * @param array  $extra    reason, listing_title, actor.
	 * @return bool
	 */
	public static function send( string $template, array $claim, array $extra = array() ): bool {
		$user = get_user_by( 'id', (int) ( $claim['user_id'] ?? 0 ) );

		if ( ! $user || ! is_email( $user->user_email ) ) {
			return false;
		}

		$title  = (string) ( $extra['listing_title'] ?? ( $claim['listing_key'] ?? '' ) );
		$reason = (string) ( $extra['reason'] ?? '' );

		$subjects = array(
			'received' => __( 'We received your claim', 'nvoos-forge-bridge' ),
			'verified' => __( 'Your listing claim is verified', 'nvoos-forge-bridge' ),
			'rejected' => __( 'Your listing claim was not approved', 'nvoos-forge-bridge' ),
			'disputed' => __( 'A claim on this listing is disputed', 'nvoos-forge-bridge' ),
			'expiring' => __( 'Your listing claim needs re-verification', 'nvoos-forge-bridge' ),
			'expired'  => __( 'Your listing claim has expired', 'nvoos-forge-bridge' ),
		);

		$bodies = array(
			/* translators: %s: listing title. */
			'received' => __( "Thanks — we have your claim for \"%s\".\n\nWe will email you as soon as it is reviewed.", 'nvoos-forge-bridge' ),
			/* translators: %s: listing title. */
			'verified' => __( "You are now the verified owner of \"%s\".\n\nYou can update your listing from your account.", 'nvoos-forge-bridge' ),
			/* translators: 1: listing title, 2: reason, 3: appeal URL. */
			'rejected' => __( "We could not approve your claim for \"%s\".\n\nReason: %2\$s\n\nIf you believe this is wrong you can appeal: %3\$s", 'nvoos-forge-bridge' ),
			/* translators: %s: listing title. */
			'disputed' => __( "A second party has claimed \"%s\".\n\nEditing is paused until the dispute is resolved.", 'nvoos-forge-bridge' ),
			/* translators: %s: listing title. */
			'expiring' => __( 'Your claim on "%s" needs re-verification within 30 days, or it returns to the queue.', 'nvoos-forge-bridge' ),
			/* translators: %s: listing title. */
			'expired'  => __(
				'Your claim on "%s" has expired and the listing is unclaimed again.

You can re-claim it at any time.',
				'nvoos-forge-bridge'
			),
		);

		if ( ! isset( $bodies[ $template ] ) ) {
			return false;
		}

		/**
		 * The appeal page. The CMS has none; a forged site points this at its
		 * account surface, where the appeal form posts back to the bridge.
		 *
		 * @param string $url   Default home_url('/claim-appeal/').
		 * @param array  $claim Claim row.
		 */
		$appeal_url = (string) apply_filters(
			'nvoos_forge_bridge_claim_appeal_url',
			home_url( '/claim-appeal/' ),
			$claim
		);

		$body = sprintf(
			$bodies[ $template ],
			$title,
			$reason,
			add_query_arg( 'claim', (int) ( $claim['id'] ?? 0 ), $appeal_url )
		);

		$sent = wp_mail( $user->user_email, (string) $subjects[ $template ], $body );

		if ( $sent && in_array( $template, array( 'received', 'disputed' ), true ) ) {
			$admin = get_option( 'admin_email' );
			if ( is_email( $admin ) ) {
				wp_mail(
					$admin,
					sprintf(
						/* translators: 1: template, 2: listing title. */
						__( 'Claim %1$s: %2$s', 'nvoos-forge-bridge' ),
						$template,
						$title
					),
					sprintf(
						/* translators: %s: site URL. */
						__( "A claim needs attention.\n%s", 'nvoos-forge-bridge' ),
						admin_url( 'admin.php?page=nvoos-claims' )
					)
				);
			}
		}

		return (bool) $sent;
	}
}
