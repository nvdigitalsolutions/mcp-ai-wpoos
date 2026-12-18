<?php
/**
 * Tests for the Docs Hub frontmatter v2 parser/normalizer.
 *
 * @package NV_oOS_Docs_Hub
 * @since   0.6.0
 */

/**
 * Frontmatter parser tests.
 */
class Test_Docs_Hub_Frontmatter extends WP_UnitTestCase {

	/**
	 * Parser instance.
	 *
	 * @var NV_oOS_Docs_Hub_Frontmatter
	 */
	private $parser;

	/**
	 * Set up before each test.
	 *
	 * @return void
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'NVOOS_DOCS_HUB_PATH' ) ) {
			define( 'NVOOS_DOCS_HUB_PATH', dirname( __DIR__ ) . '/' );
		}
		if ( ! defined( 'NVOOS_DOCS_HUB_VERSION' ) ) {
			define( 'NVOOS_DOCS_HUB_VERSION', '0.6.0' );
		}

		require_once NVOOS_DOCS_HUB_PATH . 'includes/class-nvoos-docs-hub-frontmatter.php';
		$this->parser = new NV_oOS_Docs_Hub_Frontmatter();
	}

	/**
	 * Quoted strings preserve colons, escapes and inner hashes.
	 *
	 * @return void
	 */
	public function test_quoted_strings_and_colons() {
		$doc    = "---\ntitle: \"Hello: World\"\nsubtitle: 'It''s: fine'\nnote: \"Escaped \\\"quote\\\" and \\\\ backslash\"\nplain: Value # trailing comment\nhash: \"#kept\"\n---\n\n# Body";
		$result = $this->parser->parse( $doc );
		$data   = $result['data'];
		$errors = $result['errors'];

		$this->assertEmpty( $errors );
		$this->assertSame( 'Hello: World', $data['title'] );
		$this->assertSame( "It's: fine", $data['subtitle'] );
		$this->assertSame( 'Escaped "quote" and \\ backslash', $data['note'] );
		$this->assertSame( 'Value', $data['plain'] );
		$this->assertSame( '#kept', $data['hash'] );
	}

	/**
	 * Inline flow arrays and block lists parse into PHP arrays.
	 *
	 * @return void
	 */
	public function test_arrays_inline_and_block() {
		$doc = "---\ntags: [alpha, \"beta, gamma\", 3]\nkeywords:\n  - one\n  - two\nempty: []\n---\n";
		$out = $this->parser->parse( $doc );

		$this->assertEmpty( $out['errors'] );
		$this->assertSame( array( 'alpha', 'beta, gamma', 3 ), $out['data']['tags'] );
		$this->assertSame( array( 'one', 'two' ), $out['data']['keywords'] );
		$this->assertSame( array(), $out['data']['empty'] );
	}

	/**
	 * Nested maps parse up to depth 3 and deeper maps are rejected.
	 *
	 * @return void
	 */
	public function test_nested_maps_and_depth_limit() {
		$doc = "---\nverification:\n  status: verified\n  expiresAt: \"2027-01-15\"\n  owner: docs-team\nmetadata:\n  product: core\n  tier: 1\nstructuredData:\n  type: TechArticle\n  about:\n    name: Docs\n---\n";
		$out = $this->parser->parse( $doc );

		$this->assertEmpty( $out['errors'] );
		$this->assertSame( 'verified', $out['data']['verification']['status'] );
		$this->assertSame( '2027-01-15', $out['data']['verification']['expiresAt'] );
		$this->assertSame( 'core', $out['data']['metadata']['product'] );
		$this->assertSame( 'Docs', $out['data']['structuredData']['about']['name'] );

		$deep  = "---\na:\n  b:\n    c:\n      d:\n        e: 1\n---\n";
		$out2  = $this->parser->parse( $deep );
		$codes = wp_list_pluck( $out2['errors'], 'code' );
		$this->assertContains( 'max_depth_exceeded', $codes );
	}

	/**
	 * Booleans, nulls, integers and floats coerce correctly.
	 *
	 * @return void
	 */
	public function test_scalar_types() {
		$doc = "---\na: true\nb: FALSE\nc: null\nd: ~\ne: 42\nf: -7\ng: 3.14\nh: 1.0e3\nquoted: \"42\"\n---\n";
		$out = $this->parser->parse( $doc );

		$this->assertEmpty( $out['errors'] );
		$this->assertTrue( $out['data']['a'] );
		$this->assertFalse( $out['data']['b'] );
		$this->assertNull( $out['data']['c'] );
		$this->assertNull( $out['data']['d'] );
		$this->assertSame( 42, $out['data']['e'] );
		$this->assertSame( -7, $out['data']['f'] );
		$this->assertSame( 3.14, $out['data']['g'] );
		$this->assertSame( 1000.0, $out['data']['h'] );
		$this->assertSame( '42', $out['data']['quoted'] );
	}

