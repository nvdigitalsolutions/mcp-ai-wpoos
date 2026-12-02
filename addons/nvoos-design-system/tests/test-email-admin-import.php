<?php
/**
 * Test: Email template JSON import handler.
 *
 * @package NV_oOS_Design_System
 */

/**
 * Tests for NV_oOS_Design_System_Email_Admin::handle_import().
 *
 * The handler receives raw JSON from an admin form. The review complaint was
 * that `json_decode()` is not sanitisation: every field must be type-checked
 * and the HTML validated before it reaches the CPT write path.
 *
 * @covers NV_oOS_Design_System_Email_Admin::handle_import
 */
class Test_Email_Admin_Import extends WP_UnitTestCase {

	/**
	 * Register the post type and isolate the settings-error global.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		NV_oOS_Design_System_Email_Template_CPT::register();
		$_POST                         = array();
		$GLOBALS['wp_settings_errors'] = array();
	}

	/**
	 * Clean up request state.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		$_POST                         = array();
		$GLOBALS['wp_settings_errors'] = array();
		parent::tearDown();
	}

	/**
	 * Entity-encoded script URLs are rejected before storage.
	 *
	 * @return void
	 */
	public function test_import_rejects_entity_encoded_javascript_url() {
		$_POST['json'] = wp_json_encode(
			array(
				'slug'  => 'evil-entity',
				'title' => 'Evil entity',
				'html'  => '<p><a href="java&#115;cript:alert(1)">x</a></p>',
			)
		);

		$admin = new NV_oOS_Design_System_Email_Admin();
		$admin->handle_import();

		$errors = get_settings_errors( 'nvoos_nds_email' );

		$this->assertNotEmpty( $errors );
		$this->assertSame( 'import_failed', $errors[0]['code'] );
		$this->assertNull( NV_oOS_Design_System_Email_Template_CPT::get_by_slug( 'evil-entity' ) );
	}

	/**
	 * A valid payload is stored as a draft.
	 *
	 * @return void
	 */
	public function test_import_stores_valid_template_as_draft() {
		$_POST['json'] = wp_json_encode(
			array(
				'slug'  => 'valid-import',
				'title' => 'Valid import',
				'html'  => '<p>Hello {{to_name}}</p>',
			)
		);

		$admin = new NV_oOS_Design_System_Email_Admin();
		$admin->handle_import();

		$post = NV_oOS_Design_System_Email_Template_CPT::get_by_slug( 'valid-import' );

		$this->assertInstanceOf( WP_Post::class, $post );
		$this->assertSame( 'draft', $post->post_status );
		$this->assertSame( '<p>Hello {{to_name}}</p>', $post->post_content );
	}

	/**
	 * Non-string JSON fields are rejected without raising a PHP TypeError.
	 *
	 * @return void
	 */
	public function test_import_rejects_non_string_fields() {
		$_POST['json'] = wp_json_encode(
			array(
				'slug'  => array( 'nested' ),
				'title' => array( 'nested' ),
				'html'  => array( 'nested' ),
			)
		);

		$admin = new NV_oOS_Design_System_Email_Admin();
		$admin->handle_import();

		$errors = get_settings_errors( 'nvoos_nds_email' );

		$this->assertNotEmpty( $errors );
		$this->assertSame( 'import_failed', $errors[0]['code'] );
	}

	/**
	 * Malformed JSON is rejected before decoding.
	 *
	 * @return void
	 */
	public function test_import_rejects_malformed_json() {
		$_POST['json'] = '{"title": "Broken", "html": ';

		$admin = new NV_oOS_Design_System_Email_Admin();
		$admin->handle_import();

		$errors = get_settings_errors( 'nvoos_nds_email' );

		$this->assertNotEmpty( $errors );
		$this->assertSame( 'import_failed', $errors[0]['code'] );
	}

	/**
	 * Non-scalar settings are ignored instead of raising a PHP TypeError.
	 *
	 * @return void
	 */
	public function test_import_ignores_non_scalar_settings() {
		$_POST['json'] = wp_json_encode(
			array(
				'slug'     => 'settings-import',
				'title'    => 'Settings import',
				'html'     => '<p>Hello</p>',
				'settings' => array(
					'logo_url'  => array( 'nested' ),
					'sub_brand' => array( 'nested' ),
				),
			)
		);

		$admin = new NV_oOS_Design_System_Email_Admin();
		$admin->handle_import();

		$post = NV_oOS_Design_System_Email_Template_CPT::get_by_slug( 'settings-import' );

		$this->assertInstanceOf( WP_Post::class, $post );
		$this->assertSame( '', NV_oOS_Design_System_Email_Template_CPT::get_settings( $post->ID )['logo_url'] );
	}
}
