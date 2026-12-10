<?php
/**
 * Embed-page provisioning tests.
 *
 * Provisioning is opt-in and creates a draft: creating front-end content is
 * the site owner's decision (Proposal 196, guideline 11).
 *
 * @package NV_oOS_Media_Studio
 */
class Test_Media_Studio_Embed_Page extends WP_UnitTestCase {

	/**
	 * Set up test.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_MEDIA_STUDIO_VERSION' ) ) {
			define( 'NVOOS_MEDIA_STUDIO_VERSION', '1.0.0' );
		}
		if ( ! defined( 'NVOOS_MEDIA_STUDIO_PATH' ) ) {
			define( 'NVOOS_MEDIA_STUDIO_PATH', dirname( __DIR__ ) . '/' );
		}
		if ( ! defined( 'NVOOS_MEDIA_STUDIO_URL' ) ) {
			define( 'NVOOS_MEDIA_STUDIO_URL', 'http://example.com/wp-content/plugins/nvoos-media-studio/' );
		}
		require_once NVOOS_MEDIA_STUDIO_PATH . 'includes/class-nvoos-media-studio-plugin.php';

		$admin_id = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin_id );
	}

	/**
	 * Clean up between tests.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION );
		remove_all_filters( 'nvoos_media_studio_provision_embed_page' );
		wp_set_current_user( 0 );
		parent::tearDown();
	}

	/**
	 * Opt in to provisioning for one test.
	 *
	 * @return void
	 */
	private function enable_provisioning() {
		add_filter( 'nvoos_media_studio_provision_embed_page', '__return_true' );
	}

	/**
	 * Nothing is created without the explicit opt-in.
	 */
	public function test_provisioning_is_off_by_default() {
		NV_oOS_Media_Studio_Plugin::maybe_provision_embed_page();

		$this->assertSame( 0, (int) get_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION, 0 ) );
	}

	/**
	 * Opted-in provisioning creates a draft page embedding the shortcode.
	 */
	public function test_provision_creates_a_draft_embed_page() {
		$this->enable_provisioning();

		NV_oOS_Media_Studio_Plugin::maybe_provision_embed_page();

		$page_id = (int) get_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION, 0 );
		$this->assertGreaterThan( 0, $page_id );

		$page = get_post( $page_id );
		$this->assertNotNull( $page );
		$this->assertSame( 'draft', $page->post_status );
		$this->assertSame( 'page', $page->post_type );
		$this->assertStringContainsString( '[nvoos_media_studio_app', $page->post_content );
	}

	/**
	 * Provisioning is idempotent — a second run reuses the same page.
	 */
	public function test_provision_is_idempotent() {
		$this->enable_provisioning();

		NV_oOS_Media_Studio_Plugin::maybe_provision_embed_page();
		$first = (int) get_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION, 0 );

		NV_oOS_Media_Studio_Plugin::maybe_provision_embed_page();
		$second = (int) get_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION, 0 );

		$this->assertSame( $first, $second );
	}

	/**
	 * Provisioning reuses an existing published page rendering the shortcode.
	 */
	public function test_provision_reuses_existing_shortcode_page() {
		$this->enable_provisioning();

		$existing = self::factory()->post->create(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[nvoos_media_studio_app mode="media-player"]',
			)
		);

		NV_oOS_Media_Studio_Plugin::maybe_provision_embed_page();
		$page_id = (int) get_option( NV_oOS_Media_Studio_Plugin::EMBED_PAGE_OPTION, 0 );

		$this->assertSame( $existing, $page_id );
	}
}