	/**
	 * UTF-8 BOM and CRLF line endings are tolerated.
	 *
	 * @return void
	 */
	public function test_bom_and_crlf() {
		$doc = "\xEF\xBB\xBF---\r\ntitle: CRLF Page\r\norder: 2\r\n---\r\n\r\n# Body";
		$out = $this->parser->parse( $doc );

		$this->assertEmpty( $out['errors'] );
		$this->assertSame( 'CRLF Page', $out['data']['title'] );
		$this->assertSame( 2, $out['data']['order'] );
	}

	/**
	 * Malformed lines and arrays return parse errors without failing.
	 *
	 * @return void
	 */
	public function test_malformed_yaml_returns_errors() {
		$doc = "---\ntitle: Good\nthis is not yaml\ntags: [a, b\norder: 4\n---\n";
		$out = $this->parser->parse( $doc );

		$codes = wp_list_pluck( $out['errors'], 'code' );
		$this->assertContains( 'malformed_line', $codes );
		$this->assertContains( 'malformed_array', $codes );
		$this->assertSame( 'Good', $out['data']['title'] );
		$this->assertSame( 4, $out['data']['order'] );
	}

	/**
	 * Oversized frontmatter values and blocks are capped with errors.
	 *
	 * @return void
	 */
	public function test_limits_and_caps() {
		$long = str_repeat( 'a', 9000 );
		$out  = $this->parser->parse( "---\ndescription: {$long}\n---\n" );

		$this->assertSame( NV_oOS_Docs_Hub_Frontmatter::MAX_STRING_LENGTH, strlen( $out['data']['description'] ) );
		$this->assertContains( 'value_truncated', wp_list_pluck( $out['errors'], 'code' ) );

		// > 100 keys.
		$many_lines = "---\n";
		for ( $i = 0; $i < 120; $i++ ) {
			$many_lines .= sprintf( "k%03d: value\n", $i );
		}
		$many_lines .= "---\n";
		$capped      = $this->parser->parse( $many_lines );
		$this->assertContains( 'max_keys_exceeded', wp_list_pluck( $capped['errors'], 'code' ) );

		// > 100 list items.
		$items    = implode(
			', ',
			array_map(
				static function ( $n ) {
					return 'item' . $n;
				},
				range( 1, 150 )
			)
		);
		$list_out = $this->parser->parse( "---\ntags: [{$items}]\n---\n" );
		$this->assertCount( NV_oOS_Docs_Hub_Frontmatter::MAX_LIST_ITEMS, $list_out['data']['tags'] );
		$this->assertContains( 'max_list_items_exceeded', wp_list_pluck( $list_out['errors'], 'code' ) );

		// Oversized block.
		$oversized = "---\nbig: " . str_repeat( 'x', 40000 ) . "\n---\n";
		$big_out   = $this->parser->parse( $oversized );
		$this->assertContains( 'frontmatter_too_large', wp_list_pluck( $big_out['errors'], 'code' ) );
	}

	/**
	 * Unknown keys (including nested maps) are preserved.
	 *
	 * @return void
	 */
	public function test_unknown_keys_preserved() {
		$doc = "---\ntitle: Page\ncustomKey: hello\ncustomMap:\n  nested: yes\n---\n";
		$out = $this->parser->parse( $doc );

		$this->assertSame( 'hello', $out['data']['customKey'] );
		$this->assertSame( 'yes', $out['data']['customMap']['nested'] );
	}

	/**
	 * Tabs in indentation are coerced to spaces and reported.
	 *
	 * @return void
	 */
	public function test_tab_indentation_coerced() {
		$doc = "---\nverification:\n\tstatus: verified\n---\n";
		$out = $this->parser->parse( $doc );

		$this->assertSame( 'verified', $out['data']['verification']['status'] );
		$this->assertContains( 'tab_indentation', wp_list_pluck( $out['errors'], 'code' ) );
	}

