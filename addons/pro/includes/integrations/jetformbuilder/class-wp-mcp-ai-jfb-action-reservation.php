<?php
/**
 * JetFormBuilder Form Action: NV oOS Reservation
 *
 * Creates a table reservation through WP_MCP_AI_Reservation_Service once the
 * form is submitted. Unlike the `nvoos_sync` action this one IS the booking:
 * a rejected reservation (sold-out slot, invalid email, missing consent)
 * aborts the submission with JFB's Action_Exception so the guest sees why
 * instead of believing the table is booked.
 *
 * Map the form's date field to a Y-m-d value (JFB date fields store Y-m-d),
 * the slot field to H:i, and the consent checkbox to the consent row.
 * Optionally map a two-step form's hidden hold_key/hold_token fields.
 *
 * @package   WP_MCP_AI_Pro
 * @subpackage Integrations\JetFormBuilder
 * @since     2.4.0
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions. All rights reserved.
 * @license   Proprietary
 *
 * SPDX-License-Identifier: LicenseRef-Proprietary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Jet_Form_Builder\Actions\Action_Handler;
use Jet_Form_Builder\Actions\Types\Base;
use Jet_Form_Builder\Exceptions\Action_Exception;

/**
 * The `nvoos_reservation` JetFormBuilder action.
 *
 * @since 2.4.0
 */
class WP_MCP_AI_JFB_Action_Nvoos_Reservation extends Base {

	use WP_MCP_AI_JFB_Action_Helpers;

	/**
	 * Stable action slug.
	 *
	 * Changing this strands every saved form configuration, so treat it as a
	 * public identifier.
	 *
	 * @since 2.4.0
	 * @return string
	 */
	public function get_id() {
		return 'nvoos_reservation';
	}

