<?php
/**
 * Tests for the CRM Inbox endpoints.
 *
 * @package WP_MCP_AI_Pro
 * @subpackage Tests
 * @group crm
 * @group pro
 */

/**
 * Conversation grouping, seen state and the gated reply path.
 */
class Test_CRM_Inbox extends WP_UnitTestCase {

	/**
	 * Controller.
	 *
	 * @var WP_MCP_AI_CRM_REST_Controller
	 */
	private $controller;

	/**
	 * Admin user id.
	 *
	 * @var int
	 */
	private $admin_id;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon is not loaded.' );
		}

		require_once WP_MCP_AI_PRO_PATH . 'includes/rest/class-wp-mcp-ai-crm-rest-controller.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-message-log.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-inbox.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-consent.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-engine.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-send-window.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/class-wp-mcp-ai-crm-pre-send-gate.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-email.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/crm/outbound/class-wp-mcp-ai-tool-send-lead-whatsapp.php';

		foreach ( array( 'mcp_ai_lead', 'mcp_ai_crm_activity', 'mcp_crm_message' ) as $post_type ) {
			if ( ! post_type_exists( $post_type ) ) {
				register_post_type( $post_type, array( 'public' => false ) );
			}
		}

		update_option(
			'wp_mcp_ai_settings',
			array_merge(
				(array) get_option( 'wp_mcp_ai_settings', array() ),
				array( 'enable_crm_toolkit' => 1 )
			)
		);

		$this->admin_id   = $this->factory->user->create( array( 'role' => 'administrator' ) );
		$this->controller = WP_MCP_AI_CRM_REST_Controller::get_instance();

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Create a lead.
	 *
	 * @param array $meta Meta.
	 * @return int
	 */
	private function make_lead( array $meta = array() ) {
		$id = $this->factory->post->create(
			array(
				'post_type'   => 'mcp_ai_lead',
				'post_status' => 'publish',
				'post_title'  => 'Amina Yusuf',
			)
		);

		foreach ( $meta as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		return $id;
	}

	/**
	 * Log an inbound message through the public log helper.
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $channel Channel.
	 * @param string $body    Body.
	 * @param string $logged  logged_at value.
	 * @return int|WP_Error
	 */
	private function log_message( $lead_id, $channel, $body, $logged = '' ) {
		return WP_MCP_AI_CRM_Message_Log::log(
			array(
				'message_id' => 'msg-' . wp_generate_password( 6, false ),
				'channel'    => $channel,
				'body'       => $body,
				'contact_id' => $lead_id,
				'source'     => 'webhook',
				'logged_at'  => $logged,
			)
		);
	}

	/**
	 * Create an old inbound message post directly (date is controlled by the post).
	 *
	 * @param int    $lead_id Lead id.
	 * @param string $channel Channel.
	 * @param string $body    Body.
	 * @param string $date    Local post date.
	 * @return int
	 */
	private function make_dated_message( $lead_id, $channel, $body, $date ) {
		$id = $this->factory->post->create(
			array(
				'post_type'    => 'mcp_crm_message',
				'post_status'  => 'publish',
				'post_title'   => 'Inbound',
				'post_content' => $body,
				'post_date'    => $date,
			)
		);

		update_post_meta( $id, '_contact_id', $lead_id );
		update_post_meta( $id, '_channel', $channel );
		update_post_meta( $id, '_logged_at', get_gmt_from_date( $date ) );

		return $id;
	}

	/**
	 * Build a request.
	 *
	 * @param string $method HTTP method.
	 * @param string $path   Route path suffix.
	 * @param array  $params Params.
	 * @return WP_REST_Request
	 */
	private function request( $method, $path, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/mcp-ai-pro/v1' . $path );

		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return $request;
	}

	/**
	 * Conversations group by contact and channel.
	 */
	public function test_conversations_group_by_contact_and_channel() {
		$lead  = $this->make_lead();
		$other = $this->make_lead();

		$this->log_message( $lead, 'whatsapp', 'First question' );
		$this->log_message( $lead, 'whatsapp', 'Second question' );
		$this->log_message( $other, 'email', 'Email question' );

		$data = $this->controller->get_conversations(
			$this->request( 'GET', '/crm/conversations', array( 'per_page' => 50 ) )
		)->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( 2, $data['unread'] );

		$by_key = array();
		foreach ( $data['items'] as $item ) {
			$by_key[ $item['id'] ] = $item;
		}

		$this->assertArrayHasKey( $lead . ':whatsapp', $by_key );
		$this->assertSame( 2, $by_key[ $lead . ':whatsapp' ]['message_count'] );
		$this->assertTrue( $by_key[ $lead . ':whatsapp' ]['unread'] );
		$this->assertArrayHasKey( $other . ':email', $by_key );
	}

	/**
	 * Marking a conversation seen clears the unread flag.
	 */
	public function test_marking_seen_clears_the_unread_flag() {
		$lead = $this->make_lead();
		$this->log_message( $lead, 'sms', 'Ping' );

		$this->assertSame( 1, WP_MCP_AI_CRM_Inbox::unread_total() );

		$result = $this->controller->mark_conversation_seen(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/seen',
				array(
					'id'      => $lead,
					'channel' => 'sms',
				)
			)
		);

		$this->assertSame( 0, $result->get_data()['unread'] );
		$this->assertSame( 0, WP_MCP_AI_CRM_Inbox::unread_total() );
	}

	/**
	 * Messages returns the conversation thread.
	 */
	public function test_messages_returns_the_thread() {
		$lead = $this->make_lead();
		$this->log_message( $lead, 'email', 'Alpha' );
		$this->log_message( $lead, 'email', 'Beta' );

		$data = $this->controller->get_conversation_messages(
			$this->request(
				'GET',
				'/crm/conversations/' . $lead . '/messages',
				array(
					'id'      => $lead,
					'channel' => 'email',
					'limit'   => 50,
				)
			)
		)->get_data();

		$this->assertSame( 2, $data['total'] );
		$this->assertSame( $lead, $data['contact_id'] );

		$bodies = wp_list_pluck( $data['items'], 'body' );
		sort( $bodies );
		$this->assertSame( array( 'Alpha', 'Beta' ), $bodies );
	}

	/**
	 * A reply to an unsupported channel is refused.
	 */
	public function test_reply_rejects_an_unsupported_channel() {
		$lead = $this->make_lead();

		$result = $this->controller->reply_to_conversation(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/reply',
				array(
					'id'      => $lead,
					'channel' => 'dm',
					'message' => 'Hello',
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'unsupported_channel', $result->get_error_code() );
	}

	/**
	 * An email reply without a subject is refused.
	 */
	public function test_email_reply_requires_a_subject() {
		$lead = $this->make_lead( array( 'email' => 'amina@example.test' ) );

		$result = $this->controller->reply_to_conversation(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/reply',
				array(
					'id'      => $lead,
					'channel' => 'email',
					'message' => 'Hello',
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'subject_required', $result->get_error_code() );
	}

	/**
	 * An email reply without consent returns the gate payload.
	 */
	public function test_email_reply_without_consent_returns_the_gate_payload() {
		$lead = $this->make_lead( array( 'email' => 'amina@example.test' ) );

		$result = $this->controller->reply_to_conversation(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/reply',
				array(
					'id'      => $lead,
					'channel' => 'email',
					'subject' => 'Re: your question',
					'message' => 'Thanks for reaching out.',
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'consent_required', $result->get_error_code() );

		$data = $result->get_error_data();
		$this->assertSame( 409, $data['status'] );
		$this->assertSame( 'consent_required', $data['gate']['code'] );
	}

	/**
	 * A closed WhatsApp window reports the template path.
	 */
	public function test_closed_whatsapp_window_is_reported_with_the_template_path() {
		$lead = $this->make_lead( array( 'phone' => '+15551234567' ) );

		WP_MCP_AI_CRM_Consent::record( $lead, 'whatsapp' );

		// An inbound message well outside the 24-hour window.
		$this->make_dated_message( $lead, 'whatsapp', 'Old question', gmdate( 'Y-m-d H:i:s', time() - ( 72 * HOUR_IN_SECONDS ) ) );

		$result = $this->controller->reply_to_conversation(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/reply',
				array(
					'id'      => $lead,
					'channel' => 'whatsapp',
					'message' => 'Free-form reply',
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_crm_gate_blocked', $result->get_error_code() );

		$data = $result->get_error_data();
		$this->assertSame( 409, $data['status'] );
		$this->assertContains( 'whatsapp_window_closed', $data['gate']['codes'] );
		$this->assertTrue( $data['gate']['template_available'] );
	}

	/**
	 * The template path reaches the credentials check.
	 */
	public function test_the_template_path_reaches_the_credentials_check() {
		$lead = $this->make_lead( array( 'phone' => '+15551234567' ) );

		WP_MCP_AI_CRM_Consent::record( $lead, 'whatsapp' );
		$this->make_dated_message( $lead, 'whatsapp', 'Old question', gmdate( 'Y-m-d H:i:s', time() - ( 72 * HOUR_IN_SECONDS ) ) );

		$result = $this->controller->reply_to_conversation(
			$this->request(
				'POST',
				'/crm/conversations/' . $lead . '/reply',
				array(
					'id'             => $lead,
					'channel'        => 'whatsapp',
					'message'        => 'Template reply',
					'allow_template' => true,
				)
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'whatsapp_not_configured', $result->get_error_code() );
	}

	/**
	 * Marking seen without a channel is refused.
	 */
	public function test_mark_seen_requires_a_channel() {
		$lead = $this->make_lead();

		$result = $this->controller->mark_conversation_seen(
			$this->request( 'POST', '/crm/conversations/' . $lead . '/seen', array( 'id' => $lead ) )
		);

		$this->assertWPError( $result );
		$this->assertSame( 'missing_channel', $result->get_error_code() );
	}

	/**
	 * The unread endpoint returns the count.
	 */
	public function test_unread_endpoint_returns_a_count() {
		$lead = $this->make_lead();
		$this->log_message( $lead, 'whatsapp', 'Hello' );

		$data = $this->controller->get_inbox_unread()->get_data();

		$this->assertSame( 1, $data['unread'] );
	}
}
