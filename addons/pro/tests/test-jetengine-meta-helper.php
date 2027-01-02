<?php
/**
 * Tests for the JetEngine meta helper registration.
 *
 * @package WP_MCP_AI
 */

/**
 * Covers the type-aware register_post_meta() arguments built by the helper.
 */
class Test_JetEngine_Meta_Helper extends WP_UnitTestCase {

	/**
	 * Temporary post type used to exercise meta registration.
	 *
	 * @var string
	 */
	const POST_TYPE = 'mcp_ai_meta_helper';

	/**
	 * Meta keys registered by a test.
	 *
	 * @var string[]
	 */
	private $registered_keys = array();

	/**
	 * Reflection property for the helper's pending meta accumulator.
	 *
	 * @var ReflectionProperty
	 */
	private $pending_meta_property;

	/**
	 * Set up a test post type and load the helper/schema classes.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! class_exists( 'WP_MCP_AI_JetEngine_Meta_Helper' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-jetengine-meta-helper.php';
		}

		if ( ! class_exists( 'WP_MCP_AI_Pro_CPT_Meta_Schema' ) ) {
			require_once WP_MCP_AI_PRO_PATH . 'includes/class-wp-mcp-ai-pro-cpt-meta-schema.php';
		}

		if ( ! post_type_exists( self::POST_TYPE ) ) {
			register_post_type(
				'mcp_ai_meta_helper',
				array(
					'label'    => 'Meta Helper Test',
					'public'   => false,
					'supports' => array( 'title', 'custom-fields' ),
				)
			);
		}

		$this->pending_meta_property = new ReflectionProperty( 'WP_MCP_AI_JetEngine_Meta_Helper', 'pending_meta' );
		$this->pending_meta_property->setAccessible( true );
		$this->pending_meta_property->setValue( null, array() );
		$this->registered_keys = array();
	}

	/**
	 * Remove registered meta keys and the temporary post type.
	 */
	public function tearDown(): void {
		foreach ( $this->registered_keys as $meta_key ) {
			unregister_meta_key( 'post', $meta_key, self::POST_TYPE );
		}

		if ( post_type_exists( self::POST_TYPE ) ) {
			unregister_post_type( self::POST_TYPE );
		}

		$this->pending_meta_property->setValue( null, array() );

		parent::tearDown();
	}

	/**
	 * Register field definitions through the helper's init callback.
	 *
	 * @param array $fields Schema field definitions.
	 */
	private function register_fields( array $fields ) {
		$this->pending_meta_property->setValue( null, array( self::POST_TYPE => $fields ) );
		WP_MCP_AI_JetEngine_Meta_Helper::on_init_register_meta();

		foreach ( $fields as $field ) {
			$this->registered_keys[] = $field['meta_key'];
		}
	}

	/**
	 * Field definitions covering every schema type.
	 *
	 * @return array
	 */
	private function sample_fields() {
		return array(
			array(
				'meta_key' => '_helper_text',
				'label'    => 'Text',
				'type'     => 'string',
			),
			array(
				'meta_key' => '_helper_integer',
				'label'    => 'Integer',
				'type'     => 'integer',
			),
			array(
				'meta_key' => '_helper_number',
				'label'    => 'Number',
				'type'     => 'number',
			),
			array(
				'meta_key' => '_helper_boolean',
				'label'    => 'Boolean',
				'type'     => 'boolean',
			),
			array(
				'meta_key' => '_helper_array',
				'label'    => 'Array',
				'type'     => 'array',
				'items'    => array( 'type' => 'object' ),
			),
			array(
				'meta_key' => '_helper_array_default_items',
				'label'    => 'Array (default items)',
				'type'     => 'array',
			),
			array(
				'meta_key' => '_helper_object',
				'label'    => 'Object',
				'type'     => 'object',
			),
		);
	}

	/**
	 * Every schema type registers with the matching WordPress type, a callable
	 * sanitizer, and a REST schema that register_meta() accepts.
	 */
	public function test_registration_uses_type_matched_sanitizers() {
		$this->register_fields( $this->sample_fields() );

		$registered = get_registered_meta_keys( 'post', self::POST_TYPE );

		$expected_types = array(
			'_helper_text'                => 'string',
			'_helper_integer'             => 'integer',
			'_helper_number'              => 'number',
			'_helper_boolean'             => 'boolean',
			'_helper_array'               => 'array',
			'_helper_array_default_items' => 'array',
			'_helper_object'              => 'object',
		);

		foreach ( $expected_types as $meta_key => $expected_type ) {
			$this->assertArrayHasKey( $meta_key, $registered, $meta_key . ' must be registered' );
			$this->assertSame( $expected_type, $registered[ $meta_key ]['type'], $meta_key . ' must use its schema type' );
			$this->assertTrue( is_callable( $registered[ $meta_key ]['sanitize_callback'] ), $meta_key . ' must have a callable sanitizer' );
		}

		// REST arrays must carry an items schema or register_meta() rejects the key.
		$this->assertSame( 'array', $registered['_helper_array']['show_in_rest']['schema']['type'] );
		$this->assertSame( array( 'type' => 'object' ), $registered['_helper_array']['show_in_rest']['schema']['items'] );
		$this->assertSame( 'array', $registered['_helper_array_default_items']['show_in_rest']['schema']['type'] );
		$this->assertArrayHasKey( 'items', $registered['_helper_array_default_items']['show_in_rest']['schema'] );
		$this->assertSame( 'object', $registered['_helper_object']['show_in_rest']['schema']['type'] );
	}