	/**
	 * Normalization produces the schema-v2 metadata contract.
	 *
	 * @return void
	 */
	public function test_normalize_schema_and_defaults() {
		$doc    = "---\ntitle: Page\ndescription: A summary\ntype: how-to\nstatus: draft\nhidden: true\nnoindex: true\nsearchable: false\nboost: 2.5\ntags: [a, b]\naudience: [Engineering]\nowner: team\nreview_interval_days: 30\naliases: [old-slug]\nredirect_from: [legacy-slug]\nverification:\n  status: verified\n  expiresAt: \"2030-01-01\"\n---\n";
		$parsed = $this->parser->parse( $doc );
		$meta   = $this->parser->normalize( $parsed['data'], strtotime( '2026-12-18 00:00:00 UTC' ) );

		$this->assertSame( 'Page', $meta['title'] );
		$this->assertSame( 'A summary', $meta['description'] );
		$this->assertSame( 'how-to', $meta['type'] );
		$this->assertSame( 'draft', $meta['status'] );
		$this->assertTrue( $meta['hidden'] );
		$this->assertTrue( $meta['noindex'] );
		$this->assertFalse( $meta['searchable'] );
		$this->assertSame( 2.5, $meta['boost'] );
		$this->assertSame( array( 'a', 'b' ), $meta['tags'] );
		$this->assertSame( array( 'engineering' ), $meta['audience'] );
		$this->assertSame( 'team', $meta['owner'] );
		$this->assertSame( 30, $meta['review_interval_days'] );
		$this->assertSame( array( 'old-slug', 'legacy-slug' ), $meta['aliases'] );
		$this->assertSame( 'verified', $meta['verification_effective'] );
		$this->assertGreaterThan( 0, $meta['verification']['expires_at'] );

		// Safe defaults for absent/invalid enum values.
		$defaults = $this->parser->normalize(
			array(
				'type'   => 'bogus',
				'status' => 'bogus',
			),
			100
		);
		$this->assertSame( '', $defaults['type'] );
		$this->assertSame( 'draft', $defaults['status'] );
		$this->assertSame( 1.0, $defaults['boost'] );
		$this->assertTrue( $defaults['searchable'] );
		$this->assertSame( 'not_verified', $defaults['verification_effective'] );

		$bad_boost = $this->parser->normalize( array( 'boost' => 99 ), 100 );
		$this->assertSame( 1.0, $bad_boost['boost'] );
	}

	/**
	 * Expiry computation marks past dates expired and absent verification not_verified.
	 *
	 * @return void
	 */
	public function test_verification_expiry_computation() {
		$data = array(
			'verification' => array(
				'status'    => 'verified',
				'expiresAt' => '2026-01-01',
			),
		);

		$expired = $this->parser->normalize( $data, strtotime( '2026-06-01 00:00:00 UTC' ) );
		$this->assertSame( 'expired', $expired['verification_effective'] );

		$current = $this->parser->normalize( $data, strtotime( '2025-12-01 00:00:00 UTC' ) );
		$this->assertSame( 'verified', $current['verification_effective'] );

		$missing = $this->parser->normalize( array(), strtotime( '2026-01-01 00:00:00 UTC' ) );
		$this->assertSame( 'not_verified', $missing['verification_effective'] );
	}

