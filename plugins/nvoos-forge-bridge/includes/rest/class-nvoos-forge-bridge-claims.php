<?php
/**
 * REST — claims, verification, disputes, transfers.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Claims\Audit;
use NvoosForgeBridge\Claims\Capabilities;
use NvoosForgeBridge\Claims\Invites;
use NvoosForgeBridge\Claims\Keys;
use NvoosForgeBridge\Claims\Notifications;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Schema;
use NvoosForgeBridge\Claims\Throttle;
use NvoosForgeBridge\Claims\Verifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * /claims/* — a claim is created here, verified here, and contested here.
 *
 * Every handler re-reads the claim row and re-derives authority from current
 * state. Nothing is trusted because the client says it: the "claim this
 * listing" button on a rendered page is a hint, not a permission (proposal
 * §6.2, the stale-form trap).
 */
class Claims extends Claim_Base {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NS,
			'/claims/state',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'state' ),
				// Public by design: a badge state for a published listing, no
				// account data and no keys that are not already on the page.
				'permission_callback' => '__return_true',
			)
		);

		register_rest_route(
			self::NS,
			'/claims/mine',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'mine' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/claims',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'listing_key' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'post_id'     => array(
						'type' => 'integer',
					),
					'method'      => array(
						'type'    => 'string',
						'enum'    => array( 'email', 'phone', 'dns' ),
						'default' => 'email',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/verify',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'verify' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'channel' => array(
						'type'    => 'string',
						'enum'    => array( 'email', 'phone', 'dns' ),
						'default' => 'email',
					),
					'action'  => array(
						'type'    => 'string',
						'enum'    => array( 'request', 'confirm' ),
						'default' => 'request',
					),
					'target'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'code'    => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/dispute',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dispute' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'reason' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/transfer',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'transfer' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'email' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_email',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/accept',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'accept' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/resolve',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resolve' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'outcome' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'uphold', 'challenger' ),
					),
					'reason'  => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/accept-invite',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'accept_invite' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'token' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/(?P<id>\d+)/appeal',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'appeal' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'reason' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/claims/events',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'events' ),
				'permission_callback' => array( $this, 'require_session' ),
				'args'                => array(
					'listing_key' => array(
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * My claims, with listing summaries.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function mine( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claims  = array();

		foreach ( Repository::for_user( $user_id ) as $claim ) {
			$summary = $this->summary( (string) $claim['listing_key'] );

			if ( ! $summary ) {
				continue;
			}

			$claim['listing'] = $summary;
			$claims[]         = $claim;
		}

		return new \WP_REST_Response( array( 'claims' => $claims ), 200 );
	}

	/**
	 * Start a claim.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'listing_key' );
		$post_id = (int) $request->get_param( 'post_id' );
		$method  = (string) $request->get_param( 'method' );

		if ( '' === $key && $post_id > 0 ) {
			$key = Keys::for_post( $post_id );
		}

		if ( '' === $key ) {
			return new \WP_Error( 'nvoos_claim_missing_listing', __( 'Choose the listing you want to claim.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$retry = Throttle::hit( 'claim-user|' . $user_id, 10 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$post = $this->listing( $key );

		// Ownership is re-checked from the record, never from the request.
		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( 'publish' !== $post->post_status && ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_not_public', __( 'That listing is not published.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$owner = Repository::owner( $key );

		if ( $owner && (int) $owner['user_id'] !== $user_id ) {
			return new \WP_Error(
				'nvoos_claim_owned',
				__( 'That listing already has an owner. If this is your business, open a dispute.', 'nvoos-forge-bridge' ),
				array( 'status' => 409 )
			);
		}

		$existing = Repository::verified_claim( $key, $user_id );

		if ( $existing ) {
			return new \WP_REST_Response(
				array(
					'id'          => (int) $existing['id'],
					'status'      => 'verified',
					'listing_key' => $key,
				),
				200
			);
		}

		foreach ( Repository::for_user( $user_id ) as $claim ) {
			if ( $key === (string) $claim['listing_key'] && 'pending' === (string) $claim['status'] ) {
				return new \WP_REST_Response(
					array(
						'id'          => (int) $claim['id'],
						'status'      => 'pending',
						'listing_key' => $key,
					),
					200
				);
			}
		}

		$claim_id = Repository::create(
			array(
				'listing_key' => $key,
				'user_id'     => $user_id,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => $method,
			)
		);

		if ( ! $claim_id ) {
			return new \WP_Error( 'nvoos_claim_failed', __( 'Could not start that claim.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		Audit::record( $claim_id, $key, $user_id, 'claim_created', null, null, $method );
		Keys::set_state( (int) $post->ID, 'claim_pending' );

		$claim = Repository::get( $claim_id );
		if ( $claim ) {
			Notifications::send( 'received', $claim, array( 'listing_title' => get_the_title( $post ) ) );
		}

		return new \WP_REST_Response(
			array(
				'id'          => $claim_id,
				'status'      => 'pending',
				'listing_key' => $key,
				'next'        => array(
					'method' => $method,
					'action' => 'request',
				),
			),
			201
		);
	}

	/**
	 * Verification: request a code, or confirm one.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function verify( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claim   = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || (int) $claim['user_id'] !== $user_id ) {
			return new \WP_Error( 'nvoos_claim_not_found', __( 'That claim does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( 'pending' !== (string) $claim['status'] ) {
			return new \WP_Error( 'nvoos_claim_not_pending', __( 'That claim is no longer pending.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$key  = (string) $claim['listing_key'];
		$post = $this->listing( $key );
		$id   = (int) $claim['id'];

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$channel = (string) $request->get_param( 'channel' );
		$action  = (string) $request->get_param( 'action' );
		$target  = (string) $request->get_param( 'target' );
		$code    = (string) $request->get_param( 'code' );

		$retry = Throttle::hit( 'verify|' . $id, 20 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		if ( 'request' === $action ) {
			if ( 'email' === $channel ) {
				$ok = Verifier::request_email_code( $id, (int) $post->ID, $target );
			} elseif ( 'phone' === $channel ) {
				$ok = Verifier::request_phone_code( $id, $target );
			} else {
				$domain = Verifier::listing_domain( (int) $post->ID );

				return new \WP_REST_Response(
					array(
						'status' => 'awaiting_dns',
						'record' => array(
							'type'  => 'TXT',
							'name'  => '_nvoos-verify.' . $domain,
							'value' => Verifier::dns_token( $key ),
						),
					),
					200
				);
			}

			if ( is_wp_error( $ok ) ) {
				return $ok;
			}

			return new \WP_REST_Response(
				array(
					'status'  => 'sent',
					'channel' => $channel,
				),
				200
			);
		}

		if ( 'email' === $channel ) {
			$ok       = Verifier::confirm_email_code( $id, $target, $code );
			$evidence = 'email:' . strtolower( $target );
		} elseif ( 'phone' === $channel ) {
			$ok       = Verifier::confirm_phone_code( $id, $target, $code );
			$evidence = 'phone:' . substr( $target, 0, 4 ) . '***';
		} else {
			$ok       = Verifier::check_dns( (int) $post->ID );
			$evidence = 'dns:' . Verifier::listing_domain( (int) $post->ID );
		}

		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		return $this->finalize( $claim, $evidence );
	}

	/**
	 * Promote a pending claim to verified and settle the owner row.
	 *
	 * @param array  $claim    Claim row.
	 * @param string $evidence Opaque evidence label (never the blob).
	 * @return \WP_REST_Response|\WP_Error
	 */
	private function finalize( array $claim, string $evidence ) {
		$id      = (int) $claim['id'];
		$user_id = (int) $claim['user_id'];
		$key     = (string) $claim['listing_key'];
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$owner = Repository::owner( $key );

		if ( $owner && (int) $owner['user_id'] !== $user_id ) {
			return new \WP_Error( 'nvoos_claim_owned', __( 'That listing already has an owner.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		Repository::set_status( $id, 'verified', $user_id, $evidence, hash( 'sha256', $evidence ) );

		if ( 'primary' === (string) $claim['role'] ) {
			Repository::write_owner( $key, $id, $user_id );
			Keys::set_state( (int) $post->ID, 'claimed' );
		}

		Audit::record( $id, $key, $user_id, 'claim_verified', null, null, $evidence );
		Notifications::send( 'verified', array_merge( $claim, array( 'status' => 'verified' ) ), array( 'listing_title' => get_the_title( $post ) ) );

		return new \WP_REST_Response(
			array(
				'id'          => $id,
				'status'      => 'verified',
				'listing_key' => $key,
			),
			200
		);
	}

	/**
	 * Contest a verified claim.
	 *
	 * The contested listing's owner row is deliberately left in place: the
	 * sitting owner keeps read access while both parties' claims are reviewed,
	 * and PATCH is blocked on reviewed fields until the dispute closes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function dispute( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claim   = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || 'verified' !== (string) $claim['status'] ) {
			return new \WP_Error( 'nvoos_claim_not_verified', __( 'That claim is not verified.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		if ( (int) $claim['user_id'] === $user_id ) {
			return new \WP_Error( 'nvoos_claim_self_dispute', __( 'You already own that listing.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$key  = (string) $claim['listing_key'];
		$post = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$retry = Throttle::hit( 'dispute-user|' . $user_id, 5 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( (int) $row['user_id'] === $user_id && 'disputed' === (string) $row['status'] ) {
				return new \WP_REST_Response(
					array(
						'id'     => (int) $row['id'],
						'status' => 'disputed',
					),
					200
				);
			}
		}

		$reason   = (string) $request->get_param( 'reason' );
		$claim_id = Repository::create(
			array(
				'listing_key' => $key,
				'user_id'     => $user_id,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => 'dispute',
				'dispute_of'  => (int) $claim['id'],
			)
		);

		if ( ! $claim_id ) {
			return new \WP_Error( 'nvoos_claim_failed', __( 'Could not open that dispute.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		Repository::set_status( (int) $claim['id'], 'disputed', $user_id, 'dispute:' . $claim_id );

		Audit::record( $claim_id, $key, $user_id, 'dispute_opened', null, null, $reason );
		Audit::record( (int) $claim['id'], $key, $user_id, 'claim_disputed', null, 'verified', 'disputed' );
		Keys::set_state( (int) $post->ID, 'disputed' );

		$original = Repository::get( (int) $claim['id'] );
		if ( $original ) {
			Notifications::send(
				'disputed',
				$original,
				array(
					'listing_title' => get_the_title( $post ),
					'reason'        => $reason,
				)
			);
		}

		return new \WP_REST_Response(
			array(
				'id'          => $claim_id,
				'status'      => 'pending',
				'listing_key' => $key,
				'dispute_of'  => (int) $claim['id'],
			),
			201
		);
	}

	/**
	 * Hand a listing to a new account.
	 *
	 * The transfer is a pending claim for the recipient; nothing moves until
	 * they accept, so a typo cannot orphan a listing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function transfer( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claim   = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || (int) $claim['user_id'] !== $user_id || 'verified' !== (string) $claim['status'] ) {
			return new \WP_Error( 'nvoos_claim_not_owner', __( 'Only the verified owner can transfer a listing.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$key = (string) $claim['listing_key'];

		if ( ! Capabilities::can( $user_id, $key, Capabilities::TRANSFER ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot transfer this listing.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$email = (string) $request->get_param( 'email' );
		$user  = get_user_by( 'email', $email );

		if ( ! $user ) {
			return new \WP_Error(
				'nvoos_claim_target_needs_account',
				__( 'That person needs an account first. Ask them to sign in once, then transfer.', 'nvoos-forge-bridge' ),
				array( 'status' => 422 )
			);
		}

		if ( (int) $user->ID === $user_id ) {
			return new \WP_Error( 'nvoos_claim_self_transfer', __( 'That is already your account.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$retry = Throttle::hit( 'transfer|' . $key, 5 );
		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$claim_id = Repository::create(
			array(
				'listing_key' => $key,
				'user_id'     => (int) $user->ID,
				'role'        => 'primary',
				'status'      => 'pending',
				'method'      => 'transfer',
				'transfer_of' => (int) $claim['id'],
			)
		);

		if ( ! $claim_id ) {
			return new \WP_Error( 'nvoos_claim_failed', __( 'Could not start that transfer.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		Audit::record( $claim_id, $key, $user_id, 'transfer_started', null, null, 'user:' . (int) $user->ID );

		$post = $this->listing( $key );
		wp_mail(
			$user->user_email,
			__( 'A listing has been transferred to you', 'nvoos-forge-bridge' ),
			sprintf(
				/* translators: 1: listing title, 2: account URL. */
				__( "The owner of \"%1\$s\" has transferred it to your account.\n\nSign in to accept: %2\$s", 'nvoos-forge-bridge' ),
				$post ? get_the_title( $post ) : $key,
				home_url( '/account/' )
			)
		);

		return new \WP_REST_Response(
			array(
				'id'          => $claim_id,
				'status'      => 'pending',
				'listing_key' => $key,
				'transfer_of' => (int) $claim['id'],
			),
			201
		);
	}

	/**
	 * Accept a pending transfer.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function accept( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claim   = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || (int) $claim['user_id'] !== $user_id ) {
			return new \WP_Error( 'nvoos_claim_not_found', __( 'That claim does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( 'pending' !== (string) $claim['status'] || (int) $claim['transfer_of'] < 1 ) {
			return new \WP_Error( 'nvoos_claim_not_transfer', __( 'That claim is not a transfer waiting for you.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$key   = (string) $claim['listing_key'];
		$post  = $this->listing( $key );
		$prior = Repository::get( (int) $claim['transfer_of'] );

		if ( ! $post || ! $prior ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing no longer exists.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		Repository::set_status( (int) $prior['id'], 'revoked', $user_id, 'transfer_accepted:' . (int) $claim['id'] );
		Repository::set_status( (int) $claim['id'], 'verified', $user_id, 'transfer_from:' . (int) $prior['id'] );

		Repository::write_owner( $key, (int) $claim['id'], $user_id );
		Keys::set_state( (int) $post->ID, 'claimed' );

		Audit::record( (int) $claim['id'], $key, $user_id, 'transfer_accepted', null, 'user:' . (int) $prior['user_id'], 'user:' . $user_id );

		$owner = get_user_by( 'id', (int) $prior['user_id'] );
		if ( $owner && is_email( $owner->user_email ) ) {
			wp_mail(
				$owner->user_email,
				__( 'A listing transfer was accepted', 'nvoos-forge-bridge' ),
				sprintf(
					/* translators: %s: listing title. */
					__( 'The transfer of "%s" was accepted. It is no longer on your account.', 'nvoos-forge-bridge' ),
					get_the_title( $post )
				)
			);
		}

		return new \WP_REST_Response(
			array(
				'id'          => (int) $claim['id'],
				'status'      => 'verified',
				'listing_key' => $key,
			),
			200
		);
	}

	/**
	 * The audit trail for one listing the caller can see.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function events( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'listing_key' );

		if ( '' === $key ) {
			return new \WP_Error( 'nvoos_claim_missing_listing', __( 'Pass a listing_key.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::VIEW ) && ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view that history.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		return new \WP_REST_Response( array( 'events' => Audit::for_listing( $key ) ), 200 );
	}

	/**
	 * Claim state for the public badge, keyed by post id.
	 *
	 * The forged site reads this at build time (and refreshes it from its own
	 * static JSON), so a newly verified claim shows without a rebuild. Only
	 * published listings and only the two public states are exposed: no user
	 * ids, no emails, no pending claims.
	 *
	 * @return \WP_REST_Response
	 */
	public function state(): \WP_REST_Response {
		global $wpdb;

		$table = Schema::table( Schema::TABLE_CLAIMS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is Schema::table(), never input.
			"SELECT listing_key,status FROM {$table} WHERE status IN ( 'verified', 'disputed' ) ORDER BY id DESC LIMIT 5000",
			ARRAY_A
		);

		$map = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$post_id = Keys::post_id( (string) $row['listing_key'] );

			if ( ! $post_id ) {
				continue;
			}

			$post = get_post( $post_id );

			if ( ! $post || 'publish' !== $post->post_status ) {
				continue;
			}

			$slot = (string) $post_id;

			// A dispute outranks a verified badge: the page must not look settled.
			if ( ! isset( $map[ $slot ] ) || 'disputed' === $row['status'] ) {
				$map[ $slot ] = (string) $row['status'];
			}
		}

		$response = new \WP_REST_Response(
			array(
				'generatedAt' => gmdate( 'c' ),
				'claims'      => $map,
			),
			200
		);

		$response->header( 'cache-control', 'public, max-age=300' );

		return $response;
	}

	/**
	 * Staff resolution of a dispute.
	 *
	 * A challenge is only resolvable to the challenger once that challenger has
	 * passed verification themselves; otherwise the outcome is "still unproven"
	 * and the sitting owner is reinstated.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function resolve( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );

		if ( ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only staff can resolve a dispute.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$claim = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || 'disputed' !== (string) $claim['status'] ) {
			return new \WP_Error( 'nvoos_claim_not_disputed', __( 'That claim is not disputed.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$key  = (string) $claim['listing_key'];
		$post = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$outcome    = (string) $request->get_param( 'outcome' );
		$reason     = (string) $request->get_param( 'reason' );
		$challenger = null;

		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( (int) $row['dispute_of'] === (int) $claim['id'] ) {
				$challenger = $row;
				break;
			}
		}

		$title = get_the_title( $post );

		if ( 'challenger' === $outcome ) {
			if ( ! $challenger || 'verified' !== (string) $challenger['status'] ) {
				return new \WP_Error(
					'nvoos_claim_challenger_unverified',
					__( 'The challenger has not completed verification yet.', 'nvoos-forge-bridge' ),
					array( 'status' => 409 )
				);
			}

			Repository::set_status( (int) $claim['id'], 'revoked', $user_id, 'dispute_lost:' . (int) $challenger['id'] );
			Repository::write_owner( $key, (int) $challenger['id'], (int) $challenger['user_id'] );
			Keys::set_state( (int) $post->ID, 'claimed' );

			Audit::record( (int) $claim['id'], $key, $user_id, 'dispute_resolved', null, 'verified', 'challenger:' . (int) $challenger['user_id'] );
			Audit::record( (int) $challenger['id'], $key, $user_id, 'dispute_won', null, null, $reason );

			Notifications::send(
				'rejected',
				$claim,
				array(
					'listing_title' => $title,
					'reason'        => $reason,
				)
			);
			Notifications::send( 'verified', array_merge( $challenger, array( 'status' => 'verified' ) ), array( 'listing_title' => $title ) );

			return new \WP_REST_Response(
				array(
					'status' => 'revoked',
					'owner'  => (int) $challenger['user_id'],
				),
				200
			);
		}

		if ( $challenger ) {
			Repository::set_status( (int) $challenger['id'], 'rejected', $user_id, 'dispute_upheld' );
			Audit::record( (int) $challenger['id'], $key, $user_id, 'dispute_lost', null, null, $reason );
			Notifications::send(
				'rejected',
				$challenger,
				array(
					'listing_title' => $title,
					'reason'        => $reason,
				)
			);
		}

		Repository::set_status( (int) $claim['id'], 'verified', $user_id, 'dispute_upheld' );
		Repository::write_owner( $key, (int) $claim['id'], (int) $claim['user_id'] );
		Keys::set_state( (int) $post->ID, 'claimed' );

		Audit::record( (int) $claim['id'], $key, $user_id, 'dispute_resolved', null, 'disputed', 'uphold' );

		return new \WP_REST_Response(
			array(
				'status' => 'verified',
				'owner'  => (int) $claim['user_id'],
			),
			200
		);
	}

	/**
	 * Accept a team invitation with the signed-in account.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function accept_invite( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$result  = Invites::accept( (string) $request->get_param( 'token' ), $user_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response(
			array(
				'claim'       => (int) $result['claim'],
				'listing_key' => (string) $result['listing_key'],
				'role'        => (string) $result['role'],
			),
			200
		);
	}

	/**
	 * Appeal a rejection.
	 *
	 * Re-opens the claim for review rather than creating a parallel one, so the
	 * verification the claimant already completed is still attached. One appeal
	 * per claim per thirty days; staff are mailed and the audit trail says so.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function appeal( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$claim   = Repository::get( (int) $request->get_param( 'id' ) );

		if ( ! $claim || (int) $claim['user_id'] !== $user_id ) {
			return new \WP_Error( 'nvoos_claim_not_found', __( 'That claim does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( 'rejected' !== (string) $claim['status'] ) {
			return new \WP_Error( 'nvoos_claim_not_rejected', __( 'Only a rejected claim can be appealed.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		$reason = (string) $request->get_param( 'reason' );

		if ( '' === trim( $reason ) ) {
			return new \WP_Error( 'nvoos_claim_appeal_reason', __( 'Tell us why the decision should be reviewed.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$retry = Throttle::hit( 'appeal|' . (int) $claim['id'], 1, 30 * DAY_IN_SECONDS );

		if ( 0 !== $retry ) {
			return $this->throttled( $retry );
		}

		$key = (string) $claim['listing_key'];

		Repository::set_status( (int) $claim['id'], 'pending', $user_id, 'appeal' );
		Audit::record( (int) $claim['id'], $key, $user_id, 'appeal_opened', null, 'rejected', 'pending' );

		$post  = $this->listing( $key );
		$admin = get_option( 'admin_email' );

		if ( is_email( $admin ) ) {
			wp_mail(
				$admin,
				__( 'A claim decision was appealed', 'nvoos-forge-bridge' ),
				sprintf(
					/* translators: 1: listing title, 2: reason, 3: admin URL. */
					__( 'A rejected claim on "%1$s" was appealed. Reason: %2$s. Review it in wp-admin: %3$s', 'nvoos-forge-bridge' ),
					$post ? get_the_title( $post ) : $key,
					$reason,
					admin_url( 'admin.php?page=nvoos-claims' )
				)
			);
		}

		return new \WP_REST_Response(
			array(
				'id'     => (int) $claim['id'],
				'status' => 'pending',
			),
			200
		);
	}
}
