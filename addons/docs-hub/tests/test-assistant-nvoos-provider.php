<?php
/**
 * Tests for the NV oOS base-plugin assistant adapter (0.11.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.11.0
 */

/**
 * Tests for the NV oOS base-plugin assistant adapter (0.11.0).
 */
class Test_Docs_Hub_Assistant_Nvoos_Provider extends WP_UnitTestCase {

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
			'includes/assistant/class-nvoos-docs-hub-assistant-provider-nvoos.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_assistant_nvoos_available' );
		remove_all_filters( 'nvoos_docs_hub_assistant_nvoos_router' );
		remove_all_filters( 'nvoos_docs_hub_assistant_nvoos_options' );
		parent::tearDown();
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
	 * Test that unavailable when base absent.
	 */
	public function test_unavailable_when_base_absent() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_false' );
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_NVOS( array() );
		$this->assertFalse( NV_oOS_Docs_Hub_Assistant_Provider_NVOS::is_available() );
		$result = $provider->complete( $this->messages() );
		$this->assertWPError( $result );
		$this->assertSame( 'assistant_nvoos_unavailable', $result->get_error_code() );
	}

	/**
	 * Test that mock router success and options.
	 */
	public function test_mock_router_success_and_options() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_true' );
		$captured = array();
		$router   = new class( $captured ) {
			/**
			 * Captured messages and options from the router mock.
			 *
			 * @var array
			 */
			public $captured;
			/**
			 * Constructor.
			 *
			 * @param mixed $captured Parameter.
			 */
			public function __construct( &$captured ) {
				$this->captured = &$captured;
			}
			/**
			 * Build the chat completion.
			 *
			 * @param array $messages Parameter.
			 * @param array $options Parameter.
			 */
			public function create_chat_completion( array $messages, array $options = array() ) {
				$this->captured['messages'] = $messages;
				$this->captured['options']  = $options;
				return array(
					'choices'  => array(
						array(
							'message' => array(
								'role'    => 'assistant',
								'content' => 'Router answer [1]',
							),
						),
					),
					'model'    => 'nv-model',
					'usage'    => array(
						'prompt_tokens'     => 11,
						'completion_tokens' => 7,
					),
					'provider' => 'openai',
				);
			}
		};
		add_filter(
			'nvoos_docs_hub_assistant_nvoos_router',
			static function () use ( $router ) {
				return $router;
			}
		);

		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_NVOS(
			array(
				'model'      => 'override-model',
				'max_tokens' => 500,
			)
		);
		$result   = $provider->complete( $this->messages(), array( 'max_tokens' => 450 ) );

		$this->assertIsArray( $result );
		$this->assertSame( 'Router answer [1]', $result['text'] );
		$this->assertSame( 'nv-model', $result['model'] );
		$this->assertSame(
			array(
				'prompt_tokens'     => 11,
				'completion_tokens' => 7,
			),
			$result['usage']
		);

		$this->assertSame( 'override-model', $captured['options']['model'] );
		$this->assertSame( 450, $captured['options']['max_tokens'] );
		$this->assertSame( 0.2, $captured['options']['temperature'] );
		$this->assertCount( 2, $captured['messages'] );
	}

	/**
	 * Test that router errors are mapped.
	 */
	public function test_router_errors_are_mapped() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_true' );

		$cases = array(
			array( new WP_Error( 'wp_mcp_ai_missing_anthropic_api_key', 'No key' ), 'assistant_not_configured', 503 ),
			array( new WP_Error( 'wp_mcp_ai_rate_limit_exceeded', 'Slow down', array( 'status' => 429 ) ), 'assistant_rate_limited', 429 ),
			array( new WP_Error( 'provider_circuit_open', 'Circuit open', array( 'status' => 503 ) ), 'assistant_unavailable', 503 ),
			array( new WP_Error( 'wp_mcp_ai_api_error', 'Boom', array( 'status' => 401 ) ), 'assistant_auth', 503 ),
			array( new WP_Error( 'something_else', 'Odd' ), 'assistant_provider_error', 503 ),
		);

		foreach ( $cases as $case ) {
			list( $error, $expected_code, $expected_status ) = $case;
			add_filter(
				'nvoos_docs_hub_assistant_nvoos_router',
				static function () use ( $error ) {
					return new class( $error ) {
						/**
						 * Error returned by the router mock.
						 *
						 * @var WP_Error
						 */
						public $error;
						/**
						 * Constructor.
						 *
						 * @param mixed $error Parameter.
						 */
						public function __construct( $error ) {
							// phpcs:ignore PHPCompatibility.FunctionDeclarations.NewClosure.ThisFoundInStatic -- False positive: `$this` is the anonymous class instance, not the enclosing static closure.
							$this->error = $error;
						}
						/**
						 * Build the chat completion.
						 *
						 * @param array $messages Parameter.
						 * @param array $options Parameter.
						 */
						public function create_chat_completion( array $messages, array $options = array() ) {
							// phpcs:ignore PHPCompatibility.FunctionDeclarations.NewClosure.ThisFoundInStatic -- False positive: `$this` is the anonymous class instance, not the enclosing static closure.
							return $this->error;
						}
					};
				}
			);
			$provider = new NV_oOS_Docs_Hub_Assistant_Provider_NVOS( array() );
			$result   = $provider->complete( $this->messages() );
			remove_all_filters( 'nvoos_docs_hub_assistant_nvoos_router' );

			$this->assertWPError( $result );
			$this->assertSame( $expected_code, $result->get_error_code() );
			$data = $result->get_error_data();
			$this->assertSame( $expected_status, $data['status'] );
		}
	}

	/**
	 * Test that router exception is mapped.
	 */
	public function test_router_exception_is_mapped() {
		add_filter( 'nvoos_docs_hub_assistant_nvoos_available', '__return_true' );
		add_filter(
			'nvoos_docs_hub_assistant_nvoos_router',
			static function () {
				return new class() {
					/**
					 * Build the chat completion.
					 *
					 * @param array $messages Parameter.
					 * @param array $options Parameter.
					 * @throws RuntimeException When the router fails.
					 */
					public function create_chat_completion( array $messages, array $options = array() ) {
						throw new RuntimeException( 'kaboom' );
					}
				};
			}
		);
		$provider = new NV_oOS_Docs_Hub_Assistant_Provider_NVOS( array() );
		$result   = $provider->complete( $this->messages() );
		$this->assertWPError( $result );
		$this->assertSame( 'assistant_provider_error', $result->get_error_code() );
	}
}
