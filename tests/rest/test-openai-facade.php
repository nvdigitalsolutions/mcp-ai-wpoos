<?php
/**
 * Tests for the OpenAI-compatible REST facade (Proposal 190, F0b).
 *
 * Exercises `/mcp-ai/v1/openai/v1/models` and `/chat/completions` through the
 * WordPress REST server: assistant-credential auth, the shared request parser,
 * the raw dispatcher, response normalisation, the SSE replay, and the OpenAI
 * error envelope.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

use Nvoos\Core\Application\OpenAi\OpenAiChatRequest;

/**
 * Test case for the OpenAI facade controller.
 */
class Test_REST_OpenAI_Facade extends WP_UnitTestCase {

	/**
	 * Admin user ID.
	 *
	 * @var int
	 */
	protected $admin_id;

	/**
	 * Assistant post ID.
	 *
	 * @var int
	 */
	protected $assistant_id;

	/**
	 * Assistant credential token.
	 *
	 * @var string
	 */
	protected $token;

	/**
	 * Captures the arguments the dispatcher hands to the router.
	 *
	 * @var ArrayObject<int, array<string, mixed>>
	 */
	protected $recorder;

	/**
	 * Set up the REST server, an assistant, and a credential.
	 */
	public function setUp(): void {
		parent::setUp();

		global $wp_rest_server;
		$wp_rest_server = new WP_REST_Server();
		do_action( 'rest_api_init' );

		$this->admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );

