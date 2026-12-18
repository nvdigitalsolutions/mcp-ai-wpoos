<?php
/**
 * Tests for the BYO AI assistant provider adapters (0.11.0).
 *
 * All HTTP calls are mocked via `pre_http_request` — no real network access.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

/**
 * Tests for the BYO AI assistant provider adapters (0.11.0).
 */
class Test_Docs_Hub_Assistant_Providers extends WP_UnitTestCase {

	/**
	 * Captured outbound requests.
	 *
	 * @var array<int,array{url:string,args:array}>
	 */
	private $requests = array();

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
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/assistant/interface-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-settings.php',
			'includes/assistant/abstract-nvoos-docs-hub-assistant-provider.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-openai.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-anthropic.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-gemini.php',
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-ollama.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}
		$this->requests = array();
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		$this->requests = array();
		parent::tearDown();
	}

	/**
	 * Mock the next HTTP request.
	 *
	 * @param int|WP_Error $status Response status or transport error.
	 * @param mixed        $body   Body array/string.
	 */
	private function mock_http( $status, $body = array() ) {
		$test = $this;
		add_filter(
			'pre_http_request',
			static function ( $preempt, $args, $url ) use ( $test, $status, $body ) {
				$test->record_request( $url, $args );
				if ( is_wp_error( $status ) ) {
					return $status;
				}
				return array(
					'headers'  => array(),
					'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
					'response' => array(
						'code'    => (int) $status,
						'message' => 'OK',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}

	/**
	 * Record a request captured by the mock.
	 *
	 * @param string $url  URL.
	 * @param array  $args Request args.
	 */
	public function record_request( $url, $args ) {
		$this->requests[] = array(
			'url'  => $url,
			'args' => $args,
		);
	}

	/**
	 * Messages.
	 */
	private function messages() {
		return array(
			array(
				'role'    => 'system',
				'content' => 'System prompt',
			),
			array(
				'role'    => 'user',
				'content' => 'Question?',
			),
		);
	}

	/**
	 * Test that openai compat request and parse.
	 */
	public function test_openai_compat_request_and_parse() {
		$this->mock_http(
			200,
			array(
				'model'   => 'gpt-test',
				'choices' => array( array( 'message' => array( 'content' => 'Answer [1]' ) ) ),
				'usage'   => array(
					'prompt_tokens'     => 12,
					'completion_tokens' => 5,
				),
			)
		);

		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI(
			array(
				'api_key'    => 'sk-test-key',
				'model'      => 'gpt-test',
				'timeout'    => 25,
				'max_tokens' => 700,
			)
		);
		$result   = $provider->complete( $this->messages(), array( 'max_tokens' => 500 ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'Answer [1]', $result['text'] );
		$this->assertSame( 'gpt-test', $result['model'] );
		$this->assertSame(
			array(
				'prompt_tokens'     => 12,
				'completion_tokens' => 5,
			),
			$result['usage']
		);

		$this->assertCount( 1, $this->requests );
		$req = $this->requests[0];
		$this->assertSame( 'https://api.openai.com/v1/chat/completions', $req['url'] );
		$this->assertSame( 'Bearer sk-test-key', $req['args']['headers']['Authorization'] );
		$this->assertSame( 25, $req['args']['timeout'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertSame( 'gpt-test', $body['model'] );
		$this->assertSame( 500, $body['max_tokens'] );
		$this->assertSame( 0.2, $body['temperature'] );
		$this->assertCount( 2, $body['messages'] );
	}

	/**
	 * Test that openai compat missing key is rejected without http.
	 */
	public function test_openai_compat_missing_key_is_rejected_without_http() {
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI( array( 'api_key' => '' ) );
		$result   = $provider->complete( $this->messages() );
		$this->assertWPError( $result );
		$this->assertSame( 'assistant_missing_key', $result->get_error_code() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * Test that openai compat loopback base allowed and insecure remote rejected.
	 */
	public function test_openai_compat_loopback_base_allowed_and_insecure_remote_rejected() {
		$this->mock_http( 200, array( 'choices' => array( array( 'message' => array( 'content' => 'ok' ) ) ) ) );
		$local  = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI(
			array(
				'api_key'  => 'sk-x',
				'base_url' => 'http://127.0.0.1:1234/v1',
			)
		);
		$result = $local->complete( $this->messages() );
		$this->assertIsArray( $result );
		$this->assertSame( 'http://127.0.0.1:1234/v1/chat/completions', $this->requests[0]['url'] );

		$insecure = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI(
			array(
				'api_key'  => 'sk-x',
				'base_url' => 'http://api.example.com/v1',
			)
		);
		$bad      = $insecure->complete( $this->messages() );
		$this->assertWPError( $bad );
		$this->assertSame( 'assistant_insecure_endpoint', $bad->get_error_code() );
	}

	/**
	 * Test that anthropic request and parse.
	 */
	public function test_anthropic_request_and_parse() {
		$this->mock_http(
			200,
			array(
				'model'   => 'claude-test',
				'content' => array(
					array(
						'type' => 'text',
						'text' => 'Part one',
					),
					array(
						'type' => 'text',
						'text' => 'Part two [1]',
					),
				),
				'usage'   => array(
					'input_tokens'  => 20,
					'output_tokens' => 9,
				),
			)
		);

		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_Anthropic(
			array(
				'api_key' => 'sk-ant-key',
				'model'   => 'claude-test',
			)
		);
		$result   = $provider->complete( $this->messages() );

		$this->assertIsArray( $result );
		$this->assertSame( "Part one\n\nPart two [1]", $result['text'] );
		$this->assertSame(
			array(
				'prompt_tokens'     => 20,
				'completion_tokens' => 9,
			),
			$result['usage']
		);

		$req = $this->requests[0];
		$this->assertSame( 'https://api.anthropic.com/v1/messages', $req['url'] );
		$this->assertSame( 'sk-ant-key', $req['args']['headers']['x-api-key'] );
		$this->assertSame( '2023-06-01', $req['args']['headers']['anthropic-version'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertSame( 'System prompt', $body['system'] );
		$this->assertSame( 'claude-test', $body['model'] );
		$this->assertCount( 1, $body['messages'] );
		$this->assertSame( 'user', $body['messages'][0]['role'] );
	}

	/**
	 * Test that gemini request and parse uses header key.
	 */
	public function test_gemini_request_and_parse_uses_header_key() {
		$this->mock_http(
			200,
			array(
				'modelVersion'  => 'gemini-test',
				'candidates'    => array(
					array( 'content' => array( 'parts' => array( array( 'text' => 'Gem ' ), array( 'text' => 'answer [1]' ) ) ) ),
				),
				'usageMetadata' => array(
					'promptTokenCount'     => 15,
					'candidatesTokenCount' => 6,
				),
			)
		);

		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_Gemini(
			array(
				'api_key' => 'AIza-secret',
				'model'   => 'gemini-test',
			)
		);
		$result   = $provider->complete( $this->messages() );

		$this->assertIsArray( $result );
		$this->assertSame( 'Gem answer [1]', $result['text'] );
		$this->assertSame(
			array(
				'prompt_tokens'     => 15,
				'completion_tokens' => 6,
			),
			$result['usage']
		);

		$req = $this->requests[0];
		$this->assertStringContainsString( '/models/gemini-test:generateContent', $req['url'] );
		$this->assertStringNotContainsString( 'AIza-secret', $req['url'] );
		$this->assertSame( 'AIza-secret', $req['args']['headers']['x-goog-api-key'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertSame( 'System prompt', $body['systemInstruction']['parts'][0]['text'] );
		$this->assertSame( 'user', $body['contents'][0]['role'] );
	}

	/**
	 * Test that ollama request and parse.
	 */
	public function test_ollama_request_and_parse() {
		$this->mock_http(
			200,
			array(
				'model'             => 'llama-test',
				'message'           => array(
					'role'    => 'assistant',
					'content' => 'Local answer [1]',
				),
				'prompt_eval_count' => 10,
				'eval_count'        => 4,
			)
		);

		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_Ollama( array( 'model' => 'llama-test' ) );
		$result   = $provider->complete( $this->messages() );

		$this->assertIsArray( $result );
		$this->assertSame( 'Local answer [1]', $result['text'] );
		$this->assertSame(
			array(
				'prompt_tokens'     => 10,
				'completion_tokens' => 4,
			),
			$result['usage']
		);

		$req = $this->requests[0];
		$this->assertSame( 'http://127.0.0.1:11434/api/chat', $req['url'] );
		$this->assertArrayNotHasKey( 'Authorization', $req['args']['headers'] );
		$body = json_decode( $req['args']['body'], true );
		$this->assertFalse( $body['stream'] );
		$this->assertSame( 700, $body['options']['num_predict'] );

		// Remote plain-HTTP Ollama is rejected.
		$bad = new NV_oOS_Docs_Hub_Assistant_Provider_Ollama( array( 'base_url' => 'http://ollama.example.com' ) );
		$err = $bad->complete( $this->messages() );
		$this->assertWPError( $err );
		$this->assertSame( 'assistant_insecure_endpoint', $err->get_error_code() );
	}

	/**
	 * Test that http error mapping and no key leak.
	 */
	public function test_http_error_mapping_and_no_key_leak() {
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI( array( 'api_key' => 'sk-very-secret' ) );

		$this->mock_http( 401, array( 'error' => array( 'message' => 'Incorrect API key provided: sk-very-secret' ) ) );
		$auth = $provider->complete( $this->messages() );
		$this->assertWPError( $auth );
		$this->assertSame( 'assistant_auth', $auth->get_error_code() );
		$this->assertStringNotContainsString( 'sk-very-secret', $auth->get_error_message() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 429, array( 'error' => array( 'message' => 'rate limit' ) ) );
		$limited = $provider->complete( $this->messages() );
		$this->assertWPError( $limited );
		$this->assertSame( 'assistant_rate_limited', $limited->get_error_code() );
		$data = $limited->get_error_data();
		$this->assertSame( 429, $data['status'] );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 500, 'oops' );
		$down = $provider->complete( $this->messages() );
		$this->assertSame( 'assistant_unavailable', $down->get_error_code() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( 200, 'not-json{' );
		$malformed = $provider->complete( $this->messages() );
		$this->assertSame( 'assistant_malformed', $malformed->get_error_code() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out after 30000 milliseconds' ) );
		$timeout = $provider->complete( $this->messages() );
		$this->assertSame( 'assistant_timeout', $timeout->get_error_code() );

		remove_all_filters( 'pre_http_request' );
		$this->mock_http( new WP_Error( 'http_request_failed', 'Could not resolve host' ) );
		$unreachable = $provider->complete( $this->messages() );
		$this->assertSame( 'assistant_unreachable', $unreachable->get_error_code() );
	}

	/**
	 * Test that response size cap.
	 */
	public function test_response_size_cap() {
		$this->mock_http(
			200,
			array( 'choices' => array( array( 'message' => array( 'content' => str_repeat( 'x', 300000 ) ) ) ) )
		);
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI( array( 'api_key' => 'sk-x' ) );
		$result   = $provider->complete( $this->messages() );
		$this->assertWPError( $result );
		$this->assertSame( 'assistant_response_too_large', $result->get_error_code() );
	}

	/**
	 * Test that empty answer is malformed.
	 */
	public function test_empty_answer_is_malformed() {
		$this->mock_http( 200, array( 'choices' => array( array( 'message' => array( 'content' => '' ) ) ) ) );
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_OpenAI( array( 'api_key' => 'sk-x' ) );
		$result   = $provider->complete( $this->messages() );
		$this->assertWPError( $result );
		$this->assertSame( 'assistant_malformed', $result->get_error_code() );
	}
}
