<?php
/**
 * REST — owner edits, moderation queue and team.
 *
 * @package NvoosForgeBridge
 */

namespace NvoosForgeBridge\Rest;

use NvoosForgeBridge\Claims\Audit;
use NvoosForgeBridge\Claims\Capabilities;
use NvoosForgeBridge\Claims\Edits;
use NvoosForgeBridge\Claims\Invites;
use NvoosForgeBridge\Claims\Licence;
use NvoosForgeBridge\Claims\Notifications;
use NvoosForgeBridge\Claims\Repository;
use NvoosForgeBridge\Claims\Write_Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * /listings/* — the only write path an owner has.
 *
 * Two gates, every time: is this person allowed to touch this field, and does
 * this field need review. Neither answer is taken from the request.
 */
class Listings extends Claim_Base {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$key = '(?P<key>[A-Za-z0-9_-]+)';

		register_rest_route(
			self::NS,
			'/listings/' . $key,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'show' ),
					'permission_callback' => array( $this, 'require_session' ),
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( $this, 'patch' ),
					'permission_callback' => array( $this, 'require_session' ),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/managers',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'managers' ),
					'permission_callback' => array( $this, 'require_session' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_manager' ),
					'permission_callback' => array( $this, 'require_session' ),
					'args'                => array(
						'email' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_email',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/managers/(?P<user>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'remove_manager' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/invites',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'invites' ),
					'permission_callback' => array( $this, 'require_session' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'invite_create' ),
					'permission_callback' => array( $this, 'require_session' ),
					'args'                => array(
						'email' => array(
							'required'          => true,
							'type'              => 'string',
							'sanitize_callback' => 'sanitize_email',
						),
						'role'  => array(
							'type'    => 'string',
							'enum'    => array( 'manager', 'read_only' ),
							'default' => 'manager',
						),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/invites/(?P<invite>\d+)',
			array(
				'methods'             => \WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'invite_revoke' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/licence',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'licence' ),
					'permission_callback' => array( $this, 'require_session' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'licence_review' ),
					'permission_callback' => array( $this, 'require_session' ),
					'args'                => array(
						'status'   => array(
							'required' => true,
							'type'     => 'string',
							'enum'     => array( 'verified', 'rejected', 'expired' ),
						),
						'source'   => array( 'type' => 'string' ),
						'evidence' => array( 'type' => 'string' ),
						'reason'   => array( 'type' => 'string' ),
					),
				),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/edits',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'edits' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);

		register_rest_route(
			self::NS,
			'/listings/' . $key . '/edits/(?P<edit>\d+)/(?P<verdict>approve|reject)',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'review' ),
				'permission_callback' => array( $this, 'require_session' ),
			)
		);
	}

	/**
	 * The editable view of a listing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function show( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::VIEW ) && ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view that listing.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$values = array();

		foreach ( array_keys( Edits::sanitizers() ) as $field ) {
			$values[ $field ] = Edits::current( (int) $post->ID, $field );
		}

		return new \WP_REST_Response(
			array(
				'listing'  => $this->summary( $key ),
				'values'   => $values,
				'can'      => array(
					'live'   => Capabilities::can( $user_id, $key, Capabilities::EDIT_LIVE ),
					'review' => Capabilities::can( $user_id, $key, Capabilities::EDIT_REVIEW ),
					'team'   => Capabilities::can( $user_id, $key, Capabilities::MANAGE_TEAM ),
				),
				'disputed' => $this->is_disputed( $key ),
			),
			200
		);
	}

	/**
	 * Apply or queue a set of field changes.
	 *
	 * Unknown fields fail the whole request (fail closed): an allowlist is only
	 * an allowlist if a stray key cannot ride along with valid ones.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function patch( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );
		$fields  = $request->get_param( 'fields' );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! is_array( $fields ) || array() === $fields ) {
			return new \WP_Error( 'nvoos_claim_no_fields', __( 'Send the fields you want to change.', 'nvoos-forge-bridge' ), array( 'status' => 400 ) );
		}

		$moderates = Capabilities::can_resolve( $user_id );
		$claim     = Repository::verified_claim( $key, $user_id );

		if ( ! $claim && ! $moderates ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only a verified owner can edit this listing.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$claim_id = $claim ? (int) $claim['id'] : 0;

		foreach ( array_keys( $fields ) as $field ) {
			if ( ! is_string( $field ) || ! Edits::allowed( $field ) ) {
				return new \WP_Error(
					'nvoos_claim_field',
					/* translators: %s: field name. */
					sprintf( __( '"%s" cannot be changed here.', 'nvoos-forge-bridge' ), is_string( $field ) ? $field : '?' ),
					array( 'status' => 422 )
				);
			}
		}

		$disputed = $this->is_disputed( $key );
		$applied  = array();
		$pending  = array();

		foreach ( $fields as $field => $raw ) {
			$reviewed = in_array( $field, Capabilities::reviewed_fields(), true );
			$ability  = $reviewed ? Capabilities::EDIT_REVIEW : Capabilities::EDIT_LIVE;

			if ( ! Capabilities::can( $user_id, $key, $ability ) && ! Capabilities::can_resolve( $user_id ) ) {
				return new \WP_Error(
					'nvoos_claim_forbidden',
					/* translators: %s: field name. */
					sprintf( __( 'You cannot change "%s".', 'nvoos-forge-bridge' ), $field ),
					array( 'status' => 403 )
				);
			}

			if ( $reviewed && $disputed ) {
				return new \WP_Error( 'nvoos_claim_disputed', __( 'Editing is paused on this listing while a dispute is open.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
			}

			$value = Edits::sanitize( $field, $raw );

			if ( is_wp_error( $value ) ) {
				return $value;
			}

			$old = Edits::current( (int) $post->ID, $field );

			if ( $reviewed && ! $moderates ) {
				$edit_id = Edits::propose( $key, $claim_id, $field, $value, $old );

				if ( is_wp_error( $edit_id ) ) {
					return $edit_id;
				}

				$pending[] = array(
					'field' => $field,
					'edit'  => (int) $edit_id,
				);
				Audit::record( $claim_id, $key, $user_id, 'edit_queued', $field, $old, is_array( $value ) ? implode( ',', $value ) : (string) $value );
				continue;
			}

			// A moderator's own change skips the queue; the audit row keeps it visible.
			if ( 'post_title' === $field ) {
				Write_Guard::trust();

				try {
					$ok = wp_update_post(
						array(
							'ID'         => (int) $post->ID,
							'post_title' => (string) $value,
						),
						true
					);
				} finally {
					Write_Guard::untrust();
				}
			} else {
				$ok = Edits::apply_live( (int) $post->ID, $field, $value );
			}

			if ( is_wp_error( $ok ) ) {
				return $ok;
			}

			$applied[] = $field;
			Audit::record( $claim_id, $key, $user_id, 'field_updated', $field, $old, is_array( $value ) ? implode( ',', $value ) : (string) $value );
		}

		return new \WP_REST_Response(
			array(
				'applied' => $applied,
				'pending' => $pending,
			),
			200
		);
	}

	/**
	 * Whether any live claim on the listing is contested.
	 *
	 * @param string $key Listing key.
	 * @return bool
	 */
	private function is_disputed( string $key ): bool {
		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( 'disputed' === (string) $row['status'] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Owners and managers on a listing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function managers( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::VIEW ) && ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view that team.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$team = array();

		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( 'verified' !== (string) $row['status'] ) {
				continue;
			}

			$member = get_user_by( 'id', (int) $row['user_id'] );

			$team[] = array(
				'user'  => (int) $row['user_id'],
				'name'  => $member ? $member->display_name : '',
				'email' => $member ? $member->user_email : '',
				'role'  => (string) $row['role'],
				'since' => (string) ( $row['verified_at'] ?? $row['created_at'] ),
				'claim' => (int) $row['id'],
			);
		}

		return new \WP_REST_Response( array( 'team' => $team ), 200 );
	}

	/**
	 * Add a manager by email.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_manager( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::MANAGE_TEAM ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only the owner can add managers.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$email = (string) $request->get_param( 'email' );
		$user  = get_user_by( 'email', $email );

		if ( ! $user ) {
			return new \WP_Error( 'nvoos_claim_target_needs_account', __( 'That person needs an account first.', 'nvoos-forge-bridge' ), array( 'status' => 422 ) );
		}

		if ( (int) $user->ID === $user_id ) {
			return new \WP_Error( 'nvoos_claim_self_manager', __( 'You already manage that listing.', 'nvoos-forge-bridge' ), array( 'status' => 409 ) );
		}

		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( (int) $row['user_id'] === (int) $user->ID && 'verified' === (string) $row['status'] ) {
				return new \WP_REST_Response(
					array(
						'id'     => (int) $row['id'],
						'status' => 'verified',
					),
					200
				);
			}
		}

		$claim_id = Repository::create(
			array(
				'listing_key' => $key,
				'user_id'     => (int) $user->ID,
				'role'        => 'manager',
				'status'      => 'verified',
				'method'      => 'owner_added',
			)
		);

		if ( ! $claim_id ) {
			return new \WP_Error( 'nvoos_claim_failed', __( 'Could not add that manager.', 'nvoos-forge-bridge' ), array( 'status' => 500 ) );
		}

		Repository::set_status( $claim_id, 'verified', $user_id, 'owner_added' );
		Audit::record( $claim_id, $key, $user_id, 'manager_added', null, null, 'user:' . (int) $user->ID );

		$claim = Repository::get( $claim_id );
		if ( $claim ) {
			Notifications::send( 'verified', $claim, array( 'listing_title' => get_the_title( $post ) ) );
		}

		return new \WP_REST_Response(
			array(
				'id'     => $claim_id,
				'status' => 'verified',
			),
			201
		);
	}

	/**
	 * Revoke a manager.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function remove_manager( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$target  = (int) $request->get_param( 'user' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::MANAGE_TEAM ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only the owner can remove managers.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		foreach ( Repository::for_listing( $key ) as $row ) {
			if ( (int) $row['user_id'] === $target && 'manager' === (string) $row['role'] && 'verified' === (string) $row['status'] ) {
				Repository::set_status( (int) $row['id'], 'revoked', $user_id, 'owner_removed' );
				Audit::record( (int) $row['id'], $key, $user_id, 'manager_removed', null, 'user:' . $target, null );

				return new \WP_REST_Response( array( 'status' => 'revoked' ), 200 );
			}
		}

		return new \WP_Error( 'nvoos_claim_not_manager', __( 'That person is not a manager here.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
	}

	/**
	 * The licence record as the caller may see it.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function licence( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$staff = Capabilities::can_resolve( $user_id );

		if ( ! $staff && ! Capabilities::can( $user_id, $key, Capabilities::VIEW ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view that record.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$state = Licence::status( (int) $post->ID );

		if ( ! $staff ) {
			unset( $state['evidence'] );
		}

		return new \WP_REST_Response( array( 'licence' => $state ), 200 );
	}

	/**
	 * Record a staff licence check.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function licence_review( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$result = Licence::review(
			(int) $post->ID,
			array(
				'status'   => (string) $request->get_param( 'status' ),
				'source'   => (string) $request->get_param( 'source' ),
				'evidence' => (string) $request->get_param( 'evidence' ),
				'reason'   => (string) $request->get_param( 'reason' ),
			),
			$user_id
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( array( 'licence' => $result ), 200 );
	}

	/**
	 * Pending changes the caller may see.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function edits( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$moderates = Capabilities::can_resolve( $user_id );

		if ( ! Capabilities::can( $user_id, $key, Capabilities::VIEW ) && ! $moderates ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view those changes.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$mine = array();

		foreach ( Repository::for_user( $user_id ) as $claim ) {
			if ( $key === (string) $claim['listing_key'] ) {
				$mine[ (int) $claim['id'] ] = true;
			}
		}

		$rows = array();

		foreach ( Edits::pending( $key ) as $row ) {
			if ( ! $moderates && ! isset( $mine[ (int) $row['claim_id'] ] ) ) {
				continue;
			}

			$rows[] = array(
				'id'       => (int) $row['id'],
				'field'    => (string) $row['field'],
				'old'      => (string) $row['old_value'],
				'proposed' => (string) $row['proposed_value'],
				'claim'    => (int) $row['claim_id'],
				'created'  => (string) $row['created_at'],
			);
		}

		return new \WP_REST_Response(
			array(
				'edits'     => $rows,
				'moderates' => $moderates,
			),
			200
		);
	}

	/**
	 * Approve or reject a queued change.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function review( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$edit_id = (int) $request->get_param( 'edit' );
		$verdict = (string) $request->get_param( 'verdict' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only a moderator can review changes.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$row = Edits::get( $edit_id );

		if ( ! $row || $key !== (string) $row['listing_key'] ) {
			return new \WP_Error( 'nvoos_claim_edit_missing', __( 'That change does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$ok = 'approve' === $verdict ? Edits::approve( $edit_id, $user_id ) : Edits::reject( $edit_id, $user_id );

		if ( is_wp_error( $ok ) ) {
			return $ok;
		}

		return new \WP_REST_Response(
			array(
				'id'     => $edit_id,
				'status' => 'approve' === $verdict ? 'approved' : 'rejected',
			),
			200
		);
	}

	/**
	 * Pending invitations for a listing.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function invites( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::MANAGE_TEAM ) && ! Capabilities::can_resolve( $user_id ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'You cannot view those invitations.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		return new \WP_REST_Response( array( 'invites' => Invites::pending( $key ) ), 200 );
	}

	/**
	 * Invite a person to help manage a listing.
	 *
	 * The accept URL is returned once, to the inviter, so a failed email is not
	 * a dead end; it is not stored anywhere in plaintext.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function invite_create( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );
		$post    = $this->listing( $key );

		if ( ! $post ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		if ( ! Capabilities::can( $user_id, $key, Capabilities::MANAGE_TEAM ) ) {
			return new \WP_Error( 'nvoos_claim_forbidden', __( 'Only the owner can invite people.', 'nvoos-forge-bridge' ), array( 'status' => 403 ) );
		}

		$mine     = Repository::verified_claim( $key, $user_id );
		$claim_id = $mine ? (int) $mine['id'] : 0;

		$result = Invites::create(
			$key,
			$claim_id,
			$user_id,
			(string) $request->get_param( 'email' ),
			(string) $request->get_param( 'role' )
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( array( 'invite' => $result ), 201 );
	}

	/**
	 * Withdraw a pending invitation.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function invite_revoke( \WP_REST_Request $request ) {
		$user_id = $this->caller( $request );
		$key     = (string) $request->get_param( 'key' );

		if ( ! $this->listing( $key ) ) {
			return new \WP_Error( 'nvoos_claim_no_listing', __( 'That listing does not exist.', 'nvoos-forge-bridge' ), array( 'status' => 404 ) );
		}

		$result = Invites::revoke( (int) $request->get_param( 'invite' ), $user_id );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return new \WP_REST_Response( array( 'status' => 'revoked' ), 200 );
	}
}
