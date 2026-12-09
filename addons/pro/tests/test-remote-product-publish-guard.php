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
	 * @param mixed $product Remote product payload.
	 * @param array $changes Pending changes.
	 * @return true|WP_Error
	 */
	protected function validate( $product, $changes = array() ) {
		$reflection = new ReflectionMethod( WP_MCP_AI_Tool_Remote_WP_Connection::class, 'validate_product_publish_state' );
		$reflection->setAccessible( true );

		return $reflection->invoke( $this->tool, $product, $changes );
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
}
