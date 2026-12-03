<?php
/**
 * Tests for `WP_MCP_AI_Eval_LangSmith_Client`.
 *
 * @package WP_MCP_AI
 */

/**
 * Class Test_WP_MCP_AI_Eval_LangSmith_Client.
 */
class Test_WP_MCP_AI_Eval_LangSmith_Client extends WP_UnitTestCase {

	/**
	 * Captured requests.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $requests = array();

	/**
	 * Reset captured requests.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->requests = array();
	}

	/**
	 * Remove the HTTP mock.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );

		parent::tearDown();
	}

	/**
	 * A dataset is matched by exact name, not by the first result.
	 */
	public function test_find_dataset_matches_exact_name() {
		$this->mock_response(
			array(
				array(
					'id'   => 'id-1',
					'name' => 'support-agent/golden-old',
				),
				array(
					'id'   => 'id-2',
					'name' => 'support-agent/golden',
				),
			)
		);

		$dataset = ( new WP_MCP_AI_Eval_LangSmith_Client( 'secret-key' ) )->find_dataset( 'support-agent/golden' );

		$this->assertIsArray( $dataset );
		$this->assertSame( 'id-2', $dataset['id'] );
	}

	/**
	 * A missing dataset returns null.
	 */
	public function test_find_dataset_returns_null_when_absent() {
		$this->mock_response( array() );

		$this->assertNull( ( new WP_MCP_AI_Eval_LangSmith_Client( 'secret-key' ) )->find_dataset( 'nope' ) );
	}

	/**
	 * The examples request carries the key, dataset id, paging, and splits.
	 */
	public function test_examples_sends_the_expected_request() {
		$this->mock_response( array() );

		( new WP_MCP_AI_Eval_LangSmith_Client( 'secret-key' ) )->examples(
			'dataset-uuid',
			'2026-12-01T00:00:00Z',
			array( 'train', 'dev' ),
			50,
			100
		);

		$this->assertCount( 1, $this->requests );

		$request = $this->requests[0];

		$this->assertStringContainsString( '/api/v1/examples?', $request['url'] );
		$this->assertStringContainsString( 'dataset_id=dataset-uuid', $request['url'] );
		$this->assertStringContainsString( 'limit=50', $request['url'] );
		$this->assertStringContainsString( 'offset=100', $request['url'] );
		$this->assertStringContainsString( 'as_of=2026-12-01T00%3A00%3A00Z', $request['url'] );
		$this->assertStringContainsString( 'splits=train&splits=dev', $request['url'] );
		$this->assertSame( 'secret-key', $request['args']['headers']['X-Api-Key'] );
	}

	/**
	 * A non-2xx response raises without echoing the key.
	 */
	public function test_a_non_200_response_throws() {
		$this->mock_response( array( 'detail' => 'unauthorized' ), 401 );

		$this->expectException( \RuntimeException::class );

		( new WP_MCP_AI_Eval_LangSmith_Client( 'secret-key' ) )->examples( 'dataset-uuid' );
	}

	/**
	 * A non-JSON body raises.
	 */
	public function test_a_non_json_body_throws() {
		$this->mock_response_raw( 'not json' );

		$this->expectException( \RuntimeException::class );

		( new WP_MCP_AI_Eval_LangSmith_Client( 'secret-key' ) )->examples( 'dataset-uuid' );
	}

	/**
	 * An empty key is refused.
	 */
	public function test_an_empty_key_is_refused() {
		$this->expectException( \InvalidArgumentException::class );

		new WP_MCP_AI_Eval_LangSmith_Client( '' );
	}

	/**
	 * Register a JSON response mock.
	 *
	 * @param array<mixed> $body Response body.
	 * @param int          $code Status code.
	 * @return void
	 */
	private function mock_response( array $body, $code = 200 ) {
		$this->mock_response_raw( (string) wp_json_encode( $body ), $code );
	}

	/**
	 * Register a raw response mock.
	 *
	 * @param string $body Response body.
	 * @param int    $code Status code.
	 * @return void
	 */
	private function mock_response_raw( $body, $code = 200 ) {
		$requests = &$this->requests;

		add_filter(
			'pre_http_request',
			static function ( $pre, $args, $url ) use ( $body, $code, &$requests ) {
				$requests[] = array(
					'url'  => $url,
					'args' => $args,
				);

				return array(
					'headers'  => array(),
					'body'     => $body,
					'response' => array(
						'code'    => $code,
						'message' => 200 === $code ? 'OK' : 'Error',
					),
					'cookies'  => array(),
					'filename' => null,
				);
			},
			10,
			3
		);
	}
}
