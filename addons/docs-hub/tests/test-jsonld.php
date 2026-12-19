<?php
/**
 * Tests for the JSON-LD @graph builder (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for the JSON-LD @graph builder (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_JsonLd extends WP_UnitTestCase {

	/**
	 * Set up the test environment.
	 */
	public function setUp(): void {
		parent::setUp();
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.10.0' );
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

		$base = NVOOS_DOCS_HUB_PATH;
		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-seo.php',
		) as $file ) {
			require_once $base . $file;
		}

		update_option(
			NV_oOS_Docs_Hub_Plugin::OPTION_KEY,
			array_merge(
				NV_oOS_Docs_Hub_Plugin::get_settings(),
				array(
					'site_title'       => 'Acme Docs',
					'org_name'         => 'Acme Corp',
					'org_logo_url'     => 'https://cdn.example/logo.png',
					'og_image_default' => 'https://cdn.example/og.png',
				)
			)
		);
	}

	/**
	 * Tear down the test environment.
	 */
	public function tearDown(): void {
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		remove_all_filters( 'nvoos_docs_hub_json_ld' );
		parent::tearDown();
	}

	/**
	 * Payload.
	 *
	 * @param mixed $overrides Parameter.
	 */
	private function payload( $overrides = array() ) {
		return array_merge(
			array(
				'slug'           => 'guides/install',
				'title'          => 'Install Guide',
				'description'    => 'How to install.',
				'last_modified'  => 1700000000,
				'status'         => 'published',
				'source'         => 'uploads',
				'hidden'         => false,
				'noindex'        => false,
				'audience'       => array(),
				'owner'          => 'Docs Team',
				'frontmatter'    => array( 'date' => '2024-01-02' ),
				'structuredData' => array(),
			),
			$overrides
		);
	}

	/**
	 * Graph by type.
	 *
	 * @param mixed $graph Parameter.
	 */
	private function graph_by_type( $graph ) {
		$types = array();
		foreach ( $graph['@graph'] as $node ) {
			if ( isset( $node['@type'] ) && is_string( $node['@type'] ) ) {
				$types[ $node['@type'] ] = $node;
			}
		}
		return $types;
	}

	/**
	 * Test that graph contains core schema nodes with stable ids.
	 */
	public function test_graph_contains_core_schema_nodes_with_stable_ids() {
		$slug_map = array(
			'guides' => array(
				'title' => 'Guides',
				'slug'  => 'guides',
			),
		);
		$graph    = NV_oOS_Docs_Hub_Seo::json_ld(
			'guides/install',
			$this->payload(),
			array(
				'url'      => 'https://example.com/docs/guides/install',
				'slug_map' => $slug_map,
			)
		);

		$this->assertSame( 'https://schema.org', $graph['@context'] );
		$types = $this->graph_by_type( $graph );
		$this->assertArrayHasKey( 'Organization', $types );
		$this->assertArrayHasKey( 'WebSite', $types );
		$this->assertArrayHasKey( 'WebPage', $types );
		$this->assertArrayHasKey( 'BreadcrumbList', $types );
		$this->assertArrayHasKey( 'TechArticle', $types );

		$this->assertSame( home_url( '/#organization' ), $types['Organization']['@id'] );
		$this->assertSame( 'Acme Corp', $types['Organization']['name'] );
		$this->assertSame( 'https://cdn.example/logo.png', $types['Organization']['logo']['url'] );
		$this->assertSame( home_url( '/#website' ), $types['WebSite']['@id'] );
		$this->assertSame( array( '@id' => home_url( '/#organization' ) ), $types['WebSite']['publisher'] );

		$this->assertSame( 'https://example.com/docs/guides/install#webpage', $types['WebPage']['@id'] );
		$this->assertSame( 'https://example.com/docs/guides/install', $types['WebPage']['url'] );
		$this->assertSame( array( '@id' => home_url( '/#website' ) ), $types['WebPage']['isPartOf'] );
		$this->assertSame( gmdate( 'c', 1700000000 ), $types['WebPage']['dateModified'] );
		$this->assertSame( array( '@id' => 'https://example.com/docs/guides/install#breadcrumb' ), $types['WebPage']['breadcrumb'] );

		$items = $types['BreadcrumbList']['itemListElement'];
		$this->assertCount( 3, $items );
		$this->assertSame( 1, $items[0]['position'] );
		$this->assertSame( 2, $items[1]['position'] );
		$this->assertSame( 'Guides', $items[1]['name'] );
		$this->assertSame( 'https://example.com/docs/guides', $items[1]['item'] );
		$this->assertSame( 3, $items[2]['position'] );
		$this->assertSame( 'Install Guide', $items[2]['name'] );

		$this->assertSame( 'https://example.com/docs/guides/install#article', $types['TechArticle']['@id'] );
		$this->assertSame( 'Install Guide', $types['TechArticle']['headline'] );
		$this->assertSame( gmdate( 'c', 1700000000 ), $types['TechArticle']['dateModified'] );
		$this->assertSame( gmdate( 'c', strtotime( '2024-01-02' ) ), $types['TechArticle']['datePublished'] );
		$this->assertSame(
			array(
				'@type' => 'Organization',
				'name'  => 'Docs Team',
			),
			$types['TechArticle']['author']
		);
		$this->assertSame( array( '@id' => home_url( '/#organization' ) ), $types['TechArticle']['publisher'] );
		$this->assertSame( array( '@id' => 'https://example.com/docs/guides/install#webpage' ), $types['TechArticle']['mainEntityOfPage'] );
		$this->assertSame( 'https://cdn.example/og.png', $types['TechArticle']['image'] );
	}

	/**
	 * Test that noindex omits graph entirely.
	 */
	public function test_noindex_omits_graph_entirely() {
		$graph = NV_oOS_Docs_Hub_Seo::json_ld( 'guides/install', $this->payload( array( 'noindex' => true ) ) );
		$this->assertSame( array(), $graph );
		$this->assertSame( '', NV_oOS_Docs_Hub_Seo::json_ld_script( $graph ) );
	}

	/**
	 * Test that custom structured data appended and invalid entries dropped.
	 */
	public function test_custom_structured_data_appended_and_invalid_entries_dropped() {
		$payload = $this->payload(
			array(
				'structuredData' => array(
					array(
						'@type'      => 'FAQPage',
						'mainEntity' => array(
							array(
								'@type' => 'Question',
								'name'  => 'Q?',
							),
						),
					),
					array( 'name' => 'missing @type' ),
					'not-an-array',
				),
			)
		);
		$graph   = NV_oOS_Docs_Hub_Seo::json_ld( 'guides/install', $payload, array( 'url' => 'https://example.com/docs/guides/install' ) );
		$types   = $this->graph_by_type( $graph );
		$this->assertArrayHasKey( 'FAQPage', $types );
		$this->assertCount( 6, $graph['@graph'] );
	}

	/**
	 * Test that single structured data object is appended.
	 */
	public function test_single_structured_data_object_is_appended() {
		$payload = $this->payload(
			array(
				'structuredData' => array(
					'@type' => 'HowTo',
					'name'  => 'Install',
				),
			)
		);
		$graph   = NV_oOS_Docs_Hub_Seo::json_ld( 'guides/install', $payload, array( 'url' => 'https://example.com/docs/guides/install' ) );
		$types   = $this->graph_by_type( $graph );
		$this->assertArrayHasKey( 'HowTo', $types );
	}

	/**
	 * Test that script tag is valid json and escapes closing script.
	 */
	public function test_script_tag_is_valid_json_and_escapes_closing_script() {
		$payload = $this->payload(
			array(
				'structuredData' => array(
					array(
						'@type'       => 'FAQPage',
						'description' => 'Evil </script><script>alert(1)</script>',
					),
				),
			)
		);
		$graph   = NV_oOS_Docs_Hub_Seo::json_ld( 'guides/install', $payload, array( 'url' => 'https://example.com/docs/guides/install' ) );
		$script  = NV_oOS_Docs_Hub_Seo::json_ld_script( $graph );

		$this->assertStringStartsWith( '<script type="application/ld+json">', $script );
		$this->assertStringEndsWith( '</script>', $script );
		$this->assertStringContainsString( '\u003C/script\u003E', $script );
		$json = trim( substr( $script, strlen( '<script type="application/ld+json">' ), -strlen( '</script>' ) ) );
		$data = json_decode( $json, true );
		$this->assertIsArray( $data );
		$this->assertSame( 'https://schema.org', $data['@context'] );
	}

	/**
	 * Test that optional fields omitted when empty.
	 */
	public function test_optional_fields_omitted_when_empty() {
		$settings                     = NV_oOS_Docs_Hub_Plugin::get_settings();
		$settings['og_image_default'] = '';
		update_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY, $settings );

		$payload = $this->payload(
			array(
				'description'    => '',
				'owner'          => '',
				'frontmatter'    => array(),
				'structuredData' => array(),
			)
		);
		$graph   = NV_oOS_Docs_Hub_Seo::json_ld( 'guides/install', $payload, array( 'url' => 'https://example.com/docs/guides/install' ) );
		$types   = $this->graph_by_type( $graph );
		$this->assertArrayNotHasKey( 'datePublished', $types['TechArticle'] );
		$this->assertArrayNotHasKey( 'image', $types['TechArticle'] );
		$this->assertSame( array( '@id' => home_url( '/#organization' ) ), $types['TechArticle']['author'] );
		$this->assertArrayNotHasKey( 'description', $types['TechArticle'] );
	}
}
