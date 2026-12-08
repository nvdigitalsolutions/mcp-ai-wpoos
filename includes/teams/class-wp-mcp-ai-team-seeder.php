<?php
/**
 * Team Seeder.
 *
 * Seeds default teams into the database on plugin activation.
 *
 * @package WP_MCP_AI
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 *
 * SPDX-License-Identifier: GPL-3.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeds default teams.
 */
class WP_MCP_AI_Team_Seeder {
	/**
	 * Option key to track if teams have been seeded.
	 *
	 * Kept for backwards compatibility. The authoritative gate now lives in
	 * the seed registry and is read through WP_MCP_AI_Seed_Guard.
	 */
	const SEEDED_OPTION = 'wp_mcp_ai_teams_seeded';

	/**
	 * Registry dataset key.
	 */
	const DATASET = 'teams';

	/**
	 * Action Scheduler / WP-Cron hook that performs the seed.
	 */
	const SEED_HOOK = 'wp_mcp_ai_seed_teams';

	/**
	 * Action Scheduler group.
	 */
	const AS_GROUP = 'wp-mcp-ai-seed';

	/**
	 * Initialize the seeder.
	 *
	 * The seeder never writes on the request that discovers it is missing.
	 * It queues one background job instead, so a re-entrant admin-ajax purge
	 * loop cannot re-enter the seeder.
	 */
	public static function init() {
		if ( ! self::ensure_guard() ) {
			return;
		}

		add_action( self::SEED_HOOK, array( __CLASS__, 'seed_teams' ) );

		if ( WP_MCP_AI_Seed_Guard::is_seeded( self::DATASET ) ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule_seed' ), 20 );
	}

	/**
	 * Queue the seed job when the gate is still unset.
	 *
	 * @return void
	 */
	public static function maybe_schedule_seed() {
		if ( WP_MCP_AI_Seed_Guard::is_seeded( self::DATASET ) ) {
			return;
		}

		self::schedule_seed();
	}

	/**
	 * Queue a single background seeding pass.
	 *
	 * Action Scheduler's unique flag is atomic at insert time, so repeated
	 * calls collapse to one pending action. Without Action Scheduler the
	 * WP-Cron guard does the same for the single event.
	 *
	 * @return bool True when a job is queued or already pending.
	 */
	public static function schedule_seed() {
		if ( ! self::ensure_guard() ) {
			return false;
		}

		if ( WP_MCP_AI_Seed_Guard::is_seeded( self::DATASET ) ) {
			return false;
		}

		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::SEED_HOOK, array(), self::AS_GROUP, true );
			return true;
		}

		if ( ! wp_next_scheduled( self::SEED_HOOK ) ) {
			wp_schedule_single_event( time() + 5, self::SEED_HOOK );
		}