	/**
	 * Date parsing treats date-only values as end of day UTC.
	 *
	 * @return void
	 */
	public function test_parse_date() {
		$ts = NV_oOS_Docs_Hub_Frontmatter::parse_date( '2026-01-15' );
		$this->assertSame( strtotime( '2026-01-15 23:59:59 UTC' ), $ts );
		$this->assertSame( strtotime( '2026-01-15 10:00:00 UTC' ), NV_oOS_Docs_Hub_Frontmatter::parse_date( '2026-01-15T10:00:00Z' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Frontmatter::parse_date( '' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Frontmatter::parse_date( 'not-a-date' ) );
		$this->assertNull( NV_oOS_Docs_Hub_Frontmatter::parse_date( '2026-13-40' ) );
	}

	/**
	 * Helper predicates reflect status, hidden, searchable and noindex.
	 *
	 * @return void
	 */
	public function test_helper_predicates() {
		$published = $this->parser->normalize( array( 'status' => 'published' ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Frontmatter::is_public( $published ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Frontmatter::is_searchable( $published ) );
		$this->assertTrue( NV_oOS_Docs_Hub_Frontmatter::is_indexable( $published ) );

		$gated = $this->parser->normalize(
			array(
				'status'   => 'published',
				'audience' => array( 'eng' ),
			)
		);
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_public( $gated ) );

		$hidden = $this->parser->normalize(
			array(
				'status' => 'published',
				'hidden' => true,
			)
		);
		$this->assertTrue( NV_oOS_Docs_Hub_Frontmatter::is_public( $hidden ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_searchable( $hidden ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_indexable( $hidden ) );

		$noidex = $this->parser->normalize(
			array(
				'status'     => 'published',
				'noindex'    => true,
				'searchable' => false,
			)
		);
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_indexable( $noidex ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_searchable( $noidex ) );

		$draft = $this->parser->normalize( array( 'status' => 'draft' ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_public( $draft ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_searchable( $draft ) );
		$this->assertFalse( NV_oOS_Docs_Hub_Frontmatter::is_indexable( $draft ) );
	}

	/**
	 * Markdown without a frontmatter block yields empty data and no errors.
	 *
	 * @return void
	 */
	public function test_no_frontmatter() {
		$out = $this->parser->parse( "# Just a heading\n\nBody text." );
		$this->assertSame( array(), $out['data'] );
		$this->assertSame( array(), $out['errors'] );
	}

	/**
	 * Dump() round-trips known schema keys, nested maps, lists and unknown keys.
	 *
	 * @return void
	 */
	public function test_dump_round_trips_known_and_unknown_keys() {
		$data = array(
			'title'                => 'Getting Started: A "Quick" Guide',
			'description'          => "Line one\nLine two # not a comment",
			'order'                => 5,
			'status'               => 'published',
			'type'                 => 'how-to',
			'tags'                 => array( 'setup', 'beginner guides', 'v1.0' ),
			'audience'             => array(),
			'owner'                => 'docs@example.org',
			'aliases'              => array( 'old-slug', 'guide/legacy' ),
			'hidden'               => true,
			'noindex'              => false,
			'boost'                => 1.5,
			'review_interval_days' => 90,
			'verification'         => array(
				'status'     => 'verified',
				'expiresAt'  => '2027-01-01',
				'verifiedBy' => 3,
			),
			'metadata'             => array(
				'nested' => array(
					'deep' => 'value',
					'flag' => true,
				),
			),
			'custom_unknown'       => 'kept as-is',
			'numeric_like'         => '12345',
			'bool_like'            => 'true',
		);

		$yaml = $this->parser->dump( $data );
		$this->assertStringContainsString( 'title: "Getting Started: A \\"Quick\\" Guide"', $yaml );
		$doc    = "---\n" . $yaml . "---\n\n# Body\n";
		$parsed = $this->parser->parse( $doc );

		$this->assertSame( array(), $parsed['errors'] );
		$this->assertEquals( $data, $parsed['data'] );
		$this->assertSame( 'Getting Started: A "Quick" Guide', $parsed['data']['title'] );
		$this->assertSame( "Line one\nLine two # not a comment", $parsed['data']['description'] );
		$this->assertSame( array( 'old-slug', 'guide/legacy' ), $parsed['data']['aliases'] );
		$this->assertSame( 'kept as-is', $parsed['data']['custom_unknown'] );

		// Known keys are written first in canonical order; unknown keys follow.
		$this->assertLessThan( strpos( $yaml, 'custom_unknown' ), strpos( $yaml, 'title' ) );
		$this->assertLessThan( strpos( $yaml, 'aliases' ), strpos( $yaml, 'owner' ) );
	}

	/**
	 * Dump() quotes ambiguous scalars so they round-trip as strings.
	 *
	 * @return void
	 */
	public function test_dump_quotes_ambiguous_strings() {
		$values = array( 'true', 'false', 'NULL', '123', '1.5', ' padded ', '- dash', '#hash', '[bracket', 'a: b', '', 'semi;colon', 'trailing ', "tab\tinside" );
		$data   = array();
		foreach ( $values as $index => $value ) {
			$data[ 'value_' . $index ] = $value;
		}
		$yaml   = $this->parser->dump( $data );
		$parsed = $this->parser->parse( "---\n" . $yaml . "---\n" );

		$this->assertSame( array(), $parsed['errors'] );
		foreach ( $values as $index => $value ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Diagnostic message in a test assertion.
			$this->assertSame( $value, $parsed['data'][ 'value_' . $index ], 'Round-trip failed for: ' . var_export( $value, true ) );
		}
	}

	/**
	 * Dump() ignores objects/nested list maps and handles empty input.
	 *
	 * @return void
	 */
	public function test_dump_handles_empty_and_unsupported_values() {
		$this->assertSame( '', $this->parser->dump( array() ) );
		$this->assertSame( '', $this->parser->dump( 'not-an-array' ) );

		$data   = array(
			'title'   => 'Valid',
			'object'  => new stdClass(),
			'mixed'   => array( 'ok', array( 'nested' => 'drop' ), 'fine' ),
			'empty'   => array(),
			'nullval' => null,
		);
		$yaml   = $this->parser->dump( $data );
		$parsed = $this->parser->parse( "---\n" . $yaml . "---\n" );

		$this->assertSame( array(), $parsed['errors'] );
		$this->assertSame( 'Valid', $parsed['data']['title'] );
		$this->assertArrayNotHasKey( 'object', $parsed['data'] );
		$this->assertSame( array( 'ok', 'fine' ), $parsed['data']['mixed'] );
		$this->assertSame( array(), $parsed['data']['empty'] );
		$this->assertNull( $parsed['data']['nullval'] );
	}
}
