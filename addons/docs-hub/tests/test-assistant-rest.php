<?php
/**
 * Tests for the assistant REST endpoints (ask / test / feedback) — 0.11.0.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 *
 * phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Test fixture provider shares this test case file.
 */

if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
	define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
}
require_once NVOOS_DOCS_HUB_PATH . 'includes/assistant/interface-nvoos-docs-hub-assistant-provider.php';

/**
 * Mock assistant provider for the tests.
 */
class Test_Docs_Hub_Assistant_REST_Mock_Provider implements NV_oOS_Docs_Hub_Assistant_Provider {

	/**
	 * Mock provider identifier.
	 *
	 * @var string
	 */
	public $id = 'mock';

	/**
	 * Mock provider model.
	 *
	 * @var string
	 */
	public $model = 'mock-model';

	/**
	 * Recorded completion calls.
	 *
	 * @var array
	 */
	public $calls = array();

	/**
	 * Canned provider response or error.
	 *
	 * @var array|WP_Error
	 */
	public $response;

	/**
	 * Constructor.
	 *
	 * @param mixed $response Parameter.
	 */
	public function __construct( $response ) {
		$this->response = $response;
	}

	/**
	 * Get the id.
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get the model.
	 */
	public function get_model() {
		return $this->model;
	}

	/**
	 * Complete.
	 *
	 * @param array $messages Parameter.
	 * @param array $options Parameter.
	 */
	public function complete( array $messages, array $options = array() ) {
		$this->calls[] = array(
			'messages' => $messages,
			'options'  => $options,
		);
		return $this->response;
	}
}

/**
 * Tests for the assistant REST endpoints (ask / test / feedback) — 0.11.0.
 */
class Test_Docs_Hub_Assistant_REST extends WP_UnitTestCase {

	/**
	 * REST server instance.
	 *
	 * @var WP_REST_Server
	 */
	protected $server;

	/**
	 * Temporary uploads directory for the test.
	 *
	 * @var string
	 */
	private $test_uploads;