		return true;
	}

	/**
	 * Seed default teams under the guard.
	 *
	 * @return array Guard result: skipped, locked, seeded, or failed.
	 */
	public static function seed_teams() {
		if ( ! self::ensure_guard() ) {
			return array(
				'status' => 'failed',
				'error'  => 'WP_MCP_AI_Seed_Guard is unavailable.',
			);
		}

		$result = WP_MCP_AI_Seed_Guard::run(
			self::DATASET,
			static function () {
				return self::do_seed_teams();
			}
		);

		return $result;
	}

	/**
	 * Create any missing teams.
	 *
	 * Existing teams are left untouched: seeding creates, it never overwrites
	 * an operator's edits. The insert budget is capped by the registry's
	 * expected count so an unreadable gate cannot fill the table.
	 *
	 * @return true|WP_Error
	 */
	protected static function do_seed_teams() {
		if ( ! class_exists( 'WP_MCP_AI_Team_Repository' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/repositories/class-wp-mcp-ai-team-repository.php';
		}

		if ( ! class_exists( 'WP_MCP_AI_Team_Knowledge_Base_Loader' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/services/class-wp-mcp-ai-team-knowledge-base-loader.php';
		}

		$repository = new WP_MCP_AI_Team_Repository();
		$loader     = new WP_MCP_AI_Team_Knowledge_Base_Loader();
		$teams      = $loader->load_all();

		if ( is_wp_error( $teams ) || empty( $teams ) ) {
			self::log(
				'warning',
				'JSON loading failed for teams, using hard-coded teams. Error: ' . ( is_wp_error( $teams ) ? $teams->get_error_message() : 'Empty result' )
			);
			$teams = self::get_default_teams();
		}

		$budget  = WP_MCP_AI_Seed_Guard::remaining_budget( self::DATASET );
		$created = 0;
		$skipped = 0;
		$failed  = 0;

		foreach ( $teams as $team_data ) {
			if ( empty( $team_data['slug'] ) ) {
				++$failed;
				self::log( 'warning', 'Team seed entry has no slug; skipped.' );
				continue;
			}

			if ( $repository->exists_by_slug( $team_data['slug'] ) ) {
				++$skipped;
				continue;
			}

			if ( $budget <= 0 ) {
				return new WP_Error(
					'wp_mcp_ai_seed_ceiling',
					sprintf(
						'Team seeding stopped at the registry ceiling of %d rows. Existing rows were not touched.',
						(int) WP_MCP_AI_Seed_Guard::ceiling( self::DATASET )
					)
				);
			}

			$result = $repository->save( $team_data );

			if ( is_wp_error( $result ) ) {
				++$failed;
				self::log( 'warning', sprintf( 'Team "%1$s" could not be seeded: %2$s', $team_data['slug'], $result->get_error_message() ) );
				continue;
			}

			++$created;
			--$budget;
		}

		if ( $failed > 0 ) {
			self::log( 'warning', sprintf( 'Team seeding finished with %d failure(s).', $failed ) );
		}

		// A total failure is an environment problem (usually an unregistered
		// post type or a missing table). Do not mark the dataset complete,
		// or the gate would hide the fault on every later request.
		if ( 0 === $created && 0 === $skipped && $failed > 0 ) {
			return new WP_Error(
				'wp_mcp_ai_seed_failed',
				sprintf( 'Team seeding failed for all %d entries. Check that the %s post type is registered.', $failed, 'mcp_ai_team' )
			);
		}

		self::log( 'info', sprintf( 'Team seeding: %1$d created, %2$d already present, %3$d failed.', $created, $skipped, $failed ) );

		return true;
	}

	/**
	 * Load the seed guard on demand (direct includes, tests, admin-ajax).
	 *
	 * @return bool True when the guard class is available.
	 */
	protected static function ensure_guard() {
		if ( ! class_exists( 'WP_MCP_AI_Seed_Guard' ) && defined( 'WP_MCP_AI_PATH' ) ) {
			require_once WP_MCP_AI_PATH . 'includes/class-wp-mcp-ai-seed-guard.php';
		}

		return class_exists( 'WP_MCP_AI_Seed_Guard' );
	}

	/**
	 * Log through the plugin logger when available.
	 *
	 * @param string $level   Log level.
	 * @param string $message Message.
	 * @return void
	 */
	protected static function log( $level, $message ) {
		if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
			WP_MCP_AI_Logger::log_event( $level, $message );
		}
	}

	/**
	 * Get default teams data.
	 *
	 * @return array Array of team data.
	 */
	protected static function get_default_teams() {
		return array(
			// BUSINESS OPERATIONS TEAM.
			array(
				'title'               => __( 'Business Operations Team', 'mcp-ai-wpoos' ),
				'slug'                => 'business_operations_team',
				'description'         => __( 'A comprehensive team for managing business operations including accounting, tax, legal, and consulting services.', 'mcp-ai-wpoos' ),
				'members'             => array( 'accountant', 'tax_advisor', 'legal_advisor', 'business_consultant' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// CREATIVE PRODUCTION TEAM.
			array(
				'title'               => __( 'Creative Production Team', 'mcp-ai-wpoos' ),
				'slug'                => 'creative_production_team',
				'description'         => __( 'A team of creative professionals for design, content creation, and multimedia production.', 'mcp-ai-wpoos' ),
				'members'             => array( 'graphic_designer', 'content_creator', 'video_producer', 'web_designer' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.7,
			),
			// FILM PRODUCTION TEAM.
			array(
				'title'               => __( 'Film Production Team', 'mcp-ai-wpoos' ),
				'slug'                => 'film_production_team',
				'description'         => __( 'A complete film production team including director, producer, screenwriter, cinematographer, and editor.', 'mcp-ai-wpoos' ),
				'members'             => array( 'film_director', 'film_producer', 'screenwriter', 'cinematographer', 'film_editor' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.8,
			),
			// HEALTHCARE ADVISORY TEAM.
			array(
				'title'               => __( 'Healthcare Advisory Team', 'mcp-ai-wpoos' ),
				'slug'                => 'healthcare_advisory_team',
				'description'         => __( 'Healthcare professionals providing guidance on public health, epidemiology, and medical research.', 'mcp-ai-wpoos' ),
				'members'             => array( 'healthcare_advisor', 'epidemiologist', 'public_health_advisor', 'medical_researcher' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.2,
			),
			// EMERGENCY MANAGEMENT TEAM.
			array(
				'title'               => __( 'Emergency Management Team', 'mcp-ai-wpoos' ),
				'slug'                => 'emergency_management_team',
				'description'         => __( 'Emergency response and disaster management professionals for crisis situations.', 'mcp-ai-wpoos' ),
				'members'             => array( 'emergency_management_director', 'disaster_response_coordinator', 'crisis_communications_manager', 'hazard_mitigation_specialist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// ENVIRONMENTAL SCIENCE TEAM.
			array(
				'title'               => __( 'Environmental Science Team', 'mcp-ai-wpoos' ),
				'slug'                => 'environmental_science_team',
				'description'         => __( 'Environmental and marine science professionals for conservation and research.', 'mcp-ai-wpoos' ),
				'members'             => array( 'marine_biologist', 'oceanographer', 'wildlife_conservationist', 'environmental_scientist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.4,
			),
			// ENGINEERING TEAM.
			array(
				'title'               => __( 'Engineering Team', 'mcp-ai-wpoos' ),
				'slug'                => 'engineering_team',
				'description'         => __( 'Multi-disciplinary engineering team covering software, mechanical, electrical, and civil engineering.', 'mcp-ai-wpoos' ),
				'members'             => array( 'software_engineer', 'mechanical_engineer', 'electrical_engineer', 'civil_engineer' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// PHARMACEUTICAL DEVELOPMENT TEAM.
			array(
				'title'               => __( 'Pharmaceutical Development Team', 'mcp-ai-wpoos' ),
				'slug'                => 'pharmaceutical_development_team',
				'description'         => __( 'Pharmaceutical professionals for drug development, research, and regulatory compliance.', 'mcp-ai-wpoos' ),
				'members'             => array( 'pharmacist', 'pharmaceutical_researcher', 'clinical_pharmacologist', 'regulatory_affairs_specialist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.2,
			),
			// RESEARCH & DATA SCIENCE TEAM.
			array(
				'title'               => __( 'Research & Data Science Team', 'mcp-ai-wpoos' ),
				'slug'                => 'research_data_science_team',
				'description'         => __( 'Research and data analysis team for scientific investigation and statistical analysis.', 'mcp-ai-wpoos' ),
				'members'             => array( 'data_scientist', 'research_scientist', 'statistician', 'computer_scientist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// MARKETING & GROWTH TEAM.
			array(
				'title'               => __( 'Marketing & Growth Team', 'mcp-ai-wpoos' ),
				'slug'                => 'marketing_growth_team',
				'description'         => __( 'Marketing professionals for strategy, content, design, and business growth.', 'mcp-ai-wpoos' ),
				'members'             => array( 'marketing_consultant', 'content_creator', 'graphic_designer', 'business_consultant' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.6,
			),
		);
	}
}
