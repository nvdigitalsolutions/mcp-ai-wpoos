<?php
/**
 * Tests for WP_MCP_AI_Seed_Guard.
 *
 * The guard is the single choke point that keeps a seeder from re-entering
 * itself: registry-derived ceiling, atomic per-dataset lock, and a versioned
 * completion gate that survives the `notoptions` negative cache.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

/**
 * Test class for WP_MCP_AI_Seed_Guard.
 */
class Test_Seed_Guard extends WP_UnitTestCase {

	/**
	 * Dataset keys touched by these tests.
	 *
	 * @var string[]
	 */
	private $datasets = array( 'teams', 'task_plans' );

	/**
	 * Reset runtime caches and remove guard options before each test.
	 */
	public function setUp(): void {
		parent::setUp();

		WP_MCP_AI_Seed_Guard::reset_runtime_state();

		foreach ( $this->datasets as $dataset ) {
			$gate = WP_MCP_AI_Seed_Guard::gate_option( $dataset );

			if ( '' !== $gate ) {
				delete_option( $gate );
			}

			delete_option( WP_MCP_AI_Seed_Guard::LOCK_PREFIX . $dataset );
		}
	}

	/**
	 * Remove anything the test wrote.
	 */
	public function tearDown(): void {
		foreach ( $this->datasets as $dataset ) {
			$config = WP_MCP_AI_Seed_Guard::dataset( $dataset );

			if ( $config ) {
				if ( ! empty( $config['gate_option'] ) ) {
					delete_option( $config['gate_option'] );
				}
				if ( ! empty( $config['version_option'] ) ) {
					delete_option( $config['version_option'] );
				}
			}

			delete_option( WP_MCP_AI_Seed_Guard::LOCK_PREFIX . $dataset );
		}

		WP_MCP_AI_Seed_Guard::reset_runtime_state();

		parent::tearDown();
	}

	/**
	 * The registry parses and declares the canonical counts.
	 */
	public function test_registry_declares_canonical_counts() {
		$teams = WP_MCP_AI_Seed_Guard::dataset( 'teams' );

		$this->assertIsArray( $teams, 'The teams dataset is missing from the seed registry.' );
		$this->assertSame( 103, WP_MCP_AI_Seed_Guard::expected_count( 'teams' ) );
		$this->assertSame( 'mcp_ai_team', $teams['post_type'] );

		$task_plans = WP_MCP_AI_Seed_Guard::dataset( 'task_plans' );

		$this->assertIsArray( $task_plans, 'The task_plans dataset is missing from the seed registry.' );
		$this->assertSame( 8, WP_MCP_AI_Seed_Guard::expected_count( 'task_plans' ) );

		$this->assertNull( WP_MCP_AI_Seed_Guard::dataset( 'no_such_dataset' ) );
	}

	/**
	 * The ceiling is the expected count plus the declared headroom.
	 */
	public function test_ceiling_is_expected_count_plus_headroom() {
		// 103 * 1.1 = 113.3, rounded up.
		$this->assertSame( 114, WP_MCP_AI_Seed_Guard::ceiling( 'teams' ) );
		// 8 * 1.1 = 8.8, rounded up.
		$this->assertSame( 9, WP_MCP_AI_Seed_Guard::ceiling( 'task_plans' ) );
		// Datasets that do not enforce a ceiling return null.
		$this->assertNull( WP_MCP_AI_Seed_Guard::ceiling( 'professions' ) );
	}

	/**
	 * A lock is exclusive and can only be released by its owner.
	 */
	public function test_acquire_is_exclusive_and_owner_released() {
		$token = WP_MCP_AI_Seed_Guard::acquire( 'teams' );

		$this->assertIsString( $token );
		$this->assertSame( 32, strlen( str_replace( '-', '', $token ) ) );
		$this->assertTrue( WP_MCP_AI_Seed_Guard::is_locked( 'teams' ) );

		$this->assertFalse(
			WP_MCP_AI_Seed_Guard::acquire( 'teams' ),
			'A second acquire must fail while the first lock is live.'
		);

		$this->assertFalse(
			WP_MCP_AI_Seed_Guard::release( 'teams', 'not-the-token' ),
			'A non-owner must not be able to release the lock.'
		);

		$this->assertTrue( WP_MCP_AI_Seed_Guard::release( 'teams', $token ) );
		$this->assertFalse( WP_MCP_AI_Seed_Guard::is_locked( 'teams' ) );
	}

