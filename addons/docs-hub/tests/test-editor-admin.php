<?php
/**
 * Tests for the Docs Editor admin screen (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for the Docs Editor admin screen (0.12.0).
 */
class Test_Docs_Hub_Editor_Admin extends WP_UnitTestCase {

	/**
	 * Administrator user ID.
	 *
	 * @var int
	 */
	private $admin;

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.12.0' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_URL' ) ) {
			define( 'NVOOS_DOCS_HUB_URL', 'http://example.com/wp-content/plugins/nvoos-docs-hub/' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_FILE' ) ) {
			define( 'NVOOS_DOCS_HUB_FILE', NVOOS_DOCS_HUB_PATH . 'nvoos-docs-hub.php' );
		}

		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-edit-log.php',
			'includes/class-nvoos-docs-hub-writer.php',
			'includes/class-nvoos-docs-hub-revisions.php',
			'includes/class-nvoos-docs-hub-github-pr.php',
			'includes/rest/class-nvoos-docs-hub-editor-rest.php',
			'includes/admin/class-nvoos-docs-hub-settings.php',
			'includes/admin/class-nvoos-docs-hub-editor.php',
		) as $file ) {
			require_once $base . $file;
		}

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'editor_enabled'          => true,
					'editor_editable_sources' => array( 'uploads' ),
					'revisions_max'           => 20,
				)
			)
		);

		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		NV_oOS_Docs_Hub_Writer::register();

		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );

		wp_dequeue_script( 'nvoos-dh-editor' );
		wp_dequeue_style( 'nvoos-dh-editor' );
		unset( $_GET['slug'] );
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_edit_capability' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		wp_set_current_user( 0 );
		unset( $_GET['slug'] );
		parent::tearDown();
	}

	/**
	 * Build the editor.
	 */
	private function render_editor() {
		ob_start();
		NV_oOS_Docs_Hub_Editor::render_page();
		return (string) ob_get_clean();
	}

	/**
	 * Test that init registers hooks and menu.
	 */
	public function test_init_registers_hooks_and_menu() {
		$this->assertNotFalse( has_action( 'admin_menu', array( 'NV_oOS_Docs_Hub_Editor', 'add_menu' ) ) );
		$this->assertNotFalse( has_action( 'admin_enqueue_scripts', array( 'NV_oOS_Docs_Hub_Editor', 'enqueue_admin_assets' ) ) );

		global $submenu;
		NV_oOS_Docs_Hub_Editor::add_menu();

		$found = false;
		if ( isset( $submenu['options-general.php'] ) && is_array( $submenu['options-general.php'] ) ) {
			foreach ( $submenu['options-general.php'] as $item ) {
				if ( isset( $item[2] ) && 'nvoos-docs-hub-editor' === $item[2] ) {
					$found = true;
					break;
				}
			}
		}
		$this->assertTrue( $found, 'The Docs Editor submenu should be registered under Settings.' );
	}

	/**
	 * Test that enqueue assets only on editor screen when enabled and capable.
	 */
	public function test_enqueue_assets_only_on_editor_screen_when_enabled_and_capable() {
		NV_oOS_Docs_Hub_Editor::enqueue_admin_assets( 'settings_page_nvoos-docs-hub-editor' );

		$this->assertTrue( wp_script_is( 'nvoos-dh-editor', 'enqueued' ) );
		$this->assertTrue( wp_style_is( 'nvoos-dh-editor', 'enqueued' ) );
		$this->assertTrue(
			wp_script_is( 'media-editor', 'enqueued' ) || wp_script_is( 'media-views', 'enqueued' ),
			'wp_enqueue_media() should enqueue the media library scripts.'
		);

		$script = wp_scripts()->registered['nvoos-dh-editor'];
		$this->assertStringContainsString( 'NVOOS_DH_EDITOR', $script->extra['data'] );

		// Other screens never receive the editor assets.
		wp_dequeue_script( 'nvoos-dh-editor' );
		wp_dequeue_style( 'nvoos-dh-editor' );
		NV_oOS_Docs_Hub_Editor::enqueue_admin_assets( 'edit.php' );
		$this->assertFalse( wp_script_is( 'nvoos-dh-editor', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'nvoos-dh-editor', 'enqueued' ) );

		// Disabled feature: nothing is enqueued on the editor screen either.
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => false ) )
		);
		NV_oOS_Docs_Hub_Editor::enqueue_admin_assets( 'settings_page_nvoos-docs-hub-editor' );
		$this->assertFalse( wp_script_is( 'nvoos-dh-editor', 'enqueued' ) );
		$this->assertFalse( wp_style_is( 'nvoos-dh-editor', 'enqueued' ) );

		// Re-enable but switch to a user without the capability.
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => true ) )
		);
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		NV_oOS_Docs_Hub_Editor::enqueue_admin_assets( 'settings_page_nvoos-docs-hub-editor' );
		$this->assertFalse( wp_script_is( 'nvoos-dh-editor', 'enqueued' ) );
	}

	/**
	 * Test that script config exposes rest base nonce and strings.
	 */
	public function test_script_config_exposes_rest_base_nonce_and_strings() {
		$cfg = NV_oOS_Docs_Hub_Editor::script_config();

		$this->assertArrayHasKey( 'restBase', $cfg );
		$this->assertStringContainsString( 'nvoos-docs/v1', $cfg['restBase'] );
		$this->assertNotEmpty( $cfg['restNonce'] );
		$this->assertNotFalse( wp_verify_nonce( $cfg['restNonce'], 'wp_rest' ) );
		$this->assertIsBool( $cfg['canUpload'] );
		$this->assertTrue( $cfg['canUpload'] );
		$this->assertIsArray( $cfg['strings'] );
		$this->assertNotEmpty( $cfg['strings']['saved'] );
		$this->assertNotEmpty( $cfg['strings']['rebuildDone'] );
	}

	/**
	 * Test that render page outputs accessibility labels and no inline scripts.
	 */
	public function test_render_page_outputs_accessibility_labels_and_no_inline_scripts() {
		$html = $this->render_editor();

		$this->assertStringContainsString( 'id="nvoos-docs-editor"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-editor-form"', $html );
		$this->assertStringContainsString( 'for="nvoos-dh-title"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-title"', $html );
		$this->assertStringContainsString( 'for="nvoos-dh-content"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-content"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-insert-media"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-propose-submit"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-remote-notice"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-pr-result"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-revision-list"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-lint"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-preview"', $html );
		$this->assertStringContainsString( 'aria-live="polite"', $html );
		$this->assertStringContainsString( 'role="status"', $html );
		$this->assertStringContainsString( 'id="nvoos-dh-rebuild-status"', $html );

		$this->assertStringNotContainsString( '<script', strtolower( $html ) );
		$this->assertStringNotContainsString( 'onclick=', strtolower( $html ) );
		$this->assertStringNotContainsString( 'onchange=', strtolower( $html ) );
	}

	/**
	 * Test that render page shows disabled notice without form.
	 */
	public function test_render_page_shows_disabled_notice_without_form() {
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => false ) )
		);

		$html = $this->render_editor();
		$this->assertStringContainsString( 'The Docs Editor is disabled', $html );
		$this->assertStringContainsString( 'options-general.php?page=nvoos-docs-hub', $html );
		$this->assertStringNotContainsString( 'id="nvoos-dh-editor-form"', $html );
	}

	/**
	 * Test that render page requires edit capability.
	 */
	public function test_render_page_requires_edit_capability() {
		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );

		try {
			NV_oOS_Docs_Hub_Editor::render_page();
			$this->fail( 'Expected wp_die() for a user without the edit capability.' );
		} catch ( WPDieException $e ) {
			$this->assertStringContainsString( 'permission', $e->getMessage() );
		}
	}

	/**
	 * Test that render page shows recent edits and initial slug deep link.
	 */
	public function test_render_page_shows_recent_edits_and_initial_slug_deep_link() {
		NV_oOS_Docs_Hub_Edit_Log::record( 'update', 'guides/welcome', $this->admin, array( 'message' => 'Typo fix' ) );
		NV_oOS_Docs_Hub_Edit_Log::record( 'rename', 'guides/old', $this->admin, array( 'new_slug' => 'guides/new' ) );

		$_GET['slug'] = 'guides/welcome';
		$html         = $this->render_editor();

		$this->assertStringContainsString( 'data-initial-slug="guides/welcome"', $html );
		$this->assertStringContainsString( 'Recent edits', $html );
		$this->assertStringContainsString( 'guides/welcome', $html );
		$this->assertStringContainsString( 'Typo fix', $html );
		$this->assertStringContainsString( 'Renamed to guides/new', $html );

		// Invalid deep-link slugs are discarded rather than echoed.
		$_GET['slug'] = '../etc/passwd';
		$invalid      = $this->render_editor();
		$this->assertStringContainsString( 'data-initial-slug=""', $invalid );
		$this->assertStringNotContainsString( 'etc/passwd', $invalid );
	}

	/**
	 * Test that render page shows empty state without recent edits.
	 */
	public function test_render_page_shows_empty_state_without_recent_edits() {
		$html = $this->render_editor();
		$this->assertStringContainsString( 'No edits have been recorded yet.', $html );
	}

	/**
	 * Test that script config includes github pr strings.
	 */
	public function test_script_config_includes_github_pr_strings() {
		$cfg = NV_oOS_Docs_Hub_Editor::script_config();
		foreach ( array( 'proposeChange', 'proposing', 'proposed', 'proposeFailed', 'proposeConfirm', 'remoteNotice', 'remoteBadge', 'prOpenedDetail', 'prView' ) as $key ) {
			$this->assertArrayHasKey( $key, $cfg['strings'], 'Missing editor string: ' . $key );
			$this->assertNotEmpty( $cfg['strings'][ $key ] );
		}
	}

	/**
	 * Test that github pr settings field and sanitize save the token.
	 */
	public function test_github_pr_settings_field_and_sanitize_save_the_token() {
		$sanitized = NV_oOS_Docs_Hub_Settings::sanitize_settings(
			array(
				'github_pr_mode_enabled' => '1',
				'github_write_token'     => 'ghp_editor-secret-9876',
			)
		);
		$this->assertTrue( $sanitized['github_pr_mode_enabled'] );
		$this->assertArrayNotHasKey( 'github_write_token', $sanitized );
		$this->assertSame( 'ghp_editor-secret-9876', NV_oOS_Docs_Hub_GitHub_PR::get_token() );

		ob_start();
		NV_oOS_Docs_Hub_Settings::render_github_write_token();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'type="password"', $html );
		$this->assertStringContainsString( '••••9876', $html );
		$this->assertStringContainsString( 'github_write_token_clear', $html );
		$this->assertStringNotContainsString( 'ghp_editor-secret-9876', $html );
	}
}
