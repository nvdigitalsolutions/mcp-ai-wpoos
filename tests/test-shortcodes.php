<?php
/**
 * Test coverage for the shortcode front-end integrations.
 *
 * @package WP_MCP_AI\Tests
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for shortcode functionality.
 */
class Test_Shortcodes extends WP_UnitTestCase {
	/**
	 * Administrator user ID used for capability checks.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Set up test environment before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( function_exists( 'wp_mcp_ai_bootstrap' ) ) {
			wp_mcp_ai_bootstrap();
		}

		wp_scripts()->reset();
		wp_scripts()->remove( WP_MCP_AI_Shortcode::SCRIPT_HANDLE );
		wp_styles()->reset();

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_id );

		// The harness re-fires 'init' every test (after resetting the script
		// registry) so the plugin's init-hooked asset registration runs again.
		// WooCommerce Blocks also hooks non-idempotent callbacks to 'init' —
		// PaymentMethodRegistry::initialize() re-registers the bundled payment
		// method integrations and BlockTypesController::register_blocks()
		// re-registers every Woo block. Both raise _doing_it_wrong notices from
		// Woo's own code. Whitelist them so they do not fail tests that
		// exercise unrelated plugin code.
		if ( class_exists( 'Automattic\WooCommerce\Blocks\Package' ) ) {
			$this->setExpectedIncorrectUsage( 'Automattic\WooCommerce\Blocks\Integrations\IntegrationRegistry::register' );
			$this->setExpectedIncorrectUsage( 'WP_Block_Type_Registry::register' );
		}

		do_action( 'init' );
	}

	/**
	 * Clean up test environment after each test.
	 */
	public function tearDown(): void {
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Retrieve the DOMXPath helper for inspecting generated markup.
	 *
	 * @param string $html Rendered HTML snippet.
	 * @return DOMXPath
	 */
	protected function get_dom_xpath( $html ) {
		$dom = new DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
		libxml_clear_errors();

		return new DOMXPath( $dom );
	}

	/**
	 * Get normalized localization data from registered script.
	 *
	 * @param string $handle Script handle.
	 * @return string Concatenated localization data.
	 */
	protected function get_script_localization_data( $handle ) {
		if ( ! isset( wp_scripts()->registered[ $handle ] ) ) {
			return '';
		}

		$registered     = wp_scripts()->registered[ $handle ];
		$localised_data = $registered->extra['data'] ?? array();

		if ( is_string( $localised_data ) ) {
			$localised_data = array( $localised_data );
		}

		return implode( "\n", $localised_data );
	}

	/**
	 * Ensure that rendering the chat shortcode enqueues the assets once.
	 */
	public function test_chat_shortcode_enqueues_scripts_once() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Test Assistant',
			)
		);

		$chat_markup = do_shortcode( sprintf( '[%s assistant="%d" allow_guests="1"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $chat_markup );

		$this->assertTrue( wp_script_is( WP_MCP_AI_Shortcode::SCRIPT_HANDLE, 'enqueued' ) );

		$script_counts = array_count_values( wp_scripts()->queue );
		$handle        = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, $script_counts );
		$this->assertSame( 1, $script_counts[ $handle ], sprintf( '%s should be enqueued exactly once.', $handle ) );

		wp_enqueue_style( WP_MCP_AI_Shortcode::STYLE_HANDLE );
		$this->assertTrue( wp_style_is( WP_MCP_AI_Shortcode::STYLE_HANDLE, 'enqueued' ) );
	}

	/**
	 * Ensure the localized script exposes the REST nonce for same-origin requests.
	 */
	public function test_chat_shortcode_localizes_rest_nonce() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Nonce Assistant',
			)
		);

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		$localised_data = $registered->extra['data'] ?? array();
		if ( is_string( $localised_data ) ) {
			$localised_data = array( $localised_data );
		}
		$localised = implode( "\n", $localised_data );
		$this->assertMatchesRegularExpression( '/"nonce":"[^"]+"/', $localised );

		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );
		$this->assertStringNotContainsString( '"guestToken"', $instance_config, 'Guest tokens should not be present when allow_guests is disabled.' );
	}

	/**
	 * Ensure allowing guests injects the guest token into the instance config.
	 */
	public function test_chat_shortcode_includes_guest_token_when_enabled() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Guest Token Assistant',
			)
		);

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%d" allow_guests="true"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );
		$this->assertMatchesRegularExpression( '/"guestToken":"[A-Za-z0-9]+"/', $instance_config );

		$localised_data = $registered->extra['data'] ?? array();
		if ( is_string( $localised_data ) ) {
			$localised_data = array( $localised_data );
		}
		$localised = implode( "\n", $localised_data );
		$this->assertMatchesRegularExpression( '/"nonce":"[^"]+"/', $localised, 'Nonce should remain present for uploads and downloads.' );
	}

	/**
	 * Ensure the save_transcript attribute toggles transcript persistence in the front-end config.
	 */
	public function test_chat_shortcode_save_transcript_attribute_disables_storage() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Transcript Toggle Assistant',
			)
		);

		wp_scripts()->reset();

		$chat_markup = do_shortcode( sprintf( '[%s assistant="%d" save_transcript="false"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $chat_markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );
		$registered = wp_scripts()->registered[ $handle ];
		$this->assertArrayHasKey( 'before', $registered->extra );
		$inline = implode( "\n", $registered->extra['before'] );

		$this->assertStringContainsString( '"saveTranscript":false', $inline );
		$this->assertMatchesRegularExpression( '/"sessionKey":"[a-z0-9\-]+"/i', $inline );
	}

	/**
	 * Ensure the transcription controls remain visible for users that can upload files.
	 */
	public function test_chat_shortcode_transcription_controls_visible_for_upload_capability() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Transcription Enabled Assistant',
			)
		);

		$chat_markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$xpath        = $this->get_dom_xpath( $chat_markup );
		$button_nodes = $xpath->query( '//button[contains(@class, "wp-mcp-ai-chat__transcribe")]' );
		$this->assertSame( 1, $button_nodes->length, 'Expected a single transcription button to be rendered.' );

		$button = $button_nodes->item( 0 );
		$this->assertFalse( $button->hasAttribute( 'hidden' ), 'Transcription button should be visible when uploads are allowed.' );
		$this->assertFalse( $button->hasAttribute( 'disabled' ), 'Transcription button should be enabled when uploads are allowed.' );

		$input_nodes = $xpath->query( '//input[contains(@class, "wp-mcp-ai-chat__transcribe-input")]' );
		$this->assertSame( 1, $input_nodes->length, 'Expected a transcription file input to be rendered.' );
		$this->assertFalse( $input_nodes->item( 0 )->hasAttribute( 'disabled' ), 'Transcription file input should be enabled for upload-capable users.' );
	}

	/**
	 * Ensure the transcription controls are hidden and disabled when uploads are disallowed.
	 *
	 * A contributor passes the default edit_posts chat-capability check but
	 * lacks upload_files, so the widget renders with the controls disabled.
	 * (Guest access intentionally grants built-in tools, and a subscriber is
	 * denied the widget entirely, so neither can exercise this path.)
	 */
	public function test_chat_shortcode_transcription_controls_hidden_without_upload_capability() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Transcription Restricted Assistant',
			)
		);

		$contributor_id = self::factory()->user->create( array( 'role' => 'contributor' ) );
		wp_set_current_user( $contributor_id );

		wp_scripts()->reset();

		$chat_markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$xpath        = $this->get_dom_xpath( $chat_markup );
		$button_nodes = $xpath->query( '//button[contains(@class, "wp-mcp-ai-chat__transcribe")]' );
		$this->assertSame( 1, $button_nodes->length, 'Expected a single transcription button to be rendered.' );

		$button = $button_nodes->item( 0 );
		$this->assertTrue( $button->hasAttribute( 'hidden' ), 'Transcription button should be hidden when uploads are disallowed.' );
		$this->assertTrue( $button->hasAttribute( 'disabled' ), 'Transcription button should be disabled when uploads are disallowed.' );

		$input_nodes = $xpath->query( '//input[contains(@class, "wp-mcp-ai-chat__transcribe-input")]' );
		$this->assertSame( 1, $input_nodes->length, 'Expected a transcription file input to be rendered.' );
		$this->assertTrue( $input_nodes->item( 0 )->hasAttribute( 'disabled' ), 'Transcription file input should be disabled when uploads are disallowed.' );

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Ensure the chat stylesheet can be enqueued when requested.
	 */
	public function test_chat_stylesheet_can_be_enqueued() {
		wp_enqueue_style( WP_MCP_AI_Shortcode::STYLE_HANDLE );

		$this->assertTrue( wp_style_is( WP_MCP_AI_Shortcode::STYLE_HANDLE, 'enqueued' ) );
	}

	/**
	 * Ensure guest access tokens cannot surface non-public attachments via the search tool.
	 */
	public function test_guest_token_attachment_search_only_returns_public_files() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Guest Knowledge Assistant',
			)
		);

		update_post_meta( $assistant_id, WP_MCP_AI_Assistant_CPT::META_TOOLS, array( 'search_attachments' ) );

		$public_parent = self::factory()->post->create(
			array(
				'post_author' => $this->admin_id,
				'post_status' => 'publish',
			)
		);

		$private_parent = self::factory()->post->create(
			array(
				'post_author' => $this->admin_id,
				'post_status' => 'private',
			)
		);

		$public_upload = wp_upload_bits( 'guest-public-' . uniqid() . '.txt', null, 'Public guest file' );
		$this->assertIsArray( $public_upload );
		$this->assertArrayHasKey( 'file', $public_upload );
		$this->assertFalse( $public_upload['error'] );

		$public_id = self::factory()->attachment->create_upload_object( $public_upload['file'], $public_parent );
		wp_update_post(
			array(
				'ID'             => $public_id,
				'post_title'     => 'Guest Visible File',
				'post_author'    => $this->admin_id,
				'post_mime_type' => 'text/plain',
			)
		);

		$private_upload = wp_upload_bits( 'guest-private-' . uniqid() . '.txt', null, 'Hidden guest file' );
		$this->assertIsArray( $private_upload );
		$this->assertArrayHasKey( 'file', $private_upload );
		$this->assertFalse( $private_upload['error'] );

		$private_id = self::factory()->attachment->create_upload_object( $private_upload['file'], $private_parent );
		wp_update_post(
			array(
				'ID'             => $private_id,
				'post_title'     => 'Guest Hidden File',
				'post_author'    => $this->admin_id,
				'post_parent'    => $private_parent,
				'post_mime_type' => 'text/plain',
			)
		);

		$guest_token = WP_MCP_AI_Shortcode::generate_guest_token( $assistant_id );
		$this->assertNotEmpty( $guest_token );
		$this->assertSame( $assistant_id, WP_MCP_AI_Shortcode::validate_guest_token( $guest_token, $assistant_id ) );

		wp_set_current_user( 0 );

		rest_get_server();
		do_action( 'rest_api_init' );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/tools' );
		$request->set_param( 'assistant_id', $assistant_id );
		$request->set_param( 'tool', 'search_attachments' );
		$request->set_param( 'guest_token', $guest_token );

		$response = rest_get_server()->dispatch( $request );

		$this->assertInstanceOf( WP_REST_Response::class, $response );
		$this->assertSame( 401, $response->get_status(), 'Guest tokens should not gain direct tool access.' );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( 'code', $data );
		$this->assertSame( 'wp_mcp_ai_missing_credentials', $data['code'] );

		wp_set_current_user( $this->admin_id );
	}

	/**
	 * Ensure the instance config includes restNonce for cron-status endpoint authentication.
	 */
	public function test_chat_shortcode_instance_config_includes_rest_nonce() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'RestNonce Config Assistant',
			)
		);

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		// Check instance config has restNonce for cron-status authentication.
		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );
		$this->assertMatchesRegularExpression( '/"restNonce":"[^"]+"/', $instance_config, 'Instance config should include restNonce for cron-status endpoint.' );

		// Parse the JSON to verify it's a valid nonce.
		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*({.*?});/', $instance_config, $matches );
		if ( ! empty( $matches[1] ) ) {
			$config = json_decode( $matches[1], true );
			$this->assertIsArray( $config, 'Instance config should be valid JSON.' );
			$this->assertArrayHasKey( 'restNonce', $config, 'Instance config should have restNonce key.' );
			$this->assertNotEmpty( $config['restNonce'], 'restNonce should not be empty.' );
			// wp_verify_nonce() returns int 1|2 on success, false on failure —
			// PHPUnit 11's assertTrue() is strict about bool, so use assertNotFalse.
			$this->assertNotFalse( wp_verify_nonce( $config['restNonce'], 'wp_rest' ), 'restNonce should be a valid wp_rest nonce.' );
		}
	}

	/**
	 * Ensure the instance config includes restUrl for async tool polling.
	 */
	public function test_chat_shortcode_instance_config_includes_rest_url() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'RestUrl Config Assistant',
			)
		);

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		// Check instance config has restUrl for async tool polling.
		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );
		$this->assertMatchesRegularExpression( '/"restUrl":"[^"]+"/', $instance_config, 'Instance config should include restUrl for async tool polling.' );

		// Parse the JSON to verify it's a valid URL.
		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*({.*?});/', $instance_config, $matches );
		if ( ! empty( $matches[1] ) ) {
			$config = json_decode( $matches[1], true );
			$this->assertIsArray( $config, 'Instance config should be valid JSON.' );
			$this->assertArrayHasKey( 'restUrl', $config, 'Instance config should have restUrl key.' );
			$this->assertNotEmpty( $config['restUrl'], 'restUrl should not be empty.' );
			// Use rest_url() for comparison so the test works with both pretty permalinks
			// (/wp-json/mcp-ai/v1/) and plain permalink (?rest_route=/mcp-ai/v1/) formats.
			$expected = rest_url( WP_MCP_AI_REST::REST_NAMESPACE );
			$this->assertStringContainsString( $expected, $config['restUrl'], 'restUrl should point to the MCP AI REST namespace.' );
		}
	}

	/**
	 * Test that profession identifiers are preserved in shortcode rendering.
	 *
	 * This ensures that when testing a profession with format "profession_XXX",
	 * the identifier is preserved through the shortcode rendering and passed
	 * to JavaScript, allowing the REST API to detect and load profession knowledge.
	 */
	public function test_profession_identifier_preserved_in_shortcode() {
		// Create a test profession.
		$profession_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_profession',
				'post_status' => 'publish',
				'post_title'  => 'Test Profession',
			)
		);

		// Add some knowledge base content to the profession.
		update_post_meta( $profession_id, '_wp_mcp_ai_profession_knowledge_base', 'This is test knowledge base content for the profession.' );
		update_post_meta( $profession_id, '_wp_mcp_ai_profession_role_description', 'You are a test professional.' );

		// Render the shortcode with profession_XXX format.
		$profession_identifier = 'profession_' . $profession_id;

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%s"]', WP_MCP_AI_Shortcode::SHORTCODE, $profession_identifier ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		// Get the inline script that contains the config.
		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );

		// Parse the JSON config to verify the profession identifier is preserved.
		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*({.*?});/', $instance_config, $matches );
		$this->assertNotEmpty( $matches, 'Should find instance config in inline script.' );

		if ( ! empty( $matches[1] ) ) {
			$config = json_decode( $matches[1], true );
			$this->assertIsArray( $config, 'Instance config should be valid JSON.' );
			$this->assertArrayHasKey( 'assistantId', $config, 'Instance config should have assistantId key.' );

			// The critical assertion: assistantId should preserve the "profession_XXX" format.
			$this->assertSame( $profession_identifier, $config['assistantId'], 'assistantId should preserve the profession_ prefix for REST API to detect.' );
			$this->assertStringContainsString( 'profession_', $config['assistantId'], 'assistantId should contain profession_ prefix.' );
		}
	}

	/**
	 * Test that resolve_assistant_id preserves profession identifiers.
	 */
	public function test_resolve_assistant_id_preserves_profession_format() {
		// Create a test profession.
		$profession_id = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_profession',
				'post_status' => 'publish',
				'post_title'  => 'Resolve Test Profession',
			)
		);

		// Test that profession_XXX format is preserved.
		$profession_identifier = 'profession_' . $profession_id;
		$resolved              = WP_MCP_AI_Shortcode::resolve_assistant_id( $profession_identifier );

		$this->assertSame( $profession_identifier, $resolved, 'resolve_assistant_id should preserve profession_ prefix.' );
		$this->assertIsString( $resolved, 'resolve_assistant_id should return string for profession identifiers.' );
	}

	/**
	 * Test that resolve_assistant_id returns 0 for invalid profession identifiers.
	 */
	public function test_resolve_assistant_id_rejects_invalid_profession() {
		// Test with non-existent profession ID.
		$invalid_identifier = 'profession_99999999';
		$resolved           = WP_MCP_AI_Shortcode::resolve_assistant_id( $invalid_identifier );

		$this->assertSame( 0, $resolved, 'resolve_assistant_id should return 0 for non-existent profession.' );
	}

	/**
	 * Test that profession title is correctly displayed in the chat header.
	 *
	 * This verifies that when a profession test (profession_XXX format) is used,
	 * the profession's title is displayed in the profile header, not an empty
	 * string. Note: the .wp-mcp-ai-chat__label element is a fixed screen-reader
	 * label ("Chat message"); the display title lives in the profile header.
	 */
	public function test_profession_title_displayed_in_chat_label() {
		// Create a test profession with a specific title.
		$profession_title = 'Test Anthropologist';
		$profession_id    = self::factory()->post->create(
			array(
				'post_type'   => 'mcp_ai_profession',
				'post_status' => 'publish',
				'post_title'  => $profession_title,
			)
		);

		// Render the shortcode with profession_XXX format.
		$profession_identifier = 'profession_' . $profession_id;
		$markup                = do_shortcode( sprintf( '[%s assistant="%s"]', WP_MCP_AI_Shortcode::SHORTCODE, $profession_identifier ) );

		// Verify the markup contains the profession title.
		$this->assertStringContainsString( $profession_title, $markup, 'Profession title should be displayed in the chat interface.' );

		// Verify the title is in the label element.
		$this->assertStringContainsString( 'wp-mcp-ai-chat__label', $markup, 'Chat label class should be present.' );

		// Parse the HTML to verify the title is in the profile header, which is
		// where production renders the assistant/profession display name.
		$xpath = $this->get_dom_xpath( $markup );
		$names = $xpath->query( '//span[contains(@class, "wp-mcp-ai-chat__profile-name")]' );
		$this->assertGreaterThan( 0, $names->length, 'Should find the profile name element.' );

		if ( $names->length > 0 ) {
			$name_text = trim( $names->item( 0 )->textContent );
			$this->assertSame( $profession_title, $name_text, 'Profile name should contain the profession title.' );
		}
	}

	/**
	 * Test that the template attribute is rendered as a data attribute and CSS class.
	 */
	public function test_chat_shortcode_renders_template_attribute() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Template Test Assistant',
			)
		);

		// Test speech-bubbles template.
		$markup = do_shortcode( sprintf( '[%s assistant="%d" template="speech-bubbles"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="speech-bubbles"', $markup, 'Template data attribute should be present.' );
		$this->assertStringContainsString( 'wp-mcp-ai-chat--template-speech-bubbles', $markup, 'Template CSS class should be present.' );

		// Test compact template.
		$markup = do_shortcode( sprintf( '[%s assistant="%d" template="compact"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="compact"', $markup, 'Template data attribute should be present.' );
		$this->assertStringContainsString( 'wp-mcp-ai-chat--template-compact', $markup, 'Template CSS class should be present.' );

		// Test sidebar template.
		$markup = do_shortcode( sprintf( '[%s assistant="%d" template="sidebar"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="sidebar"', $markup, 'Template data attribute should be present.' );
		$this->assertStringContainsString( 'wp-mcp-ai-chat--template-sidebar', $markup, 'Template CSS class should be present.' );

		// Test classic template (default).
		$markup = do_shortcode( sprintf( '[%s assistant="%d" template="classic"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="classic"', $markup, 'Template data attribute should be present for classic.' );
		$this->assertStringNotContainsString( 'wp-mcp-ai-chat--template-classic', $markup, 'Classic template should not have modifier class.' );
	}

	/**
	 * Test that invalid template values fallback to classic.
	 */
	public function test_chat_shortcode_invalid_template_falls_back_to_classic() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Invalid Template Assistant',
			)
		);

		$markup = do_shortcode( sprintf( '[%s assistant="%d" template="invalid-template"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="classic"', $markup, 'Invalid template should fallback to classic.' );
		$this->assertStringNotContainsString( 'invalid-template', $markup, 'Invalid template name should not appear in output.' );
	}

	/**
	 * Test that template defaults to classic when not specified.
	 */
	public function test_chat_shortcode_template_defaults_to_classic() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Default Template Assistant',
			)
		);

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-template="classic"', $markup, 'Template should default to classic when not specified.' );
	}

	/**
	 * Test that per-instance config includes all required REST endpoints.
	 *
	 * This verifies that each chat instance has uploadEndpoint, toolsEndpoint,
	 * filesEndpoint, transcriptsEndpoint, and other required configuration values
	 * in its per-instance config, preventing the "Chat configuration missing expected
	 * PHP-localized values" error.
	 */
	public function test_per_instance_config_includes_required_endpoints() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Endpoint Test Assistant',
			)
		);

		wp_scripts()->reset();

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered );

		$registered = wp_scripts()->registered[ $handle ];

		// Get the inline script that contains the per-instance config.
		$instance_config = implode( "\n", $registered->extra['before'] ?? array() );

		// Parse the JSON config to verify all required endpoints are present.
		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*({.*?});/', $instance_config, $matches );
		$this->assertNotEmpty( $matches, 'Should find instance config in inline script.' );

		if ( ! empty( $matches[1] ) ) {
			$config = json_decode( $matches[1], true );
			$this->assertIsArray( $config, 'Instance config should be valid JSON.' );

			// Verify all required endpoint keys are present in per-instance config.
			$required_endpoints = array( 'uploadEndpoint', 'toolsEndpoint', 'filesEndpoint', 'transcriptsEndpoint', 'restUrl', 'messagesEndpoint' );
			foreach ( $required_endpoints as $endpoint ) {
				$this->assertArrayHasKey( $endpoint, $config, "Instance config should have {$endpoint} key." );
				$this->assertNotEmpty( $config[ $endpoint ], "{$endpoint} should not be empty." );
				$this->assertIsString( $config[ $endpoint ], "{$endpoint} should be a string." );
			}

			// Verify uploadEndpoint is set correctly (was previously missing).
			$this->assertStringContainsString( '/wp/v2/media', $config['uploadEndpoint'], 'uploadEndpoint should point to WordPress media endpoint.' );

			// Verify toolsEndpoint is set correctly.
			$this->assertStringContainsString( '/tools', $config['toolsEndpoint'], 'toolsEndpoint should point to tools endpoint.' );
		}
	}

	/**
	 * Ensure embedded-llm-client script is enqueued before chat script when provider is embedded.
	 */
	public function test_embedded_provider_script_loading_order() {
		// The embedded provider scripts (webllm, embedded-llm-client) are
		// registered by the standalone NV oOS Embedded addon, which hooks
		// wp_mcp_ai_enqueue_embedded_scripts. Skip when that addon is absent.
		if ( ! class_exists( 'NV_oOS_Embedded' ) ) {
			$this->markTestSkipped( 'Embedded provider requires the NV oOS Embedded addon.' );
		}

		// Create an assistant with embedded provider.
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Embedded Test Assistant',
			)
		);

		// Set the assistant to use embedded provider.
		$config = array(
			'provider' => 'embedded',
			'model'    => 'Llama-3.2-1B-Instruct-q4f16_1-MLC',
		);
		update_post_meta( $assistant_id, '_wp_mcp_ai_assistant_config', $config );

		// Reset scripts to simulate fresh page load.
		wp_scripts()->reset();

		// Render the shortcode.
		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		// Verify embedded-llm-client is enqueued.
		$this->assertTrue(
			wp_script_is( 'wp-mcp-ai-embedded-llm-client', 'enqueued' ),
			'embedded-llm-client script should be enqueued when provider is embedded.'
		);

		// Verify webllm is enqueued (dependency of embedded-llm-client).
		$this->assertTrue(
			wp_script_is( 'webllm', 'enqueued' ),
			'webllm script should be enqueued when provider is embedded.'
		);

		// Verify chat script is enqueued.
		$this->assertTrue(
			wp_script_is( WP_MCP_AI_Shortcode::SCRIPT_HANDLE, 'enqueued' ),
			'chat script should be enqueued.'
		);

		// Verify chat script has embedded-llm-client as a dependency.
		$chat_script = wp_scripts()->registered[ WP_MCP_AI_Shortcode::SCRIPT_HANDLE ];
		$this->assertIsObject( $chat_script, 'chat script should be registered.' );
		$this->assertIsArray( $chat_script->deps, 'chat script should have dependencies.' );
		$this->assertContains(
			'wp-mcp-ai-embedded-llm-client',
			$chat_script->deps,
			'chat script should depend on embedded-llm-client when provider is embedded.'
		);

		// Verify embedded-llm-client has webllm as a dependency.
		$embedded_client_script = wp_scripts()->registered['wp-mcp-ai-embedded-llm-client'];
		$this->assertIsObject( $embedded_client_script, 'embedded-llm-client script should be registered.' );
		$this->assertIsArray( $embedded_client_script->deps, 'embedded-llm-client script should have dependencies.' );
		$this->assertContains(
			'webllm',
			$embedded_client_script->deps,
			'embedded-llm-client should depend on webllm.'
		);
	}

	/**
	 * Ensure chat script does NOT have embedded-llm-client dependency when provider is NOT embedded.
	 */
	public function test_non_embedded_provider_script_loading() {
		// Create an assistant with OpenAI provider (non-embedded).
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'OpenAI Test Assistant',
			)
		);

		// Set the assistant to use OpenAI provider.
		$config = array(
			'provider' => 'openai',
			'model'    => 'gpt-4',
		);
		update_post_meta( $assistant_id, '_wp_mcp_ai_assistant_config', $config );

		// Reset scripts to simulate fresh page load.
		wp_scripts()->reset();

		// Render the shortcode.
		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup );

		// Verify embedded-llm-client is NOT enqueued.
		$this->assertFalse(
			wp_script_is( 'wp-mcp-ai-embedded-llm-client', 'enqueued' ),
			'embedded-llm-client script should NOT be enqueued when provider is not embedded.'
		);

		// Verify webllm is NOT enqueued.
		$this->assertFalse(
			wp_script_is( 'webllm', 'enqueued' ),
			'webllm script should NOT be enqueued when provider is not embedded.'
		);

		// Verify chat script is enqueued.
		$this->assertTrue(
			wp_script_is( WP_MCP_AI_Shortcode::SCRIPT_HANDLE, 'enqueued' ),
			'chat script should be enqueued.'
		);

		// Verify chat script does NOT have embedded-llm-client as a dependency.
		$chat_script = wp_scripts()->registered[ WP_MCP_AI_Shortcode::SCRIPT_HANDLE ];
		$this->assertIsObject( $chat_script, 'chat script should be registered.' );
		$this->assertIsArray( $chat_script->deps, 'chat script should have dependencies.' );
		$this->assertNotContains(
			'wp-mcp-ai-embedded-llm-client',
			$chat_script->deps,
			'chat script should NOT depend on embedded-llm-client when provider is not embedded.'
		);
	}

	/**
	 * Test that localization is preserved when multiple shortcodes are rendered on the same page.
	 * This test specifically addresses the issue where embedded provider widgets would cause
	 * script deregistration, losing the localization data.
	 */
	public function test_multiple_shortcodes_preserve_localization() {
		// Create two assistants: one regular, one that would use embedded provider.
		$assistant_1 = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Regular Assistant',
			)
		);

		$assistant_2 = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Second Assistant',
			)
		);

		// Reset scripts to simulate fresh page load.
		wp_scripts()->reset();

		// Trigger init hook to register assets.
		do_action( 'init' );

		// Render first shortcode.
		$markup_1 = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_1 ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup_1, 'First shortcode should render.' );

		// Verify localization exists after first shortcode.
		$handle = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$this->assertArrayHasKey( $handle, wp_scripts()->registered, 'Script should be registered after first shortcode.' );

		$localised_first = $this->get_script_localization_data( $handle );

		$this->assertNotEmpty( $localised_first, 'Localization data should exist after first shortcode.' );
		$this->assertMatchesRegularExpression( '/"nonce":"[^"]+"/', $localised_first, 'Nonce should be present in localization after first shortcode.' );
		$this->assertMatchesRegularExpression( '/"restUrl":"[^"]+"/', $localised_first, 'restUrl should be present in localization after first shortcode.' );

		// Render second shortcode.
		$markup_2 = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_2 ) );
		$this->assertStringContainsString( 'data-wp-mcp-ai-chat', $markup_2, 'Second shortcode should render.' );

		// Verify localization STILL exists after second shortcode (this is the critical check).
		$this->assertArrayHasKey( $handle, wp_scripts()->registered, 'Script should still be registered after second shortcode.' );

		$localised_second = $this->get_script_localization_data( $handle );

		$this->assertNotEmpty( $localised_second, 'Localization data should STILL exist after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"nonce":"[^"]+"/', $localised_second, 'Nonce should still be present in localization after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"restUrl":"[^"]+"/', $localised_second, 'restUrl should still be present in localization after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"uploadEndpoint":"[^"]+"/', $localised_second, 'uploadEndpoint should still be present in localization after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"filesEndpoint":"[^"]+"/', $localised_second, 'filesEndpoint should still be present in localization after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"toolsEndpoint":"[^"]+"/', $localised_second, 'toolsEndpoint should still be present in localization after second shortcode.' );
		$this->assertMatchesRegularExpression( '/"transcriptsEndpoint":"[^"]+"/', $localised_second, 'transcriptsEndpoint should still be present in localization after second shortcode.' );

		// Verify script is enqueued only once.
		$script_counts = array_count_values( wp_scripts()->queue );
		$this->assertArrayHasKey( $handle, $script_counts, 'Script should be in the queue.' );
		$this->assertSame( 1, $script_counts[ $handle ], 'Script should be enqueued exactly once despite multiple shortcodes.' );
	}

	/**
	 * ChatTasksDrawer config key defaults to true as of v1.9.3 (PR-G flag flip).
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_tasks_drawer_flag_defaults_to_true() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Tasks Drawer Default Test',
			)
		);

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$handle          = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$registered      = wp_scripts()->registered[ $handle ] ?? null;
		$instance_config = $registered ? implode( "\n", $registered->extra['before'] ?? array() ) : '';

		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*(\{.*?\});/', $instance_config, $matches );
		$this->assertNotEmpty( $matches[1], 'Instance config JSON should be present.' );

		$config = json_decode( $matches[1], true );
		$this->assertIsArray( $config, 'Instance config should be valid JSON.' );
		$this->assertArrayHasKey( 'chatTasksDrawer', $config, 'chatTasksDrawer key should be present in instance config.' );
		$this->assertTrue( $config['chatTasksDrawer'], 'chatTasksDrawer should default to true (v1.9.3+).' );
	}

	/**
	 * ChatTasksDrawer config key is false when the filter returns false (opt-out).
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_tasks_drawer_flag_respects_filter() {
		add_filter( 'wp_mcp_ai_chat_tasks_drawer', '__return_false' );

		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Tasks Drawer Filter Test',
			)
		);

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$handle          = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$registered      = wp_scripts()->registered[ $handle ] ?? null;
		$instance_config = $registered ? implode( "\n", $registered->extra['before'] ?? array() ) : '';

		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*(\{.*?\});/', $instance_config, $matches );
		$this->assertNotEmpty( $matches[1], 'Instance config JSON should be present.' );

		$config = json_decode( $matches[1], true );
		$this->assertIsArray( $config, 'Instance config should be valid JSON.' );
		$this->assertArrayHasKey( 'chatTasksDrawer', $config, 'chatTasksDrawer key should be present in instance config.' );
		$this->assertFalse( $config['chatTasksDrawer'], 'chatTasksDrawer should be false when filter returns false (opt-out).' );

		remove_filter( 'wp_mcp_ai_chat_tasks_drawer', '__return_false' );
	}

	/**
	 * Shortcode HTML includes drawer button and drawer container markup.
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_shortcode_includes_tasks_drawer_markup() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Tasks Drawer Markup Test',
			)
		);

		$markup = do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$this->assertStringContainsString( 'wp-mcp-ai-chat__tasks-btn', $markup, 'Drawer trigger button should be present in markup.' );
		$this->assertStringContainsString( 'wp-mcp-ai-chat__tasks-drawer', $markup, 'Drawer container should be present in markup.' );
		$this->assertStringContainsString( 'wp-mcp-ai-chat__job-toast-container', $markup, 'Toast container should be present in markup.' );
	}

	/**
	 * Read the per-instance chat config emitted for the last rendered shortcode.
	 *
	 * @return array
	 */
	protected function get_chat_instance_config() {
		$handle     = WP_MCP_AI_Shortcode::SCRIPT_HANDLE;
		$registered = wp_scripts()->registered[ $handle ] ?? null;

		$this->assertNotNull( $registered, 'Chat script should be registered after rendering the shortcode.' );

		$inline = implode( "\n", $registered->extra['before'] ?? array() );

		preg_match( '/wpMcpAiChatInstances\["[^"]+"\]\s*=\s*(\{.*?\});/', $inline, $matches );
		$this->assertNotEmpty( $matches[1] ?? '', 'Instance config JSON should be present.' );

		$config = json_decode( $matches[1], true );
		$this->assertIsArray( $config, 'Instance config should be valid JSON.' );

		return $config;
	}

	/**
	 * Set `chat_theme` and flush the settings cache so the change is observable.
	 *
	 * @param string $theme Theme value to store.
	 * @return array Previous option value, for restoration.
	 */
	protected function set_chat_theme_setting( $theme ) {
		$previous = get_option( 'wp_mcp_ai_settings', array() );
		$settings = is_array( $previous ) ? $previous : array();

		$settings['chat_theme'] = $theme;
		update_option( 'wp_mcp_ai_settings', $settings );

		if ( method_exists( 'WP_MCP_AI_Admin_Settings', 'reset_settings_cache' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}

		return is_array( $previous ) ? $previous : array();
	}

	/**
	 * Restore the settings option captured by set_chat_theme_setting().
	 *
	 * @param array $previous Previous option value.
	 */
	protected function restore_settings( $previous ) {
		update_option( 'wp_mcp_ai_settings', $previous );

		if ( method_exists( 'WP_MCP_AI_Admin_Settings', 'reset_settings_cache' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}
	}

	/**
	 * The session stream endpoint must reach the client with its placeholder intact.
	 *
	 * Regression: the endpoint was built with {session_id} and then passed through
	 * esc_url_raw(), which permits only a fixed character set and silently dropped
	 * the braces. The browser received a literal "session_id" path segment and
	 * every reply entered a permanent 401 retry loop.
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_session_stream_endpoint_preserves_session_id_placeholder() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Session Stream Placeholder Test',
			)
		);

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$config = $this->get_chat_instance_config();

		$this->assertArrayHasKey( 'sessionStreamEndpoint', $config, 'Instance config should include the async stream endpoint.' );
		$this->assertStringContainsString(
			'{session_id}',
			$config['sessionStreamEndpoint'],
			'The client substitutes {session_id}; escaping must not strip it.'
		);
		$this->assertStringEndsWith(
			'/{session_id}/stream',
			$config['sessionStreamEndpoint'],
			'The placeholder must survive as a path segment.'
		);
		$this->assertStringNotContainsString(
			'/session_id/',
			$config['sessionStreamEndpoint'],
			'A de-braced placeholder cannot be substituted and 401s on every reply.'
		);
	}

	/**
	 * The saved Chat Theme must reach the client config.
	 *
	 * Regression: chat_theme was stored and rendered in the settings UI but never
	 * passed to chat.js, so an explicit Light choice was ignored on a dark OS.
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_theme_setting_reaches_instance_config() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Theme Config Test',
			)
		);

		$previous = $this->set_chat_theme_setting( 'dark' );

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$config = $this->get_chat_instance_config();

		$this->restore_settings( $previous );

		$this->assertArrayHasKey( 'theme', $config, 'Instance config should expose the resolved theme.' );
		$this->assertSame( 'dark', $config['theme'], 'An explicit Chat Theme should be passed through verbatim.' );
	}

	/**
	 * An unrecognised theme value must fall back to `auto`, never a guess.
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_theme_falls_back_to_auto_for_unknown_value() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Theme Fallback Test',
			)
		);

		$previous = $this->set_chat_theme_setting( 'rainbow' );

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$config = $this->get_chat_instance_config();

		$this->restore_settings( $previous );

		$this->assertSame( 'auto', $config['theme'], 'Unknown theme values should fall back to auto.' );
	}

	/**
	 * The default theme is `auto` so an un-configured site keeps OS + saved choice.
	 *
	 * @covers WP_MCP_AI_Shortcode
	 */
	public function test_chat_theme_defaults_to_auto() {
		$assistant_id = self::factory()->post->create(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Theme Default Test',
			)
		);

		$previous = get_option( 'wp_mcp_ai_settings', array() );
		$settings = is_array( $previous ) ? $previous : array();
		unset( $settings['chat_theme'] );
		update_option( 'wp_mcp_ai_settings', $settings );

		if ( method_exists( 'WP_MCP_AI_Admin_Settings', 'reset_settings_cache' ) ) {
			WP_MCP_AI_Admin_Settings::reset_settings_cache();
		}

		wp_scripts()->reset();
		do_shortcode( sprintf( '[%s assistant="%d"]', WP_MCP_AI_Shortcode::SHORTCODE, $assistant_id ) );

		$config = $this->get_chat_instance_config();

		$this->restore_settings( is_array( $previous ) ? $previous : array() );

		$this->assertSame( 'auto', $config['theme'], 'An un-configured site must not be pinned to a theme.' );
	}
}
