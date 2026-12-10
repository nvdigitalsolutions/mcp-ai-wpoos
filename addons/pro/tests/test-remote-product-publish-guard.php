<?php
/**
 * Tests for the remote product publish guard.
 *
 * Enforces the catalogue publish rule: products may only be published when
 * complete (SKU, price, category, featured image) and explicitly confirmed.
 *
 * @package WP_MCP_AI_Pro
 */

require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-remote-site-manager.php';
require_once WP_MCP_AI_PRO_PATH . 'includes/tools/remote-connections/class-wp-mcp-ai-tool-remote-wp-connection.php';

/**
 * Remote product publish guard tests.
 */
class Test_Remote_Product_Publish_Guard extends WP_UnitTestCase {

	/**
	 * Tool under test.
	 *
	 * @var WP_MCP_AI_Tool_Remote_WP_Connection
	 */
	protected $tool;

	/**
	 * Captured HTTP requests.
	 *
	 * @var array
	 */
	protected $requests = array();

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		add_filter( 'wp_mcp_ai_cache_enabled', '__return_false' );

		$this->requests = array();
		$this->tool     = new WP_MCP_AI_Tool_Remote_WP_Connection();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_all_filters( 'pre_http_request' );
		remove_all_filters( 'wp_mcp_ai_cache_enabled' );
		parent::tearDown();
	}

	/**
	 * Build a connection array with product write access.
	 *
	 * @param string $suffix Unique suffix so request caches never collide.
	 * @return array
	 */
	protected function connection( $suffix = '' ) {
		return array(
			'id'                 => 'test-publish-guard' . $suffix,
			'name'               => 'Test Site',
			'url'                => 'https://example.com/',
			'has_woocommerce'    => true,
			'auth_type'          => 'none',
			'wc_resource_access' => array(
				'products' => array( 'read', 'create', 'update' ),
			),
		);
	}

	/**
	 * Invoke a protected tool method.
	 *
	 * @param string $method     Method name.
	 * @param array  $connection Connection.
	 * @param array  $arguments  Arguments.
	 * @return mixed
	 */
	protected function invoke( $method, $connection, $arguments ) {
		$reflection = new ReflectionMethod( WP_MCP_AI_Tool_Remote_WP_Connection::class, $method );
		$reflection->setAccessible( true );

		return $reflection->invoke( $this->tool, $connection, $arguments );
	}

	/**
	 * Invoke the pure publish-state validator.
	 *
	 * @param mixed      $product    Remote product payload.
	 * @param array      $changes    Pending changes.
	 * @param array|null $variations Variation payloads.
	 * @return true|WP_Error
	 */
	protected function validate( $product, $changes = array(), $variations = null ) {
		$reflection = new ReflectionMethod( WP_MCP_AI_Tool_Remote_WP_Connection::class, 'validate_product_publish_state' );
		$reflection->setAccessible( true );

		return $reflection->invoke( $this->tool, $product, $changes, $variations );
	}

	/**
	 * Fake a successful remote response and capture the request.
	 *
	 * @param array $payload Response body.
	 * @return void
	 */
	protected function fake_http( $payload ) {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( $payload ) {
				$this->requests[] = array(
					'method' => isset( $args['method'] ) ? $args['method'] : 'GET',
					'url'    => $url,
					'args'   => $args,
				);

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $payload ),
					'response' => array(
						'code'    => 200,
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
	 * Fake a sequence of remote responses, one per request.
	 *
	 * A WP_Error entry short-circuits the request with that error, which is how
	 * an unreadable variations endpoint is simulated.
	 *
	 * @param array $responses Response bodies (or WP_Error) in request order.
	 * @return void
	 */
	protected function fake_http_sequence( $responses ) {
		$queue = $responses;

		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$queue ) {
				$this->requests[] = array(
					'method' => isset( $args['method'] ) ? $args['method'] : 'GET',
					'url'    => $url,
					'args'   => $args,
				);

				$next = array_shift( $queue );

				if ( $next instanceof WP_Error ) {
					return $next;
				}

				return array(
					'headers'  => array(),
					'body'     => wp_json_encode( $next ),
					'response' => array(
						'code'    => 200,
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
	 * A complete simple product payload.
	 *
	 * @return array
	 */
	protected function complete_product() {
		return array(
			'id'            => 501,
			'type'          => 'simple',
			'sku'           => 'NN-001',
			'price'         => '15840',
			'regular_price' => '15840',
			'categories'    => array(
				array(
					'id'   => 2084,
					'name' => 'Nora Norway',
				),
			),
			'images'        => array( array( 'id' => 9001 ) ),
			'status'        => 'draft',
		);
	}

	/**
	 * Complete simple product passes.
	 */
	public function test_complete_simple_product_is_publishable() {
		$this->assertTrue( $this->validate( $this->complete_product() ) );
	}

	/**
	 * Missing SKU blocks publish.
	 */
	public function test_missing_sku_is_blocked() {
		$product        = $this->complete_product();
		$product['sku'] = '';
		$result         = $this->validate( $product );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_product_incomplete', $result->get_error_code() );
		$this->assertStringContainsString( 'a SKU', $result->get_error_message() );
	}

	/**
	 * Missing price blocks publish for simple products.
	 */
	public function test_missing_price_is_blocked() {
		$product                  = $this->complete_product();
		$product['regular_price'] = '';
		$product['price']         = '';
		$result                   = $this->validate( $product );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a price', $result->get_error_message() );
	}

	/**
	 * Zero price is allowed (free gifts).
	 */
	public function test_zero_price_is_allowed() {
		$product                  = $this->complete_product();
		$product['regular_price'] = '0';
		$product['price']         = '0';

		$this->assertTrue( $this->validate( $product ) );
	}

	/**
	 * Missing category blocks publish.
	 */
	public function test_missing_category_is_blocked() {
		$product               = $this->complete_product();
		$product['categories'] = array();

		$result = $this->validate( $product );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a product category', $result->get_error_message() );
	}

	/**
	 * Missing featured image blocks publish.
	 */
	public function test_missing_image_is_blocked() {
		$product           = $this->complete_product();
		$product['images'] = array();

		$result = $this->validate( $product );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a featured image', $result->get_error_message() );
	}

	/**
	 * Variable products price their variations, so the parent may omit a price.
	 */
	public function test_variable_product_may_omit_parent_price() {
		$product                  = $this->complete_product();
		$product['type']          = 'variable';
		$product['regular_price'] = '';
		$product['price']         = '';

		$this->assertTrue( $this->validate( $product ) );
	}

	/**
	 * A complete variable product passes when its variations are supplied.
	 */
	public function test_variable_product_with_complete_variations_is_publishable() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601, 602 );

		$variations = array(
			array(
				'id'            => 601,
				'sku'           => 'NN-601A',
				'regular_price' => '15840',
			),
			array(
				'id'            => 602,
				'sku'           => 'NN-602A',
				'regular_price' => '12000',
			),
		);

		$this->assertTrue( $this->validate( $product, array(), $variations ) );
	}

	/**
	 * A variable product with no variations cannot be published.
	 */
	public function test_variable_product_without_variations_is_blocked() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array();

		$result = $this->validate( $product, array(), array() );

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_product_incomplete', $result->get_error_code() );
		$this->assertStringContainsString( 'at least one variation', $result->get_error_message() );
	}

	/**
	 * An explicitly empty variation list blocks publish even without variation rows.
	 */
	public function test_variable_product_payload_with_empty_variations_is_blocked() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array();

		$result = $this->validate( $product );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'at least one variation', $result->get_error_message() );
	}

	/**
	 * A variation without a SKU blocks the parent from publishing.
	 */
	public function test_variation_missing_sku_is_blocked() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601 );

		$result = $this->validate(
			$product,
			array(),
			array(
				array(
					'id'            => 601,
					'sku'           => '',
					'regular_price' => '15840',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a SKU on variation #601', $result->get_error_message() );
	}

	/**
	 * A variation without a price blocks the parent from publishing.
	 */
	public function test_variation_missing_price_is_blocked() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 602 );

		$result = $this->validate(
			$product,
			array(),
			array(
				array(
					'id'            => 602,
					'sku'           => 'NN-602A',
					'regular_price' => '',
				),
			)
		);

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a price on variation #602', $result->get_error_message() );
	}

	/**
	 * Variation payloads may arrive as objects from the remote site.
	 */
	public function test_variation_objects_are_validated() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601 );

		$variation        = new stdClass();
		$variation->id    = 601;
		$variation->sku   = '';
		$variation->price = '15840';

		$result = $this->validate( $product, array(), array( $variation ) );

		$this->assertWPError( $result );
		$this->assertStringContainsString( 'a SKU on variation #601', $result->get_error_message() );
		$this->assertStringNotContainsString( 'a price on variation #601', $result->get_error_message() );
	}

	/**
	 * Pending changes count towards the final publish state.
	 */
	public function test_pending_changes_can_complete_the_product() {
		$product        = $this->complete_product();
		$product['sku'] = '';

		$this->assertWPError( $this->validate( $product ) );
		$this->assertTrue( $this->validate( $product, array( 'sku' => 'NN-001' ) ) );
	}

	/**
	 * Forces a draft when publish is requested on create_wc_product.
	 */
	public function test_create_wc_product_forces_draft() {
		$this->fake_http(
			array(
				'id'     => 777,
				'name'   => 'Test Necklace',
				'status' => 'draft',
			)
		);

		$result = $this->invoke(
			'create_wc_product',
			$this->connection( '-create' ),
			array(
				'title'  => 'Test Necklace',
				'status' => 'publish',
				'fields' => array(
					'sku'           => 'NN-777',
					'regular_price' => '100',
				),
			)
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'warning', $result );
		$this->assertNotEmpty( $this->requests );

		$body = json_decode( $this->requests[0]['args']['body'], true );
		$this->assertSame( 'POST', $this->requests[0]['method'] );
		$this->assertSame( 'draft', $body['status'] );
	}

	/**
	 * Refuses publish without explicit confirmation and does not touch the remote site.
	 */
	public function test_update_wc_product_refuses_publish_without_confirmation() {
		$this->fake_http( $this->complete_product() );

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-unconfirmed' ),
			array(
				'post_id' => 501,
				'status'  => 'publish',
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_publish_not_confirmed', $result->get_error_code() );
		$this->assertCount( 0, $this->requests );
	}

	/**
	 * A confirmed publish still fails when the remote product is incomplete.
	 */
	public function test_update_wc_product_refuses_publish_when_incomplete() {
		$product           = $this->complete_product();
		$product['images'] = array();

		$this->fake_http( $product );

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-incomplete' ),
			array(
				'post_id'         => 501,
				'status'          => 'publish',
				'confirm_publish' => true,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_product_incomplete', $result->get_error_code() );
		$this->assertStringContainsString( 'a featured image', $result->get_error_message() );

		// Only the verification GET ran; the PUT was never sent.
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'GET', $this->requests[0]['method'] );
	}

	/**
	 * A confirmed, complete product publishes.
	 */
	public function test_update_wc_product_allows_confirmed_complete_publish() {
		$published           = $this->complete_product();
		$published['status'] = 'publish';

		$this->fake_http( $published );

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-allowed' ),
			array(
				'post_id'         => 501,
				'status'          => 'publish',
				'confirm_publish' => true,
			)
		);

		$this->assertIsArray( $result );
		$this->assertArrayHasKey( 'product', $result );

		$this->assertCount( 2, $this->requests );
		$this->assertSame( 'GET', $this->requests[0]['method'] );
		$this->assertSame( 'PUT', $this->requests[1]['method'] );

		$body = json_decode( $this->requests[1]['args']['body'], true );
		$this->assertSame( 'publish', $body['status'] );
	}

	/**
	 * Variable products are verified against their variations before publishing.
	 */
	public function test_update_wc_product_validates_variations_before_publishing() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601, 602 );

		$published           = $product;
		$published['status'] = 'publish';

		$this->fake_http_sequence(
			array(
				$product,
				array(
					array(
						'id'            => 601,
						'sku'           => 'NN-601A',
						'regular_price' => '15840',
					),
					array(
						'id'            => 602,
						'sku'           => 'NN-602A',
						'regular_price' => '12000',
					),
				),
				$published,
			)
		);

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-variable-ok' ),
			array(
				'post_id'         => 501,
				'status'          => 'publish',
				'confirm_publish' => true,
			)
		);

		$this->assertIsArray( $result );
		$this->assertCount( 3, $this->requests );
		$this->assertStringContainsString( 'variations', $this->requests[1]['url'] );
		$this->assertSame( 'PUT', $this->requests[2]['method'] );
	}

	/**
	 * An incomplete variation blocks the publish and skips the PUT.
	 */
	public function test_update_wc_product_blocks_variable_publish_with_incomplete_variation() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601, 602 );

		$this->fake_http_sequence(
			array(
				$product,
				array(
					array(
						'id'            => 601,
						'sku'           => 'NN-601A',
						'regular_price' => '15840',
					),
					array(
						'id'            => 602,
						'sku'           => 'NN-602A',
						'regular_price' => '',
					),
				),
			)
		);

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-variable-incomplete' ),
			array(
				'post_id'         => 501,
				'status'          => 'publish',
				'confirm_publish' => true,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_product_incomplete', $result->get_error_code() );
		$this->assertStringContainsString( 'a price on variation #602', $result->get_error_message() );

		// Verification GETs only; the PUT was never sent.
		$this->assertCount( 2, $this->requests );
		$this->assertSame( 'GET', $this->requests[1]['method'] );
	}

	/**
	 * An unreadable variations endpoint fails closed rather than publishing blind.
	 */
	public function test_update_wc_product_refuses_publish_when_variations_unreadable() {
		$product               = $this->complete_product();
		$product['type']       = 'variable';
		$product['sku']        = '';
		$product['variations'] = array( 601 );

		$this->fake_http_sequence(
			array(
				$product,
				new WP_Error( 'http_request_failed', 'Variations endpoint unavailable.' ),
				new WP_Error( 'http_request_failed', 'Variations endpoint unavailable.' ),
				new WP_Error( 'http_request_failed', 'Variations endpoint unavailable.' ),
				new WP_Error( 'http_request_failed', 'Variations endpoint unavailable.' ),
			)
		);

		$result = $this->invoke(
			'update_wc_product',
			$this->connection( '-variable-unreadable' ),
			array(
				'post_id'         => 501,
				'status'          => 'publish',
				'confirm_publish' => true,
			)
		);

		$this->assertWPError( $result );
		$this->assertSame( 'wp_mcp_ai_pro_publish_check_failed', $result->get_error_code() );

		foreach ( $this->requests as $request ) {
			$this->assertSame( 'GET', $request['method'] );
		}
	}
}