	/**
	 * An expired lock is taken over instead of wedging seeding forever.
	 */
	public function test_expired_lock_is_taken_over() {
		update_option(
			WP_MCP_AI_Seed_Guard::LOCK_PREFIX . 'teams',
			array(
				'token'   => 'stale',
				'expires' => time() - 10,
				'started' => time() - 310,
				'owner'   => 'test',
			),
			'',
			'no'
		);

		$this->assertFalse( WP_MCP_AI_Seed_Guard::is_locked( 'teams' ) );

		$token = WP_MCP_AI_Seed_Guard::acquire( 'teams' );

		$this->assertIsString( $token );
		$this->assertNotSame( 'stale', $token );
	}

	/**
	 * A completed gate is honoured even when `notoptions` claims it is absent.
	 */
	public function test_is_seeded_survives_the_notoptions_negative_cache() {
		$gate = WP_MCP_AI_Seed_Guard::gate_option( 'teams' );

		delete_option( $gate );
		WP_MCP_AI_Seed_Guard::bust_option_cache( $gate );

		// Poison the negative cache, then write the row behind its back.
		$notoptions               = wp_cache_get( 'notoptions', 'options' );
		$notoptions               = is_array( $notoptions ) ? $notoptions : array();
		$notoptions[ $gate ]      = true;
		wp_cache_set( 'notoptions', $notoptions, 'options' );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Test fixture; bypasses the options API deliberately.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
				$gate,
				'1'
			)
		);
		wp_cache_delete( $gate, 'options' );

		$this->assertTrue(
			WP_MCP_AI_Seed_Guard::is_seeded( 'teams' ),
			'is_seeded() must re-read through the database after clearing notoptions.'
		);
	}

	/**
	 * run() skips a dataset whose gate is already set.
	 */
	public function test_run_skips_when_already_seeded() {
		WP_MCP_AI_Seed_Guard::mark_seeded( 'task_plans' );

		$called = false;
		$result = WP_MCP_AI_Seed_Guard::run(
			'task_plans',
			static function () use ( &$called ) {
				$called = true;
				return true;
			}
		);

		$this->assertSame( 'skipped', $result['status'] );
		$this->assertFalse( $called, 'The callback must not run when the gate is set.' );
	}

	/**
	 * run() reports a held lock without invoking the callback.
	 */
	public function test_run_reports_locked() {
		$token = WP_MCP_AI_Seed_Guard::acquire( 'task_plans' );

		$called = false;
		$result = WP_MCP_AI_Seed_Guard::run(
			'task_plans',
			static function () use ( &$called ) {
				$called = true;
				return true;
			}
		);

		$this->assertSame( 'locked', $result['status'] );
		$this->assertFalse( $called );

		WP_MCP_AI_Seed_Guard::release( 'task_plans', $token );
	}

	/**
	 * run() marks the gate and records the registry version on success.
	 */
	public function test_run_marks_seeded_and_records_version() {
		$result = WP_MCP_AI_Seed_Guard::run(
			'task_plans',
			static function () {
				return true;
			}
		);

		$config = WP_MCP_AI_Seed_Guard::dataset( 'task_plans' );

		$this->assertSame( 'seeded', $result['status'] );
		$this->assertTrue( (bool) get_option( $config['gate_option'] ) );
		$this->assertSame( $config['version'], get_option( $config['version_option'] ) );
		$this->assertFalse(
			WP_MCP_AI_Seed_Guard::is_locked( 'task_plans' ),
			'The lock must be released after a successful run.'
		);
	}

	/**
	 * A failing callback leaves the gate unset and releases the lock.
	 */
	public function test_run_leaves_gate_unset_on_error() {
		$result = WP_MCP_AI_Seed_Guard::run(
			'task_plans',
			static function () {
				return new WP_Error( 'boom', 'Seeding failed.' );
			}
		);

		$config = WP_MCP_AI_Seed_Guard::dataset( 'task_plans' );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertSame( 'Seeding failed.', $result['error'] );
		$this->assertFalse( (bool) get_option( $config['gate_option'] ) );
		$this->assertFalse( WP_MCP_AI_Seed_Guard::is_locked( 'task_plans' ) );
	}

	/**
	 * An unknown dataset is rejected rather than silently seeded.
	 */
	public function test_run_rejects_unknown_dataset() {
		$result = WP_MCP_AI_Seed_Guard::run( 'not_a_dataset', '__return_true' );

		$this->assertSame( 'failed', $result['status'] );
		$this->assertStringContainsString( 'Unknown seed dataset', $result['error'] );
	}
}
