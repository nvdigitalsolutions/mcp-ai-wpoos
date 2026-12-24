<?php
/**
 * Tests for the server-side Markdown renderer (Phase 4 / 0.10.0).
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.10.0
 */

/**
 * Tests for the server-side Markdown renderer (Phase 4 / 0.10.0).
 */
class Test_Docs_Hub_Renderer extends WP_UnitTestCase {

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
			'includes/class-nvoos-docs-hub-indexer.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-llms.php',
			'includes/class-nvoos-docs-hub-renderer.php',
		) as $file ) {
			require_once $base . $file;
		}
	}

	/**
	 * Test that headings render with ids matching indexer toc.
	 */
	public function test_headings_render_with_ids_matching_indexer_toc() {
		$markdown = "---\ntitle: Test\n---\n# Hello World\n\n## Getting Started\n\n### `code` and [link](other.md)\n\n## Getting Started\n\n#### Café & Résumé!\n\n## Getting Started\n";
		$html     = NV_oOS_Docs_Hub_Renderer::render( $markdown );

		$this->assertStringContainsString( '<h1 id="hello-world">Hello World</h1>', $html );

		$indexer = new NV_oOS_Docs_Hub_Indexer();
		$toc     = $indexer->extract_heading_tree( $markdown );
		$ids     = array();
		if ( preg_match_all( '/<h[1-4] id="([^"]+)"/', $html, $m ) ) {
			$ids = $m[1];
		}
		$this->assertNotEmpty( $toc );
		$expected = wp_list_pluck( $toc, 'anchor' );
		$this->assertSame( $expected, array_slice( $ids, 0, count( $expected ) ) );
		// Duplicate suffix parity.
		$this->assertContains( 'getting-started-1', $ids );
		$this->assertContains( 'getting-started-2', $ids );
	}

	/**
	 * Test that inline and block constructs render.
	 */
	public function test_inline_and_block_constructs_render() {
		$markdown = "Intro with **bold**, *italic*, ~~strike~~ and `inline <code>`.\n\n"
			. "```php\n<?php echo \"hi\";\n```\n\n"
			. "- one\n- two\n  - nested\n\n"
			. "1. first\n2. second\n\n"
			. "> quoted **text**\n\n"
			. "| Name | Value |\n| ---- | ----- |\n| a | 1 |\n| b | 2 |\n\n"
			. "---\n\n"
			. "[Docs](guide.md#install) and ![Logo](logo.png)\n\n"
			. "- [ ] todo\n- [x] done\n";

		$args = array(
			'mode'               => 'hash',
			'page_relative_path' => 'docs/index.md',
			'slugs'              => array( 'guide' ),
		);
		$html = NV_oOS_Docs_Hub_Renderer::render( $markdown, $args );

		$this->assertStringContainsString( '<strong>bold</strong>', $html );
		$this->assertStringContainsString( '<em>italic</em>', $html );
		$this->assertStringContainsString( '<del>strike</del>', $html );
		$this->assertStringContainsString( '<code>inline &lt;code&gt;</code>', $html );
		$this->assertStringContainsString( '<pre class="dh-code"><code class="language-php">', $html );
		$this->assertStringContainsString( '&lt;?php echo &quot;hi&quot;;', $html );
		$this->assertStringContainsString( '<ul>', $html );
		$this->assertStringContainsString( '<li>nested</li>', $html );
		$this->assertStringContainsString( '<ol>', $html );
		$this->assertStringContainsString( '<blockquote><p>quoted <strong>text</strong></p></blockquote>', $html );
		$this->assertStringContainsString( '<table>', $html );
		$this->assertStringContainsString( '<th>Name</th>', $html );
		$this->assertStringContainsString( '<td>b</td>', $html );
		$this->assertStringContainsString( '<hr />', $html );
		$this->assertStringContainsString( '<a href="#/guide#install">Docs</a>', $html );
		$this->assertStringContainsString( '<img src="logo.png" alt="Logo"', $html );
		$this->assertStringContainsString( 'type="checkbox"', $html );
		$this->assertStringContainsString( 'checked', $html );
	}

	/**
	 * Test that internal md links use route urls in route mode.
	 */
	public function test_internal_md_links_use_route_urls_in_route_mode() {
		$markdown = '[Guide](guide.md#install) and [Missing](missing.md)';
		$args     = array(
			'mode'               => 'route',
			'route_base_url'     => 'https://example.com/docs',
			'page_relative_path' => 'docs/index.md',
			'slugs'              => array( 'guide' ),
		);
		$html     = NV_oOS_Docs_Hub_Renderer::render( $markdown, $args );

		$this->assertStringContainsString( 'href="https://example.com/docs/guide#install"', $html );
		$this->assertStringContainsString( 'href="missing.md"', $html );
	}

	/**
	 * Test that a directory link resolves to the directory README/index page
	 * in route mode.
	 */
	public function test_directory_links_resolve_to_directory_index_page() {
		$markdown = '[Getting Started](getting-started/) and [Models](reference/models/#specs)';
		$args     = array(
			'mode'               => 'route',
			'route_base_url'     => 'https://example.com/docs',
			'page_relative_path' => 'docs/README.md',
			'slugs'              => array(
				'getting-started/readme',
				'reference/models/readme',
			),
		);
		$html     = NV_oOS_Docs_Hub_Renderer::render( $markdown, $args );

		$this->assertStringContainsString( 'href="https://example.com/docs/getting-started/readme"', $html );
		$this->assertStringContainsString( 'href="https://example.com/docs/reference/models/readme#specs"', $html );
	}

	/**
	 * Test a directory link that has no index page is left untouched.
	 */
	public function test_unindexed_directory_link_is_left_untouched() {
		$markdown = '[Nowhere](nowhere/)';
		$args     = array(
			'mode'               => 'route',
			'route_base_url'     => 'https://example.com/docs',
			'page_relative_path' => 'docs/README.md',
			'slugs'              => array( 'getting-started/readme' ),
		);
		$html     = NV_oOS_Docs_Hub_Renderer::render( $markdown, $args );

		$this->assertStringContainsString( 'href="nowhere/"', $html );
	}

	/**
	 * Test that callout directives render with role.
	 */
	public function test_callout_directives_render_with_role() {
		$markdown = ":::tip Pro tip\nUse **cache**.\n:::\n\n:::warning\nCareful.\n:::\n";
		$html     = NV_oOS_Docs_Hub_Renderer::render( $markdown );

		$this->assertStringContainsString( 'class="dh-callout dh-callout-tip" role="note"', $html );
		$this->assertStringContainsString( 'dh-callout-header', $html );
		$this->assertStringContainsString( '<strong>cache</strong>', $html );
		$this->assertStringContainsString( 'class="dh-callout dh-callout-warning" role="note"', $html );
		$this->assertStringNotContainsString( ':::', $html );
	}

	/**
	 * Test that xss vectors are neutralised.
	 */
	public function test_xss_vectors_are_neutralised() {
		$markdown = "Hi <script>alert(1)</script>\n\n"
			. "<img src=x onerror=alert(1)>\n\n"
			. "[click](javascript:alert(1))\n\n"
			. "![bad](javascript:alert(2))\n\n"
			. "<iframe src=\"https://evil.example\"></iframe>\n\n"
			. "<style>body{display:none}</style>\n\n"
			. "[data](data:text/html;base64,PHNjcmlwdD4=)\n";

		$html = NV_oOS_Docs_Hub_Renderer::render( $markdown );

		$this->assertStringNotContainsString( '<script', $html );
		$this->assertDoesNotMatchRegularExpression( '/<img[^>]*onerror/i', $html );
		$this->assertStringNotContainsString( 'javascript:', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( '<style', $html );
		$this->assertStringNotContainsString( 'data:text/html', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	/**
	 * Test that attach to payload stores html with mode metadata.
	 */
	public function test_attach_to_payload_stores_html_with_mode_metadata() {
		$payload = array(
			'slug'          => 'guide',
			'content'       => "# Guide\n\nBody.\n",
			'relative_path' => 'docs/guide.md',
		);
		$result  = NV_oOS_Docs_Hub_Renderer::attach_to_payload(
			$payload,
			array(
				'mode'           => 'route',
				'route_base_url' => 'https://example.com/docs',
				'route_base'     => 'docs',
				'slugs'          => array( 'guide' ),
			)
		);

		$this->assertArrayHasKey( 'content_html', $result );
		$this->assertStringContainsString( '<h1 id="guide">Guide</h1>', $result['content_html'] );
		$this->assertSame( 'route', $result['content_html_mode'] );
		$this->assertSame( 'docs', $result['content_html_base'] );
	}

	/**
	 * Test that attach to payload respects size cap.
	 */
	public function test_attach_to_payload_respects_size_cap() {
		$payload = array(
			'slug'          => 'big',
			'content'       => "# Big\n\n" . str_repeat( "A paragraph line.\n\n", 50 ),
			'relative_path' => 'docs/big.md',
		);
		$filter  = static function () {
			return 32;
		};
		add_filter( 'nvoos_docs_hub_rendered_html_max_bytes', $filter );
		$result = NV_oOS_Docs_Hub_Renderer::attach_to_payload( $payload );
		remove_filter( 'nvoos_docs_hub_rendered_html_max_bytes', $filter );

		$this->assertArrayNotHasKey( 'content_html', $result );
		$this->assertTrue( ! empty( $result['content_html_skipped'] ) );
	}
}
