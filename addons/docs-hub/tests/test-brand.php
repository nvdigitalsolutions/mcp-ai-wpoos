<?php
/**
 * Tests for the Docs Hub brand resolution class (0.17.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.17.0
 */

/**
 * Docs Hub brand resolution tests.
 */
class Test_Docs_Hub_Brand extends WP_UnitTestCase {

	/**
	 * Options to clean up after each test.
	 *
	 * @var array
	 */
	private $cleanup_options = array(
		'nvoos_nds_brand',
		'nvoos_docs_hub_settings',
	);

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '1.0.0' );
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

		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-plugin.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-brand.php';
		require_once NVOOS_DOCS_HUB_PATH . 'includes/shortcode/class-nvoos-docs-hub-shortcode.php';
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		foreach ( $this->cleanup_options as $option ) {
			delete_option( $option );
		}
		remove_all_filters( 'nvoos_docs_hub_brand' );
		parent::tearDown();
	}

	/**
	 * Brand kit logo/name/tagline are resolved when present.
	 *
	 * @return void
	 */
	public function test_brand_kit_is_resolved() {
		update_option(
			'nvoos_nds_brand',
			array(
				'name'          => 'Acme Docs',
				'tagline'       => 'All the docs',
				'logo_url'      => 'https://cdn.example.test/logo.svg',
				'logo_dark_url' => 'https://cdn.example.test/logo-dark.svg',
				'favicon_url'   => 'https://cdn.example.test/favicon.ico',
				'social'        => array( 'https://example.test/social' ),
			)
		);

		$brand = NV_oOS_Docs_Hub_Brand::get();

		$this->assertSame( 'Acme Docs', $brand['name'] );
		$this->assertSame( 'All the docs', $brand['tagline'] );
		$this->assertSame( 'https://cdn.example.test/logo.svg', $brand['logo_url'] );
		$this->assertSame( 'https://cdn.example.test/logo-dark.svg', $brand['logo_dark_url'] );
		$this->assertSame( 'https://cdn.example.test/favicon.ico', $brand['favicon_url'] );
		$this->assertSame( 'https://example.test/social', $brand['social'][0] );
	}

	/**
	 * Docs Hub settings win over the brand kit for shared fields.
	 *
	 * @return void
	 */
	public function test_settings_win_over_brand_kit() {
		update_option(
			'nvoos_docs_hub_settings',
			array(
				'site_title'       => 'From Settings',
				'org_name'         => 'Org Name',
				'org_logo_url'     => 'https://cdn.example.test/settings.svg',
				'site_description' => 'Settings tagline',
			)
		);
		update_option(
			'nvoos_nds_brand',
			array(
				'name'     => 'From Kit',
				'tagline'  => 'Kit tagline',
				'logo_url' => 'https://cdn.example.test/kit.svg',
			)
		);

		$brand = NV_oOS_Docs_Hub_Brand::get();

		$this->assertSame( 'From Settings', $brand['name'] );
		$this->assertSame( 'Settings tagline', $brand['tagline'] );
		$this->assertSame( 'https://cdn.example.test/settings.svg', $brand['logo_url'] );
	}

	/**
	 * The nvoos_docs_hub_brand filter overrides the resolved brand.
	 *
	 * @return void
	 */
	public function test_filter_overrides_brand() {
		add_filter(
			'nvoos_docs_hub_brand',
			static function ( $brand ) {
				$brand['name']     = 'Filtered Name';
				$brand['logo_url'] = 'https://cdn.example.test/filtered.svg';
				return $brand;
			}
		);

		$brand = NV_oOS_Docs_Hub_Brand::get();

		$this->assertSame( 'Filtered Name', $brand['name'] );
		$this->assertSame( 'https://cdn.example.test/filtered.svg', $brand['logo_url'] );
	}

	/**
	 * Accent accepts valid colours and rejects invalid ones.
	 *
	 * @return void
	 */
	public function test_accent_is_sanitized() {
		$brand = NV_oOS_Docs_Hub_Brand::get( array( 'accent' => '#2563eb' ) );
		$this->assertSame( '#2563eb', $brand['accent'] );

		$brand = NV_oOS_Docs_Hub_Brand::get( array( 'accent' => 'expression(alert(1))' ) );
		$this->assertSame( '', $brand['accent'] );
	}

	/**
	 * The nvoos_docs_hub_brand_accent filter overrides the accent.
	 *
	 * @return void
	 */
	public function test_accent_filter_overrides_accent() {
		add_filter(
			'nvoos_docs_hub_brand_accent',
			static function () {
				return '#ff6600';
			}
		);

		$brand = NV_oOS_Docs_Hub_Brand::get( array( 'accent' => '#2563eb' ) );

		$this->assertSame( '#ff6600', $brand['accent'] );
	}

	/**
	 * to_config() returns only present, non-empty keys.
	 *
	 * @return void
	 */
	public function test_to_config_omits_empty_fields() {
		$config = NV_oOS_Docs_Hub_Brand::to_config(
			array(
				'name'          => 'Acme',
				'tagline'       => '',
				'logo_url'      => 'https://cdn.example.test/logo.svg',
				'logo_dark_url' => '',
				'favicon_url'   => '',
				'accent'        => '',
				'social'        => array(),
			)
		);

		$this->assertSame(
			array(
				'name'     => 'Acme',
				'logo_url' => 'https://cdn.example.test/logo.svg',
			),
			$config
		);
	}

	/**
	 * The shortcode config carries the resolved brand object.
	 *
	 * @return void
	 */
	public function test_build_config_includes_brand() {
		update_option(
			'nvoos_nds_brand',
			array(
				'name'     => 'Acme Docs',
				'logo_url' => 'https://cdn.example.test/logo.svg',
			)
		);

		$config = NV_oOS_Docs_Hub_Shortcode::build_config();

		$this->assertArrayHasKey( 'brand', $config );
		$this->assertSame( 'Acme Docs', $config['brand']['name'] );
		$this->assertSame( 'https://cdn.example.test/logo.svg', $config['brand']['logo_url'] );
	}
}
