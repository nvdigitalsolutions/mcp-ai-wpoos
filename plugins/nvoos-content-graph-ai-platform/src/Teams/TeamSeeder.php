<?php
/**
 * Team Seeder.
 *
 * Seeds default teams into the database on plugin activation.
 *
 * @package NvoosContentGraphAiPlatform
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */

declare(strict_types=1);

namespace NvoosContentGraphAiPlatform\Teams;

use NvoosContentGraphAiPlatform\Support\SeedGuard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Seeds default teams.
 */
class TeamSeeder {
	/**
	 * Log an event through the base plugin's logger when present
	 * (monolith mode), falling back to error_log in standalone mode.
	 *
	 * @since 2.0.0
	 *
	 * @param string $level   Log level.
	 * @param string $message Log message.
	 */
	private static function log_event( $level, $message ) {
		if ( class_exists( 'WP_MCP_AI_Logger' ) ) {
			\WP_MCP_AI_Logger::log_event( $level, $message );
			return;
		}
		error_log( sprintf( '[nvoos-content-graph-ai-platform] %s: %s', $level, $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Standalone fallback when the base logger is absent.
	}
	/**
	 * Option key to track if teams have been seeded.
	 *
	 * Kept for backwards compatibility. The authoritative gate now lives in
	 * the seed registry and is read through Support\SeedGuard.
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
	 * Action Scheduler group. Matches the base plugin's seeder group.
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
		add_action( self::SEED_HOOK, array( __CLASS__, 'seed_teams' ) );

		if ( SeedGuard::is_seeded( self::DATASET ) ) {
			return;
		}

		add_action( 'admin_init', array( __CLASS__, 'maybe_schedule_seed' ), 20 );
	}

	/**
	 * Queue the seed job when the gate is still unset.
	 *
	 * @return void
	 */
	public static function maybe_schedule_seed(): void {
		if ( SeedGuard::is_seeded( self::DATASET ) ) {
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
	public static function schedule_seed(): bool {
		if ( SeedGuard::is_seeded( self::DATASET ) ) {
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
	public static function seed_teams(): array {
		return SeedGuard::run(
			self::DATASET,
			static function () {
				return self::do_seed_teams();
			}
		);
	}

	/**
	 * Create any missing teams.
	 *
	 * Existing teams are left untouched: seeding creates, it never overwrites
	 * an operator's edits. The insert budget is capped by the registry's
	 * expected count so an unreadable gate cannot fill the table.
	 *
	 * @return true|\WP_Error
	 */
	private static function do_seed_teams() {
		// Companion ported classes (same namespace) — no base-plugin file loads.
		// Monolith mode never reaches this method (base seeder owns seeding;
		// TeamsService registers this seeder in standalone mode only), and the
		// shared gate option plus the shared lock keep both paths idempotent.
		$repository = new TeamRepository();

		// Try to load from JSON files first.
		$loader = new TeamKnowledgeBaseLoader();
		$teams  = $loader->load_all();

		// Fallback to hard-coded teams if JSON loading fails.
		if ( is_wp_error( $teams ) || empty( $teams ) ) {
			self::log_event(
				'warning',
				'JSON loading failed for teams, using hard-coded teams. Error: ' . ( is_wp_error( $teams ) ? $teams->get_error_message() : 'Empty result' )
			);
			$teams = self::get_default_teams();
		}

		$budget  = SeedGuard::remaining_budget( self::DATASET );
		$created = 0;
		$skipped = 0;
		$failed  = 0;

		foreach ( $teams as $team_data ) {
			if ( empty( $team_data['slug'] ) ) {
				++$failed;
				self::log_event( 'warning', 'Team seed entry has no slug; skipped.' );
				continue;
			}

			if ( $repository->exists_by_slug( $team_data['slug'] ) ) {
				++$skipped;
				continue;
			}

			if ( $budget <= 0 ) {
				return new \WP_Error(
					'wp_mcp_ai_seed_ceiling',
					sprintf(
						'Team seeding stopped at the registry ceiling of %d rows. Existing rows were not touched.',
						(int) SeedGuard::ceiling( self::DATASET )
					)
				);
			}

			$result = $repository->save( $team_data );

			if ( is_wp_error( $result ) ) {
				++$failed;
				self::log_event( 'warning', sprintf( 'Team "%1$s" could not be seeded: %2$s', $team_data['slug'], $result->get_error_message() ) );
				continue;
			}

			++$created;
			--$budget;
		}

		if ( $failed > 0 ) {
			self::log_event( 'warning', sprintf( 'Team seeding finished with %d failure(s).', $failed ) );
		}

		// A total failure is an environment problem (usually an unregistered
		// post type or a missing table). Do not mark the dataset complete.
		if ( 0 === $created && 0 === $skipped && $failed > 0 ) {
			return new \WP_Error(
				'wp_mcp_ai_seed_failed',
				sprintf( 'Team seeding failed for all %d entries. Check that the %s post type is registered.', $failed, 'mcp_ai_team' )
			);
		}

		self::log_event( 'info', sprintf( 'Team seeding: %1$d created, %2$d already present, %3$d failed.', $created, $skipped, $failed ) );

		return true;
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
				'title'               => __( 'Business Operations Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'business_operations_team',
				'description'         => __( 'A comprehensive team for managing business operations including accounting, tax, legal, and consulting services.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'accountant', 'tax_advisor', 'legal_advisor', 'business_consultant' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// CREATIVE PRODUCTION TEAM.
			array(
				'title'               => __( 'Creative Production Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'creative_production_team',
				'description'         => __( 'A team of creative professionals for design, content creation, and multimedia production.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'graphic_designer', 'content_creator', 'video_producer', 'web_designer' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.7,
			),
			// FILM PRODUCTION TEAM.
			array(
				'title'               => __( 'Film Production Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'film_production_team',
				'description'         => __( 'A complete film production team including director, producer, screenwriter, cinematographer, and editor.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'film_director', 'film_producer', 'screenwriter', 'cinematographer', 'film_editor' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.8,
			),
			// HEALTHCARE ADVISORY TEAM.
			array(
				'title'               => __( 'Healthcare Advisory Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'healthcare_advisory_team',
				'description'         => __( 'Healthcare professionals providing guidance on public health, epidemiology, and medical research.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'healthcare_advisor', 'epidemiologist', 'public_health_advisor', 'medical_researcher' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.2,
			),
			// EMERGENCY MANAGEMENT TEAM.
			array(
				'title'               => __( 'Emergency Management Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'emergency_management_team',
				'description'         => __( 'Emergency response and disaster management professionals for crisis situations.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'emergency_management_director', 'disaster_response_coordinator', 'crisis_communications_manager', 'hazard_mitigation_specialist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// ENVIRONMENTAL SCIENCE TEAM.
			array(
				'title'               => __( 'Environmental Science Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'environmental_science_team',
				'description'         => __( 'Environmental and marine science professionals for conservation and research.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'marine_biologist', 'oceanographer', 'wildlife_conservationist', 'environmental_scientist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.4,
			),
			// ENGINEERING TEAM.
			array(
				'title'               => __( 'Engineering Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'engineering_team',
				'description'         => __( 'Multi-disciplinary engineering team covering software, mechanical, electrical, and civil engineering.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'software_engineer', 'mechanical_engineer', 'electrical_engineer', 'civil_engineer' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// PHARMACEUTICAL DEVELOPMENT TEAM.
			array(
				'title'               => __( 'Pharmaceutical Development Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'pharmaceutical_development_team',
				'description'         => __( 'Pharmaceutical professionals for drug development, research, and regulatory compliance.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'pharmacist', 'pharmaceutical_researcher', 'clinical_pharmacologist', 'regulatory_affairs_specialist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.2,
			),
			// RESEARCH & DATA SCIENCE TEAM.
			array(
				'title'               => __( 'Research & Data Science Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'research_data_science_team',
				'description'         => __( 'Research and data analysis team for scientific investigation and statistical analysis.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'data_scientist', 'research_scientist', 'statistician', 'computer_scientist' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.3,
			),
			// MARKETING & GROWTH TEAM.
			array(
				'title'               => __( 'Marketing & Growth Team', 'nvoos-content-graph-ai-platform' ),
				'slug'                => 'marketing_growth_team',
				'description'         => __( 'Marketing professionals for strategy, content, design, and business growth.', 'nvoos-content-graph-ai-platform' ),
				'members'             => array( 'marketing_consultant', 'content_creator', 'graphic_designer', 'business_consultant' ),
				'default_provider'    => 'openai',
				'default_model'       => 'gpt-4',
				'default_temperature' => 0.6,
			),
		);
	}
}
