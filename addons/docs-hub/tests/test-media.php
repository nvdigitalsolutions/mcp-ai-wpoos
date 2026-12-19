<?php
/**
 * Tests for Docs Editor media uploads, the guarded asset route, relative
 * image resolution in the renderer and the asset lint checks (0.12.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.12.0
 */

/**
 * Tests for Docs Editor media uploads, the guarded asset route, relative image resolution in the renderer and the asset lint checks (0.12.0).
 */
class Test_Docs_Hub_Media extends WP_UnitTestCase {

	/**
	 * Temporary uploads directory for the test.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Editable content root directory.
	 *
	 * @var string
	 */
	private $content_root;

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
			'includes/class-nvoos-docs-hub-media.php',
			'includes/class-nvoos-docs-hub-lint.php',
			'includes/class-nvoos-docs-hub-renderer.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-routes.php',
		) as $file ) {
			require_once $base . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-media-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/content' );
		$this->content_root = $this->test_uploads . '/nvoos-docs-hub/content';
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'editor_enabled' => true,
					'route_base'     => 'docs',
				)
			)
		);

		NV_oOS_Docs_Hub_Writer::register();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		remove_all_filters( 'nvoos_docs_hub_media_max_bytes' );
		remove_all_filters( 'nvoos_docs_hub_media_extensions' );
		remove_all_filters( 'nvoos_docs_hub_asset_base_url' );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		wp_clear_scheduled_hook( 'nvoos_docs_hub_rebuild_tick' );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		wp_set_current_user( 0 );
		$this->remove_directory( $this->test_uploads );
		parent::tearDown();
	}

	/**
	 * Filter upload dir.
	 *
	 * @param mixed $uploads Parameter.
	 */
	public function filter_upload_dir( $uploads ) {
		$uploads['basedir'] = $this->test_uploads;
		$uploads['baseurl'] = 'http://example.com/uploads';
		return $uploads;
	}

	/**
	 * Remove directory.
	 *
	 * @param mixed $dir Parameter.
	 */
	private function remove_directory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( '.' === $item || '..' === $item ) {
				continue;
			}
			$path = $dir . '/' . $item;
			if ( is_link( $path ) || is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
				unlink( $path );
			} elseif ( is_dir( $path ) ) {
				$this->remove_directory( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}

	/**
	 * Png bytes.
	 */
	private function png_bytes() {
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode a mocked API payload in a test.
		return base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==' );
	}

	/**
	 * Build the temp file.
	 *
	 * @param mixed $name Parameter.
	 * @param mixed $bytes Parameter.
	 */
	private function make_temp_file( $name, $bytes = null ) {
		$path = $this->test_uploads . '/' . $name;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $path, null === $bytes ? $this->png_bytes() : $bytes );
		return $path;
	}

	/**
	 * Build the asset.
	 *
	 * @param mixed $relative Parameter.
	 * @param mixed $bytes Parameter.
	 */
	private function make_asset( $relative, $bytes = null ) {
		$path = $this->content_root . '/' . $relative;
		wp_mkdir_p( dirname( $path ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $path, null === $bytes ? $this->png_bytes() : $bytes );
		return $path;
	}

	/**
	 * Test that asset base url and asset url.
	 */
	public function test_asset_base_url_and_asset_url() {
		$this->assertSame( home_url( '/docs/_assets' ), NV_oOS_Docs_Hub_Media::asset_base_url() );
		$this->assertSame(
			home_url( '/docs/_assets/assets/diagram.png' ),
			NV_oOS_Docs_Hub_Media::asset_url( 'assets/diagram.png' )
		);
		$this->assertSame( '', NV_oOS_Docs_Hub_Media::asset_url( '../evil.png' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Media::asset_url( 'assets/evil.svg' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_Media::asset_url( 'assets/evil.php' ) );
	}

	/**
	 * Test that store upload accepts png and allocates unique names.
	 */
	public function test_store_upload_accepts_png_and_allocates_unique_names() {
		$tmp = $this->make_temp_file( 'upload.png' );

		$first = NV_oOS_Docs_Hub_Media::store_upload( $tmp, 'My Diagram.PNG', 'assets' );
		$this->assertIsArray( $first, is_wp_error( $first ) ? $first->get_error_message() : '' );
		$this->assertSame( 'assets/my-diagram.png', $first['relative_path'] );
		$this->assertSame( 'image/png', $first['mime'] );
		$this->assertGreaterThan( 0, $first['bytes'] );
		$this->assertFileExists( $this->content_root . '/assets/my-diagram.png' );
		$this->assertSame( NV_oOS_Docs_Hub_Media::asset_url( 'assets/my-diagram.png' ), $first['url'] );

		$second = NV_oOS_Docs_Hub_Media::store_upload( $tmp, 'My Diagram.PNG', 'assets' );
		$this->assertIsArray( $second );
		$this->assertSame( 'assets/my-diagram-2.png', $second['relative_path'] );
		$this->assertFileExists( $this->content_root . '/assets/my-diagram-2.png' );
	}

	/**
	 * Test that store upload rejects svg fake images oversize and traversal.
	 */
	public function test_store_upload_rejects_svg_fake_images_oversize_and_traversal() {
		$svg = $this->make_temp_file( 'plain.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>' );
		$bad = NV_oOS_Docs_Hub_Media::store_upload( $svg, 'logo.svg', 'assets' );
		$this->assertWPError( $bad );
		$this->assertSame( 'unsupported_type', $bad->get_error_code() );

		$fake = $this->make_temp_file( 'fake.png', '<?php echo 1; ?>' );
		$bad2 = NV_oOS_Docs_Hub_Media::store_upload( $fake, 'shell.png', 'assets' );
		$this->assertWPError( $bad2 );
		$this->assertSame( 'unsupported_type', $bad2->get_error_code() );

		$png = $this->make_temp_file( 'small.png' );
		add_filter(
			'nvoos_docs_hub_media_max_bytes',
			static function () {
				return 10;
			}
		);
		$too_large = NV_oOS_Docs_Hub_Media::store_upload( $png, 'small.png', 'assets' );
		$this->assertWPError( $too_large );
		$this->assertSame( 'too_large', $too_large->get_error_code() );
		remove_all_filters( 'nvoos_docs_hub_media_max_bytes' );

		$traversal = NV_oOS_Docs_Hub_Media::store_upload( $png, 'small.png', '../outside' );
		$this->assertWPError( $traversal );
		$this->assertSame( 'invalid_path', $traversal->get_error_code() );

		$uppercase = NV_oOS_Docs_Hub_Media::store_upload( $png, 'small.png', 'Guides' );
		$this->assertWPError( $uppercase );
		$this->assertSame( 'invalid_path', $uppercase->get_error_code() );
	}

	/**
	 * Test that resolve and serve assets with headers and conditional get.
	 */
	public function test_resolve_and_serve_assets_with_headers_and_conditional_get() {
		$path = $this->make_asset( 'assets/pic.png' );

		$real = NV_oOS_Docs_Hub_Media::resolve_asset_path( 'assets/pic.png' );
		$this->assertSame( realpath( $path ), $real );

		$this->assertWPError( NV_oOS_Docs_Hub_Media::resolve_asset_path( '../outside.png' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Media::resolve_asset_path( 'assets/../../x.png' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_Media::resolve_asset_path( 'assets/missing.png' ) );

		$response = NV_oOS_Docs_Hub_Media::serve_request( 'assets/pic.png' );
		$this->assertSame( 200, $response['status'] );
		$this->assertSame( 'image/png', $response['headers']['Content-Type'] );
		$this->assertSame( 'nosniff', $response['headers']['X-Content-Type-Options'] );
		$this->assertStringContainsString( 'max-age=', $response['headers']['Cache-Control'] );
		$this->assertSame( (string) strlen( $response['body'] ), $response['headers']['Content-Length'] );
		$this->assertSame( $this->png_bytes(), $response['body'] );

		$not_modified = NV_oOS_Docs_Hub_Media::serve_request( 'assets/pic.png', $response['headers']['ETag'] );
		$this->assertSame( 304, $not_modified['status'] );
		$this->assertSame( '', $not_modified['body'] );

		$missing = NV_oOS_Docs_Hub_Media::serve_request( 'assets/missing.png' );
		$this->assertSame( 404, $missing['status'] );

		$listed = NV_oOS_Docs_Hub_Media::serve_request( 'assets' );
		$this->assertSame( 404, $listed['status'] );
	}

	/**
	 * Test that resolve asset rejects symlinks.
	 */
	public function test_resolve_asset_rejects_symlinks() {
		if ( ! function_exists( 'symlink' ) ) {
			$this->markTestSkipped( 'symlink() is not available.' );
		}
		$outside = $this->test_uploads . '/outside.png';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $outside, $this->png_bytes() );
		wp_mkdir_p( $this->content_root . '/assets' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- symlink may be unavailable on some test hosts.
		$linked = @symlink( $outside, $this->content_root . '/assets/link.png' );
		if ( ! $linked ) {
			$this->markTestSkipped( 'Could not create a test symlink.' );
		}

		$resolved = NV_oOS_Docs_Hub_Media::resolve_asset_path( 'assets/link.png' );
		$this->assertWPError( $resolved );
		$this->assertSame( 404, NV_oOS_Docs_Hub_Media::serve_request( 'assets/link.png' )['status'] );
	}

	/**
	 * Test that routes register and resolve asset route.
	 */
	public function test_routes_register_and_resolve_asset_route() {
		$vars = NV_oOS_Docs_Hub_Routes::query_vars( array() );
		$this->assertContains( 'nvoos_docs_asset', $vars );

		$this->make_asset( 'assets/pic.png' );

		global $wp_rewrite;
		$wp_rewrite->extra_rules_top = array();
		delete_option( NV_oOS_Docs_Hub_Routes::REWRITE_VERSION_OPTION );
		NV_oOS_Docs_Hub_Routes::register_rules();

		$found = false;
		foreach ( array_keys( $wp_rewrite->extra_rules_top ) as $pattern ) {
			if ( false !== strpos( $pattern, '_assets' ) ) {
				$found = true;
				break;
			}
		}
		$this->assertTrue( $found, 'The _assets rewrite rule should be registered.' );

		$ok = NV_oOS_Docs_Hub_Routes::resolve( 'asset', 'assets/pic.png' );
		$this->assertSame( 200, $ok['status'] );
		$this->assertSame( $this->png_bytes(), $ok['body'] );

		$missing = NV_oOS_Docs_Hub_Routes::resolve( 'asset', 'assets/nope.png' );
		$this->assertSame( 404, $missing['status'] );
	}

	/**
	 * Test that renderer resolves relative images and asset links.
	 */
	public function test_renderer_resolves_relative_images_and_asset_links() {
		$markdown = "![Diagram](diagram.png)\n\n![Up](../assets/spec.png)\n\n![Abs](https://cdn.example.com/a.png)\n\n![Root](/wp-content/uploads/a.png)\n\n[Spec](../assets/spec.png)\n";

		$html = NV_oOS_Docs_Hub_Renderer::render(
			$markdown,
			array(
				'page_relative_path' => 'guides/setup.md',
				'asset_base_url'     => 'http://example.org/docs/_assets',
			)
		);

		$this->assertStringContainsString( 'src="http://example.org/docs/_assets/guides/diagram.png"', $html );
		$this->assertStringContainsString( 'src="http://example.org/docs/_assets/assets/spec.png"', $html );
		$this->assertStringContainsString( 'src="https://cdn.example.com/a.png"', $html );
		$this->assertStringContainsString( 'src="/wp-content/uploads/a.png"', $html );
		$this->assertStringContainsString( 'href="http://example.org/docs/_assets/assets/spec.png"', $html );
		$this->assertStringContainsString( 'loading="lazy"', $html );

		// Without an asset base URL, relative sources are left untouched.
		$plain = NV_oOS_Docs_Hub_Renderer::render(
			'![Diagram](diagram.png)',
			array( 'page_relative_path' => 'guides/setup.md' )
		);
		$this->assertStringContainsString( 'src="diagram.png"', $plain );
	}

	/**
	 * Test that lint flags missing unsupported and oversized assets.
	 */
	public function test_lint_flags_missing_unsupported_and_oversized_assets() {
		$this->make_asset( 'guides/ok.png' );
		$this->make_asset( 'guides/big.png', str_repeat( 'x', 300 ) );

		add_filter(
			'nvoos_docs_hub_media_max_bytes',
			static function () {
				return 100;
			}
		);

		$full  = "---\ntitle: Assets\ndescription: Asset checks\nowner: docs\n---\n\n# Assets\n\n![Ok](ok.png)\n\n![Missing](missing.png)\n\n![Vector](diagram.svg)\n\n![Big](big.png)\n";
		$lint  = NV_oOS_Docs_Hub_Lint::lint_one( 'guides/assets', 'guides/assets.md', $full );
		$codes = wp_list_pluck( $lint['items'], 'code' );

		$this->assertContains( 'missing_asset', $codes );
		$this->assertContains( 'unsupported_asset', $codes );
		$this->assertContains( 'oversized_asset', $codes );

		$count_ok = 0;
		foreach ( $lint['items'] as $item ) {
			if ( 'missing_asset' === $item['code'] && false !== strpos( $item['message'], 'ok.png' ) ) {
				++$count_ok;
			}
		}
		$this->assertSame( 0, $count_ok, 'Existing allowed assets should not be flagged.' );
	}

	/**
	 * Test that handle rest upload returns markdown link with page context.
	 */
	public function test_handle_rest_upload_returns_markdown_link_with_page_context() {
		$page = $this->content_root . '/guides/welcome.md';
		wp_mkdir_p( dirname( $page ) );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents( $page, "---\ntitle: Welcome\n---\n\n# Welcome\n" );

		$tmp     = $this->make_temp_file( 'upload2.png' );
		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1/editor/media' );
		$request->set_file_params(
			array(
				'file' => array(
					'name'     => 'diagram.png',
					'tmp_name' => $tmp,
					'error'    => UPLOAD_ERR_OK,
					'size'     => (int) filesize( $tmp ),
				),
			)
		);
		$request->set_param( 'slug', 'guides/welcome' );

		$result = NV_oOS_Docs_Hub_Media::handle_rest_upload( $request );
		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'assets/diagram.png', $result['relative_path'] );
		$this->assertSame( '../assets/diagram.png', $result['relative_link'] );
		$this->assertSame( '![diagram](../assets/diagram.png)', $result['markdown'] );

		$empty = new WP_REST_Request( 'POST', '/nvoos-docs/v1/editor/media' );
		$error = NV_oOS_Docs_Hub_Media::handle_rest_upload( $empty );
		$this->assertWPError( $error );
		$this->assertSame( 'missing_file', $error->get_error_code() );

		$oversize = new WP_REST_Request( 'POST', '/nvoos-docs/v1/editor/media' );
		$oversize->set_file_params(
			array(
				'file' => array(
					'name'     => 'big.png',
					'tmp_name' => $tmp,
					'error'    => UPLOAD_ERR_INI_SIZE,
				),
			)
		);
		$too_large = NV_oOS_Docs_Hub_Media::handle_rest_upload( $oversize );
		$this->assertWPError( $too_large );
		$this->assertSame( 'too_large', $too_large->get_error_code() );
	}

	/**
	 * Test that relative link helper.
	 */
	public function test_relative_link_helper() {
		$this->assertSame( 'assets/a.png', NV_oOS_Docs_Hub_Media::relative_link( 'readme.md', 'assets/a.png' ) );
		$this->assertSame( 'images/a.png', NV_oOS_Docs_Hub_Media::relative_link( 'guides/setup.md', 'guides/images/a.png' ) );
		$this->assertSame( '../assets/a.png', NV_oOS_Docs_Hub_Media::relative_link( 'guides/setup.md', 'assets/a.png' ) );
	}
}
