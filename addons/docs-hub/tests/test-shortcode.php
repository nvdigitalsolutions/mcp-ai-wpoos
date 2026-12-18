<?php
/**
 * Tests for the Docs Hub shortcode.
 *
 * @package NV_oOS_Docs_Hub
 * @since   1.0.0
 */

/**
 * Docs Hub shortcode tests.
 */
class Test_Docs_Hub_Shortcode extends WP_UnitTestCase {

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '1.0.0' );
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

		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-plugin.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/shortcode/class-nvoos-docs-hub-shortcode.php';
	}

	/**
	 * Test that the shortcode returns a container div.
	 *
	 * @return void
	 */
	public function test_shortcode_returns_container_div() {
		$shortcode = new NV_oOS_Docs_Hub_Shortcode();
		$output    = $shortcode->render( array() );

		$this->assertStringContainsString( 'nvoos-docs-hub-root', $output );
		$this->assertStringContainsString( '<div', $output );
	}

	/**
	 * Test that the shortcode outputs a data-config attribute.
	 *
	 * @return void
	 */
	public function test_shortcode_has_data_config() {
		$shortcode = new NV_oOS_Docs_Hub_Shortcode();
		$output    = $shortcode->render( array( 'section' => 'base' ) );

		$this->assertStringContainsString( 'data-config', $output );
	}

	/**
	 * Test that the shortcode accepts the theme attribute.
	 *
	 * @return void
	 */
	public function test_shortcode_theme_attribute() {
		$shortcode = new NV_oOS_Docs_Hub_Shortcode();
		$output    = $shortcode->render( array( 'theme' => 'dark' ) );

		$this->assertStringContainsString( 'dark', $output );
	}

	/**
	 * Test that the shortcode ignores unknown attributes.
	 *
	 * Unknown attributes should not produce any PHP notices or errors.
	 *
	 * @return void
	 */
	public function test_shortcode_ignores_unknown_attrs() {
		$shortcode = new NV_oOS_Docs_Hub_Shortcode();
		$output    = $shortcode->render(
			array(
				'unknown_attr' => 'value',
				'another'      => 'test',
			)
		);

		// Should still produce valid output.
		$this->assertStringContainsString( 'nvoos-docs-hub-root', $output );
		// Unknown attributes should not appear in the data-config.
		$this->assertStringNotContainsString( 'unknown_attr', $output );
	}

	/**
	 * Test shortcode registration.
	 *
	 * @return void
	 */
	public function test_shortcode_is_registered() {
		NV_oOS_Docs_Hub_Shortcode::register();
		$this->assertTrue( shortcode_exists( 'nvoos_docs' ) );
	}

	/**
	 * Test that the shortcode is safe to call when the addon is disabled.
	 *
	 * When `nvoos_docs_hub_can_render` filter returns false, the shortcode
	 * should return an empty string or a fallback, not a broken widget.
	 *
	 * @return void
	 */
	public function test_shortcode_respects_can_render_filter() {
		add_filter( 'nvoos_docs_hub_can_render', '__return_false' );

		$shortcode = new NV_oOS_Docs_Hub_Shortcode();
		$output    = $shortcode->render( array() );

		// Output should be empty or a comment, not a full widget.
		$this->assertStringNotContainsString( 'nvoos-docs-hub-root', $output );

		remove_filter( 'nvoos_docs_hub_can_render', '__return_false' );
	}

	/**
	 * Test that the shortcode embeds api_url in the data-config attribute.
	 *
	 * The React bundle reads api_url from data-config as a fallback when
	 * wp_localize_script is unavailable (e.g. async script loading).
	 *
	 * @return void
	 */
	public function test_shortcode_data_config_contains_api_url() {
		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );

		// Extract the data-config JSON from the output.
		preg_match( '/data-config="([^"]+)"/', $output, $matches );
		$this->assertNotEmpty( $matches[1], 'data-config attribute should be present' );

		$config = json_decode( html_entity_decode( $matches[1] ), true );
		$this->assertIsArray( $config );
		$this->assertArrayHasKey( 'api_url', $config, 'data-config must include api_url key' );
		$this->assertNotEmpty( $config['api_url'], 'api_url must not be empty' );
	}

	/**
	 * Test that get_strings() returns the English-keyed UI map and is filterable.
	 *
	 * @return void
	 */
	public function test_get_strings_returns_ui_map() {
		$strings = NV_oOS_Docs_Hub_Shortcode::get_strings();

		$this->assertIsArray( $strings );
		foreach ( array(
			'Loading documentation…',
			'Search docs…',
			'No results found.',
			'Copy code',
			'Page Not Found',
			'Verification status: %s',
			'%d min read',
		) as $key ) {
			$this->assertArrayHasKey( $key, $strings, "Missing UI string key: {$key}" );
			$this->assertSame( $key, $strings[ $key ], "English source should be returned by default: {$key}" );
		}

		$filter = static function ( $map ) {
			$map['Copy code'] = 'Copier le code';
			return $map;
		};
		add_filter( 'nvoos_docs_hub_ui_strings', $filter );
		$filtered = NV_oOS_Docs_Hub_Shortcode::get_strings();
		remove_filter( 'nvoos_docs_hub_ui_strings', $filter );

		$this->assertSame( 'Copier le code', $filtered['Copy code'] );
	}

	/**
	 * Test that the per-instance data-config carries the UI string map so the
	 * SPA can localize even when the wp_localize_script global is unavailable.
	 *
	 * @return void
	 */
	public function test_shortcode_data_config_contains_ui_strings() {
		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );

		preg_match( '/data-config="([^"]+)"/', $output, $matches );
		$this->assertNotEmpty( $matches[1], 'data-config attribute should be present' );

		$config = json_decode( html_entity_decode( $matches[1] ), true );
		$this->assertIsArray( $config );
		$this->assertArrayHasKey( 'strings', $config );
		$this->assertArrayHasKey( 'Loading documentation…', $config['strings'] );
	}

	/**
	 * Extract and decode the data-config JSON from a shortcode/block render.
	 *
	 * @param string $output Rendered HTML.
	 * @return array
	 */
	private function decode_config( $output ) {
		preg_match( '/data-config="([^"]+)"/', $output, $matches );
		$this->assertNotEmpty( $matches[1] ?? '', 'data-config attribute should be present' );
		$config = json_decode( html_entity_decode( $matches[1] ), true );
		$this->assertIsArray( $config );
		return $config;
	}

	/**
	 * Test that the shortcode defaults to the locked layout and emits data-layout.
	 *
	 * @return void
	 */
	public function test_shortcode_layout_defaults_to_locked() {
		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );
		$this->assertStringContainsString( 'data-layout="locked"', $output );
		$config = $this->decode_config( $output );
		$this->assertSame( 'locked', $config['layout'] );
	}

	/**
	 * Test bounded layout, height, top offset filter and fullscreen flag.
	 *
	 * @return void
	 */
	public function test_shortcode_bounded_layout_height_offset_and_fullscreen() {
		$filter = static function () {
			return '64px';
		};
		add_filter( 'nvoos_docs_hub_layout_top_offset', $filter );
		$output = NV_oOS_Docs_Hub_Shortcode::render(
			array(
				'layout'     => 'bounded',
				'height'     => '640px',
				'fullscreen' => '1',
			)
		);
		remove_filter( 'nvoos_docs_hub_layout_top_offset', $filter );

		$this->assertStringContainsString( 'data-layout="bounded"', $output );
		$this->assertStringContainsString( '--dh-bounded-height:640px', $output );
		$this->assertStringContainsString( '--dh-top-offset:64px', $output );

		$config = $this->decode_config( $output );
		$this->assertSame( 'bounded', $config['layout'] );
		$this->assertSame( '640px', $config['layout_height'] );
		$this->assertSame( '64px', $config['top_offset'] );
		$this->assertSame( 'true', $config['fullscreen'] );
	}

	/**
	 * Test that invalid layout/height attributes are discarded safely.
	 *
	 * @return void
	 */
	public function test_shortcode_sanitizes_layout_and_height() {
		$output = NV_oOS_Docs_Hub_Shortcode::render(
			array(
				'layout' => 'evil',
				'height' => '10px" onclick="alert(1)',
			)
		);

		$this->assertStringContainsString( 'data-layout="locked"', $output );
		$this->assertStringNotContainsString( 'onclick', $output );
		$this->assertStringNotContainsString( '--dh-bounded-height', $output );
		$config = $this->decode_config( $output );
		$this->assertSame( 'locked', $config['layout'] );
		$this->assertSame( '', $config['layout_height'] );
	}

	/**
	 * Test the legacy auto layout attribute.
	 *
	 * @return void
	 */
	public function test_shortcode_auto_layout() {
		$output = NV_oOS_Docs_Hub_Shortcode::render( array( 'layout' => 'auto' ) );
		$this->assertStringContainsString( 'data-layout="auto"', $output );
		$config = $this->decode_config( $output );
		$this->assertSame( 'auto', $config['layout'] );
	}

	/**
	 * Test the CSS length whitelist helpers.
	 *
	 * @return void
	 */
	public function test_sanitize_height_and_offset_whitelist() {
		$this->assertSame( '640px', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '640px' ) );
		$this->assertSame( '80vh', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '80vh' ) );
		$this->assertSame( '50rem', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '50rem' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '100px' ), 'Below the readable minimum.' );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '101vh' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '640' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_height( '640px; color:red' ) );

		$this->assertSame( '64px', NV_oOS_Docs_Hub_Shortcode::sanitize_offset( '64px' ) );
		$this->assertSame( '3rem', NV_oOS_Docs_Hub_Shortcode::sanitize_offset( '3rem' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_offset( '2000px' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Shortcode::sanitize_offset( 'auto' ) );
	}

	/**
	 * Test that the block passes the layout attributes through to the shortcode.
	 *
	 * @return void
	 */
	public function test_block_passes_layout_attributes() {
		require_once NVOOS_DOCS_HUB_PATH . 'includes/block/class-nvoos-docs-hub-block.php';

		$output = NV_oOS_Docs_Hub_Block::render(
			array(
				'layout'     => 'bounded',
				'height'     => '50vh',
				'fullscreen' => 'true',
			)
		);

		$this->assertStringContainsString( 'data-layout="bounded"', $output );
		$config = $this->decode_config( $output );
		$this->assertSame( 'bounded', $config['layout'] );
		$this->assertSame( '50vh', $config['layout_height'] );
		$this->assertSame( 'true', $config['fullscreen'] );
	}

	/**
	 * Test that the shortcode renders the mount div for a guest when public
	 * access is enabled (the default).
	 *
	 * @return void
	 */
	public function test_shortcode_renders_for_guest_when_public_access_enabled() {
		// Ensure no user is logged in.
		wp_set_current_user( 0 );

		// Ensure public_access is on (default).
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'public_access' => true ) )
		);

		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );

		$this->assertStringContainsString( 'nvoos-docs-hub-root', $output );

		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}

	/**
	 * Test that the shortcode still renders the mount div when public access
	 * is disabled — the React SPA itself will receive a 401 from the REST API
	 * and can display a login prompt. The shortcode must not suppress the
	 * mount div because that would break the SPA's error-state rendering.
	 *
	 * @return void
	 */
	public function test_shortcode_still_renders_mount_div_when_public_access_disabled() {
		wp_set_current_user( 0 );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'public_access' => false ) )
		);

		$output = NV_oOS_Docs_Hub_Shortcode::render( array() );

		// The mount div must still be present so the SPA can render its
		// "login required" error state.
		$this->assertStringContainsString( 'nvoos-docs-hub-root', $output );

		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}

	/**
	 * Test that the shortcode does not enqueue assets when can_render is false.
	 *
	 * Ensures no JS/CSS is loaded for suppressed shortcodes.
	 *
	 * @return void
	 */
	public function test_no_assets_enqueued_when_can_render_false() {
		// Clean the queue first: earlier tests in this file render the
		// shortcode, which enqueues the bundle into the shared $wp_scripts
		// queue that persists across tests in a single process.
		wp_dequeue_script( 'nvoos-docs-hub' );
		wp_dequeue_style( 'nvoos-docs-hub' );

		add_filter( 'nvoos_docs_hub_can_render', '__return_false' );

		NV_oOS_Docs_Hub_Shortcode::render( array() );

		$this->assertFalse(
			wp_script_is( 'nvoos-docs-hub', 'enqueued' ),
			'Script must not be enqueued when can_render filter returns false'
		);

		remove_filter( 'nvoos_docs_hub_can_render', '__return_false' );
	}

	/**
	 * Test that the Docs Editor link config is gated to editable users (0.12.0).
	 *
	 * @return void
	 */
	public function test_build_config_gates_editor_link_config_to_editable_users() {
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-edit-log.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-writer.php';
		NV_oOS_Docs_Hub_Writer::register();

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => true ) )
		);

		wp_set_current_user( 0 );
		$guest = NV_oOS_Docs_Hub_Shortcode::build_config();
		$this->assertTrue( $guest['editor_enabled'] );
		$this->assertFalse( $guest['can_edit'] );
		$this->assertSame( '', $guest['editor_url_template'] );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$editor = NV_oOS_Docs_Hub_Shortcode::build_config();
		$this->assertTrue( $editor['can_edit'] );
		$this->assertStringContainsString( 'options-general.php?page=nvoos-docs-hub-editor', $editor['editor_url_template'] );
		$this->assertStringContainsString( '{slug}', $editor['editor_url_template'] );

		$subscriber = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $subscriber );
		$sub = NV_oOS_Docs_Hub_Shortcode::build_config();
		$this->assertFalse( $sub['can_edit'] );
		$this->assertSame( '', $sub['editor_url_template'] );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge( NV_oOS_Docs_Hub_Plugin::get_settings(), array( 'editor_enabled' => false ) )
		);
		wp_set_current_user( $admin );
		$disabled = NV_oOS_Docs_Hub_Shortcode::build_config();
		$this->assertFalse( $disabled['editor_enabled'] );
		$this->assertFalse( $disabled['can_edit'] );
		$this->assertSame( '', $disabled['editor_url_template'] );

		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
	}
}
