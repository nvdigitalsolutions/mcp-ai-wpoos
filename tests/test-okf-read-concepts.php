<?php
/**
 * Tests for the okf_read_concepts batch tool.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
class WP_MCP_AI_OKF_Read_Concepts_Tool_Test extends WP_UnitTestCase {

	/**
	 * Temporary uploads root.
	 *
	 * @var string
	 */
	private $test_uploads_dir;

	/**
	 * Set up.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->test_uploads_dir = sys_get_temp_dir() . '/wp-mcp-ai-test-okf-batch-' . uniqid();
		mkdir( $this->test_uploads_dir, 0755, true );

		add_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );

		wp_set_current_user( 1 );
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		remove_filter( 'upload_dir', array( $this, 'filter_upload_dir' ) );
		$this->recursive_rmdir( $this->test_uploads_dir );

		parent::tearDown();
	}

	/**
	 * Redirect uploads to the temp root.
	 *
	 * @param array $upload_dir Upload dir data.
	 * @return array
	 */
	public function filter_upload_dir( $upload_dir ) {
		$upload_dir['basedir'] = $this->test_uploads_dir;
		return $upload_dir;
	}

	/**
	 * Seed a small bundle: one short concept, one long one.
	 *
	 * @return void
	 */
	private function seed_bundle() {
		$manager = new WP_MCP_AI_OKF_Bundle_Manager();
		$writer  = new WP_MCP_AI_OKF_Writer( $manager->resolve_bundle_root( 'batch-read-test', true ) );

		$writer->write_concept(
			'policies/alpha',
			array(
				'type'   => 'Policy',
				'title'  => 'Alpha',
				'status' => 'stable',
			),
			'Alpha body.'
		);

		$writer->write_concept(
			'policies/beta',
			array(
				'type'   => 'Policy',
				'title'  => 'Beta',
				'status' => 'stable',
			),
			str_repeat( 'beta ', 500 )
		);
	}

	/**
	 * Several concepts come back from one call.
	 */
	public function test_reads_several_concepts_in_one_call() {
		$this->seed_bundle();

		$tool   = new WP_MCP_AI_Tool_OKF_Read_Concepts();
		$result = $tool->execute(
			array(
				'bundle'      => 'batch-read-test',
				'concept_ids' => array( 'policies/alpha', 'policies/beta' ),
			)
		);

		$this->assertIsArray( $result );
		$this->assertTrue( $result['success'] );
		$this->assertCount( 2, $result['concepts'] );
		$this->assertSame( 'policies/alpha', $result['concepts'][0]['concept_id'] );
		$this->assertSame( 'Alpha body.', trim( $result['concepts'][0]['body'] ) );
		$this->assertSame( 'Policy', $result['concepts'][0]['type'] );
		$this->assertEmpty( $result['missing'] );
	}

	/**
	 * A bad id is reported, not fatal.
	 */
	public function test_missing_concept_is_reported_without_failing_the_batch() {
		$this->seed_bundle();

		$tool   = new WP_MCP_AI_Tool_OKF_Read_Concepts();
		$result = $tool->execute(
			array(
				'bundle'      => 'batch-read-test',
				'concept_ids' => array( 'policies/alpha', 'policies/does-not-exist' ),
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertCount( 1, $result['concepts'] );
		$this->assertArrayHasKey( 'policies/does-not-exist', $result['missing'] );
	}

	/**
	 * Long bodies are capped and the cap is signalled.
	 */
	public function test_body_is_capped_and_flagged() {
		$this->seed_bundle();

		$tool   = new WP_MCP_AI_Tool_OKF_Read_Concepts();
		$result = $tool->execute(
			array(
				'bundle'         => 'batch-read-test',
				'concept_ids'    => array( 'policies/beta' ),
				'body_max_chars' => 500,
			)
		);

		$concept = $result['concepts'][0];
		$this->assertTrue( $concept['body_truncated'] );
		$this->assertLessThan( 600, strlen( $concept['body'] ) );
	}

	/**
	 * More ids than the cap are sliced, not rejected.
	 */
	public function test_more_than_the_cap_is_sliced() {
		$this->seed_bundle();

		$ids = array();
		for ( $i = 0; $i < 15; $i++ ) {
			$ids[] = 'policies/alpha';
		}

		$tool   = new WP_MCP_AI_Tool_OKF_Read_Concepts();
		$result = $tool->execute(
			array(
				'bundle'      => 'batch-read-test',
				'concept_ids' => $ids,
			)
		);

		$this->assertTrue( $result['success'] );
		$this->assertLessThanOrEqual( WP_MCP_AI_Tool_OKF_Read_Concepts::MAX_CONCEPTS, count( $result['concepts'] ) );
	}

	/**
	 * Nested frontmatter survives escaping.
	 *
	 * OKF v0.2 provenance records are lists of objects. A one-level
	 * array_map( 'strval' ) both raises "Array to string conversion" and
	 * replaces the record with the literal string "Array".
	 */
	public function test_nested_frontmatter_is_preserved() {
		$this->seed_bundle();

		$manager = new WP_MCP_AI_OKF_Bundle_Manager();
		$root    = $manager->resolve_bundle_root( 'batch-read-test' );

		$concept = "---\n"
			. "type: Policy\n"
			. "title: Nested\n"
			. "status: stable\n"
			. "verified:\n"
			. "  - by: 'machine:test'\n"
			. "    at: '2026-12-09'\n"
			. "---\n"
			. "\n"
			. "Nested body.\n";

		file_put_contents( $root . '/policies/nested.md', $concept );

		$tool   = new WP_MCP_AI_Tool_OKF_Read_Concepts();
		$result = $tool->execute(
			array(
				'bundle'      => 'batch-read-test',
				'concept_ids' => array( 'policies/nested' ),
			)
		);

		$this->assertTrue( $result['success'] );
		$verified = $result['concepts'][0]['frontmatter']['verified'];
		$this->assertIsArray( $verified );
		$this->assertSame( 'machine:test', $verified[0]['by'] );
		$this->assertSame( '2026-12-09', $verified[0]['at'] );
	}

	/**
	 * Remove a directory tree.
	 *
	 * @param string $dir Directory.
	 * @return void
	 */
	private function recursive_rmdir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ( $iterator as $file_info ) {
			if ( $file_info->isDir() ) {
				rmdir( $file_info->getPathname() );
			} else {
				unlink( $file_info->getPathname() );
			}
		}

		rmdir( $dir );
	}
}
