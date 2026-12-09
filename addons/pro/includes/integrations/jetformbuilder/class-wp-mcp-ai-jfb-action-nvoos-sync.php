<?php
/**
 * JetFormBuilder Form Action: NV oOS Sync
 *
 * Runs after a form is submitted, alongside JFB's native storage, mail and
 * redirect actions — never instead of them. It hands the submission to
 * WP_MCP_AI_JFB_Sync_Engine, which mirrors the lead into the CRM inbound
 * pipeline and fires `wp_mcp_ai_jfb_submission` for other NV oOS surfaces.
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

/**
 * The `nvoos_sync` JetFormBuilder action.
 *
 * Deliberately does not throw Action_Exception: a CRM or analytics outage
 * must not turn a valid booking into a failed submission. Sink problems are
 * reported on the engine result and left for logging.
 *
 * @since 2.4.0
 */
class WP_MCP_AI_JFB_Action_Nvoos_Sync extends Base {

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
		return 'nvoos_sync';
	}

	/**
	 * Editor label.
	 *
	 * @since 2.4.0
	 * @return string
	 */
	public function get_name() {
		return __( 'NV oOS Sync', 'mcp-ai-wpoos-pro' );
	}

	/**
	 * Script-localisation handle for action_data().
	 *
	 * @since 2.4.0
	 * @return string
	 */
	public function self_script_name() {
		return 'NVOOS_Sync_Data';
	}

	/**
	 * Declare the settings the action persists.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function action_attributes() {
		return array(
			'fields_map'  => array(
				'default' => array(
					'email'      => '',
					'first_name' => '',
					'last_name'  => '',
					'phone'      => '',
					'subject'    => '',
					'message'    => '',
				),
			),
			'create_lead' => array( 'default' => true ),
			'fire_hook'   => array( 'default' => true ),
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
			'fields_map'  => __( 'Field map', 'mcp-ai-wpoos-pro' ),
			'email'       => __( 'Email field', 'mcp-ai-wpoos-pro' ),
			'first_name'  => __( 'First name field', 'mcp-ai-wpoos-pro' ),
			'last_name'   => __( 'Last name field', 'mcp-ai-wpoos-pro' ),
			'phone'       => __( 'Phone field', 'mcp-ai-wpoos-pro' ),
			'subject'     => __( 'Subject field', 'mcp-ai-wpoos-pro' ),
			'message'     => __( 'Message field', 'mcp-ai-wpoos-pro' ),
			'create_lead' => __( 'Create a CRM lead', 'mcp-ai-wpoos-pro' ),
			'fire_hook'   => __( 'Fire the NV oOS submission hook', 'mcp-ai-wpoos-pro' ),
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
			'create_lead' => __( 'Mirrors the submission into the CRM inbound pipeline. Requires the CRM Toolkit.', 'mcp-ai-wpoos-pro' ),
			'fire_hook'   => __( 'Notifies other NV oOS listeners (notifications, analytics, site MCP).', 'mcp-ai-wpoos-pro' ),
		);
	}

	/**
	 * Data pushed to the action editor as window.NVOOS_Sync_Data.
	 *
	 * @since 2.4.0
	 * @return array
	 */
	public function action_data() {
		return array(
			'field_map' => array(
				array(
					'key'      => 'email',
					'label'    => __( 'Email', 'mcp-ai-wpoos-pro' ),
					'required' => true,
				),
				array(
					'key'   => 'first_name',
					'label' => __( 'First name', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'last_name',
					'label' => __( 'Last name', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'phone',
					'label' => __( 'Phone', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'subject',
					'label' => __( 'Subject', 'mcp-ai-wpoos-pro' ),
				),
				array(
					'key'   => 'message',
					'label' => __( 'Message', 'mcp-ai-wpoos-pro' ),
				),
			),
		);
	}

	/**
	 * Route the submitted form to the NV oOS sync engine.
	 *
	 * @since 2.4.0
	 *
	 * @param array          $request Submitted field values keyed by field name.
	 * @param Action_Handler $handler JFB action handler.
	 * @return void
	 */
	public function do_action( array $request, Action_Handler $handler ) {
		$form_id       = self::current_form_id();
		$submission_id = 0;

		if ( method_exists( $handler, 'get_inserted_post_id' ) ) {
			$submission_id = absint( $handler->get_inserted_post_id() );
		}

		$payload = array(
			'email'         => $this->mapped_value( 'email', $request ),
			'first_name'    => $this->mapped_value( 'first_name', $request ),
			'last_name'     => $this->mapped_value( 'last_name', $request ),
			'phone'         => $this->mapped_value( 'phone', $request ),
			'subject'       => $this->mapped_value( 'subject', $request ),
			'message'       => $this->mapped_value( 'message', $request ),
			'form_id'       => $form_id,
			'form_title'    => $form_id ? get_the_title( $form_id ) : '',
			'submission_id' => $submission_id ? (string) $submission_id : '',
			'source_url'    => self::current_url(),
			'user_id'       => get_current_user_id(),
		);

		$settings = array(
			'create_lead' => $this->setting_enabled( 'create_lead' ),
			'fire_hook'   => $this->setting_enabled( 'fire_hook' ),
		);

		$result = WP_MCP_AI_JFB_Sync_Engine::sync( $payload, $settings );

		if ( ! empty( $result['lead_id'] ) ) {
			$handler->add_context_once(
				$this->get_id(),
				array( 'nvoos_lead_id' => (int) $result['lead_id'] )
			);
		}
	}
}