	/**
	 * Editor label.
	 *
	 * @since 2.4.0
	 * @return string
	 */
	public function get_name() {
		return __( 'NV oOS Reservation', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Script-localisation handle for action_data().
	 *
	 * @since 2.4.0
	 * @return string
	 */
	public function self_script_name() {
		return 'NVOOS_Reservation_Data';
	}

	/**
	 * Declare the settings the action persists.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function action_attributes() {
		return array(
			'fields_map' => array(
				'default' => array(
					'date'       => '',
					'slot'       => '',
					'party_size' => '',
					'name'       => '',
					'email'      => '',
					'phone'      => '',
					'notes'      => '',
					'occasion'   => '',
					'venue'      => '',
					'consent'    => '',
					'hold_key'   => '',
					'hold_token' => '',
				),
			),
		);
	}

	/**
	 * Editor labels for every setting.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function editor_labels() {
		return array(
			'fields_map' => __( 'Field map', 'mcp-ai-wpoos-pro' ),
			'date'       => __( 'Date field (Y-m-d)', 'mcp-ai-wpoos-pro' ),
			'slot'       => __( 'Time field (H:i)', 'mcp-ai-wpoos-pro' ),
			'party_size' => __( 'Party size field', 'mcp-ai-wpoos-pro' ),
			'name'       => __( 'Guest name field', 'mcp-ai-wpoos-pro' ),
			'email'      => __( 'Email field', 'mcp-ai-wpoos-pro' ),
			'phone'      => __( 'Phone field', 'mcp-ai-wpoos-pro' ),
			'notes'      => __( 'Notes field', 'mcp-ai-wpoos-pro' ),
			'occasion'   => __( 'Occasion field', 'mcp-ai-wpoos-pro' ),
			'venue'      => __( 'Venue field', 'mcp-ai-wpoos-pro' ),
			'consent'    => __( 'Consent checkbox', 'mcp-ai-wpoos-pro' ),
			'hold_key'   => __( 'Hold key (hidden, optional)', 'mcp-ai-wpoos-pro' ),
			'hold_token' => __( 'Hold token (hidden, optional)', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Editor help text.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function editor_labels_help() {
		return array(
			'date'       => __( 'Use a date field that submits Y-m-d (e.g. a Date Picker with the Y-m-d format).', 'mcp-ai-wpoos-pro' ),
			'party_size' => __( 'Leave unmapped for a party of one, or map a number/select field.', 'mcp-ai-wpoos-pro' ),
			'venue'      => __( 'Leave unmapped to use the default venue, or map a room field to book per room.', 'mcp-ai-wpoos-pro' ),
			'consent'    => __( 'Required: the reservation is rejected unless this box is checked.', 'mcp-ai-wpoos-pro' ),
			'hold_key'   => __( 'Only for two-step forms that first call POST /nvoos-booking/v1/holds.', 'mcp-ai-wpoos-pro' ),
			'hold_token' => __( 'Pairs with the hold key; a mismatched pair is rejected.', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Data pushed to the action editor as window.NVOOS_Reservation_Data.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function action_data() {
		return array(
			'field_map' => array(
				array(
					'key'      => 'date',
					'label'    => __( 'Date (Y-m-d)', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'      => 'slot',
					'label'    => __( 'Time (H:i)', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'   => 'party_size',
					'label' => __( 'Party size', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'      => 'name',
					'label'    => __( 'Guest name', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'      => 'email',
					'label'    => __( 'Email', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'   => 'phone',
					'label' => __( 'Phone', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'notes',
					'label' => __( 'Notes', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'occasion',
					'label' => __( 'Occasion', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'venue',
					'label' => __( 'Venue / room', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'      => 'consent',
					'label'    => __( 'Consent checkbox', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'   => 'hold_key',
					'label' => __( 'Hold key (hidden)', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'hold_token',
					'label' => __( 'Hold token (hidden)', 'mcp-ai-wpoos-pro' ),
				),
			),
		);
	}

	/**
	 * Create the reservation, or abort the submission with the reason.
	 *
	 * @since 2.4.0
	 *
	 * @param array          $request Submitted field values keyed by field name.
	 * @param Action_Handler $handler JFB action handler.
	 * @return void
	 *
	 * @throws Action_Exception When the service rejects the reservation.
	 */
	public function do_action( array $request, Action_Handler $handler ) {
		if ( ! class_exists( 'WP_MCP_AI_Reservation_Service' ) ) {
			throw new Action_Exception(
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text form error rendered by JetFormBuilder, not echoed as HTML.
				__( 'Reservations are not available on this site.', 'mcp-ai-wpoos-pro' )
			);
		}

		$party_size = absint( $this->mapped_value( 'party_size', $request ) );
		if ( $party_size < 1 ) {
			$party_size = 1;
		}

		$result = WP_MCP_AI_Reservation_Service::create(
			array(
				'date'       => $this->mapped_value( 'date', $request ),
				'slot'       => $this->mapped_value( 'slot', $request ),
				'party_size' => $party_size,
				'name'       => $this->mapped_value( 'name', $request ),
				'email'      => $this->mapped_value( 'email', $request ),
				'phone'      => $this->mapped_value( 'phone', $request ),
				'notes'      => $this->mapped_value( 'notes', $request ),
				'occasion'   => $this->mapped_value( 'occasion', $request ),
				'venue'      => $this->mapped_value( 'venue', $request ),
				'consent'    => $this->mapped_truthy( 'consent', $request ),
				'hold_key'   => $this->mapped_value( 'hold_key', $request ),
				'hold_token' => $this->mapped_value( 'hold_token', $request ),
				'source'     => 'jfb',
				'ip_hash'    => self::ip_hash(),
			)
		);

		if ( is_wp_error( $result ) ) {
			// The reservation is the purpose of the form, so a rejection must
			// surface to the guest rather than fail silently.
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text service message rendered as a form error, not HTML.
			throw new Action_Exception( $result->get_error_message() );
		}

		$handler->add_context_once(
			$this->get_id(),
			array(
				'nvoos_reservation_id'     => (int) $result['id'],
				'nvoos_reservation_status' => (string) $result['status'],
				'nvoos_cancel_url'         => WP_MCP_AI_Reservation_Service::cancel_url( (int) $result['id'], (string) $result['cancelToken'] ),
			)
		);
	}
}