		$this->assistant_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Assistant_CPT::POST_TYPE,
				'post_title'  => 'OpenAI Facade Assistant',
				'post_status' => 'publish',
			)
		);

		wp_set_current_user( $this->admin_id );
		$issued = WP_MCP_AI_Credentials::issue_credential( $this->assistant_id, $this->admin_id );
		wp_set_current_user( 0 );

		$this->assertArrayHasKey( 'token', $issued );
		$this->token = $issued['token'];

		$this->recorder = new \ArrayObject();
	}

	/**
	 * Tear down the REST server.
	 */
	public function tearDown(): void {
		global $wp_rest_server;
		$wp_rest_server = null;
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * `/models` rejects an unauthenticated request.
	 */
	public function test_models_requires_authentication() {
		$this->register_facade( $this->response_fixture() );

		$response = rest_do_request( new WP_REST_Request( 'GET', '/mcp-ai/v1/openai/v1/models' ) );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * A permission error becomes the OpenAI envelope during real serving.
	 */
	public function test_permission_error_maps_to_the_openai_envelope() {
		$controller = new WP_MCP_AI_REST_OpenAI_Controller( null, null, $this->fake_router( $this->response_fixture() ) );
		$request    = new WP_REST_Request( 'GET', '/mcp-ai/v1/openai/v1/models' );

		$error = $controller->permissions_check( $request );

		$this->assertWPError( $error );
		$this->assertSame( 401, $error->get_error_data()['status'] );

		$mapped = $controller->map_dispatch_error( $error, null, $request );

		$this->assertSame( 401, $mapped->get_status() );
		$this->assertSame( 'authentication_error', $mapped->get_data()['error']['type'] );
		$this->assertSame( 'rest_not_authenticated', $mapped->get_data()['error']['code'] );
	}

	/**
	 * Guest tokens cannot spend provider budget on the facade.
	 */
	public function test_models_rejects_a_guest_token() {
		$this->register_facade( $this->response_fixture() );

		$request = new WP_REST_Request( 'GET', '/mcp-ai/v1/openai/v1/models' );
		$request->set_header( 'X-WP-MCP-AI-Guest', 'guest-token' );

		$response = rest_do_request( $request );

		$this->assertSame( 401, $response->get_status() );
	}

	/**
	 * `/models` lists the router's models with the OpenAI id scheme.
	 */
	public function test_models_lists_raw_models() {
		$this->register_facade( $this->response_fixture() );

		$response = rest_do_request( $this->authorised_request( 'GET', '/mcp-ai/v1/openai/v1/models' ) );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'list', $data['object'] );
		$this->assertSame( 'nvoos/openai/gpt-4.1', $data['data'][0]['id'] );
		$this->assertSame( 'openai', $data['data'][0]['owned_by'] );
	}

	/**
	 * Raw mode forwards tools and returns the provider's tool calls.
	 */
	public function test_chat_forwards_tools_and_returns_tool_calls() {
		$this->register_facade( $this->response_fixture() );

		$body           = $this->request_fixture();
		$body['stream'] = false;
		unset( $body['stream_options'] );

		$response = rest_do_request( $this->json_request( '/mcp-ai/v1/openai/v1/chat/completions', $body ) );

		$this->assertSame( 200, $response->get_status() );

		$data = $response->get_data();
		$this->assertSame( 'chat.completion', $data['object'] );
		$this->assertSame( 'nvoos/openai/gpt-4.1', $data['model'] );
		$this->assertSame( 'get_weather', $data['choices'][0]['message']['tool_calls'][0]['function']['name'] );
		$this->assertSame( 'tool_calls', $data['choices'][0]['finish_reason'] );
		$this->assertSame( 138, $data['usage']['total_tokens'] );

		$recorded = $this->recorder->offsetGet( 0 );
		$this->assertSame( 'openai', $recorded['options']['provider'] );
		$this->assertSame( 'gpt-4.1', $recorded['options']['model'] );
		$this->assertSame( 'get_weather', $recorded['options']['tools'][0]['function']['name'] );
		$this->assertSame( 'auto', $recorded['options']['tool_choice'] );
		$this->assertSame( 200, $recorded['options']['max_tokens'] );
		$this->assertSame( 2, count( $recorded['messages'] ) );
	}

	/**
	 * An unknown provider is a 404 in the OpenAI error shape.
	 */
	public function test_chat_returns_404_for_an_unknown_provider() {
		$this->register_facade( $this->response_fixture() );

		$body           = $this->request_fixture();
		$body['model']  = 'nvoos/nope/x';
		$body['stream'] = false;

		$response = rest_do_request( $this->json_request( '/mcp-ai/v1/openai/v1/chat/completions', $body ) );

		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'model_not_found', $response->get_data()['error']['code'] );
		$this->assertSame( 'not_found_error', $response->get_data()['error']['type'] );
	}

	/**
	 * Assistant mode is parsed but deferred to F3.
	 */
	public function test_chat_reports_assistant_mode_unavailable() {
		$this->register_facade( $this->response_fixture() );

		$body           = $this->request_fixture();
		$body['model']  = 'nvoos/assistant/' . $this->assistant_id;
		$body['stream'] = false;

		$response = rest_do_request( $this->json_request( '/mcp-ai/v1/openai/v1/chat/completions', $body ) );

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'assistant_mode_unavailable', $response->get_data()['error']['code'] );
	}

	/**
	 * A missing model is a 400 invalid_request_error.
	 */
	public function test_chat_rejects_a_body_without_a_model() {
		$this->register_facade( $this->response_fixture() );

		$response = rest_do_request(
			$this->json_request(
				'/mcp-ai/v1/openai/v1/chat/completions',
				array(
					'messages' => array(
						array(
							'role'    => 'user',
							'content' => 'ping',
						),
					),
				)
			)
		);

		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'invalid_request_error', $response->get_data()['error']['type'] );
	}

	/**
	 * `stream=true` returns an SSE descriptor that the serve hook streams.
	 */
	public function test_stream_returns_a_live_stream_descriptor() {
		$this->register_facade( $this->response_fixture() );

		$response = rest_do_request(
			$this->json_request( '/mcp-ai/v1/openai/v1/chat/completions', $this->request_fixture() )
		);

		$this->assertSame( 200, $response->get_status() );

		$headers = $response->get_headers();
		$this->assertStringStartsWith( 'text/event-stream', $headers['Content-Type'] );

		$data = $response->get_data();
		$this->assertIsArray( $data );
		$this->assertArrayHasKey( '__nvoos_stream', $data );
		$this->assertInstanceOf( OpenAiChatRequest::class, $data['__nvoos_stream'] );
		$this->assertSame( 'nvoos/openai/gpt-4.1', $data['__nvoos_stream']->model );

		// Validation only: the provider call happens in the serve hook.
		$this->assertCount( 0, $this->recorder );
	}

	/**
	 * The serve filter emits SSE bodies verbatim and leaves JSON alone.
	 */
	public function test_serve_event_stream_only_intercepts_sse() {
		$controller = new WP_MCP_AI_REST_OpenAI_Controller( null, null, $this->fake_router( $this->response_fixture() ) );

		$request = new WP_REST_Request( 'POST', '/mcp-ai/v1/openai/v1/chat/completions' );

		$sse = new WP_REST_Response( "data: [DONE]\n\n", 200 );
		$sse->header( 'Content-Type', 'text/event-stream; charset=UTF-8' );

		ob_start();
		$served = $controller->serve_event_stream( false, $sse, $request, null );
		$output = ob_get_clean();

		$this->assertTrue( $served );
		$this->assertSame( "data: [DONE]\n\n", $output );

		$json   = new WP_REST_Response( array( 'ok' => true ), 200 );
		$served = $controller->serve_event_stream( false, $json, $request, null );

		$this->assertFalse( $served );
	}

	/**
	 * Register the controller with a fake router.
	 *
	 * @param array<string, mixed> $response Provider response the router returns.
	 */
	private function register_facade( $response ) {
		$controller = new WP_MCP_AI_REST_OpenAI_Controller( null, null, $this->fake_router( $response ) );
		$controller->register_routes();
	}

	/**
	 * Build a router double that records chat() calls.
	 *
	 * @param array<string, mixed> $response Provider response.
	 * @return Nvoos\Core\Application\Provider\ProviderRouter
	 */
	private function fake_router( $response ) {
		$settings = new \Nvoos\WordPress\Adapter\SettingsStore();
		$errors   = new \Nvoos\WordPress\Adapter\ErrorFactory();
		$recorder = $this->recorder;

		return new class(
			$settings,
			$errors,
			$response,
			$recorder
		) extends \Nvoos\Core\Application\Provider\ProviderRouter {

			/**
			 * Constructor.
			 *
			 * @param \Nvoos\WordPress\Adapter\SettingsStore $settings Settings store.
			 * @param \Nvoos\WordPress\Adapter\ErrorFactory  $errors   Error factory.
			 * @param mixed                                  $response Provider response.
			 * @param \ArrayObject                           $recorder Recorder.
			 */
			public function __construct(
				\Nvoos\WordPress\Adapter\SettingsStore $settings,
				\Nvoos\WordPress\Adapter\ErrorFactory $errors,
				private mixed $response,
				private \ArrayObject $recorder,
			) {
				parent::__construct( $settings, $errors );
			}

			/**
			 * Only `openai` is configured in the double.
			 *
			 * @param string $slug Provider slug.
			 * @return bool
			 */
			public function has( string $slug ): bool {
				return 'openai' === $slug;
			}

			/**
			 * One model for the catalogue.
			 *
			 * @return array<string, string[]>
			 */
			public function listAllModels(): array {
				return array( 'openai' => array( 'gpt-4.1' ) );
			}

			/**
			 * Record the call and return the canned response.
			 *
			 * @param array<int, array<string, mixed>> $messages        Messages.
			 * @param array<string, mixed>             $options         Options.
			 * @param array<string, mixed>             $assistant_config Assistant config.
			 * @return mixed
			 */
			public function chat( array $messages, array $options = array(), array $assistant_config = array() ): mixed { // phpcs:ignore VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable -- Interface signature.
				$this->recorder->append(
					array(
						'messages' => $messages,
						'options'  => $options,
					)
				);

				return $this->response;
			}
		};
	}

	/**
	 * Build an authorised request object.
	 *
	 * @param string $method HTTP method.
	 * @param string $route  Route.
	 * @return WP_REST_Request
	 */
	private function authorised_request( $method, $route ) {
		$request = new WP_REST_Request( $method, $route );
		$request->set_header( 'Authorization', 'Bearer ' . $this->token );

		return $request;
	}

	/**
	 * Build an authorised JSON POST request.
	 *
	 * @param string               $route Route.
	 * @param array<string, mixed> $body  JSON body.
	 * @return WP_REST_Request
	 */
	private function json_request( $route, $body ) {
		$request = $this->authorised_request( 'POST', $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );

		return $request;
	}

	/**
	 * Load the shared request fixture.
	 *
	 * @return array<string, mixed>
	 */
	private function request_fixture() {
		return $this->load_fixture( 'request-raw-with-tools.json' );
	}

	/**
	 * Load the shared tool-call response fixture.
	 *
	 * @return array<string, mixed>
	 */
	private function response_fixture() {
		return $this->load_fixture( 'response-tool-calls.json' );
	}

	/**
	 * Load one JSON fixture from `lib/core`.
	 *
	 * @param string $name Fixture file name.
	 * @return array<string, mixed>
	 */
	private function load_fixture( $name ) {
		$path = dirname( __DIR__, 2 ) . '/lib/core/tests/fixtures/openai/' . $name;

		$this->assertFileExists( $path );

		$decoded = json_decode( (string) file_get_contents( $path ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixture.

		$this->assertIsArray( $decoded );

		return $decoded;
	}
}
