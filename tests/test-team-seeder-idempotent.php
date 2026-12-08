<?php
/**
 * Idempotency tests for WP_MCP_AI_Team_Seeder.
 *
 * A team seeder that runs twice must not create a second row per team. The
 * regression this guards against produced tens of thousands of duplicate
 * teams on a fresh install: `admin_init` re-entered the seeder, and every pass
 * blind-inserted the whole catalogue.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for team seeder idempotency.
 */
class Test_Team_Seeder_Idempotent extends WP_UnitTestCase {

	/**
	 * Reset the guard and clear its options before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-seed-guard.php';

		if ( ! class_exists( 'WP_MCP_AI_Team_CPT' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/teams/class-wp-mcp-ai-team-cpt.php';
		}

		require_once WP_MCP_AI_PATH . 'includes/teams/class-wp-mcp-ai-team-seeder.php';

		WP_MCP_AI_Seed_Guard::reset_runtime_state();
		WP_MCP_AI_Seed_Guard::clear_gate( 'teams' );
		delete_option( WP_MCP_AI_Seed_Guard::LOCK_PREFIX . 'teams' );
	}

	/**
	 * Clear guard state after the test.
	 */
	public function tearDown(): void {
		WP_MCP_AI_Seed_Guard::clear_gate( 'teams' );
		delete_option( WP_MCP_AI_Seed_Guard::LOCK_PREFIX . 'teams' );
		WP_MCP_AI_Seed_Guard::reset_runtime_state();

		parent::tearDown();
	}

	/**
	 * One pass creates the catalogue and stays under the registry ceiling.
	 */
	public function test_seed_creates_catalogue_within_ceiling() {
		$result = WP_MCP_AI_Team_Seeder::seed_teams();

		$this->assertSame( 'seeded', $result['status'], isset( $result['error'] ) ? $result['error'] : '' );

		$count = WP_MCP_AI_Seed_Guard::count_posts( 'mcp_ai_team' );

		$this->assertGreaterThan( 0, $count, 'The seeder created no teams.' );
		$this->assertLessThanOrEqual(
			WP_MCP_AI_Seed_Guard::ceiling( 'teams' ),
			$count,
			'The seeder exceeded the registry ceiling.'
		);
	}

	/**
	 * A second pass is skipped by the gate and adds nothing.
	 */
	public function test_second_pass_is_skipped() {
		WP_MCP_AI_Team_Seeder::seed_teams();

		$before = WP_MCP_AI_Seed_Guard::count_posts( 'mcp_ai_team' );
		$result = WP_MCP_AI_Team_Seeder::seed_teams();
		$after  = WP_MCP_AI_Seed_Guard::count_posts( 'mcp_ai_team' );

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertSame( $before, $after, 'A skipped pass must not insert rows.' );
	}

	/**
	 * Even with the gate cleared, an existing team is never duplicated.
	 *
	 * This is the defence-in-depth case: a stale or unreadable gate re-arms
	 * the seeder, and the slug lookup still refuses to insert a second row.
	 */
	public function test_cleared_gate_does_not_duplicate_existing_team() {
		$existing_id = wp_insert_post(
			array(
				'post_type'   => WP_MCP_AI_Team_CPT::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Business Operations Team',
				'post_name'   => 'business_operations_team',
			),
			true
		);

		$this->assertIsInt( $existing_id );

		$result = WP_MCP_AI_Team_Seeder::seed_teams();

		$this->assertSame( 'seeded', $result['status'], isset( $result['error'] ) ? $result['error'] : '' );

		$matches = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Team_CPT::POST_TYPE,
				'post_status'    => 'any',
				'name'           => 'business_operations_team',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$this->assertCount( 1, $matches, 'The pre-existing team was duplicated.' );
		$this->assertSame( (int) $existing_id, (int) $matches[0] );
	}

	/**
	 * The repository upserts by slug even when the caller passes no ID.
	 */
	public function test_repository_upserts_by_slug_without_id() {
		require_once WP_MCP_AI_PATH . 'includes/repositories/class-wp-mcp-ai-team-repository.php';

		$repository = new WP_MCP_AI_Team_Repository();
		$data       = array(
			'title'       => 'Seeded Team',
			'slug'        => 'seeded_team',
			'description' => 'First pass.',
		);

		$first_id  = $repository->save( $data );
		$second_id = $repository->save( $data );

		$this->assertIsInt( $first_id );
		$this->assertSame( $first_id, $second_id, 'A second save must update the first row.' );

		$matches = get_posts(
			array(
				'post_type'      => WP_MCP_AI_Team_CPT::POST_TYPE,
				'post_status'    => 'any',
				'name'           => 'seeded_team',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		$this->assertCount( 1, $matches );
	}

	/**
	 * The lock blocks a concurrent pass from seeding twice.
	 */
	public function test_held_lock_prevents_a_concurrent_pass() {
		$token = WP_MCP_AI_Seed_Guard::acquire( 'teams' );

		$this->assertIsString( $token );

		$result = WP_MCP_AI_Team_Seeder::seed_teams();

		$this->assertSame( 'locked', $result['status'] );
		$this->assertSame( 0, WP_MCP_AI_Seed_Guard::count_posts( 'mcp_ai_team' ) );

		WP_MCP_AI_Seed_Guard::release( 'teams', $token );
	}
}