	/**
	 * Structured meta survives update_post_meta() and keeps its shape.
	 */
	public function test_array_and_object_meta_persist() {
		$this->register_fields( $this->sample_fields() );

		$post_id = self::factory()->post->create(
			array(
				'post_type'  => self::POST_TYPE,
				'post_title' => 'Meta Helper Test',
			)
		);

		$questions = array(
			array(
				'question'       => "What is 2+2?\nShow your work.",
				'type'           => 'multiple_choice',
				'options'        => array( '3', '4', '5' ),
				'correct_answer' => '4',
				'points'         => 1,
			),
			array(
				'question'       => 'The sky is blue.',
				'type'           => 'true_false',
				'correct_answer' => 'true',
				'points'         => 1,
			),
		);

		update_post_meta( $post_id, '_helper_array', $questions );
		$this->assertSame( $questions, get_post_meta( $post_id, '_helper_array', true ) );

		$object = array(
			'monday'  => array(
				'open'  => '09:00',
				'close' => '17:00',
			),
			'booking' => array(
				'url'    => 'https://example.com/book',
				'active' => true,
			),
			'count'   => 3,
		);

		update_post_meta( $post_id, '_helper_object', $object );
		$this->assertSame( $object, get_post_meta( $post_id, '_helper_object', true ) );
	}

	/**
	 * Structured values are sanitized recursively without losing keys or types.
	 */
	public function test_structured_meta_sanitizer_preserves_keys_and_types() {
		$value = array(
			'question' => '<strong>Bold</strong> <script>alert(1)</script>',
			'options'  => array( 'A', '<em>B</em>' ),
			'points'   => 2,
			'ratio'    => 1.5,
			'flags'    => array(
				'visible' => true,
				'missing' => null,
			),
		);

		$clean = WP_MCP_AI_JetEngine_Meta_Helper::sanitize_structured_meta( $value );

		$this->assertSame( 'Bold', $clean['question'] );
		$this->assertSame( array( 'A', 'B' ), $clean['options'] );
		$this->assertSame( 2, $clean['points'] );
		$this->assertSame( 1.5, $clean['ratio'] );
		$this->assertSame(
			array(
				'visible' => true,
				'missing' => null,
			),
			$clean['flags']
		);

		// Object input is converted to an array; scalars are rejected.
		$this->assertSame( array( 'a' => 1 ), WP_MCP_AI_JetEngine_Meta_Helper::sanitize_structured_meta( (object) array( 'a' => 1 ) ) );
		$this->assertSame( array(), WP_MCP_AI_JetEngine_Meta_Helper::sanitize_structured_meta( 'not-an-array' ) );
	}

	/**
	 * Scalar types are sanitized with type-appropriate callbacks.
	 */
	public function test_scalar_types_use_type_matched_sanitizers() {
		$this->register_fields( $this->sample_fields() );

		$this->assertSame( 42, sanitize_meta( '_helper_integer', '42abc', 'post', self::POST_TYPE ) );
		$this->assertSame( -12.5, sanitize_meta( '_helper_number', '-12.5', 'post', self::POST_TYPE ) );
		$this->assertSame( 0.0, sanitize_meta( '_helper_number', 'not-a-number', 'post', self::POST_TYPE ) );
		$this->assertFalse( sanitize_meta( '_helper_boolean', 'false', 'post', self::POST_TYPE ) );
		$this->assertTrue( sanitize_meta( '_helper_boolean', '1', 'post', self::POST_TYPE ) );
		$this->assertSame( 'Hello World', sanitize_meta( '_helper_text', '<b>Hello</b> <script>x</script> World', 'post', self::POST_TYPE ) );
	}

	/**
	 * The permissive items schema accepts mixed JSON values in REST validation.
	 */
	public function test_default_items_schema_validates_mixed_values() {
		$this->register_fields( $this->sample_fields() );

		$registered = get_registered_meta_keys( 'post', self::POST_TYPE );
		$schema     = $registered['_helper_array_default_items']['show_in_rest']['schema'];

		$values = array(
			array( 'alpha', 'beta' ),
			array( 1, 2, 3 ),
			array( '121', 'true' ),
			array(
				array(
					'question' => 'Q',
					'points'   => 1,
				),
				array(
					'question' => 'R',
					'points'   => 2,
				),
			),
		);

		foreach ( $values as $value ) {
			$this->assertTrue( rest_validate_value_from_schema( $value, $schema ) );
		}

		$this->assertSame(
			array( '121', 'true' ),
			rest_sanitize_value_from_schema( array( '121', 'true' ), $schema )
		);
	}
}