	/**
	 * Mock provider instance.
	 *
	 * @var Test_Docs_Hub_Assistant_REST_Mock_Provider|null
	 */
	private $mock;

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.11.0' );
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
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-search.php',
			'includes/class-nvoos-docs-hub-feedback.php',
			'includes/class-nvoos-docs-hub-events-installer.php',
			'includes/class-nvoos-docs-hub-events.php',
			'includes/class-nvoos-docs-hub-rate-limiter.php',
			'includes/assistant/interface-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-settings.php',
			'includes/assistant/abstract-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-openai.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-anthropic.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-gemini.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-ollama.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-nvoos.php',
			'includes/assistant/class-nvoos-docs-hub-assistant.php',
			'includes/rest/class-nvoos-docs-hub-rest.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		$this->test_uploads = sys_get_temp_dir() . '/nvoos-dh-assistant-rest-' . uniqid();
		wp_mkdir_p( $this->test_uploads );
		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		wp_set_current_user( 0 );
		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'public_access'               => true,
					'assistant_mode'              => 'byok',
					'assistant_provider'          => 'openai_compat',
					'assistant_model'             => 'mock-model',
					'assistant_max_tokens'        => 700,
					'assistant_daily_request_cap' => 0,
					'analytics_enabled'           => true,
					'feedback_enabled'            => true,
					'feedback_types'              => array( 'page' ),
				)
			)
		);
		NV_oOS_Docs_Hub_Assistant_Settings::save_api_key( 'sk-rest-test-1234' );

		NV_oOS_Docs_Hub_Events_Installer::install();
		$this->clean_tables();
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		delete_transient( NV_oOS_Docs_Hub_Assistant::DAILY_TRANSIENT_PREFIX . gmdate( 'Ymd' ) );
		( new NV_oOS_Docs_Hub_Cache() )->clear();

		$this->seed();
		$this->mock = $this->use_provider(
			array(
				'text'  => 'Run the deploy command [1].',
				'model' => 'mock-model',
				'usage' => array( 'completion_tokens' => 6 ),
			)
		);

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		$this->server   = $wp_rest_server;
		do_action( 'rest_api_init', $wp_rest_server );
		NV_oOS_Docs_Hub_REST::register_routes();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'nvoos_docs_hub_assistant_provider' );
		remove_all_filters( 'nvoos_docs_hub_assistant_rate_limit' );
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		delete_option( NV_oOS_Docs_Hub_Assistant_Settings::KEY_OPTION );
		delete_transient( NV_oOS_Docs_Hub_Assistant::DAILY_TRANSIENT_PREFIX . gmdate( 'Ymd' ) );
		NV_oOS_Docs_Hub_Rate_Limiter::reset_all();
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		$this->clean_tables();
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
	 * Clean tables.
	 */
	private function clean_tables() {
		global $wpdb;
		if ( ! class_exists( 'NV_oOS_Docs_Hub_Events_Installer' ) ) {
			return;
		}
		foreach ( NV_oOS_Docs_Hub_Events_Installer::tables() as $table ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$wpdb->query( "DELETE FROM {$table}" );
		}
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
			if ( is_dir( $path ) ) {
				$this->remove_directory( $path );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Test fixture cleanup.
				unlink( $path );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Test fixture cleanup.
		rmdir( $dir );
	}

	/**
	 * Seed.
	 */
	private function seed() {
		$cache = new NV_oOS_Docs_Hub_Cache();
		$docs  = array(
			array(
				'slug'        => 'deploy-guide',
				'title'       => 'Deploying the Plugin',
				'description' => 'How to deploy to production.',
				'source'      => 'base',
				'plugin_name' => 'Core',
				'type'        => 'how-to',
				'tags'        => array( 'ops' ),
				'keywords'    => array( 'deploy' ),
				'boost'       => 1.0,
				'chunks'      => array(
					array(
						'text'   => 'Run the deploy command to publish the plugin.',
						'anchor' => 'run',
					),
				),
			),
			array(
				'slug'        => 'install-guide',
				'title'       => 'Install Guide',
				'description' => 'Install the docs hub.',
				'source'      => 'uploads',
				'plugin_name' => 'Core',
				'type'        => 'tutorial',
				'tags'        => array(),
				'keywords'    => array(),
				'boost'       => 1.0,
				'chunks'      => array(
					array(
						'text'   => 'Install the docs hub from the plugins screen.',
						'anchor' => 'install',
					),
				),
			),
		);

		$slug_map = array();
		foreach ( $docs as $doc ) {
			$slug_map[ $doc['slug'] ] = array(
				'slug'     => $doc['slug'],
				'title'    => $doc['title'],
				'source'   => $doc['source'],
				'status'   => 'published',
				'audience' => array(),
			);
		}

		$cache->set_manifest(
			array(
				'schema'        => 2,
				'cache_version' => 'cv-rest-1',
				'built_at'      => time(),
				'tree'          => array(),
				'slug_map'      => $slug_map,
				'total_pages'   => count( $slug_map ),
				'broken_links'  => array(),
			)
		);
		$cache->set_search_bundle( NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs, array( 'cache_version' => 'cv-rest-1' ) ) );
	}

	/**
	 * Use provider.
	 *
	 * @param mixed $response Parameter.
	 */
	private function use_provider( $response ) {
		$mock = new Test_Docs_Hub_Assistant_REST_Mock_Provider( $response );
		add_filter(
			'nvoos_docs_hub_assistant_provider',
			static function () use ( $mock ) {
				return $mock;
			}
		);
		return $mock;
	}

	/**
	 * Request.
	 *
	 * @param mixed $route Parameter.
	 * @param mixed $params Parameter.
	 * @param mixed $method Parameter.
	 */
	private function request( $route, $params = array(), $method = 'POST' ) {
		$request = new WP_REST_Request( $method, '/nvoos-docs/v1' . $route );
		$request->set_header( 'content-type', 'application/json' );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}
		return $this->server->dispatch( $request );
	}

	/**
	 * Test that ask returns answer and citations with no store.
	 */
	public function test_ask_returns_answer_and_citations_with_no_store() {
		$response = $this->request(
			'/assistant/ask',
			array(
				'question' => 'How do I deploy the plugin?',
				'page'     => 'deploy-guide',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'no-store', (string) $response->get_headers()['Cache-Control'] );

		$data = $response->get_data();
		$this->assertSame( 'Run the deploy command [1].', $data['answer'] );
		$this->assertFalse( $data['no_answer'] );
		$this->assertCount( 1, $data['citations'] );
		$this->assertSame( 'deploy-guide', $data['citations'][0]['slug'] );
		$this->assertArrayHasKey( 'support', $data );
		$this->assertArrayNotHasKey( 'api_key', $data );

		$body = wp_json_encode( $data );
		$this->assertStringNotContainsString( 'sk-rest-test-1234', $body );
	}

	/**
	 * Test that ask disabled when mode off.
	 */
	public function test_ask_disabled_when_mode_off() {
		$settings                   = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['assistant_mode'] = 'off';
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$response = $this->request( '/assistant/ask', array( 'question' => 'How do I deploy?' ) );
		$this->assertSame( 404, $response->get_status() );
	}

	/**
	 * Test that ask validation errors.
	 */
	public function test_ask_validation_errors() {
		$missing = $this->request( '/assistant/ask', array() );
		$this->assertSame( 400, $missing->get_status() );

		$short = $this->request( '/assistant/ask', array( 'question' => 'x' ) );
		$this->assertSame( 400, $short->get_status() );

		$long = $this->request( '/assistant/ask', array( 'question' => str_repeat( 'a', 2001 ) ) );
		$this->assertSame( 400, $long->get_status() );

		$selection = $this->request(
			'/assistant/ask',
			array(
				'question'  => 'How do I deploy?',
				'selection' => str_repeat( 'b', 1501 ),
			)
		);
		$this->assertSame( 400, $selection->get_status() );

		$bad_page = $this->request(
			'/assistant/ask',
			array(
				'question' => 'How do I deploy?',
				'page'     => 'Bad Slug!',
			)
		);
		$this->assertSame( 400, $bad_page->get_status() );

		// Oversized body: valid question + huge history payload (> 32 KB).
		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1/assistant/ask' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'question' => 'How do I deploy?',
					'history'  => array(
						array(
							'role'    => 'user',
							'content' => str_repeat( 'h', 40000 ),
						),
					),
				)
			)
		);
		$large = $this->server->dispatch( $request );
		$this->assertSame( 413, $large->get_status() );
	}

	/**
	 * Test that ask rate limit returns 429 with retry after.
	 */
	public function test_ask_rate_limit_returns_429_with_retry_after() {
		add_filter(
			'nvoos_docs_hub_assistant_rate_limit',
			static function () {
				return array(
					'allowed'     => false,
					'retry_after' => 45,
					'limit'       => 20,
					'remaining'   => 0,
				);
			}
		);
		$response = $this->request( '/assistant/ask', array( 'question' => 'How do I deploy?' ) );
		$this->assertSame( 429, $response->get_status() );
		$headers = $response->get_headers();
		$this->assertSame( '45', (string) $headers['Retry-After'] );
		$this->assertStringContainsString( 'no-store', (string) $headers['Cache-Control'] );
	}

	/**
	 * Test that ask provider error mapped.
	 */
	public function test_ask_provider_error_mapped() {
		remove_all_filters( 'nvoos_docs_hub_assistant_provider' );
		$this->use_provider( new WP_Error( 'assistant_auth', 'The AI provider rejected the API key. Check the assistant API key in the settings.', array( 'status' => 503 ) ) );
		$response = $this->request( '/assistant/ask', array( 'question' => 'How do I deploy?' ) );
		$this->assertSame( 503, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 'assistant_auth', $data['code'] );
	}

	/**
	 * Test that ask history trimmed and validated.
	 */
	public function test_ask_history_trimmed_and_validated() {
		$history = array();
		for ( $i = 0; $i < 3; $i++ ) {
			$history[] = array(
				'role'    => 'user',
				'content' => "Question {$i}",
			);
			$history[] = array(
				'role'    => 'assistant',
				'content' => "Answer {$i}",
			);
		}
		$history[] = array(
			'role'    => 'system',
			'content' => 'Injected role',
		);
		$history[] = array(
			'role'    => 'user',
			'content' => str_repeat( 'z', 1500 ),
		);

		$before   = count( $this->mock->calls );
		$response = $this->request(
			'/assistant/ask',
			array(
				'question' => 'How do I deploy the plugin?',
				'history'  => $history,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertCount( $before + 1, $this->mock->calls );

		$messages = $this->mock->calls[ $before ]['messages'];
		// system + at most 6 history messages + current user message.
		$this->assertLessThanOrEqual( 8, count( $messages ) );
		$this->assertSame( 'system', $messages[0]['role'] );
		foreach ( array_slice( $messages, 1, -1 ) as $entry ) {
			$this->assertContains( $entry['role'], array( 'user', 'assistant' ) );
			$this->assertLessThanOrEqual( 1200, strlen( $entry['content'] ) );
		}
		$this->assertStringNotContainsString( 'Injected role', wp_json_encode( $messages ) );
	}

	/**
	 * Test that assistant test endpoint requires admin and nonce.
	 */
	public function test_assistant_test_endpoint_requires_admin_and_nonce() {
		$response = $this->request( '/assistant/test', array() );
		$this->assertSame( 403, $response->get_status() );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$no_nonce = $this->request( '/assistant/test', array() );
		$this->assertSame( 403, $no_nonce->get_status() );

		// The connectivity probe builds a real BYOK provider; mock the HTTP call.
		add_filter(
			'pre_http_request',
			static function () {
				return array(
					'headers'  => array(),
					'body'     => wp_json_encode(
						array(
							'model'   => 'mock-model',
							'choices' => array(
								array(
									'message' => array(
										'role'    => 'assistant',
										'content' => 'pong',
									),
								),
							),
						)
					),
					'response' => array(
						'code'    => 200,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			}
		);

		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1/assistant/test' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$ok = $this->server->dispatch( $request );
		remove_all_filters( 'pre_http_request' );
		$this->assertSame( 200, $ok->get_status() );
		$data = $ok->get_data();
		$this->assertTrue( $data['ok'] );
		$this->assertSame( 'openai_compat', $data['provider'] );
		$this->assertSame( 'mock-model', $data['model'] );
		$this->assertIsInt( $data['latency_ms'] );
		$this->assertStringNotContainsString( 'sk-rest-test-1234', wp_json_encode( $data ) );
	}

	/**
	 * Test that assistant test reports missing key.
	 */
	public function test_assistant_test_reports_missing_key() {
		NV_oOS_Docs_Hub_Assistant_Settings::clear_api_key();
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$request = new WP_REST_Request( 'POST', '/nvoos-docs/v1/assistant/test' );
		$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
		$response = $this->server->dispatch( $request );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertFalse( $data['ok'] );
		$this->assertArrayHasKey( 'error', $data );
	}

	/**
	 * Test that assistant feedback records event and feedback row.
	 */
	public function test_assistant_feedback_records_event_and_feedback_row() {
		global $wpdb;
		$response = $this->request(
			'/assistant/feedback',
			array(
				'rating' => 'up',
				'slug'   => 'deploy-guide',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['recorded'] );
		$this->assertTrue( $data['event'] );
		$this->assertTrue( $data['feedback'] );

		$events = NV_oOS_Docs_Hub_Events_Installer::events_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Fixed plugin table in a test query.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$events} WHERE type = %s ORDER BY id DESC LIMIT 1", 'ai_feedback' ), ARRAY_A );
		$this->assertIsArray( $row );
		$this->assertSame( 1, (int) $row['rating'] );

		$fb = NV_oOS_Docs_Hub_Feedback::query( array( 'kind' => 'ai' ) );
		$this->assertNotEmpty( $fb['items'] );
		$this->assertSame( 'ai', $fb['items'][0]['kind'] );

		$invalid = $this->request( '/assistant/feedback', array( 'rating' => 'meh' ) );
		$this->assertSame( 400, $invalid->get_status() );
	}

	/**
	 * Test that feedback submit accepts ai kind.
	 */
	public function test_feedback_submit_accepts_ai_kind() {
		$response = $this->request(
			'/feedback',
			array(
				'slug'   => 'deploy-guide',
				'kind'   => 'ai',
				'rating' => 'down',
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertTrue( $data['recorded'] );
		$this->assertGreaterThan( 0, $data['id'] );
	}
}
