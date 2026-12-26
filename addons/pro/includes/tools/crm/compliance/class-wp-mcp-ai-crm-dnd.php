<?php
/**
 * CRM Do Not Disturb store.
 *
 * One meta record per contact (`_crm_dnd`). The value object owns the verdict;
 * this class owns persistence and the audit trail. No record is the normal
 * `clear` state; a stored record that cannot be read is `unknown`, never
 * `clear` — the gate decides whether unknown blocks.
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

// The contract only exists in the complete build (lib/core, PHP 8.2+). On a
// base+pro install, declare nothing so the CRM loader can require this file
// without fataling the whole plugin.
if ( ! interface_exists( '\Nvoos\Core\Domain\Contract\DndStoreInterface' ) ) {
	return;
}

/**
 * Do-not-disturb storage and evaluation.
 *
 * @since 3.5.0
 */
class WP_MCP_AI_CRM_DND implements \Nvoos\Core\Domain\Contract\DndStoreInterface {

	/**
	 * Meta key holding the contact's state.
	 *
	 * @var string
	 */
	const META_KEY = '_crm_dnd';

	/**
	 * Whether the shared value object is loadable.
	 *
	 * @return bool
	 */
	public static function is_available() {
		return class_exists( '\\Nvoos\\Core\\Domain\\Crm\\DndState' )
			&& class_exists( '\\Nvoos\\Core\\Domain\\Contract\\DndStoreInterface' );
	}

	/**
	 * The current state, or null when no record exists.
	 *
	 * @param int $contact_id Contact or lead id.
	 * @return \Nvoos\Core\Domain\Crm\DndState|null
	 */
	public function get( int $contact_id ): ?\Nvoos\Core\Domain\Crm\DndState {
		if ( $contact_id <= 0 ) {
			return null;
		}

		// An absent meta key is no record; a stored but unreadable value is not.
		if ( ! metadata_exists( 'post', $contact_id, self::META_KEY ) ) {
			return null;
		}

		$raw = get_post_meta( $contact_id, self::META_KEY, true );

		if ( is_string( $raw ) ) {
			$decoded = json_decode( $raw, true );
			$raw     = is_array( $decoded ) ? $decoded : null;
		}

		if ( ! is_array( $raw ) ) {
			return \Nvoos\Core\Domain\Crm\DndState::unknown( 'unreadable' );
		}

		return \Nvoos\Core\Domain\Crm\DndState::fromArray( $raw );
	}

	/**
	 * Persist a state and return what was stored.
	 *
	 * @param int                             $contact_id Contact or lead id.
	 * @param \Nvoos\Core\Domain\Crm\DndState $state      State to store.
	 * @return \Nvoos\Core\Domain\Crm\DndState
	 */
	public function save( int $contact_id, \Nvoos\Core\Domain\Crm\DndState $state ): \Nvoos\Core\Domain\Crm\DndState {
		if ( $contact_id <= 0 ) {
			return $state;
		}

		update_post_meta( $contact_id, self::META_KEY, $state->toArray() );

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record(
				'dnd_' . $state->status,
				'contact',
				$contact_id,
				array(
					'scope'       => $state->scope,
					'direction'   => $state->direction,
					'channels'    => array_values( $state->channels ),
					'reason_code' => $state->reasonCode, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core value object.
					'note'        => $state->note,
					'set_by'      => $state->setBy, // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- Core value object.
				)
			);
		}

		return $state;
	}

	/**
	 * Remove the record (explicit data deletion only).
	 *
	 * @param int $contact_id Contact or lead id.
	 * @return void
	 */
	public function forget( int $contact_id ): void {
		if ( $contact_id <= 0 ) {
			return;
		}

		delete_post_meta( $contact_id, self::META_KEY );

		if ( class_exists( 'WP_MCP_AI_CRM_Audit' ) ) {
			WP_MCP_AI_CRM_Audit::record( 'dnd_forgotten', 'contact', $contact_id );
		}
	}

	/**
	 * The state the gate should evaluate, with missing records as `clear`.
	 *
	 * @param int $contact_id Contact or lead id.
	 * @return \Nvoos\Core\Domain\Crm\DndState
	 */
	public static function status_for( int $contact_id ): \Nvoos\Core\Domain\Crm\DndState {
		$store = new self();
		$state = $store->get( $contact_id );

		// No record is the normal state for every new contact: it is clear
		// (unrecorded), not unknown. Unknown is reserved for a stored record that
		// cannot be read.
		return null === $state ? \Nvoos\Core\Domain\Crm\DndState::unrecorded() : $state;
	}
}
