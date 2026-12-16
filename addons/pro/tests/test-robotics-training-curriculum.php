<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local test fixtures, not remote URLs.
/**
 * Tests for the Robotics Training curriculum service: seed catalog,
 * validation, idempotent import, dry-run, cycle rejection and coverage.
 *
 * @package WP_MCP_AI_Pro
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   Proprietary
 */

/**
 * Class Test_Robotics_Training_Curriculum
 */
class Test_Robotics_Training_Curriculum extends WP_UnitTestCase {

	/**
	 * Set up: enable the toolkit and register the CPTs.
	 */
	public function setUp(): void {
		parent::setUp();

		if ( ! defined( 'WP_MCP_AI_PRO_PATH' ) ) {
			$this->markTestSkipped( 'Pro addon not active.' );
		}

		update_option( 'wp_mcp_ai_settings', array( 'enable_robotics_training_toolkit' => true ) );

		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-settings.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-standards.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-program-cpt.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-track-cpt.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-lesson-cpt.php';
		require_once WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/class-wp-mcp-ai-robotics-training-curriculum-service.php';

		WP_MCP_AI_Robotics_Training_Program_CPT::register();
		WP_MCP_AI_Robotics_Training_Track_CPT::register();
		WP_MCP_AI_Robotics_Training_Lesson_CPT::register();
	}

	/**
	 * Tear down.
	 */
	public function tearDown(): void {
		delete_option( 'wp_mcp_ai_settings' );
		parent::tearDown();
	}

	/**
	 * Load a JSON fixture from the toolkit fixtures directory.
	 *
	 * @param string $file Fixture filename.
	 * @return array
	 */
	private function fixture( $file ) {
		$path = WP_MCP_AI_PRO_PATH . 'includes/tools/robotics-training/tests/fixtures/' . $file;
		$this->assertFileExists( $path );

		return json_decode( (string) file_get_contents( $path ), true );
	}

	/**
	 * Create a training program post.
	 *
	 * @param string $title Program title.
	 * @return int
	 */
	private function create_program( $title = 'Robotics Training' ) {
		return (int) wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Robotics_Training_Program_CPT::POST_TYPE,
				'post_title'  => $title,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * The bundled seed catalog loads and validates with 1 track / 11 lessons.
	 */
	public function test_seed_catalog_loads_and_validates() {
		$seed = WP_MCP_AI_Robotics_Training_Curriculum_Service::seed_catalog();

		$this->assertIsArray( $seed );
		$this->assertCount( 1, $seed['tracks'] );
		$this->assertCount( 11, $seed['tracks'][0]['lessons'] );
		$this->assertTrue( WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $seed ) );
	}

	/**
	 * The mini catalog validates; a cycle and an unknown prerequisite are rejected.
	 */
	public function test_catalog_validation_rejects_cycles_and_unknown_prerequisites() {
		$mini     = $this->fixture( 'curriculum.json' );
		$prepared = WP_MCP_AI_Robotics_Training_Curriculum_Service::prepare_catalog( $mini );
		$this->assertIsArray( $prepared );
		$this->assertCount( 3, $prepared['tracks'][0]['lessons'] );

		$cycle = WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $this->fixture( 'curriculum-cycle.json' ) );
		$this->assertWPError( $cycle );
		$this->assertSame( 'robotics_curriculum_cycle', $cycle->get_error_code() );

		$unknown = $mini;
		$unknown['tracks'][0]['lessons'][0]['prerequisites'] = array( 'does-not-exist' );
		$unknown_result                                      = WP_MCP_AI_Robotics_Training_Curriculum_Service::validate_catalog( $unknown );
		$this->assertWPError( $unknown_result );
		$this->assertSame( 'robotics_unknown_prerequisite', $unknown_result->get_error_code() );
	}

	/**
	 * Import is idempotent in dry-run and real modes.
	 */
	public function test_import_is_idempotent_and_supports_dry_run() {
		$program_id = $this->create_program();
		$mini       = $this->fixture( 'curriculum.json' );

		// Dry-run reports creations but writes nothing.
		$dry = WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $mini, true );
		$this->assertIsArray( $dry );
		$this->assertTrue( $dry['dry_run'] );
		$this->assertSame( 1, $dry['created']['tracks'] );
		$this->assertSame( 3, $dry['created']['lessons'] );
		$this->assertEmpty( WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'any' ) ) );

		// Real import writes tracks and lessons.
		$first = WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $mini, false );
		$this->assertIsArray( $first );
		$this->assertSame( 1, $first['created']['tracks'] );
		$this->assertSame( 3, $first['created']['lessons'] );

		$lessons = WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'any' ) );
		$this->assertCount( 3, $lessons );

		// Prerequisites resolved to lesson IDs.
		$by_slug = array();
		foreach ( $lessons as $lesson ) {
			$by_slug[ $lesson['slug'] ] = $lesson;
		}
		$this->assertSame( array(), $by_slug['lesson-a']['prerequisites'] );
		$this->assertSame( array( (int) $by_slug['lesson-a']['id'] ), $by_slug['lesson-b']['prerequisites'] );

		// Re-import without changes: nothing created or updated.
		$second = WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $mini, false );
		$this->assertSame( 0, $second['created']['tracks'] );
		$this->assertSame( 0, $second['created']['lessons'] );
		$this->assertSame( 0, $second['updated'] );
		$this->assertGreaterThanOrEqual( 3, $second['skipped'] );

		// Changing a title marks the lesson as updated, not duplicated.
		$mini_changed                                     = $mini;
		$mini_changed['tracks'][0]['lessons'][1]['title'] = 'Lesson B Revised';
		$third = WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $mini_changed, false );
		$this->assertSame( 0, $third['created']['lessons'] );
		$this->assertSame( 1, $third['updated'] );
		$this->assertCount( 3, WP_MCP_AI_Robotics_Training_Curriculum_Service::list_lessons( $program_id, array( 'status' => 'any' ) ) );
	}

	/**
	 * Coverage matrix reports lessons, competencies and standards.
	 */
	public function test_coverage_matrix() {
		$program_id = $this->create_program();
		$mini       = $this->fixture( 'curriculum.json' );
		WP_MCP_AI_Robotics_Training_Curriculum_Service::import( $program_id, $mini, false );

		$coverage = WP_MCP_AI_Robotics_Training_Curriculum_Service::coverage( $program_id );

		$this->assertSame( 3, $coverage['lessons_count'] );
		$this->assertArrayHasKey( 'CTRL-A', $coverage['competencies'] );
		$this->assertArrayHasKey( 'CTRL-B', $coverage['competencies'] );
		$this->assertArrayHasKey( 'CTRL-C', $coverage['competencies'] );
		$this->assertArrayHasKey( 'wpilib:controls', $coverage['standards'] );
		$this->assertCount( 3, $coverage['standards']['wpilib:controls'] );
		$this->assertCount( 3, $coverage['matrix'] );
		$this->assertSame( array(), $coverage['gaps']['no_competencies'] );
		$this->assertSame( array(), $coverage['gaps']['no_objectives'] );
	}
}
