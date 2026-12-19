<?php
/**
 * Golden-corpus tests for the Docs Hub search engine.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.9.0
 */

/**
 * Search engine tests.
 */
class Test_Docs_Hub_Search_Engine extends WP_UnitTestCase {

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.9.0' );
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

		foreach ( array(
			'includes/class-nvoos-docs-hub-plugin.php',
			'includes/class-nvoos-docs-hub-frontmatter.php',
			'includes/class-nvoos-docs-hub-visibility.php',
			'includes/class-nvoos-docs-hub-search-indexer.php',
			'includes/class-nvoos-docs-hub-search.php',
			'includes/class-nvoos-docs-hub-cache.php',
			'includes/class-nvoos-docs-hub-llms.php',
		) as $file ) {
			require_once NVOOS_DOCS_HUB_PATH . $file;
		}

		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
	}

	/**
	 * Tear down after each test.
	 *
	 * @return void
	 */
	public function tearDown(): void {
		remove_all_filters( 'nvoos_docs_hub_search_synonyms' );
		remove_all_filters( 'nvoos_docs_hub_search_stopwords' );
		remove_all_filters( 'nvoos_docs_hub_search_weights' );
		remove_all_filters( 'nvoos_docs_hub_search_fuzzy' );
		wp_set_current_user( 0 );
		delete_option( NV_oOS_Docs_Hub_Plugin::OPTION_KEY );
		( new NV_oOS_Docs_Hub_Cache() )->clear();
		parent::tearDown();
	}

	/**
	 * Base fixture corpus.
	 *
	 * @return array
	 */
	private function fixture_docs() {
		return array(
			array(
				'slug'        => 'a-title',
				'title'       => 'Deploy Guide',
				'description' => 'General guide.',
				'tags'        => array( 'golden' ),
				'keywords'    => array(),
				'type'        => 'how-to',
				'source'      => 'base',
				'boost'       => 1.0,
				'headings'    => array(
					array(
						'text'   => 'Overview',
						'anchor' => 'overview',
					),
				),
				'chunks'      => array(
					array(
						'text'   => 'Overview of the guide with general instructions.',
						'anchor' => 'overview',
					),
				),
			),
			array(
				'slug'        => 'b-heading',
				'title'       => 'Operations Manual',
				'description' => 'Ops manual.',
				'tags'        => array(),
				'keywords'    => array(),
				'type'        => 'reference',
				'source'      => 'uploads',
				'boost'       => 1.0,
				'headings'    => array(
					array(
						'text'   => 'Deploy steps',
						'anchor' => 'deploy-steps',
					),
				),
				'chunks'      => array(
					array(
						'text'   => 'Steps for running the process.',
						'anchor' => 'deploy-steps',
					),
				),
			),
			array(
				'slug'        => 'c-body',
				'title'       => 'Misc Notes',
				'description' => 'Misc.',
				'tags'        => array(),
				'keywords'    => array(),
				'type'        => 'explanation',
				'source'      => 'addons',
				'boost'       => 1.0,
				'headings'    => array(),
				'chunks'      => array(
					array(
						'text'   => 'You can deploy the service with one command. Then verify the deployment health.',
						'anchor' => 'service',
					),
				),
			),
			array(
				'slug'        => 'd-phrase',
				'title'       => 'Phrase Page',
				'description' => '',
				'tags'        => array(),
				'keywords'    => array(),
				'type'        => 'reference',
				'source'      => 'base',
				'boost'       => 1.0,
				'headings'    => array(),
				'chunks'      => array(
					array(
						'text'   => 'The quick brown fox jumps over the lazy dog. Deployment is separate.',
						'anchor' => 'fox',
					),
				),
			),
			array(
				'slug'        => 'e-syn',
				'title'       => 'Release Notes',
				'description' => '',
				'tags'        => array(),
				'keywords'    => array(),
				'type'        => 'reference',
				'source'      => 'base',
				'boost'       => 1.0,
				'headings'    => array(),
				'chunks'      => array(
					array(
						'text'   => 'Version two ships with shipping tools.',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'        => 'g-draft',
				'title'       => 'Deploy Draft',
				'description' => '',
				'tags'        => array(),
				'type'        => 'reference',
				'source'      => 'base',
				'boost'       => 1.0,
				'status'      => 'draft',
				'chunks'      => array(
					array(
						'text'   => 'Deploy secrets for drafts.',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'        => 'h-context',
				'title'       => 'Context Deploy',
				'description' => '',
				'tags'        => array(),
				'type'        => 'reference',
				'source'      => 'context',
				'boost'       => 1.0,
				'chunks'      => array(
					array(
						'text'   => 'Deploy notes kept in context.',
						'anchor' => '',
					),
				),
			),
		);
	}

	/**
	 * Search a bundle directly.
	 *
	 * @param string $query Query.
	 * @param array  $args  Extra args.
	 * @param array  $docs  Docs override.
	 * @return array
	 */
	private function run_search( $query, $args = array(), $docs = null ) {
		$docs   = null === $docs ? $this->fixture_docs() : $docs;
		$bundle = NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs, array( 'cache_version' => 'test' ) );
		return NV_oOS_Docs_Hub_Search::search(
			$query,
			array_merge(
				array(
					'bundle'   => $bundle,
					'manifest' => array( 'slug_map' => array() ),
				),
				$args
			)
		);
	}

	/**
	 * Title group beats heading group beats body group.
	 *
	 * @return void
	 */
	public function test_title_beats_heading_beats_body() {
		$result = $this->run_search( 'deploy' );
		$slugs  = array_column( $result['results'], 'slug' );

		$pos_title   = array_search( 'a-title', $slugs, true );
		$pos_heading = array_search( 'b-heading', $slugs, true );
		$pos_body    = array_search( 'c-body', $slugs, true );

		$this->assertNotFalse( $pos_title );
		$this->assertNotFalse( $pos_heading );
		$this->assertNotFalse( $pos_body );
		$this->assertLessThan( $pos_heading, $pos_title );
		$this->assertLessThan( $pos_body, $pos_heading );

		$by_slug = array();
		foreach ( $result['results'] as $item ) {
			$by_slug[ $item['slug'] ] = $item;
		}
		$this->assertSame( 'title', $by_slug['a-title']['match_type'] );
		$this->assertSame( 'heading', $by_slug['b-heading']['match_type'] );
		$this->assertSame( 'body', $by_slug['c-body']['match_type'] );
	}

	/**
	 * Quoted phrases require contiguous matches.
	 *
	 * @return void
	 */
	public function test_quoted_phrase() {
		$hit = $this->run_search( '"quick brown fox"' );
		$this->assertSame( 1, $hit['total'] );
		$this->assertSame( 'd-phrase', $hit['results'][0]['slug'] );
		$this->assertSame( 'phrase', $hit['results'][0]['match_type'] );
		$this->assertSame( 'fox', $hit['results'][0]['anchor'] );

		$miss = $this->run_search( '"brown quick"' );
		$this->assertSame( 0, $miss['total'] );
		$this->assertSame( array(), $miss['results'] );
	}

	/**
	 * Prefix matching finds longer tokens.
	 *
	 * @return void
	 */
	public function test_prefix_match() {
		$result = $this->run_search( 'depl' );
		$slugs  = array_column( $result['results'], 'slug' );
		$this->assertContains( 'a-title', $slugs );
	}

	/**
	 * Bounded typo tolerance matches transpositions and substitutions.
	 *
	 * @return void
	 */
	public function test_fuzzy_match() {
		$transposed = $this->run_search( 'depoly' );
		$slugs      = array_column( $transposed['results'], 'slug' );
		$this->assertContains( 'a-title', $slugs, 'Transposition should match deploy' );

		$substituted = $this->run_search( 'deploi' );
		$this->assertContains( 'a-title', array_column( $substituted['results'], 'slug' ) );

		$disabled = $this->run_search( 'depoly', array( 'fuzzy' => false ) );
		$this->assertSame( 0, $disabled['total'] );
	}

	/**
	 * Synonym filter expands terms at a lower weight.
	 *
	 * @return void
	 */
	public function test_synonym_filter() {
		add_filter(
			'nvoos_docs_hub_search_synonyms',
			static function ( $map ) {
				$map['deploy'] = array( 'release' );
				return $map;
			}
		);

		$result = $this->run_search( 'deploy' );
		$slugs  = array_column( $result['results'], 'slug' );
		$this->assertContains( 'e-syn', $slugs );
	}

	/**
	 * Boost reorders within a group but never across the title group.
	 *
	 * @return void
	 */
	public function test_boost_reorders_within_group_only() {
		$docs = array(
			array(
				'slug'   => 'boost-low',
				'title'  => 'Alpha',
				'boost'  => 1.0,
				'source' => 'base',
				'chunks' => array(
					array(
						'text'   => 'zebra marker low',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'   => 'boost-high',
				'title'  => 'Beta',
				'boost'  => 3.0,
				'source' => 'base',
				'chunks' => array(
					array(
						'text'   => 'zebra marker high',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'   => 'title-low',
				'title'  => 'Zebra Basics',
				'boost'  => 0.1,
				'source' => 'base',
				'chunks' => array(
					array(
						'text'   => 'plain unrelated words',
						'anchor' => '',
					),
				),
			),
		);

		$result = $this->run_search( 'zebra', array(), $docs );
		$slugs  = array_column( $result['results'], 'slug' );

		$this->assertSame( 'title-low', $slugs[0], 'Title group outranks boosted body matches' );
		$pos_high = array_search( 'boost-high', $slugs, true );
		$pos_low  = array_search( 'boost-low', $slugs, true );
		$this->assertLessThan( $pos_low, $pos_high, 'Boost reorders within the body group' );
	}

	/**
	 * Stopwords are ignored and stopword-only queries return nothing.
	 *
	 * @return void
	 */
	public function test_stopwords() {
		$empty = $this->run_search( 'the of and' );
		$this->assertSame( 0, $empty['total'] );

		$with    = array_column( $this->run_search( 'the deploy' )['results'], 'slug' );
		$without = array_column( $this->run_search( 'deploy' )['results'], 'slug' );
		$this->assertSame( $without, $with );
	}

	/**
	 * Source, tag and type filters restrict the result set.
	 *
	 * @return void
	 */
	public function test_filters_source_tag_type() {
		$uploads = $this->run_search( 'deploy', array( 'source' => 'uploads' ) );
		$this->assertSame( array( 'b-heading' ), array_column( $uploads['results'], 'slug' ) );

		$golden = $this->run_search( 'deploy', array( 'tag' => 'golden' ) );
		$this->assertSame( array( 'a-title' ), array_column( $golden['results'], 'slug' ) );

		$explanation = $this->run_search( 'deploy', array( 'type' => 'explanation' ) );
		$this->assertSame( array( 'c-body' ), array_column( $explanation['results'], 'slug' ) );

		$none = $this->run_search( 'deploy', array( 'source' => 'nope' ) );
		$this->assertSame( 0, $none['total'] );
	}

	/**
	 * Pagination slices results while keeping the full total.
	 *
	 * @return void
	 */
	public function test_pagination() {
		$full  = $this->run_search( 'deploy' );
		$total = $full['total'];
		$this->assertGreaterThan( 1, $total );

		$first = $this->run_search(
			'deploy',
			array(
				'limit'  => 1,
				'offset' => 0,
			)
		);
		$this->assertCount( 1, $first['results'] );
		$this->assertSame( $total, $first['total'] );
		$this->assertSame( 1, $first['limit'] );
		$this->assertSame( 0, $first['offset'] );
		$this->assertSame( $full['results'][0]['slug'], $first['results'][0]['slug'] );

		$second = $this->run_search(
			'deploy',
			array(
				'limit'  => 1,
				'offset' => 1,
			)
		);
		$this->assertSame( $full['results'][1]['slug'], $second['results'][0]['slug'] );

		$beyond = $this->run_search(
			'deploy',
			array(
				'limit'  => 1,
				'offset' => 999,
			)
		);
		$this->assertSame( array(), $beyond['results'] );
		$this->assertSame( $total, $beyond['total'] );
	}

	/**
	 * Highlight offsets point inside the snippet at matched text.
	 *
	 * @return void
	 */
	public function test_highlight_offsets_and_excerpt_alias() {
		$result = $this->run_search( '"quick brown fox"' );
		$item   = $result['results'][0];

		$this->assertSame( $item['snippet'], $item['excerpt'] );
		$this->assertNotEmpty( $item['highlights'] );

		foreach ( $item['highlights'] as $range ) {
			$this->assertArrayHasKey( 'start', $range );
			$this->assertArrayHasKey( 'end', $range );
			$this->assertGreaterThan( $range['start'], $range['end'] );
			$piece = NV_oOS_Docs_Hub_Search_Indexer::slice( $item['snippet'], $range['start'], $range['end'] - $range['start'] );
			$this->assertNotSame( '', $piece );
		}
		$first_text = NV_oOS_Docs_Hub_Search_Indexer::slice(
			$item['snippet'],
			$item['highlights'][0]['start'],
			$item['highlights'][0]['end'] - $item['highlights'][0]['start']
		);
		$this->assertSame( 'quick brown fox', strtolower( $first_text ) );
	}

	/**
	 * Visibility filtering hides drafts and context docs from guests.
	 *
	 * @return void
	 */
	public function test_visibility_filtering() {
		$guest = $this->run_search( 'deploy' );
		$slugs = array_column( $guest['results'], 'slug' );
		$this->assertNotContains( 'g-draft', $slugs );
		$this->assertNotContains( 'h-context', $slugs );

		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );

		$admin_result = $this->run_search( 'deploy' );
		$admin_slugs  = array_column( $admin_result['results'], 'slug' );
		$this->assertContains( 'g-draft', $admin_slugs );
		$this->assertContains( 'h-context', $admin_slugs );
	}

	/**
	 * Legacy v1 index rows (no chunks) still search via excerpt/body.
	 *
	 * @return void
	 */
	public function test_legacy_v1_rows_fallback() {
		$rows = array(
			array(
				'slug'        => 'home',
				'title'       => 'Home',
				'excerpt'     => 'Body for home landing',
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'tags'        => array( 'start' ),
			),
			array(
				'slug'        => 'guide',
				'title'       => 'Guide',
				'excerpt'     => 'Install instructions',
				'plugin_name' => 'NV oOS',
				'source'      => 'uploads',
				'tags'        => array( 'howto' ),
			),
		);

		$result = NV_oOS_Docs_Hub_Search::search(
			'Body',
			array(
				'index'    => $rows,
				'manifest' => array( 'slug_map' => array() ),
			)
		);
		$this->assertSame( 1, $result['total'] );
		$this->assertSame( 'home', $result['results'][0]['slug'] );
		$this->assertSame( $result['results'][0]['snippet'], $result['results'][0]['excerpt'] );
		$this->assertSame( '', $result['results'][0]['anchor'] );
		$this->assertArrayHasKey( 'highlights', $result['results'][0] );
	}

	/**
	 * Ties are broken deterministically by title then slug.
	 *
	 * @return void
	 */
	public function test_deterministic_tie_break() {
		$docs = array(
			array(
				'slug'   => 'z-doc',
				'title'  => 'Same Title',
				'source' => 'base',
				'chunks' => array(
					array(
						'text'   => 'quux token identical',
						'anchor' => '',
					),
				),
			),
			array(
				'slug'   => 'a-doc',
				'title'  => 'Same Title',
				'source' => 'base',
				'chunks' => array(
					array(
						'text'   => 'quux token identical',
						'anchor' => '',
					),
				),
			),
		);

		$result = $this->run_search( 'quux', array(), $docs );
		$this->assertSame( array( 'a-doc', 'z-doc' ), array_column( $result['results'], 'slug' ) );
	}

	/**
	 * Result limits are clamped.
	 *
	 * @return void
	 */
	public function test_limit_clamping_and_negative_offset() {
		$high = $this->run_search( 'deploy', array( 'limit' => 500 ) );
		$this->assertSame( 50, $high['limit'] );

		$low = $this->run_search( 'deploy', array( 'limit' => -3 ) );
		$this->assertSame( 1, $low['limit'] );

		$offset = $this->run_search( 'deploy', array( 'offset' => -10 ) );
		$this->assertSame( 0, $offset['offset'] );
	}

	/**
	 * Chunk retrieval helper returns the documented shape.
	 *
	 * @return void
	 */
	public function test_search_chunks_shape() {
		$docs   = $this->fixture_docs();
		$bundle = NV_oOS_Docs_Hub_Search_Indexer::build_bundle( $docs, array( 'cache_version' => 'test' ) );
		$chunks = NV_oOS_Docs_Hub_Search::search_chunks(
			'quick brown fox',
			5,
			0.0,
			array(
				'bundle'   => $bundle,
				'manifest' => array( 'slug_map' => array() ),
			)
		);

		$this->assertNotEmpty( $chunks );
		$first = $chunks[0];
		$this->assertSame( 'd-phrase', $first['slug'] );
		$this->assertSame( 'fox', $first['anchor'] );
		$this->assertStringContainsString( 'quick brown fox', $first['text'] );
		$this->assertArrayHasKey( 'title', $first );
		$this->assertArrayHasKey( 'url', $first );
		$this->assertGreaterThan( 0, $first['score'] );
	}

	/**
	 * A missing index returns empty results with the fallback flag.
	 *
	 * @return void
	 */
	public function test_missing_index_fallback() {
		$result = NV_oOS_Docs_Hub_Search::search( 'anything' );
		$this->assertSame( 0, $result['total'] );
		$this->assertSame( array(), $result['results'] );
		$this->assertTrue( ! empty( $result['fallback'] ) );
		$this->assertSame( 'anything', $result['query'] );
	}
}
