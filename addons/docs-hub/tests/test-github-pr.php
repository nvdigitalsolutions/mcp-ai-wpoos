<?php
/**
 * Tests for the optional GitHub PR authoring mode (0.13.0).
 *
 * All HTTP calls are mocked via `pre_http_request` — no real network access.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.13.0
 */

/**
 * Tests for the optional GitHub PR authoring mode (0.13.0).
 */
class Test_Docs_Hub_GitHub_PR extends WP_UnitTestCase {

	const BASE_SHA   = '1111111111111111111111111111111111111111';
	const COMMIT_SHA = '2222222222222222222222222222222222222222';

	/**
	 * Temporary uploads directory for the test.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Seeded cached page file path.
	 *
	 * @var string
	 */
	private $cache_file;

	/**
	 * Captured outbound requests.
	 *
	 * @var array<int,array>
	 */
	private $requests = array();

	/**
	 * Queued mocked HTTP responses.
	 *
	 * @var array<int,mixed>
	 */
	private $http_queue = array();

	/**
	 * Captured HTTP request headers.
	 *
	 * @var array<string,mixed>
	 */
	private $http_headers = array();

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.13.0' );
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
			'includes/class-nvoos-docs-hub-github-pr.php',
		) as $file ) {
			require_once $base . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-github-pr-' . uniqid();
		wp_mkdir_p( $this->test_uploads . '/nvoos-docs-hub/remote' );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		// Clear the cache BEFORE seeding the remote cache file — clear() also
		// removes uploads/nvoos-docs-hub/remote/*.md.
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->cache_file = $this->test_uploads . '/nvoos-docs-hub/remote/abc123.md';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- test fixture.
		file_put_contents(
			$this->cache_file,
			"---\ntitle: Remote Guide\ndescription: Imported guide\ntype: how-to\n---\n\n# Remote Guide\n\nOriginal body.\n"
		);

		$cache = new NV_oOS_Docs_Hub_Cache();
		$cache->set_manifest(
			array(
				'schema'   => 2,
				'slug_map' => array(
					'remote-guide' => array(
						'title'         => 'Remote Guide',
						'source'        => 'remote',
						'relative_path' => 'docs/guide.md',
						'path'          => $this->cache_file,
						'status'        => 'published',
						'type'          => 'how-to',
						'remote_url'    => 'https://github.com/acme/widgets/blob/' . self::BASE_SHA . '/docs/guide.md',
						'repo_owner'    => 'acme',
						'repo_name'     => 'widgets',
						'repo_ref'      => self::BASE_SHA,
						'repo_path'     => 'docs/guide.md',
					),
				),
			)
		);

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'github_pr_mode_enabled' => true,
					'remote_repos'           => array(
						array(
							'owner'          => 'acme',
							'repo'           => 'widgets',
							'ref'            => 'HEAD',
							'label'          => 'Widgets',
							'path'           => '',
							'token'          => '',
							'selection_mode' => 'all',
							'selected_paths' => array(),
							'excluded_paths' => array(),
						),
					),
				)
			)
		);
		update_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION, 'ghp_test_secret_token_1234', false );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );

		$this->requests     = array();
		$this->http_queue   = array();
		$this->http_headers = array();
		$this->install_http_mock();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		delete_option( NV_oOS_Docs_Hub_Edit_Log::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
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
	 * Install http mock.
	 */
	private function install_http_mock() {
		$test = $this;
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( $test ) {
				$test->record_http_request( $url, $args );
				if ( empty( $test->http_queue ) ) {
					return new WP_Error( 'no_more_mocks', 'Unexpected HTTP request: ' . $url );
				}
				$next = array_shift( $test->http_queue );
				if ( is_wp_error( $next ) ) {
					return $next;
				}
				return $next;
			},
			10,
			3
		);
	}

	/**
	 * Record a captured HTTP request.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request args.
	 */
	public function record_http_request( $url, $args ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
	}

	/**
	 * Response.
	 *
	 * @param mixed $status Parameter.
	 * @param mixed $body Parameter.
	 * @param mixed $headers Parameter.
	 */
	private function response( $status, $body = array(), $headers = array() ) {
		return array(
			'headers'  => $headers,
			'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
			'response' => array(
				'code'    => (int) $status,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	/**
	 * Push.
	 *
	 * @param mixed $status Parameter.
	 * @param mixed $body Parameter.
	 * @param mixed $headers Parameter.
	 */
	private function push( $status, $body = array(), $headers = array() ) {
		$this->http_queue[] = $this->response( $status, $body, $headers );
	}

	/**
	 * Push standard flow.
	 *
	 * @param mixed $base_branch Parameter.
	 * @param mixed $branch_candidate_ok Parameter.
	 */
	private function push_standard_flow( $base_branch = 'main', $branch_candidate_ok = false ) {
		$this->push( 200, array( 'default_branch' => 'main' ) );
		if ( $branch_candidate_ok ) {
			$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		}
		$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		$this->push( 201, array( 'ref' => 'refs/heads/nvoos-docs-test' ) );
		$this->push(
			200,
			array(
				'sha'  => 'file-sha-123',
				'type' => 'file',
				'path' => 'docs/guide.md',
			)
		);
		$this->push(
			200,
			array(
				'commit'  => array( 'sha' => self::COMMIT_SHA ),
				'content' => array( 'sha' => 'new-file-sha' ),
			)
		);
		$this->push(
			201,
			array(
				'html_url' => 'https://github.com/acme/widgets/pull/42',
				'number'   => 42,
			)
		);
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
	 * Test that defaults are off and not available.
	 */
	public function test_defaults_are_off_and_not_available() {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		$settings = NV_oOS_Docs_Hub_Plugin::get_settings();
		$this->assertFalse( $settings['github_pr_mode_enabled'] );
		$this->assertFalse( NV_oOS_Docs_Hub_GitHub_PR::is_enabled() );
		$this->assertFalse( NV_oOS_Docs_Hub_GitHub_PR::is_available() );
		$this->assertFalse( NV_oOS_Docs_Hub_GitHub_PR::has_token() );
		$this->assertSame( 'none', NV_oOS_Docs_Hub_GitHub_PR::get_token_source() );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::get_token() );
	}

	/**
	 * Test that sanitize fields saves preserves and clears token.
	 */
	public function test_sanitize_fields_saves_preserves_and_clears_token() {
		NV_oOS_Docs_Hub_GitHub_PR::clear_token();

		$out = NV_oOS_Docs_Hub_GitHub_PR::sanitize_fields(
			array(
				'github_pr_mode_enabled' => '1',
				'github_write_token'     => '  ghp_new-secret-abcd9999  ',
			)
		);
		$this->assertTrue( $out['github_pr_mode_enabled'] );
		$this->assertArrayNotHasKey( 'github_write_token', $out );
		$this->assertSame( 'ghp_new-secret-abcd9999', get_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION ) );
		$this->assertSame( 'ghp_new-secret-abcd9999', NV_oOS_Docs_Hub_GitHub_PR::get_token() );
		$this->assertSame( 'option', NV_oOS_Docs_Hub_GitHub_PR::get_token_source() );
		$this->assertSame( '••••9999', NV_oOS_Docs_Hub_GitHub_PR::mask_token( 'ghp_new-secret-abcd9999' ) );
		$this->assertSame( '••••', NV_oOS_Docs_Hub_GitHub_PR::mask_token( 'abc' ) );

		// Empty input preserves the existing token.
		$keep = NV_oOS_Docs_Hub_GitHub_PR::sanitize_fields(
			array(
				'github_pr_mode_enabled' => '1',
				'github_write_token'     => '',
			)
		);
		$this->assertTrue( $keep['github_pr_mode_enabled'] );
		$this->assertSame( 'ghp_new-secret-abcd9999', get_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION ) );

		// Clear checkbox removes it and the toggle can be switched off.
		$cleared = NV_oOS_Docs_Hub_GitHub_PR::sanitize_fields(
			array(
				'github_write_token_clear' => '1',
			)
		);
		$this->assertFalse( $cleared['github_pr_mode_enabled'] );
		$this->assertFalse( get_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::get_token() );
	}

	/**
	 * Test that sanitize token strips control chars and truncates.
	 */
	public function test_sanitize_token_strips_control_chars_and_truncates() {
		$this->assertSame( 'ghp_abc123', NV_oOS_Docs_Hub_GitHub_PR::sanitize_token( " ghp_abc\r\n123\t" ) );
		$long = NV_oOS_Docs_Hub_GitHub_PR::sanitize_token( str_repeat( 'a', 900 ) );
		$this->assertSame( NV_oOS_Docs_Hub_GitHub_PR::MAX_TOKEN_LENGTH, strlen( $long ) );
	}

	/**
	 * Test that repo path and branch helpers validate inputs.
	 */
	public function test_sanitize_repo_path_and_branch_helpers() {
		$this->assertSame( 'docs/guide.md', NV_oOS_Docs_Hub_GitHub_PR::sanitize_repo_path( '/docs/guide.md' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::sanitize_repo_path( '../etc/passwd' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::sanitize_repo_path( 'docs//guide.md' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::sanitize_repo_path( 'docs/guide.md?a=1' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::sanitize_repo_path( '' ) );

		$branch = NV_oOS_Docs_Hub_GitHub_PR::branch_name_for( 'Guides/Getting Started!!' );
		$this->assertStringStartsWith( 'nvoos-docs-guides-getting-started-', $branch );
		$this->assertMatchesRegularExpression( '/^[a-z0-9\-]+$/', $branch );

		$this->assertSame( 'nvoos-docs-fix', NV_oOS_Docs_Hub_GitHub_PR::sanitize_branch_name( '  Nvoos-Docs-Fix ' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::sanitize_branch_name( 'bad ref' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::sanitize_branch_name( 'a..b' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::sanitize_branch_name( 'refs/heads/x' ) );
		$this->assertSame( '', NV_oOS_Docs_Hub_GitHub_PR::sanitize_branch_name( 'trailing/' ) );

		$this->assertTrue( NV_oOS_Docs_Hub_GitHub_PR::validate_api_url( 'https://api.github.com/repos/acme/widgets' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::validate_api_url( 'http://api.github.com/repos/acme/widgets' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::validate_api_url( 'https://evil.example/repos/acme/widgets' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::validate_api_url( 'https://user:pass@api.github.com/x' ) );
		$this->assertWPError( NV_oOS_Docs_Hub_GitHub_PR::validate_api_url( 'https://api.github.com:8443/x' ) );
	}

	/**
	 * Test that remote meta falls back to remote url for old manifests.
	 */
	public function test_remote_meta_falls_back_to_remote_url_for_old_manifests() {
		$meta = NV_oOS_Docs_Hub_GitHub_PR::remote_meta(
			array(
				'source'     => 'remote',
				'remote_url' => 'https://github.com/acme/widgets/blob/' . self::BASE_SHA . '/docs/nested/guide.md',
			)
		);
		$this->assertSame( 'acme', $meta['owner'] );
		$this->assertSame( 'widgets', $meta['repo'] );
		$this->assertSame( 'docs/nested/guide.md', $meta['path'] );
	}

	/**
	 * Test that list and read remote pages from manifest.
	 */
	public function test_list_and_read_remote_pages_from_manifest() {
		$pages = NV_oOS_Docs_Hub_GitHub_PR::list_pages();
		$this->assertCount( 1, $pages );
		$this->assertSame( 'remote-guide', $pages[0]['slug'] );
		$this->assertTrue( $pages[0]['propose'] );
		$this->assertFalse( $pages[0]['editable'] );
		$this->assertSame( 'acme', $pages[0]['remote']['owner'] );
		$this->assertSame( 'widgets', $pages[0]['remote']['repo'] );
		$this->assertSame( 'docs/guide.md', $pages[0]['remote']['path'] );

		$page = NV_oOS_Docs_Hub_GitHub_PR::read_for_edit( 'remote-guide' );
		$this->assertIsArray( $page );
		$this->assertSame( 'remote', $page['source'] );
		$this->assertSame( 'remote', $page['source'] );
		$this->assertStringContainsString( '# Remote Guide', $page['content'] );
		$this->assertStringNotContainsString( 'title: Remote Guide', $page['content'] );
		$this->assertSame( 'Remote Guide', $page['frontmatter']['title'] );
		$this->assertFalse( $page['editable'] );
		$this->assertTrue( $page['propose'] );
		$this->assertSame( 'docs/guide.md', $page['remote']['path'] );

		$missing = NV_oOS_Docs_Hub_GitHub_PR::read_for_edit( 'not-a-remote-page' );
		$this->assertWPError( $missing );
		$this->assertSame( 'not_remote', $missing->get_error_code() );
	}

	/**
	 * Test that propose creates a branch, commits the file and opens a PR.
	 */
	public function test_propose_creates_branch_commits_file_and_opens_pr() {
		$this->push_standard_flow();

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			"# Remote Guide\n\nUpdated body.",
			array(
				'title'       => 'Remote Guide',
				'description' => 'Imported guide',
				'type'        => 'how-to',
				'status'      => 'published',
			),
			array(
				'user_id' => 7,
				'message' => 'Fix typo',
				'branch'  => 'nvoos-docs-test',
			)
		);

		$this->assertIsArray( $result, is_wp_error( $result ) ? $result->get_error_message() : '' );
		$this->assertSame( 'remote-guide', $result['slug'] );
		$this->assertSame( 'acme', $result['owner'] );
		$this->assertSame( 'widgets', $result['repo'] );
		$this->assertSame( 'docs/guide.md', $result['path'] );
		$this->assertSame( 'main', $result['base'] );
		$this->assertSame( 'nvoos-docs-test', $result['branch'] );
		$this->assertSame( 42, $result['pr_number'] );
		$this->assertSame( 'https://github.com/acme/widgets/pull/42', $result['pr_url'] );
		$this->assertSame( self::COMMIT_SHA, $result['commit'] );
		$this->assertStringContainsString( 'Docs: update remote-guide - Fix typo', $result['title'] );

		// Six API calls in order: repo, branch head, create ref, file sha, commit, PR.
		$this->assertCount( 6, $this->requests );
		$this->assertSame( 'GET', $this->requests[0]['args']['method'] );
		$this->assertSame( 'https://api.github.com/repos/acme/widgets', $this->requests[0]['url'] );
		$this->assertSame( 'Bearer ghp_test_secret_token_1234', $this->requests[0]['args']['headers']['Authorization'] );
		$this->assertSame( 0, $this->requests[0]['args']['redirection'] );
		$this->assertSame( array(), $this->requests[0]['args']['cookies'] );

		$this->assertSame( 'GET', $this->requests[1]['args']['method'] );
		$this->assertStringEndsWith( '/git/ref/heads/main', $this->requests[1]['url'] );

		$this->assertSame( 'POST', $this->requests[2]['args']['method'] );
		$this->assertStringEndsWith( '/git/refs', $this->requests[2]['url'] );
		$ref_body = json_decode( $this->requests[2]['args']['body'], true );
		$this->assertSame( 'refs/heads/nvoos-docs-test', $ref_body['ref'] );
		$this->assertSame( self::BASE_SHA, $ref_body['sha'] );

		$this->assertStringEndsWith( '/contents/docs/guide.md?ref=nvoos-docs-test', $this->requests[3]['url'] );

		$this->assertSame( 'PUT', $this->requests[4]['args']['method'] );
		$this->assertStringEndsWith( '/contents/docs/guide.md', $this->requests[4]['url'] );
		$put_body = json_decode( $this->requests[4]['args']['body'], true );
		$expected = NV_oOS_Docs_Hub_Writer::compose(
			"# Remote Guide\n\nUpdated body.",
			array(
				'title'       => 'Remote Guide',
				'description' => 'Imported guide',
				'type'        => 'how-to',
				'status'      => 'published',
			)
		);
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode a mocked API payload in a test.
		$this->assertSame( $expected, base64_decode( $put_body['content'] ) );
		$this->assertSame( 'file-sha-123', $put_body['sha'] );
		$this->assertSame( 'nvoos-docs-test', $put_body['branch'] );
		$this->assertSame( $result['title'], $put_body['message'] );

		$this->assertSame( 'POST', $this->requests[5]['args']['method'] );
		$this->assertStringEndsWith( '/pulls', $this->requests[5]['url'] );
		$pr_body = json_decode( $this->requests[5]['args']['body'], true );
		$this->assertSame( 'nvoos-docs-test', $pr_body['head'] );
		$this->assertSame( 'main', $pr_body['base'] );
		$this->assertStringContainsString( 'Summary: Fix typo', $pr_body['body'] );
		$this->assertStringContainsString( 'not merged automatically', $pr_body['body'] );
	}

	/**
	 * Test that propose uses configured branch when it exists.
	 */
	public function test_propose_uses_configured_branch_when_it_exists() {
		$settings                           = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['remote_repos'][0]['ref'] = 'develop';
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$this->push( 200, array( 'default_branch' => 'main' ) );
		$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		$this->push( 201, array( 'ref' => 'refs/heads/nvoos-docs-test' ) );
		$this->push(
			200,
			array(
				'sha'  => 'file-sha-123',
				'type' => 'file',
			)
		);
		$this->push( 200, array( 'commit' => array( 'sha' => self::COMMIT_SHA ) ) );
		$this->push(
			201,
			array(
				'html_url' => 'https://github.com/acme/widgets/pull/43',
				'number'   => 43,
			)
		);

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			'# Updated',
			array(),
			array( 'branch' => 'nvoos-docs-test' )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'develop', $result['base'] );
		$this->assertStringEndsWith( '/git/ref/heads/develop', $this->requests[1]['url'] );
	}

	/**
	 * Test that propose falls back to default branch when configured branch is missing.
	 */
	public function test_propose_falls_back_to_default_branch_when_configured_branch_is_missing() {
		$settings                           = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['remote_repos'][0]['ref'] = 'release';
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$this->push( 200, array( 'default_branch' => 'main' ) );
		$this->push( 404, array( 'message' => 'Not Found' ) );
		$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		$this->push( 201, array( 'ref' => 'refs/heads/nvoos-docs-test' ) );
		$this->push(
			200,
			array(
				'sha'  => 'file-sha-123',
				'type' => 'file',
			)
		);
		$this->push( 200, array( 'commit' => array( 'sha' => self::COMMIT_SHA ) ) );
		$this->push(
			201,
			array(
				'html_url' => 'https://github.com/acme/widgets/pull/44',
				'number'   => 44,
			)
		);

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			'# Updated',
			array(),
			array( 'branch' => 'nvoos-docs-test' )
		);

		$this->assertIsArray( $result );
		$this->assertSame( 'main', $result['base'] );
		$this->assertCount( 7, $this->requests );
	}

	/**
	 * Test that propose requires enabled setting token and remote page.
	 */
	public function test_propose_requires_enabled_setting_token_and_remote_page() {
		// Disabled setting.
		$settings                           = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['github_pr_mode_enabled'] = false;
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );
		$disabled = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $disabled );
		$this->assertSame( 'pr_disabled', $disabled->get_error_code() );
		$this->assertCount( 0, $this->requests );

		// Enabled but no token.
		$settings['github_pr_mode_enabled'] = true;
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );
		delete_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION );
		$no_token = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $no_token );
		$this->assertSame( 'pr_token_missing', $no_token->get_error_code() );
		$this->assertCount( 0, $this->requests );

		// Restore token; non-remote page and invalid slug are rejected before HTTP.
		update_option( NV_oOS_Docs_Hub_GitHub_PR::TOKEN_OPTION, 'ghp_test_secret_token_1234', false );
		$not_remote = NV_oOS_Docs_Hub_GitHub_PR::propose( 'local-page', '# X', array() );
		$this->assertWPError( $not_remote );
		$this->assertSame( 'not_remote', $not_remote->get_error_code() );
		$bad_slug = NV_oOS_Docs_Hub_GitHub_PR::propose( '../etc', '# X', array() );
		$this->assertWPError( $bad_slug );
		$this->assertSame( 'invalid_slug', $bad_slug->get_error_code() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Test that propose rejects oversized document.
	 */
	public function test_propose_rejects_oversized_document() {
		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			str_repeat( 'a', NV_oOS_Docs_Hub_Writer::MAX_FILE_BYTES + 10 ),
			array()
		);
		$this->assertWPError( $result );
		$this->assertSame( 'too_large', $result->get_error_code() );
		$this->assertSame( 413, $result->get_error_data()['status'] );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Test that propose maps branch exists conflict.
	 */
	public function test_propose_maps_branch_exists_conflict() {
		$this->push( 200, array( 'default_branch' => 'main' ) );
		$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		$this->push( 422, array( 'message' => 'Reference already exists' ) );

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			'# X',
			array(),
			array( 'branch' => 'nvoos-docs-test' )
		);
		$this->assertWPError( $result );
		$this->assertSame( 'branch_exists', $result->get_error_code() );
		$this->assertSame( 409, $result->get_error_data()['status'] );
		$this->assertCount( 3, $this->requests );
	}

	/**
	 * Test that propose maps auth rate limit and forbidden errors.
	 */
	public function test_propose_maps_auth_rate_limit_and_forbidden_errors() {
		// 401 → github_auth; any echoed token is redacted.
		$this->push( 401, array( 'message' => 'Bad credentials for ghp_test_secret_token_1234' ) );
		$auth = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $auth );
		$this->assertSame( 'github_auth', $auth->get_error_code() );
		$this->assertSame( 403, $auth->get_error_data()['status'] );
		$this->assertStringNotContainsString( 'ghp_test_secret_token_1234', $auth->get_error_message() );
		$this->assertStringNotContainsString( 'ghp_test_secret_token_1234', $auth->get_error_data()['provider_message'] );
		$this->assertStringContainsString( '[redacted]', $auth->get_error_data()['provider_message'] );

		// 403 with exhausted quota → github_rate_limited (429) with retry_after.
		$this->requests   = array();
		$this->http_queue = array();
		$this->push(
			403,
			array( 'message' => 'API rate limit exceeded' ),
			array(
				'x-ratelimit-remaining' => '0',
				'x-ratelimit-reset'     => (string) ( time() + 120 ),
			)
		);
		$limited = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $limited );
		$this->assertSame( 'github_rate_limited', $limited->get_error_code() );
		$this->assertSame( 429, $limited->get_error_data()['status'] );
		$this->assertGreaterThan( 0, $limited->get_error_data()['retry_after'] );
		$this->assertLessThanOrEqual( 120, $limited->get_error_data()['retry_after'] );

		// 403 without rate limit → github_forbidden (missing scope).
		$this->requests   = array();
		$this->http_queue = array();
		$this->push( 403, array( 'message' => 'Resource not accessible by personal access token' ) );
		$forbidden = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $forbidden );
		$this->assertSame( 'github_forbidden', $forbidden->get_error_code() );
		$this->assertSame( 403, $forbidden->get_error_data()['status'] );
	}

	/**
	 * Test that propose maps file not found after branch creation.
	 */
	public function test_propose_maps_file_not_found_after_branch_creation() {
		$this->push( 200, array( 'default_branch' => 'main' ) );
		$this->push( 200, array( 'object' => array( 'sha' => self::BASE_SHA ) ) );
		$this->push( 201, array( 'ref' => 'refs/heads/nvoos-docs-test' ) );
		$this->push( 404, array( 'message' => 'Not Found' ) );

		$result = NV_oOS_Docs_Hub_GitHub_PR::propose(
			'remote-guide',
			'# X',
			array(),
			array( 'branch' => 'nvoos-docs-test' )
		);
		$this->assertWPError( $result );
		$this->assertSame( 'file_not_found', $result->get_error_code() );
		$this->assertSame( 404, $result->get_error_data()['status'] );
		$this->assertSame( 'nvoos-docs-test', $result->get_error_data()['branch'] );
	}

	/**
	 * Test that propose maps transport malformed and server errors.
	 */
	public function test_propose_maps_transport_malformed_and_server_errors() {
		// Timeout transport error.
		$this->http_queue[] = new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' );
		$timeout            = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $timeout );
		$this->assertSame( 'github_timeout', $timeout->get_error_code() );
		$this->assertSame( 503, $timeout->get_error_data()['status'] );

		// Generic unreachable transport error.
		$this->http_queue[] = new WP_Error( 'http_request_failed', 'Could not resolve host' );
		$unreachable        = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $unreachable );
		$this->assertSame( 'github_unreachable', $unreachable->get_error_code() );

		// Invalid JSON on a 200 response.
		$this->http_queue[] = $this->response( 200, 'not-json{' );
		$malformed          = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $malformed );
		$this->assertSame( 'github_malformed', $malformed->get_error_code() );

		// Server error.
		$this->http_queue[] = $this->response( 500, array( 'message' => 'oops' ) );
		$unavailable        = NV_oOS_Docs_Hub_GitHub_PR::propose( 'remote-guide', '# X', array() );
		$this->assertWPError( $unavailable );
		$this->assertSame( 'github_unavailable', $unavailable->get_error_code() );
		$this->assertSame( 503, $unavailable->get_error_data()['status'] );
	}

	/**
	 * Test that build http args keeps token in authorization header only.
	 */
	public function test_build_http_args_keeps_token_in_authorization_header_only() {
		$pr   = new class() extends NV_oOS_Docs_Hub_GitHub_PR {
			/**
			 * Expose args.
			 *
			 * @param mixed $method Parameter.
			 * @param mixed $body Parameter.
			 */
			public function expose_args( $method, $body = null ) {
				return $this->build_http_args( $method, $body );
			}
		};
		$args = $pr->expose_args( 'post', array( 'hello' => 'world' ) );

		$this->assertSame( 'POST', $args['method'] );
		$this->assertSame( 'Bearer ghp_test_secret_token_1234', $args['headers']['Authorization'] );
		$this->assertSame( 'application/json', $args['headers']['Content-Type'] );
		$this->assertSame( 'application/vnd.github+json', $args['headers']['Accept'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( array(), $args['cookies'] );
		$this->assertSame( NV_oOS_Docs_Hub_GitHub_PR::HTTP_TIMEOUT, $args['timeout'] );
		$this->assertSame( NV_oOS_Docs_Hub_GitHub_PR::MAX_RESPONSE_BYTES, $args['limit_response_size'] );
		$this->assertStringNotContainsString( 'ghp_test_secret_token_1234', $args['body'] );
		$this->assertSame( array( 'hello' => 'world' ), json_decode( $args['body'], true ) );
	}

	/**
	 * Test that find repo config matches owner and repo case insensitively.
	 */
	public function test_find_repo_config_matches_owner_and_repo_case_insensitively() {
		$match = NV_oOS_Docs_Hub_GitHub_PR::find_repo_config( 'ACME', 'Widgets' );
		$this->assertSame( 'acme', $match['owner'] );
		$none = NV_oOS_Docs_Hub_GitHub_PR::find_repo_config( 'other', 'widgets' );
		$this->assertSame( array(), $none );
	}
}
